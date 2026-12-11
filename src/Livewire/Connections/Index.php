<?php

namespace Platform\Integrations\Livewire\Connections;

use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;
use Platform\Core\Models\User;
use Platform\Integrations\Models\Integration;
use Platform\Integrations\Models\IntegrationConnection;
use Platform\Integrations\Models\IntegrationsFacebookPage;
use Platform\Integrations\Models\IntegrationsInstagramAccount;
use Platform\Integrations\Models\IntegrationsWhatsAppAccount;
use Platform\Integrations\Models\IntegrationsWhatsAppTemplate;
use Platform\Integrations\Models\IntegrationsGithubRepository;
use Platform\Integrations\Models\IntegrationsLexwareContact;
use Platform\Integrations\Services\IntegrationAccessService;
use Platform\Integrations\Services\IntegrationConnectionShareService;
use Platform\Integrations\Services\IntegrationsFacebookPageService;
use Platform\Integrations\Services\IntegrationsInstagramAccountService;
use Platform\Integrations\Services\IntegrationsWhatsAppAccountService;
use Platform\Integrations\Services\IntegrationsGithubRepositoryService;
use Platform\Integrations\Events\WhatsAppAccountsSynced;
use Platform\Integrations\Services\LexwareIntegrationService;
use Platform\Integrations\Services\IntegrationsLexwareContactService;
use Platform\Integrations\Services\SipgateIntegrationService;
use Platform\Integrations\Services\DataForSeoIntegrationService;
use Platform\Integrations\Services\MossIntegrationService;
use Platform\Integrations\Services\HubspotIntegrationService;
use Platform\Integrations\Services\HubspotCrmSyncService;
use Platform\Integrations\Services\BuchhaltungsbutlerIntegrationService;
use Platform\Integrations\Services\GoogleSearchConsoleIntegrationService;
use Platform\Integrations\Services\DatevIntegrationService;
use Platform\Integrations\Services\EasybillIntegrationService;
use Platform\Integrations\Services\NectaIntegrationService;
use Platform\Integrations\Services\DedefleetIntegrationService;
use Platform\Integrations\Services\MeinConnectIntegrationService;
use Platform\Integrations\Services\ForgeIntegrationService;
use Platform\Integrations\Services\HetznerIntegrationService;
use Platform\Integrations\Services\NinjaIntegrationService;
use Platform\Integrations\Services\CisboxIntegrationService;
use Platform\Integrations\Models\IntegrationsHubspotContact;
use Platform\Integrations\Models\IntegrationsHubspotCompany;
use Platform\Integrations\Models\IntegrationsHubspotDeal;
use Platform\Integrations\Models\IntegrationsHubspotEngagement;

class Index extends Component
{
    use WithPagination;

    public bool $modalShow = false;
    public bool $editModalShow = false;

    public ?int $editingId = null;

    public string $integrationKey = '';
    public string $authScheme = 'oauth2'; // oauth2|api_key|basic|bearer|custom
    public string $status = 'draft';

    // UI-Form: wir speichern credentials als JSON-String und parsen beim Save
    public string $credentialsJson = "{}";

    public ?string $lastError = null;

    // Sync-Status
    public bool $isSyncing = false;
    public ?string $syncMessage = null;
    public ?string $syncError = null;

    // Lexware Modal
    public bool $lexwareModalShow = false;
    public string $lexwareApiToken = '';

    // DataForSEO Modal
    public bool $dataforseoModalShow = false;
    public string $dataforseoLogin = '';
    public string $dataforseoPassword = '';

    // Google Search Console – Service-Account Modal
    public bool $gscServiceAccountModalShow = false;
    public string $gscServiceAccountJson = '';
    public ?int $gscSaEditingConnectionId = null;

    // HubSpot Modal
    public bool $hubspotModalShow = false;
    public string $hubspotApiToken = '';
    public ?int $hubspotEditingConnectionId = null;

    // Moss Modal
    public bool $mossModalShow = false;
    public string $mossClientId = '';
    public string $mossClientSecret = '';
    public ?int $mossEditingConnectionId = null;

    // BuchhaltungsButler Modal
    public bool $buchhaltungsbutlerModalShow = false;
    public string $buchhaltungsbutlerApiClient = '';
    public string $buchhaltungsbutlerApiSecret = '';
    public string $buchhaltungsbutlerApiKey = '';
    public ?int $buchhaltungsbutlerEditingConnectionId = null;

    // Easybill Modal
    public bool $easybillModalShow = false;
    public string $easybillApiToken = '';

    // necta.one Modal
    public bool $nectaModalShow = false;
    public string $nectaApiKey = '';
    public string $nectaRawApiKey = '';
    public string $nectaBaseUrl = '';
    public string $nectaTenantId = '';

    // DedeFleet Modal
    public bool $dedefleetModalShow = false;
    public string $dedefleetApiToken = '';

    // MeinConnect Modal (Gastfreigabe-Link = Geheimnis)
    public bool $meinconnectModalShow = false;
    public string $meinconnectShareUrl = '';
    public string $meinconnectName = '';

    // Laravel Forge Modal
    public bool $forgeModalShow = false;
    public string $forgeApiToken = '';
    public string $forgeOrganization = '';

    // NinjaOne Modal
    public bool $ninjaModalShow = false;
    public string $ninjaClientId = '';
    public string $ninjaClientSecret = '';
    public string $ninjaRegion = 'us';
    public string $ninjaBaseUrl = '';
    public string $ninjaAuthScheme = 'client_credentials';
    /** @var array<int, string> */
    public array $ninjaScopes = ['monitoring'];

    // Hetzner Cloud Modal
    public bool $hetznerModalShow = false;
    public string $hetznerApiToken = '';
    public string $hetznerProjectLabel = '';

    // cisbox Modal
    public bool $cisboxModalShow = false;
    public string $cisboxApiKey = '';
    public string $cisboxInstanceLabel = '';
    public string $cisboxHostMode = 'cloud';   // 'cloud' | 'custom'
    public string $cisboxBaseUrl = '';

    // Share Modal
    public bool $renameModalShow = false;

    public ?int $renameConnectionId = null;

    public string $renameValue = '';

    public bool $shareModalShow = false;
    public ?int $shareConnectionId = null;
    public ?string $shareConnectionName = null;
    public bool $shareConnectionHasResources = false;
    public string $shareType = 'team';       // 'team' | 'user'
    public ?int $shareTeamId = null;
    public ?int $shareUserId = null;
    public ?int $shareResourceId = null;
    public ?string $shareResourceType = null;
    public array $sharesList = [];
    public array $shareableResources = [];

    public function render()
    {
        /** @var User $user */
        $user = auth()->user();

        $connections = IntegrationConnection::query()
            ->with(['integration', 'ownerUser'])
            ->where('owner_user_id', $user->id)
            ->orderByDesc('updated_at')
            ->paginate(15);

        $integrations = Integration::query()
            ->where('is_enabled', true)
            ->orderBy('name')
            ->get();

        // Alle eigenen Connections einmal laden und je Integration aufteilen
        // (vorher eine Query pro Anbieter).
        $owned = IntegrationConnection::query()
            ->with('integration')
            ->where('owner_user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
        $ofType = fn (string $key) => $owned->filter(fn ($c) => $c->integration?->key === $key)->values();

        $metaConnections = $ofType('meta');
        $githubConnections = $ofType('github');
        $lexwareConnections = $ofType('lexoffice');
        $sipgateConnections = $ofType('sipgate');
        $dataforseoConnections = $ofType('dataforseo');
        $hubspotConnections = $ofType('hubspot');
        $mossConnections = $ofType('moss');
        $buchhaltungsbutlerConnections = $ofType('buchhaltungsbutler');
        $googleSearchConsoleConnections = $ofType('google_search_console');
        $datevConnections = $ofType('datev');
        $easybillConnections = $ofType('easybill');
        $nectaConnections = $ofType('necta');
        $dedefleetConnections = $ofType('dedefleet');
        $meinconnectConnections = $ofType('meinconnect');
        $forgeConnections = $ofType('forge');
        $hetznerConnections = $ofType('hetzner');
        $ninjaConnections = $ofType('ninja');
        $cisboxConnections = $ofType('cisbox');

        // Connections, die mir von anderen Usern freigegeben wurden
        $userTeamIds = $user->teams()->pluck('teams.id')->toArray();
        $sharedWithMe = IntegrationConnection::query()
            ->with(['integration', 'ownerUser'])
            ->where('owner_user_id', '!=', $user->id)
            ->where('status', 'active')
            ->whereHas('shares', function ($query) use ($user, $userTeamIds) {
                $query->where(function ($q) use ($user) {
                    $q->whereNull('user_id')->orWhere('user_id', $user->id);
                })->where(function ($q) use ($userTeamIds) {
                    $q->whereNull('team_id');
                    if (!empty($userTeamIds)) {
                        $q->orWhereIn('team_id', $userTeamIds);
                    }
                });
            })
            ->orderBy('updated_at', 'desc')
            ->get();

        // Teams des Users für Share-Modal
        $userTeams = $user->teams()->orderBy('name')->get();

        // User für Share-Modal (alle User außer sich selbst)
        $teamUsers = User::query()
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->orderBy('email')
            ->get();

        return view('integrations::livewire.connections.index', [
            'connections' => $connections,
            'integrations' => $integrations,
            'metaConnections' => $metaConnections,
            'githubConnections' => $githubConnections,
            'lexwareConnections' => $lexwareConnections,
            'sipgateConnections' => $sipgateConnections,
            'dataforseoConnections' => $dataforseoConnections,
            'hubspotConnections' => $hubspotConnections,
            'mossConnections' => $mossConnections,
            'buchhaltungsbutlerConnections' => $buchhaltungsbutlerConnections,
            'googleSearchConsoleConnections' => $googleSearchConsoleConnections,
            'datevConnections' => $datevConnections,
            'easybillConnections' => $easybillConnections,
            'nectaConnections' => $nectaConnections,
            'dedefleetConnections' => $dedefleetConnections,
            'meinconnectConnections' => $meinconnectConnections,
            'forgeConnections' => $forgeConnections,
            'hetznerConnections' => $hetznerConnections,
            'ninjaConnections' => $ninjaConnections,
            'cisboxConnections' => $cisboxConnections,
            'sharedWithMe' => $sharedWithMe,
            'userTeams' => $userTeams,
            'teamUsers' => $teamUsers,
        ])->layout('platform::layouts.app');
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->integrationKey = '';
        $this->authScheme = 'oauth2';
        $this->status = 'draft';
        $this->credentialsJson = "{}";
        $this->lastError = null;
        $this->modalShow = true;
    }

    public function closeCreateModal(): void
    {
        $this->modalShow = false;
    }

    public function openEditModal(int $id): void
    {
        $this->resetValidation();

        $conn = IntegrationConnection::query()->with('integration')->findOrFail($id);
        $this->assertCanManage($conn);

        $this->editingId = $conn->id;
        $this->integrationKey = $conn->integration?->key ?? '';
        $this->authScheme = $conn->auth_scheme;
        $this->status = $conn->status;
        $this->credentialsJson = json_encode($conn->credentials ?? new \stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: "{}";
        $this->lastError = $conn->last_error;

        $this->editModalShow = true;
    }

    public function closeEditModal(): void
    {
        $this->editModalShow = false;
    }

    public function save(): void
    {
        $this->validate($this->rules());

        $integration = Integration::query()->where('key', $this->integrationKey)->first();
        if (!$integration) {
            $this->addError('integrationKey', 'Integration nicht gefunden.');
            return;
        }

        $ownerUserId = auth()->id();

        $credentials = $this->decodeCredentialsJson();
        if ($credentials === null) {
            return; // error already set
        }

        if ($this->editingId) {
            // Bestehende Connection bearbeiten
            $connection = IntegrationConnection::withTrashed()->findOrFail($this->editingId);
            if ($connection->trashed()) {
                $connection->restore();
            }
            $this->assertCanManage($connection);
        } else {
            // Prüfen ob bereits eine Connection existiert (auch soft-deleted)
            $existingConnection = IntegrationConnection::withTrashed()
                ->where('integration_id', $integration->id)
                ->where('owner_user_id', $ownerUserId)
                ->first();

            if ($existingConnection) {
                // Bestehende Connection wiederverwenden (ggf. restore)
                if ($existingConnection->trashed()) {
                    $existingConnection->restore();
                }
                $connection = $existingConnection;
            } else {
                // Neue Connection erstellen
                $connection = new IntegrationConnection([
                    'name' => IntegrationConnection::generateName($integration->id, $ownerUserId, $integration->name),
                    'is_default' => true,
                ]);
            }
        }

        $connection->integration_id = $integration->id;
        $connection->owner_user_id = $ownerUserId;
        $connection->auth_scheme = $this->authScheme;
        $connection->status = $this->status;
        $connection->credentials = $credentials;
        $connection->last_error = null;
        $connection->save();

        $this->modalShow = false;
        $this->editModalShow = false;

        session()->flash('status', 'Connection gespeichert.');
    }

    public function deleteConnection(int $id): void
    {
        $conn = IntegrationConnection::findOrFail($id);
        $this->assertCanManage($conn);
        $conn->delete();
        session()->flash('status', 'Connection gelöscht.');
    }

    public function startOAuth(int $connectionId): void
    {
        $conn = IntegrationConnection::query()->with('integration')->findOrFail($connectionId);
        $this->assertCanManage($conn);

        $integrationKey = $conn->integration?->key;
        if (!$integrationKey) {
            session()->flash('status', 'Integration-Key fehlt.');
            return;
        }

        $url = route('integrations.oauth2.start', ['integrationKey' => $integrationKey, 'connection_id' => $connectionId]);
        $this->redirect($url);
    }

    protected function rules(): array
    {
        return [
            'integrationKey' => ['required', 'string'],
            'authScheme' => ['required', Rule::in(['oauth2', 'api_key', 'basic', 'bearer', 'custom'])],
            'status' => ['required', Rule::in(['draft', 'active', 'disabled', 'error'])],
            'credentialsJson' => ['required', 'string'],
        ];
    }

    protected function decodeCredentialsJson(): ?array
    {
        try {
            $decoded = json_decode($this->credentialsJson, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable $e) {
            $this->addError('credentialsJson', 'Ungültiges JSON: ' . $e->getMessage());
            return null;
        }
    }

    public function syncFacebookPages(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $metaConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$metaConnection) {
                $this->syncError = 'Keine Meta-Connection gefunden. Bitte zuerst mit Meta verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($metaConnection->status !== 'active') {
                $this->syncError = 'Meta-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $service = app(IntegrationsFacebookPageService::class);
            $result = $service->syncFacebookPagesForUser($metaConnection);

            $count = count($result);
            $this->syncMessage = "{$count} Facebook Page(s) synchronisiert.";
            session()->flash('status', $this->syncMessage);
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('Facebook Pages Sync Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    public function syncInstagramAccounts(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $metaConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$metaConnection) {
                $this->syncError = 'Keine Meta-Connection gefunden. Bitte zuerst mit Meta verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($metaConnection->status !== 'active') {
                $this->syncError = 'Meta-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $service = app(IntegrationsInstagramAccountService::class);
            $result = $service->syncInstagramAccountsForUser($metaConnection);

            $count = count($result);
            $this->syncMessage = "{$count} Instagram Account(s) synchronisiert.";
            session()->flash('status', $this->syncMessage);
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('Instagram Accounts Sync Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    public function syncWhatsAppAccounts(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $metaConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$metaConnection) {
                $this->syncError = 'Keine Meta-Connection gefunden. Bitte zuerst mit Meta verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($metaConnection->status !== 'active') {
                $this->syncError = 'Meta-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $service = app(IntegrationsWhatsAppAccountService::class);
            $result = $service->syncWhatsAppAccountsForUser($metaConnection);

            $count = count($result);
            $this->syncMessage = "{$count} WhatsApp Account(s) synchronisiert.";
            session()->flash('status', $this->syncMessage);

            // Event feuern für Comms Channel Sync
            WhatsAppAccountsSynced::dispatch($metaConnection, collect($result));
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('WhatsApp Accounts Sync Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    public function syncWhatsAppTemplates(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $metaConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$metaConnection) {
                $this->syncError = 'Keine Meta-Connection gefunden. Bitte zuerst mit Meta verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($metaConnection->status !== 'active') {
                $this->syncError = 'Meta-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $service = app(IntegrationsWhatsAppAccountService::class);
            $result = $service->syncAllWhatsAppTemplates($metaConnection);

            $count = count($result);
            $this->syncMessage = "{$count} WhatsApp Template(s) synchronisiert.";
            session()->flash('status', $this->syncMessage);
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('WhatsApp Templates Sync Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    public function syncAll(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $metaConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$metaConnection) {
                $this->syncError = 'Keine Meta-Connection gefunden. Bitte zuerst mit Meta verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($metaConnection->status !== 'active') {
                $this->syncError = 'Meta-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $results = [];

            // Facebook Pages
            try {
                $fbService = app(IntegrationsFacebookPageService::class);
                $fbResult = $fbService->syncFacebookPagesForUser($metaConnection);
                $results['facebook'] = count($fbResult);
            } catch (\Exception $e) {
                \Log::error('Facebook Pages Sync Error in syncAll', ['error' => $e->getMessage()]);
                $results['facebook'] = 'error';
            }

            // Instagram Accounts
            try {
                $igService = app(IntegrationsInstagramAccountService::class);
                $igResult = $igService->syncInstagramAccountsForUser($metaConnection);
                $results['instagram'] = count($igResult);
            } catch (\Exception $e) {
                \Log::error('Instagram Accounts Sync Error in syncAll', ['error' => $e->getMessage()]);
                $results['instagram'] = 'error';
            }

            // WhatsApp Accounts
            try {
                $waService = app(IntegrationsWhatsAppAccountService::class);
                $waResult = $waService->syncWhatsAppAccountsForUser($metaConnection);
                $results['whatsapp'] = count($waResult);

                // Event feuern für Comms Channel Sync
                WhatsAppAccountsSynced::dispatch($metaConnection, collect($waResult));
            } catch (\Exception $e) {
                \Log::error('WhatsApp Accounts Sync Error in syncAll', ['error' => $e->getMessage()]);
                $results['whatsapp'] = 'error';
            }

            // WhatsApp Templates
            try {
                $waService = $waService ?? app(IntegrationsWhatsAppAccountService::class);
                $templateResult = $waService->syncAllWhatsAppTemplates($metaConnection);
                $results['whatsapp_templates'] = count($templateResult);
            } catch (\Exception $e) {
                \Log::error('WhatsApp Templates Sync Error in syncAll', ['error' => $e->getMessage()]);
                $results['whatsapp_templates'] = 'error';
            }

            $message = "Synchronisation abgeschlossen: ";
            $parts = [];
            if (isset($results['facebook'])) {
                $parts[] = "Facebook: {$results['facebook']}";
            }
            if (isset($results['instagram'])) {
                $parts[] = "Instagram: {$results['instagram']}";
            }
            if (isset($results['whatsapp'])) {
                $parts[] = "WhatsApp: {$results['whatsapp']}";
            }
            if (isset($results['whatsapp_templates'])) {
                $parts[] = "WA Templates: {$results['whatsapp_templates']}";
            }
            $this->syncMessage = $message . implode(', ', $parts);
            session()->flash('status', $this->syncMessage);
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('Sync All Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    public function syncGithubRepositories(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $githubConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$githubConnection) {
                $this->syncError = 'Keine GitHub-Connection gefunden. Bitte zuerst mit GitHub verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($githubConnection->status !== 'active') {
                $this->syncError = 'GitHub-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $service = app(IntegrationsGithubRepositoryService::class);
            $result = $service->syncGithubRepositoriesForUser($githubConnection);

            $count = count($result);
            $this->syncMessage = "{$count} GitHub Repository/Repositories synchronisiert.";
            session()->flash('status', $this->syncMessage);
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('GitHub Repositories Sync Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    // ==================== LEXWARE METHODS ====================

    public function openLexwareModal(): void
    {
        $this->resetValidation();
        $this->lexwareApiToken = '';
        $this->lexwareModalShow = true;
    }

    public function closeLexwareModal(): void
    {
        $this->lexwareModalShow = false;
        $this->lexwareApiToken = '';
    }

    public function saveLexwareConnection(): void
    {
        $this->validate([
            'lexwareApiToken' => ['required', 'string', 'min:10'],
        ], [
            'lexwareApiToken.required' => 'Bitte gib deinen Lexware API-Token ein.',
            'lexwareApiToken.min' => 'Der API-Token muss mindestens 10 Zeichen lang sein.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(LexwareIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser($user, $this->lexwareApiToken, $this->editingId);

            // Verbindung testen
            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->lexwareModalShow = false;
                $this->lexwareApiToken = '';
                $this->editingId = null;
                session()->flash('status', 'Lexware-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('lexwareApiToken', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('lexwareApiToken', 'Fehler: ' . $e->getMessage());
            \Log::error('Lexware connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function syncLexwareContacts(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $lexwareConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$lexwareConnection) {
                $this->syncError = 'Keine Lexware-Connection gefunden. Bitte zuerst mit Lexware verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($lexwareConnection->status !== 'active') {
                $this->syncError = 'Lexware-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $service = app(IntegrationsLexwareContactService::class);
            $result = $service->syncContactsForUser($lexwareConnection);

            $count = count($result);
            $this->syncMessage = "{$count} Lexware Kontakt(e) synchronisiert.";
            session()->flash('status', $this->syncMessage);
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('Lexware Contacts Sync Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    public function testLexwareConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $lexwareConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$lexwareConnection) {
                $this->syncError = 'Keine Lexware-Connection gefunden.';
                return;
            }

            $service = app(LexwareIntegrationService::class);
            $result = $service->testConnection($lexwareConnection);

            if ($result['success']) {
                $this->syncMessage = 'Lexware-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== SIPGATE METHODS ====================

    public function testSipgateConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $sipgateConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$sipgateConnection) {
                $this->syncError = 'Keine Sipgate-Connection gefunden.';
                return;
            }

            $service = app(SipgateIntegrationService::class);
            $result = $service->testConnection($sipgateConnection);

            if ($result['success']) {
                $this->syncMessage = 'Sipgate-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== DATAFORSEO METHODS ====================

    public function openDataforseoModal(): void
    {
        $this->resetValidation();
        $this->dataforseoLogin = '';
        $this->dataforseoPassword = '';
        $this->dataforseoModalShow = true;
    }

    public function closeDataforseoModal(): void
    {
        $this->dataforseoModalShow = false;
        $this->dataforseoLogin = '';
        $this->dataforseoPassword = '';
    }

    public function saveDataforseoConnection(): void
    {
        $this->validate([
            'dataforseoLogin' => ['required', 'string', 'min:3'],
            'dataforseoPassword' => ['required', 'string', 'min:3'],
        ], [
            'dataforseoLogin.required' => 'Bitte gib deinen DataForSEO Login ein.',
            'dataforseoLogin.min' => 'Der Login muss mindestens 3 Zeichen lang sein.',
            'dataforseoPassword.required' => 'Bitte gib dein DataForSEO Password ein.',
            'dataforseoPassword.min' => 'Das Password muss mindestens 3 Zeichen lang sein.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(DataForSeoIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser($user, $this->dataforseoLogin, $this->dataforseoPassword, $this->editingId);

            // Verbindung testen
            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->dataforseoModalShow = false;
                $this->dataforseoLogin = '';
                $this->dataforseoPassword = '';
                $this->editingId = null;
                session()->flash('status', 'DataForSEO-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('dataforseoLogin', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('dataforseoLogin', 'Fehler: ' . $e->getMessage());
            \Log::error('DataForSEO connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testDataforseoConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $dataforseoConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$dataforseoConnection) {
                $this->syncError = 'Keine DataForSEO-Connection gefunden.';
                return;
            }

            $service = app(DataForSeoIntegrationService::class);
            $result = $service->testConnection($dataforseoConnection);

            if ($result['success']) {
                $this->syncMessage = 'DataForSEO-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== HUBSPOT METHODS ====================

    public function openHubspotModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->hubspotEditingConnectionId = $connectionId;
        $this->hubspotApiToken = '';
        $this->hubspotModalShow = true;
    }

    public function closeHubspotModal(): void
    {
        $this->hubspotModalShow = false;
        $this->hubspotApiToken = '';
        $this->hubspotEditingConnectionId = null;
    }

    public function saveHubspotConnection(): void
    {
        $this->validate([
            'hubspotApiToken' => ['required', 'string', 'min:10'],
        ], [
            'hubspotApiToken.required' => 'Bitte gib dein HubSpot Private App Access Token ein.',
            'hubspotApiToken.min' => 'Der Token muss mindestens 10 Zeichen lang sein.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(HubspotIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->hubspotApiToken,
                $this->hubspotEditingConnectionId
            );

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->hubspotModalShow = false;
                $this->hubspotApiToken = '';
                $this->hubspotEditingConnectionId = null;
                session()->flash('status', 'HubSpot-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('hubspotApiToken', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('hubspotApiToken', 'Fehler: ' . $e->getMessage());
            \Log::error('HubSpot connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function syncHubspotCrm(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;
        $this->isSyncing = true;

        try {
            $hubspotConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$hubspotConnection) {
                $this->syncError = 'Keine HubSpot-Connection gefunden. Bitte zuerst mit HubSpot verbinden.';
                $this->isSyncing = false;
                return;
            }

            if ($hubspotConnection->status !== 'active') {
                $this->syncError = 'HubSpot-Connection ist nicht aktiv.';
                $this->isSyncing = false;
                return;
            }

            $service = app(HubspotCrmSyncService::class);
            $results = $service->syncAllForConnection($hubspotConnection);

            $parts = [];
            $parts[] = ($results['contacts'] ?? 0) . ' Contacts';
            $parts[] = ($results['companies'] ?? 0) . ' Companies';
            $parts[] = ($results['deals'] ?? 0) . ' Deals';
            $parts[] = ($results['engagements'] ?? 0) . ' Engagements';

            $this->syncMessage = implode(', ', $parts) . ' synchronisiert.';
            session()->flash('status', $this->syncMessage);
        } catch (\Exception $e) {
            $this->syncError = 'Fehler beim Synchronisieren: ' . $e->getMessage();
            \Log::error('HubSpot CRM Sync Error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            $this->isSyncing = false;
        }
    }

    public function testHubspotConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $hubspotConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$hubspotConnection) {
                $this->syncError = 'Keine HubSpot-Connection gefunden.';
                return;
            }

            $service = app(HubspotIntegrationService::class);
            $result = $service->testConnection($hubspotConnection);

            if ($result['success']) {
                $this->syncMessage = 'HubSpot-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== MOSS METHODS ====================

    public function openMossModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->mossEditingConnectionId = $connectionId;
        $this->mossClientId = '';
        $this->mossClientSecret = '';
        $this->mossModalShow = true;
    }

    public function openMossModalForEdit(int $connectionId): void
    {
        $this->openMossModal($connectionId);
    }

    public function closeMossModal(): void
    {
        $this->mossModalShow = false;
        $this->mossClientId = '';
        $this->mossClientSecret = '';
        $this->mossEditingConnectionId = null;
    }

    public function saveMossConnection(): void
    {
        $this->validate([
            'mossClientId' => ['required', 'string', 'regex:/^kid_/'],
            'mossClientSecret' => ['required', 'string', 'regex:/^sk_/'],
        ], [
            'mossClientId.required' => 'Bitte gib deine Moss Client ID ein.',
            'mossClientId.regex' => 'Die Client ID muss mit "kid_" beginnen.',
            'mossClientSecret.required' => 'Bitte gib dein Moss Client Secret ein.',
            'mossClientSecret.regex' => 'Das Client Secret muss mit "sk_" beginnen.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(MossIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->mossClientId,
                $this->mossClientSecret,
                $this->mossEditingConnectionId
            );

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->mossModalShow = false;
                $this->mossClientId = '';
                $this->mossClientSecret = '';
                $this->mossEditingConnectionId = null;
                session()->flash('status', 'Moss-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('mossClientId', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('mossClientId', 'Fehler: ' . $e->getMessage());
            \Log::error('Moss connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testMossConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $mossConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$mossConnection) {
                $this->syncError = 'Keine Moss-Connection gefunden.';
                return;
            }

            $service = app(MossIntegrationService::class);
            $result = $service->testConnection($mossConnection);

            if ($result['success']) {
                $this->syncMessage = 'Moss-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== BUCHHALTUNGSBUTLER METHODS ====================

    public function openBuchhaltungsbutlerModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->buchhaltungsbutlerEditingConnectionId = $connectionId;
        $this->buchhaltungsbutlerApiClient = '';
        $this->buchhaltungsbutlerApiSecret = '';
        $this->buchhaltungsbutlerApiKey = '';
        $this->buchhaltungsbutlerModalShow = true;
    }

    public function closeBuchhaltungsbutlerModal(): void
    {
        $this->buchhaltungsbutlerModalShow = false;
        $this->buchhaltungsbutlerApiClient = '';
        $this->buchhaltungsbutlerApiSecret = '';
        $this->buchhaltungsbutlerApiKey = '';
        $this->buchhaltungsbutlerEditingConnectionId = null;
    }

    public function saveBuchhaltungsbutlerConnection(): void
    {
        $this->validate([
            'buchhaltungsbutlerApiClient' => ['required', 'string', 'min:3'],
            'buchhaltungsbutlerApiSecret' => ['required', 'string', 'min:3'],
            'buchhaltungsbutlerApiKey'    => ['required', 'string', 'min:3'],
        ], [
            'buchhaltungsbutlerApiClient.required' => 'Bitte gib deinen API-Client ein.',
            'buchhaltungsbutlerApiSecret.required' => 'Bitte gib dein API-Secret ein.',
            'buchhaltungsbutlerApiKey.required'    => 'Bitte gib deinen kundenspezifischen API-Key ein.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service    = app(BuchhaltungsbutlerIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->buchhaltungsbutlerApiClient,
                $this->buchhaltungsbutlerApiSecret,
                $this->buchhaltungsbutlerApiKey,
                $this->buchhaltungsbutlerEditingConnectionId
            );

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->buchhaltungsbutlerModalShow = false;
                $this->buchhaltungsbutlerApiClient = '';
                $this->buchhaltungsbutlerApiSecret = '';
                $this->buchhaltungsbutlerApiKey = '';
                $this->buchhaltungsbutlerEditingConnectionId = null;
                session()->flash('status', 'BuchhaltungsButler-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('buchhaltungsbutlerApiKey', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('buchhaltungsbutlerApiKey', 'Fehler: ' . $e->getMessage());
            \Log::error('BuchhaltungsButler connection error', [
                'user_id' => auth()->id(),
                'error'   => $e->getMessage(),
            ]);
        }
    }

    public function testBuchhaltungsbutlerConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $connection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$connection) {
                $this->syncError = 'Keine BuchhaltungsButler-Connection gefunden.';
                return;
            }

            $result = app(BuchhaltungsbutlerIntegrationService::class)->testConnection($connection);

            if ($result['success']) {
                $this->syncMessage = 'BuchhaltungsButler-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== GOOGLE SEARCH CONSOLE METHODS ====================

    public function openGscServiceAccountModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->gscSaEditingConnectionId = $connectionId;
        $this->gscServiceAccountJson = '';
        $this->gscServiceAccountModalShow = true;
    }

    public function openGscServiceAccountModalForEdit(int $connectionId): void
    {
        $this->openGscServiceAccountModal($connectionId);
    }

    public function closeGscServiceAccountModal(): void
    {
        $this->gscServiceAccountModalShow = false;
        $this->gscServiceAccountJson = '';
        $this->gscSaEditingConnectionId = null;
    }

    public function saveGscServiceAccountConnection(): void
    {
        $this->validate([
            'gscServiceAccountJson' => ['required', 'string', 'min:50'],
        ], [
            'gscServiceAccountJson.required' => 'Bitte füge deinen Service-Account-JSON-Key ein.',
            'gscServiceAccountJson.min' => 'Das sieht nicht nach einem vollständigen Service-Account-Key aus.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(GoogleSearchConsoleIntegrationService::class);
            $connection = $service->createOrUpdateServiceAccountConnection(
                $user,
                $this->gscServiceAccountJson,
                $this->gscSaEditingConnectionId
            );

            // Verbindung testen (mintet Token + ruft /sites ab)
            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->gscServiceAccountModalShow = false;
                $this->gscServiceAccountJson = '';
                $this->gscSaEditingConnectionId = null;
                session()->flash('status', 'Google Search Console (Service-Account) verbunden. ' . $testResult['message']);
            } else {
                $this->addError('gscServiceAccountJson', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('gscServiceAccountJson', 'Fehler: ' . $e->getMessage());
            \Log::error('Google Search Console Service-Account connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testGoogleSearchConsoleConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $gscConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$gscConnection) {
                $this->syncError = 'Keine Google Search Console-Connection gefunden.';
                return;
            }

            $service = app(GoogleSearchConsoleIntegrationService::class);
            $result = $service->testConnection($gscConnection);

            if ($result['success']) {
                $this->syncMessage = 'Google Search Console-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== DATEV METHODS ====================

    public function testDatevConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $datevConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$datevConnection) {
                $this->syncError = 'Keine DATEV-Connection gefunden.';
                return;
            }

            $service = app(DatevIntegrationService::class);
            $result = $service->testConnection($datevConnection);

            if ($result['success']) {
                $this->syncMessage = 'DATEV-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== EASYBILL METHODS ====================

    public function openEasybillModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->easybillApiToken = '';
        $this->easybillModalShow = true;
    }

    public function openEasybillModalForEdit(int $connectionId): void
    {
        $this->openEasybillModal($connectionId);
    }

    public function closeEasybillModal(): void
    {
        $this->easybillModalShow = false;
        $this->easybillApiToken = '';
        $this->editingId = null;
    }

    public function saveEasybillConnection(): void
    {
        $this->validate([
            'easybillApiToken' => ['required', 'string', 'min:10'],
        ], [
            'easybillApiToken.required' => 'Bitte gib deinen easybill API-Token ein.',
            'easybillApiToken.min' => 'Der API-Token muss mindestens 10 Zeichen lang sein.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(EasybillIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser($user, $this->easybillApiToken, $this->editingId);

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->easybillModalShow = false;
                $this->easybillApiToken = '';
                $this->editingId = null;
                session()->flash('status', 'easybill-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('easybillApiToken', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('easybillApiToken', 'Fehler: ' . $e->getMessage());
            \Log::error('easybill connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testEasybillConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $easybillConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$easybillConnection) {
                $this->syncError = 'Keine easybill-Connection gefunden.';
                return;
            }

            $service = app(EasybillIntegrationService::class);
            $result = $service->testConnection($easybillConnection);

            if ($result['success']) {
                $this->syncMessage = 'easybill-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== NECTA.ONE METHODS ====================

    public function openNectaModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->nectaApiKey = '';
        $this->nectaRawApiKey = '';
        $this->nectaBaseUrl = '';
        $this->nectaTenantId = '';

        if ($connectionId) {
            $connection = IntegrationConnection::query()
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if ($connection) {
                // API-Key aus Sicherheitsgründen nicht vorbefüllen; Host + Tenant schon.
                $svc = app(NectaIntegrationService::class);
                $this->nectaBaseUrl = $svc->getBaseUrl($connection) ?? '';
                $this->nectaTenantId = $svc->getTenantId($connection) ?? '';
            }
        }

        $this->nectaModalShow = true;
    }

    public function openNectaModalForEdit(int $connectionId): void
    {
        $this->openNectaModal($connectionId);
    }

    public function closeNectaModal(): void
    {
        $this->nectaModalShow = false;
        $this->nectaApiKey = '';
        $this->nectaRawApiKey = '';
        $this->nectaBaseUrl = '';
        $this->nectaTenantId = '';
        $this->editingId = null;
    }

    public function saveNectaConnection(): void
    {
        // Host-Default, falls leer gelassen (necta-Standardhost).
        if (trim($this->nectaBaseUrl) === '') {
            $this->nectaBaseUrl = 'https://api.necta.one';
        }

        // Einer der beiden Schluessel genuegt: necta stellt fuer Raw- und
        // v1-API getrennte Keys aus, und manche Mandanten bekommen nur einen.
        // Den v1-Key zur Pflicht zu machen zwang dazu, einen Raw-Key ins
        // v1-Feld zu schreiben — die Verbindung lief, meldete aber bei jedem
        // Test einen 401 fuer eine API, die gar nicht genutzt wird.
        //
        // Beim Bearbeiten duerfen beide Felder leer bleiben: Die Keys werden
        // aus Sicherheitsgruenden nicht vorbefuellt, und wer nur den Host oder
        // die Tenant-ID aendert, soll sie nicht neu eintippen muessen.
        $keyRule = $this->editingId ? 'nullable' : 'required_without:nectaRawApiKey';
        $rawKeyRule = $this->editingId ? 'nullable' : 'required_without:nectaApiKey';

        $this->validate([
            'nectaApiKey' => [$keyRule, 'nullable', 'string', 'min:10'],
            'nectaRawApiKey' => [$rawKeyRule, 'nullable', 'string', 'min:10'],
            'nectaBaseUrl' => ['required', 'string', 'url'],
            'nectaTenantId' => ['nullable', 'string', 'max:64'],
        ], [
            'nectaApiKey.required_without' => 'Bitte gib mindestens einen Schlüssel ein — '
                . 'den v1-API-Key oder den Raw-API-Key.',
            'nectaRawApiKey.required_without' => 'Bitte gib mindestens einen Schlüssel ein — '
                . 'den v1-API-Key oder den Raw-API-Key.',
            'nectaApiKey.min' => 'Der API-Key muss mindestens 10 Zeichen lang sein.',
            'nectaRawApiKey.min' => 'Der Raw-API-Key muss mindestens 10 Zeichen lang sein.',
            'nectaBaseUrl.required' => 'Bitte gib den Host deiner necta-Instanz ein.',
            'nectaBaseUrl.url' => 'Bitte gib eine gültige URL an (z.B. https://api.necta.one).',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(NectaIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->nectaApiKey !== '' ? $this->nectaApiKey : null,
                $this->nectaBaseUrl,
                $this->nectaTenantId !== '' ? $this->nectaTenantId : null,
                $this->editingId,
                $this->nectaRawApiKey !== '' ? $this->nectaRawApiKey : null
            );

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->nectaModalShow = false;
                $this->nectaApiKey = '';
                $this->nectaRawApiKey = '';
                $this->nectaBaseUrl = '';
                $this->nectaTenantId = '';
                $this->editingId = null;
                session()->flash('status', 'necta.one-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('nectaApiKey', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('nectaApiKey', 'Fehler: ' . $e->getMessage());
            \Log::error('necta.one connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testNectaConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $nectaConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$nectaConnection) {
                $this->syncError = 'Keine necta.one-Connection gefunden.';
                return;
            }

            $service = app(NectaIntegrationService::class);
            $result = $service->testConnection($nectaConnection);

            if ($result['success']) {
                // Die Meldung des Services nennt beide geprueften APIs einzeln
                // ("Raw-API: OK · API v1: OK") — das ist die eigentliche Auskunft,
                // weil Raw und v1 getrennte Schluessel nutzen.
                //
                // Bewusst KEIN session()->flash('status'): das wird ganz oben auf
                // der Seite gerendert (index.blade.php:18), waehrend man nach dem
                // Klick unten bei der necta-Karte steht. Die Meldung stuende dann
                // zweimal auf der Seite — einmal sichtbar, einmal ausserhalb des
                // Blickfelds.
                $this->syncMessage = $result['message'];
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== NINJAONE METHODS ====================

    public function openNinjaModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->ninjaClientId = '';
        $this->ninjaClientSecret = '';
        $this->ninjaRegion = (string) config('integrations.ninja.region', 'us');
        $this->ninjaBaseUrl = '';
        $this->ninjaAuthScheme = 'client_credentials';
        $this->ninjaScopes = ['monitoring'];

        if ($connectionId) {
            $connection = IntegrationConnection::query()
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if ($connection) {
                $service = app(NinjaIntegrationService::class);
                // Das Secret wird bewusst nicht vorbefuellt — leer lassen
                // heisst beim Speichern "unveraendert".
                $this->ninjaClientId = $service->getClientId($connection) ?? '';
                $this->ninjaRegion = $service->getRegion($connection);
                $this->ninjaBaseUrl = $this->ninjaRegion === NinjaIntegrationService::REGION_CUSTOM
                    ? $service->getBaseUrl($connection)
                    : '';
                $this->ninjaAuthScheme = $service->getAuthScheme($connection);
                $this->ninjaScopes = $service->getScopes($connection);
            }
        }

        $this->ninjaModalShow = true;
    }

    public function openNinjaModalForEdit(int $connectionId): void
    {
        $this->openNinjaModal($connectionId);
    }

    public function closeNinjaModal(): void
    {
        $this->ninjaModalShow = false;
        $this->ninjaClientId = '';
        $this->ninjaClientSecret = '';
        $this->ninjaBaseUrl = '';
        $this->editingId = null;
    }

    public function saveNinjaConnection(): void
    {
        $this->validate([
            'ninjaClientId' => ['required', 'string', 'min:8'],
            // Beim Bearbeiten darf das Secret leer bleiben; beim Anlegen nicht.
            'ninjaClientSecret' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8'],
            'ninjaRegion' => ['required', 'string', Rule::in(array_merge(
                array_keys(NinjaIntegrationService::REGIONS),
                [NinjaIntegrationService::REGION_CUSTOM]
            ))],
            // Bei einer White-Label-Instanz ist der Host Pflicht, sonst verboten.
            'ninjaBaseUrl' => [
                $this->ninjaRegion === NinjaIntegrationService::REGION_CUSTOM ? 'required' : 'nullable',
                'string',
                'url',
                'starts_with:https://',
            ],
            'ninjaAuthScheme' => ['required', 'string', Rule::in(['client_credentials', 'oauth2'])],
            'ninjaScopes' => ['required', 'array', 'min:1'],
            'ninjaScopes.*' => [Rule::in(NinjaIntegrationService::SCOPES)],
        ], [
            'ninjaClientId.required' => 'Bitte gib die Client ID deiner NinjaOne-App ein.',
            'ninjaClientSecret.required' => 'Bitte gib das Client Secret deiner NinjaOne-App ein.',
            'ninjaScopes.required' => 'Bitte waehle mindestens einen Scope.',
            'ninjaBaseUrl.required' => 'Bitte gib die Adresse deiner NinjaOne-Instanz ein, z. B. https://rmm.beispiel.de.',
            'ninjaBaseUrl.url' => 'Bitte eine vollstaendige URL angeben, z. B. https://rmm.beispiel.de.',
            'ninjaBaseUrl.starts_with' => 'Die Adresse muss mit https:// beginnen.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(NinjaIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->ninjaClientId,
                $this->ninjaClientSecret !== '' ? $this->ninjaClientSecret : null,
                $this->ninjaRegion,
                $this->ninjaScopes,
                $this->ninjaAuthScheme,
                $this->editingId,
                $this->ninjaRegion === NinjaIntegrationService::REGION_CUSTOM ? $this->ninjaBaseUrl : null
            );

            // Beim Browser-Flow wird erst durch die Autorisierung ein Token
            // ausgestellt — ein Verbindungstest waere hier zwangslaeufig negativ.
            if ($this->ninjaAuthScheme === 'oauth2') {
                $this->ninjaModalShow = false;
                $this->editingId = null;
                $this->redirect(route('integrations.oauth2.start', [
                    'integrationKey' => 'ninja',
                    'connection_id' => $connection->id,
                ]));

                return;
            }

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->ninjaModalShow = false;
                $this->ninjaClientId = '';
                $this->ninjaClientSecret = '';
                $this->editingId = null;
                $this->syncMessage = $testResult['message'];
            } else {
                $this->addError('ninjaClientId', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('ninjaClientId', 'Fehler: ' . $e->getMessage());
            \Log::error('NinjaOne connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testNinjaConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $connection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$connection) {
                $this->syncError = 'Keine NinjaOne-Verbindung gefunden.';

                return;
            }

            $result = app(NinjaIntegrationService::class)->testConnection($connection);

            if ($result['success']) {
                $this->syncMessage = $result['message'];
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== DEDEFLEET METHODS ====================

    public function openDedefleetModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->dedefleetApiToken = '';
        $this->dedefleetModalShow = true;
    }

    public function openDedefleetModalForEdit(int $connectionId): void
    {
        $this->openDedefleetModal($connectionId);
    }

    public function closeDedefleetModal(): void
    {
        $this->dedefleetModalShow = false;
        $this->dedefleetApiToken = '';
        $this->editingId = null;
    }

    public function saveDedefleetConnection(): void
    {
        $this->validate([
            'dedefleetApiToken' => ['required', 'string', 'min:10'],
        ], [
            'dedefleetApiToken.required' => 'Bitte gib deinen DedeFleet-Dauertoken ein.',
            'dedefleetApiToken.min' => 'Der Token muss mindestens 10 Zeichen lang sein.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(DedefleetIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser($user, $this->dedefleetApiToken, $this->editingId);

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->dedefleetModalShow = false;
                $this->dedefleetApiToken = '';
                $this->editingId = null;
                session()->flash('status', 'DedeFleet-Verbindung erfolgreich hergestellt.');
            } else {
                $this->addError('dedefleetApiToken', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('dedefleetApiToken', 'Fehler: ' . $e->getMessage());
            \Log::error('DedeFleet connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testDedefleetConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $dedefleetConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$dedefleetConnection) {
                $this->syncError = 'Keine DedeFleet-Connection gefunden.';
                return;
            }

            $service = app(DedefleetIntegrationService::class);
            $result = $service->testConnection($dedefleetConnection);

            if ($result['success']) {
                $this->syncMessage = 'DedeFleet-Verbindung erfolgreich getestet.';
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== MEINCONNECT METHODS ====================

    public function openMeinconnectModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->meinconnectShareUrl = '';
        $this->meinconnectName = '';

        // Name vorbelegen; der Link wird aus Sicherheitsgründen nie zurückgespielt.
        if ($connectionId) {
            $this->meinconnectName = (string) IntegrationConnection::query()
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->value('name');
        }

        $this->meinconnectModalShow = true;
    }

    public function openMeinconnectModalForEdit(int $connectionId): void
    {
        $this->openMeinconnectModal($connectionId);
    }

    public function closeMeinconnectModal(): void
    {
        $this->meinconnectModalShow = false;
        $this->meinconnectShareUrl = '';
        $this->meinconnectName = '';
        $this->editingId = null;
    }

    public function saveMeinconnectConnection(): void
    {
        $this->validate([
            'meinconnectShareUrl' => ['required', 'string', 'max:500'],
            'meinconnectName' => ['nullable', 'string', 'max:120'],
        ], [
            'meinconnectShareUrl.required' => 'Bitte den MeinConnect-Freigabelink eingeben.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(MeinConnectIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser($user, $this->meinconnectShareUrl, $this->editingId, $this->meinconnectName);

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->closeMeinconnectModal();
                session()->flash('status', 'MeinConnect verbunden: ' . $testResult['message']);
            } else {
                $this->addError('meinconnectShareUrl', $testResult['message']);
            }
        } catch (\Platform\Integrations\Exceptions\MeinConnectApiException $e) {
            $this->addError('meinconnectShareUrl', $e->getMessage());
        } catch (\Exception $e) {
            $this->addError('meinconnectShareUrl', 'Fehler beim Speichern der Verbindung.');
            \Log::error('MeinConnect connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testMeinconnectConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        $connection = IntegrationConnection::query()
            ->with('integration')
            ->where('id', $connectionId)
            ->where('owner_user_id', auth()->id())
            ->first();

        if (!$connection) {
            $this->syncError = 'Keine MeinConnect-Connection gefunden.';
            return;
        }

        $result = app(MeinConnectIntegrationService::class)->testConnection($connection);

        if ($result['success']) {
            $this->syncMessage = 'MeinConnect: ' . $result['message'];
            session()->flash('status', $this->syncMessage);
        } else {
            $this->syncError = $result['message'];
        }
    }

    // ==================== LARAVEL FORGE METHODS ====================

    public function openForgeModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->forgeApiToken = '';
        $this->forgeOrganization = '';

        // Beim Bearbeiten die hinterlegte Standard-Organisation vorbelegen,
        // damit sie nicht versehentlich verloren geht. Das Token wird aus
        // Sicherheitsgruenden nie zurueckgespielt.
        if ($connectionId) {
            $connection = IntegrationConnection::query()
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if ($connection) {
                $this->forgeOrganization = app(ForgeIntegrationService::class)->getDefaultOrganization($connection) ?? '';
            }
        }

        $this->forgeModalShow = true;
    }

    public function openForgeModalForEdit(int $connectionId): void
    {
        $this->openForgeModal($connectionId);
    }

    public function closeForgeModal(): void
    {
        $this->forgeModalShow = false;
        $this->forgeApiToken = '';
        $this->forgeOrganization = '';
        $this->editingId = null;
    }

    public function saveForgeConnection(): void
    {
        $this->validate([
            'forgeApiToken' => ['required', 'string', 'min:20'],
            'forgeOrganization' => ['nullable', 'string', 'max:255'],
        ], [
            'forgeApiToken.required' => 'Bitte gib dein Laravel-Forge API-Token ein.',
            'forgeApiToken.min' => 'Das Token muss mindestens 20 Zeichen lang sein.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(ForgeIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->forgeApiToken,
                $this->forgeOrganization,
                $this->editingId
            );

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->forgeModalShow = false;
                $this->forgeApiToken = '';
                $this->forgeOrganization = '';
                $this->editingId = null;
                session()->flash('status', 'Laravel-Forge-Verbindung erfolgreich hergestellt. ' . $testResult['message']);
            } else {
                $this->addError('forgeApiToken', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('forgeApiToken', 'Fehler: ' . $e->getMessage());
            \Log::error('Forge connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testForgeConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $forgeConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$forgeConnection) {
                $this->syncError = 'Keine Laravel-Forge-Verbindung gefunden.';
                return;
            }

            $result = app(ForgeIntegrationService::class)->testConnection($forgeConnection);

            if ($result['success']) {
                $this->syncMessage = $result['message'];
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== HETZNER CLOUD METHODS ====================

    public function openHetznerModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->hetznerApiToken = '';
        $this->hetznerProjectLabel = '';

        if ($connectionId) {
            $connection = IntegrationConnection::query()
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if ($connection) {
                $this->hetznerProjectLabel = app(HetznerIntegrationService::class)->getProjectLabel($connection) ?? '';
            }
        }

        $this->hetznerModalShow = true;
    }

    public function openHetznerModalForEdit(int $connectionId): void
    {
        $this->openHetznerModal($connectionId);
    }

    public function closeHetznerModal(): void
    {
        $this->hetznerModalShow = false;
        $this->hetznerApiToken = '';
        $this->hetznerProjectLabel = '';
        $this->editingId = null;
    }

    public function saveHetznerConnection(): void
    {
        $this->validate([
            'hetznerApiToken' => ['required', 'string', 'min:32'],
            'hetznerProjectLabel' => ['nullable', 'string', 'max:255'],
        ], [
            'hetznerApiToken.required' => 'Bitte gib dein Hetzner-Cloud API-Token ein.',
            'hetznerApiToken.min' => 'Hetzner-Tokens sind 64 Zeichen lang — bitte das vollstaendige Token einfuegen.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(HetznerIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->hetznerApiToken,
                $this->hetznerProjectLabel,
                $this->editingId
            );

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->hetznerModalShow = false;
                $this->hetznerApiToken = '';
                $this->hetznerProjectLabel = '';
                $this->editingId = null;
                session()->flash('status', 'Hetzner-Cloud-Verbindung erfolgreich hergestellt. ' . $testResult['message']);
            } else {
                $this->addError('hetznerApiToken', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('hetznerApiToken', 'Fehler: ' . $e->getMessage());
            \Log::error('Hetzner connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testHetznerConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $hetznerConnection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$hetznerConnection) {
                $this->syncError = 'Keine Hetzner-Cloud-Verbindung gefunden.';
                return;
            }

            $result = app(HetznerIntegrationService::class)->testConnection($hetznerConnection);

            if ($result['success']) {
                $this->syncMessage = $result['message'];
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    // ==================== CISBOX METHODS ====================

    public function openCisboxModal(?int $connectionId = null): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->cisboxApiKey = '';
        $this->cisboxInstanceLabel = '';
        $this->cisboxHostMode = 'cloud';
        $this->cisboxBaseUrl = '';

        if ($connectionId) {
            $connection = IntegrationConnection::query()
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if ($connection) {
                $service = app(CisboxIntegrationService::class);
                $this->cisboxInstanceLabel = $service->getInstanceLabel($connection) ?? '';

                if ($service->hasCustomBaseUrl($connection)) {
                    $this->cisboxHostMode = 'custom';
                    // Ohne den technischen API-Pfad — den ergaenzt der Service.
                    $this->cisboxBaseUrl = $service->getInstanceHost($connection) ?? '';
                }
            }
        }

        $this->cisboxModalShow = true;
    }

    public function openCisboxModalForEdit(int $connectionId): void
    {
        $this->openCisboxModal($connectionId);
    }

    public function closeCisboxModal(): void
    {
        $this->cisboxModalShow = false;
        $this->cisboxApiKey = '';
        $this->cisboxInstanceLabel = '';
        $this->cisboxHostMode = 'cloud';
        $this->cisboxBaseUrl = '';
        $this->editingId = null;
    }

    public function saveCisboxConnection(): void
    {
        $this->validate([
            // Beim Bearbeiten darf das Feld leer bleiben: der gespeicherte Key
            // gilt dann weiter, und nur Label oder Adresse aendern sich.
            'cisboxApiKey' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8'],
            'cisboxInstanceLabel' => ['nullable', 'string', 'max:255'],
            'cisboxHostMode' => ['required', Rule::in(['cloud', 'custom'])],
            'cisboxBaseUrl' => [
                $this->cisboxHostMode === 'custom' ? 'required' : 'nullable',
                'url',
                'starts_with:https://',
                'max:255',
            ],
        ], [
            'cisboxApiKey.required' => 'Bitte gib deinen cisbox API-Key ein.',
            'cisboxBaseUrl.required' => 'Bitte gib die Adresse eurer cisbox-Installation ein, z. B. https://rechnungen.beispiel.de.',
            'cisboxBaseUrl.url' => 'Bitte eine vollstaendige URL angeben, z. B. https://rechnungen.beispiel.de.',
            'cisboxBaseUrl.starts_with' => 'Die Adresse muss mit https:// beginnen.',
        ]);

        try {
            /** @var User $user */
            $user = auth()->user();

            $service = app(CisboxIntegrationService::class);
            $connection = $service->createOrUpdateConnectionForUser(
                $user,
                $this->cisboxApiKey !== '' ? $this->cisboxApiKey : null,
                $this->cisboxInstanceLabel,
                // Beim Wechsel zurueck auf die Cloud muss die gespeicherte
                // Adresse verschwinden — '' loescht sie, null liesse sie stehen.
                $this->cisboxHostMode === 'custom' ? $this->cisboxBaseUrl : '',
                $this->editingId
            );

            $testResult = $service->testConnection($connection);

            if ($testResult['success']) {
                $this->cisboxModalShow = false;
                $this->cisboxApiKey = '';
                $this->cisboxInstanceLabel = '';
                $this->cisboxHostMode = 'cloud';
                $this->cisboxBaseUrl = '';
                $this->editingId = null;
                session()->flash('status', 'cisbox-Verbindung erfolgreich hergestellt. ' . $testResult['message']);
            } else {
                $this->addError('cisboxApiKey', $testResult['message']);
            }
        } catch (\Exception $e) {
            $this->addError('cisboxApiKey', 'Fehler: ' . $e->getMessage());
            \Log::error('cisbox connection error', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function testCisboxConnection(int $connectionId): void
    {
        $this->syncError = null;
        $this->syncMessage = null;

        try {
            $connection = IntegrationConnection::query()
                ->with('integration')
                ->where('id', $connectionId)
                ->where('owner_user_id', auth()->id())
                ->first();

            if (!$connection) {
                $this->syncError = 'Keine cisbox-Verbindung gefunden.';
                return;
            }

            $result = app(CisboxIntegrationService::class)->testConnection($connection);

            if ($result['success']) {
                $this->syncMessage = $result['message'];
                session()->flash('status', $this->syncMessage);
            } else {
                $this->syncError = $result['message'];
            }
        } catch (\Exception $e) {
            $this->syncError = 'Fehler: ' . $e->getMessage();
        }
    }

    public function setDefaultConnection(int $id): void
    {
        $connection = IntegrationConnection::findOrFail($id);
        $this->assertCanManage($connection);
        $connection->makeDefault();
        session()->flash('status', "'{$connection->name}' ist jetzt die Standard-Verbindung.");
    }

    public function renameConnection(int $id, string $name): void
    {
        $connection = IntegrationConnection::findOrFail($id);
        $this->assertCanManage($connection);

        $name = trim($name);
        if (empty($name)) {
            $this->addError('connectionName', 'Name darf nicht leer sein.');
            return;
        }

        $connection->name = $name;
        $connection->save();
        session()->flash('status', 'Connection umbenannt.');
    }

    /**
     * Dialog zum Umbenennen.
     *
     * Bei mehreren Verbindungen derselben Integration ist der Name das Einzige,
     * was sie in Uebersicht und Freigaben unterscheidet — "necta.one" und
     * "necta.one (2)" sagt niemandem, welcher Mandant gemeint ist.
     */
    public function openRenameModal(int $connectionId): void
    {
        $connection = IntegrationConnection::query()->with('integration')->findOrFail($connectionId);
        $this->assertCanManage($connection);

        $this->resetValidation();
        $this->renameConnectionId = $connection->id;
        $this->renameValue = (string) ($connection->name ?? $connection->integration?->name ?? '');
        $this->renameModalShow = true;
    }

    public function saveRename(): void
    {
        // Vor der Pruefung trimmen: "required" laesst reine Leerzeichen durch,
        // renameConnection() wuerde sie dann als leeren Namen zurueckweisen —
        // mit einer Fehlermeldung an einem Feld, das dieser Dialog nicht zeigt.
        $this->renameValue = trim($this->renameValue);

        $this->validate(
            ['renameValue' => ['required', 'string', 'max:120']],
            [
                'renameValue.required' => 'Bitte gib einen Namen ein.',
                'renameValue.max' => 'Der Name darf höchstens 120 Zeichen lang sein.',
            ]
        );

        if ($this->renameConnectionId === null) {
            $this->closeRenameModal();

            return;
        }

        $this->renameConnection($this->renameConnectionId, $this->renameValue);

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->closeRenameModal();
    }

    public function closeRenameModal(): void
    {
        $this->renameModalShow = false;
        $this->renameConnectionId = null;
        $this->renameValue = '';
        $this->resetValidation();
    }

    public function openLexwareModalForEdit(int $connectionId): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->lexwareApiToken = '';
        $this->lexwareModalShow = true;
    }

    public function openDataforseoModalForEdit(int $connectionId): void
    {
        $this->resetValidation();
        $this->editingId = $connectionId;
        $this->dataforseoLogin = '';
        $this->dataforseoPassword = '';
        $this->dataforseoModalShow = true;
    }

    // ==================== SHARE MODAL METHODS ====================

    public function openShareModal(int $connectionId): void
    {
        $connection = IntegrationConnection::query()->with('integration')->findOrFail($connectionId);
        $this->assertCanManage($connection);

        $this->shareConnectionId = $connection->id;
        $this->shareConnectionName = $connection->name ?? $connection->integration?->name ?? 'Connection';
        $this->shareConnectionHasResources = $connection->integration?->has_resources ?? false;
        $this->shareType = 'team';
        $this->shareTeamId = null;
        $this->shareUserId = null;
        $this->shareResourceId = null;
        $this->shareResourceType = null;

        // Bestehende Shares laden
        /** @var User $user */
        $user = auth()->user();
        $shareService = app(IntegrationConnectionShareService::class);
        $this->sharesList = $shareService->listShares($user, $connection)->toArray();

        // Ressourcen laden, wenn Integration has_resources=true
        $this->shareableResources = [];
        if ($this->shareConnectionHasResources) {
            $key = $connection->integration?->key;
            if ($key === 'meta') {
                $igAccounts = $connection->metaInstagramAccounts()->get()->map(fn ($a) => [
                    'id' => $a->id,
                    'type' => 'instagram_account',
                    'label' => 'Instagram: ' . ($a->username ?? $a->name ?? "#{$a->id}"),
                ])->toArray();
                $fbPages = $connection->metaFacebookPages()->get()->map(fn ($p) => [
                    'id' => $p->id,
                    'type' => 'facebook_page',
                    'label' => 'Facebook Page: ' . ($p->name ?? "#{$p->id}"),
                ])->toArray();
                $this->shareableResources = array_merge($igAccounts, $fbPages);
            } elseif ($key === 'github') {
                $this->shareableResources = $connection->githubRepos()->get()->map(fn ($r) => [
                    'id' => $r->id,
                    'type' => 'github_repo',
                    'label' => 'Repo: ' . ($r->full_name ?? $r->name ?? "#{$r->id}"),
                ])->toArray();
            }
        }

        $this->shareModalShow = true;
    }

    public function closeShareModal(): void
    {
        $this->shareModalShow = false;
        $this->shareConnectionId = null;
        $this->shareConnectionName = null;
        $this->shareConnectionHasResources = false;
        $this->shareType = 'team';
        $this->shareTeamId = null;
        $this->shareUserId = null;
        $this->shareResourceId = null;
        $this->shareResourceType = null;
        $this->sharesList = [];
        $this->shareableResources = [];
    }

    public function addShare(): void
    {
        $connection = IntegrationConnection::query()->with('integration')->findOrFail($this->shareConnectionId);
        $this->assertCanManage($connection);

        /** @var User $user */
        $user = auth()->user();
        $shareService = app(IntegrationConnectionShareService::class);

        $teamId = $this->shareType === 'team' ? $this->shareTeamId : null;
        $userId = $this->shareType === 'user' ? $this->shareUserId : null;

        // Ressourcen-Scope
        $resourceId = null;
        $resourceType = null;
        if ($this->shareConnectionHasResources && $this->shareResourceId) {
            $resource = collect($this->shareableResources)->firstWhere('id', $this->shareResourceId);
            if ($resource) {
                $resourceId = $resource['id'];
                $resourceType = $resource['type'];
            }
        }

        try {
            $shareService->createShare($user, $connection, $teamId, $userId, $resourceId, $resourceType);
            $this->sharesList = $shareService->listShares($user, $connection)->toArray();
            $this->shareTeamId = null;
            $this->shareUserId = null;
            $this->shareResourceId = null;
            $this->shareResourceType = null;
        } catch (\InvalidArgumentException $e) {
            $this->addError('shareType', $e->getMessage());
        }
    }

    public function removeShare(int $shareId): void
    {
        $connection = IntegrationConnection::query()->with('integration')->findOrFail($this->shareConnectionId);
        $this->assertCanManage($connection);

        /** @var User $user */
        $user = auth()->user();
        $shareService = app(IntegrationConnectionShareService::class);

        $shareService->deleteShare($user, $connection, $shareId);
        $this->sharesList = $shareService->listShares($user, $connection)->toArray();
    }

    protected function assertCanManage(IntegrationConnection $connection): void
    {
        /** @var User $user */
        $user = auth()->user();
        $access = app(IntegrationAccessService::class);

        if (!$access->canManage($user, $connection)) {
            abort(403, 'Keine Berechtigung (nur Owner darf verwalten).');
        }
    }
}
