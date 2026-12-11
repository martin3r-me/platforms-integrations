<?php

namespace Platform\Integrations\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Platform\Core\Models\User;
use Platform\Integrations\Exceptions\NectaApiException;
use Platform\Integrations\Models\IntegrationConnection;
use Platform\Integrations\Support\HttpTransientFailure;

/**
 * Service für die necta.one API (v1) — die höhere REST/CRUD-API.
 *
 * Auth:      API-Key — Header: X-Api-Key: <api_key>
 * Base-URL:  {host}/api/v1/{tenantId}   (host aus credentials.base_url, tenantId aus credentials.tenant_id)
 * Umfang:    echtes REST — GET/POST/PUT/PATCH/DELETE, Ressourcen mit /{id}-Detailrouten
 *            (customers, invoices, orders, meals, stocks, supplier-items, purchase-orders, …).
 *
 * Abgrenzung: Die Raw-API (/rawapi, read-only, flach) wird von {@see NectaApiService}
 * bedient. Beide teilen sich dieselbe Connection (base_url); die APIs nutzen aber
 * getrennte Schlüssel: v1 → api_key (User-Key), Raw → raw_api_key (Sysadmin-Key,
 * Fallback api_key). Die v1-API benötigt zusätzlich tenant_id.
 */
class NectaApiV1Service
{
    protected NectaIntegrationService $integrationService;

    protected ?int $connectionIdOverride = null;

    public function __construct(NectaIntegrationService $integrationService)
    {
        $this->integrationService = $integrationService;
    }

    public function forConnection(?int $connectionId): static
    {
        if ($connectionId === null) {
            return $this;
        }

        $clone = clone $this;
        $clone->connectionIdOverride = $connectionId;

        return $clone;
    }

    protected function resolveConnection(User $user): IntegrationConnection
    {
        if ($this->connectionIdOverride) {
            $connection = app(IntegrationConnectionResolver::class)->resolveById($this->connectionIdOverride, $user);
        } else {
            $connection = $this->integrationService->getConnectionForUser($user);
        }

        if (!$connection) {
            Log::warning('necta.one API v1: Keine Connection für User', ['user_id' => $user->id]);
            throw NectaApiException::noConnection();
        }

        return $connection;
    }

    /**
     * Baut die tenant-bezogene Basis: {host}/api/v1/{tenantId}
     *
     * @throws NectaApiException
     */
    protected function tenantBase(IntegrationConnection $connection): string
    {
        $host = $this->integrationService->getBaseUrl($connection);
        if (!$host) {
            throw NectaApiException::missingBaseUrl();
        }

        $tenantId = $this->integrationService->getTenantId($connection);
        if (!$tenantId) {
            throw new NectaApiException(
                'Keine tenant_id in den Connection-Credentials hinterlegt (für die necta.one API v1 erforderlich).',
                400,
                'MISSING_TENANT_ID'
            );
        }

        return $host . '/api/v1/' . rawurlencode($tenantId);
    }

    // =========================================================================
    // KOMFORT-READS (Kernressourcen)
    // =========================================================================

    /** GET /api/v1/{tenantId}/customers */
    public function listCustomers(User $user, array $query = []): array
    {
        return $this->get($user, '/customers', $query);
    }

    /** GET /api/v1/{tenantId}/invoices */
    public function listInvoices(User $user, array $query = []): array
    {
        return $this->get($user, '/invoices', $query);
    }

    /** GET /api/v1/{tenantId}/orders */
    public function listOrders(User $user, array $query = []): array
    {
        return $this->get($user, '/orders', $query);
    }

    // =========================================================================
    // GENERISCHER REST-ZUGRIFF
    // =========================================================================

    /**
     * Beliebiger v1-Aufruf. $path relativ zur Tenant-Basis, z.B. "/customers"
     * oder "/customer-contacts/{id}".
     *
     * @throws NectaApiException
     */
    public function call(User $user, string $method, string $path, array $payload = []): array
    {
        $method = strtoupper($method);

        return match ($method) {
            'GET' => $this->get($user, $path, $payload),
            'POST' => $this->request($user, 'POST', $path, [], $payload),
            'PUT' => $this->request($user, 'PUT', $path, [], $payload),
            'PATCH' => $this->request($user, 'PATCH', $path, [], $payload),
            'DELETE' => $this->request($user, 'DELETE', $path, $payload),
            default => throw new NectaApiException("Nicht unterstützte HTTP-Methode: {$method}", 400, 'BAD_METHOD'),
        };
    }

    /** @throws NectaApiException */
    public function get(User $user, string $path, array $query = []): array
    {
        return $this->request($user, 'GET', $path, $query);
    }

    /**
     * Ruft einen Endpunkt anhand seines vollständigen Spec-Pfad-Templates auf,
     * z.B. "/api/v1/{tenantId}/customers" oder tenant-los "/api/v1/apikeys".
     * {tenantId} wird aus den Credentials ersetzt. Basis: {host}{path}.
     *
     * @throws NectaApiException
     */
    public function callSpec(User $user, string $method, string $pathTemplate, array $query = [], array $data = []): array
    {
        $connection = $this->resolveConnection($user);

        $host = $this->integrationService->getBaseUrl($connection);
        if (!$host) {
            throw NectaApiException::missingBaseUrl();
        }

        $path = $pathTemplate;
        if (str_contains($path, '{tenantId}')) {
            $tenantId = $this->integrationService->getTenantId($connection);
            if (!$tenantId) {
                throw new NectaApiException(
                    'Keine tenant_id hinterlegt (für diesen v1-Endpunkt erforderlich).',
                    400,
                    'MISSING_TENANT_ID'
                );
            }
            $path = str_replace('{tenantId}', rawurlencode($tenantId), $path);
        }

        $method = strtoupper($method);
        $url = $host . '/' . ltrim($path, '/');
        $query = self::normalizeQuery($query);

        $apiKey = $this->integrationService->getApiKey($connection);
        if (!$apiKey) {
            throw $this->missingV1Key($connection);
        }

        try {
            $request = $this->buildRequest($apiKey, $method);

            $response = match ($method) {
                'GET' => $request->get($url, $query),
                'POST' => $request->post($url, $data),
                'PUT' => $request->put($url, $data),
                'PATCH' => $request->patch($url, $data),
                'DELETE' => $request->delete($url, $query),
                default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
            };

            return $this->handleResponse($response, $connection);
        } catch (NectaApiException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('necta.one API v1: Verbindungsfehler', [
                'connection_id' => $connection->id,
                'path' => $pathTemplate,
                'error' => $e->getMessage(),
                'transient' => HttpTransientFailure::isTransient($e),
            ]);

            throw $this->handleConnectionFailure($connection, $e);
        }
    }

    /**
     * Fehler fuer eine Verbindung ohne v1-Schluessel.
     *
     * Seit eine Verbindung auch mit nur einem der beiden Schluessel angelegt
     * werden kann, ist "Kein gueltiger API-Key vorhanden" irrefuehrend: Der
     * Schluessel der Verbindung ist in Ordnung, er gilt nur fuer die Raw-API.
     * Wer das nicht weiss, sucht den Fehler bei der Verbindung statt bei dem,
     * was necta ausgestellt hat.
     */
    protected function missingV1Key(IntegrationConnection $connection): NectaApiException
    {
        if ($this->integrationService->getRawApiKey($connection)) {
            return NectaApiException::unauthorized(
                'Diese necta-Verbindung hat nur einen Raw-API-Key — die Raw-API funktioniert damit, '
                    . 'die v1-API nicht. necta stellt dafür einen eigenen User-Key aus '
                    . '(necta-Profil → API-Schlüssel). Ihn unter /integrations im Feld '
                    . '"API-Key (necta.one API v1)" nachtragen.'
            );
        }

        return NectaApiException::unauthorized(
            'Für diese necta-Verbindung ist kein API-Key hinterlegt.'
        );
    }

    /**
     * @throws NectaApiException
     */
    protected function request(User $user, string $method, string $path, array $query = [], array $data = []): array
    {
        $connection = $this->resolveConnection($user);

        $apiKey = $this->integrationService->getApiKey($connection);
        if (!$apiKey) {
            throw $this->missingV1Key($connection);
        }

        $url = $this->tenantBase($connection) . '/' . ltrim($path, '/');
        $query = self::normalizeQuery($query);

        try {
            $request = $this->buildRequest($apiKey, $method);

            $response = match ($method) {
                'GET' => $request->get($url, $query),
                'POST' => $request->post($url, $data),
                'PUT' => $request->put($url, $data),
                'PATCH' => $request->patch($url, $data),
                'DELETE' => $request->delete($url, $query),
                default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
            };

            return $this->handleResponse($response, $connection);
        } catch (NectaApiException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('necta.one API v1: Verbindungsfehler', [
                'connection_id' => $connection->id,
                'path' => $path,
                'error' => $e->getMessage(),
                'transient' => HttpTransientFailure::isTransient($e),
            ]);

            throw $this->handleConnectionFailure($connection, $e);
        }
    }

    /**
     * @throws NectaApiException
     */
    protected function handleResponse(Response $response, IntegrationConnection $connection): array
    {
        $statusCode = $response->status();
        $data = $response->json() ?? [];

        if ($response->successful()) {
            $this->updateConnectionStatus($connection, 'active');

            return is_array($data) ? $data : ['data' => $data];
        }

        $errorMsg = is_array($data) ? ($data['message'] ?? $data['error'] ?? null) : null;
        if (is_array($errorMsg)) {
            $errorMsg = json_encode($errorMsg, JSON_UNESCAPED_UNICODE);
        } elseif ($errorMsg !== null && !is_string($errorMsg)) {
            $errorMsg = (string) $errorMsg;
        }

        // 401 (Key) und 403 (Tenant-Mismatch) markieren die Connection als defekt.
        $this->updateConnectionStatus(
            $connection,
            in_array($statusCode, [401, 403], true) ? 'error' : 'active',
            $errorMsg
        );

        Log::warning('necta.one API v1: Fehler-Response', [
            'connection_id' => $connection->id,
            'status_code' => $statusCode,
        ]);

        throw NectaApiException::fromResponse($statusCode, is_array($data) ? $data : [], $response->body());
    }

    /**
     * Baut den HTTP-Client inkl. Timeout und — nur fuer idempotente Methoden —
     * Wiederholversuchen bei sporadischen Verbindungsabbruechen.
     *
     * throw: false ist wichtig, damit Fehler-Status-Codes weiterhin durch
     * {@see handleResponse()} laufen (mit necta-Fehlermeldung) statt als
     * generische RequestException hochzublasen. Retries loest damit
     * ausschliesslich eine ConnectionException aus.
     */
    protected function buildRequest(string $apiKey, string $method): PendingRequest
    {
        $request = Http::withHeaders([
            'X-Api-Key' => $apiKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])
            ->connectTimeout((int) config('integrations.necta.timeout.connect', 10))
            ->timeout((int) config('integrations.necta.timeout.default', 60));

        if (in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            $request = $request->retry(
                max(1, (int) config('integrations.necta.retry.times', 2)),
                max(0, (int) config('integrations.necta.retry.sleep_ms', 500)),
                static fn (\Throwable $e) => HttpTransientFailure::isRetryable($e),
                false
            );
        }

        return $request;
    }

    /**
     * Netzwerkfehler sagen nichts ueber die Credentials aus. Die Connection
     * bleibt deshalb aktiv (sonst faellt sie aus dem Resolver und sperrt alle
     * Kollegen aus, die sie geteilt nutzen) — vermerkt wird nur der Fehler.
     */
    protected function handleConnectionFailure(IntegrationConnection $connection, \Exception $e): NectaApiException
    {
        $timeout = (int) config('integrations.necta.timeout.default', 60);
        $message = HttpTransientFailure::describe($e, 'necta.one', $timeout);

        if (HttpTransientFailure::isTransient($e)) {
            $this->noteConnectionError($connection, $message);
        } else {
            $this->updateConnectionStatus($connection, 'error', $message);
        }

        return NectaApiException::connectionError($message);
    }

    protected function updateConnectionStatus(IntegrationConnection $connection, string $status, ?string $error = null): void
    {
        $connection->status = $status;
        $connection->last_error = $error;
        $connection->last_tested_at = now();
        $connection->save();
    }

    /** Fehler protokollieren, Status unangetastet lassen. */
    protected function noteConnectionError(IntegrationConnection $connection, string $error): void
    {
        $connection->last_error = $error;
        $connection->last_tested_at = now();
        $connection->save();
    }

    /**
     * Normalisiert Query-Parameter: Booleans → "true"/"false" (statt Laravels 1/0),
     * damit .NET-basierte APIs wie necta sie korrekt als bool parsen (sonst 400).
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    protected static function normalizeQuery(array $query): array
    {
        foreach ($query as $key => $value) {
            if (is_bool($value)) {
                $query[$key] = $value ? 'true' : 'false';
            }
        }

        return $query;
    }

    // =========================================================================
    // FELD-PROJEKTION (client-seitig) — reduziert riesige Antworten
    // =========================================================================

    /**
     * Reduziert eine Response auf die gewünschten Felder. Unterstützt Dot-Notation
     * für verschachtelte Felder (z.B. "customer.customerNumber"). Erkennt automatisch
     * Listen (root oder unter result/items/data/content) und projiziert deren Einträge,
     * behält aber Paginierungs-Metadaten (page/totalCount/hasMore) bei. Bei einem
     * Einzelobjekt wird dieses projiziert.
     *
     * @param array<int, string> $fields
     */
    public static function projectFields(mixed $response, array $fields): mixed
    {
        return \Platform\Integrations\Support\FieldProjection::apply($response, $fields);
    }
}
