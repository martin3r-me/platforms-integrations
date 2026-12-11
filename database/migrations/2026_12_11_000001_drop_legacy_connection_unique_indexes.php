<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Entfernt JEDEN Unique-Index ueber (integration_id, owner_user_id).
 *
 * 2026_02_24_000001_allow_multiple_connections_per_integration_user sollte das
 * bereits erledigen, sucht den Index aber ueber seinen Namen —
 * "ic_integration_user_uniq". Datenbanken, die aelter sind als die Benennung,
 * tragen ihn unter anderem Namen, etwa "uniq_integration_owner_user". Dort
 * blieb er stehen, und zwar unbemerkt: Code und Oberflaeche erlauben laengst
 * mehrere Verbindungen je Integration, die Datenbank nicht.
 *
 * Aufgefallen ist es erst, als eine zweite necta-Verbindung fuer einen weiteren
 * Mandanten angelegt werden sollte:
 *
 *   SQLSTATE[23000]: Duplicate entry '15-30'
 *   for key 'integration_connections.uniq_integration_owner_user'
 *
 * Deshalb wird hier nicht nach dem Namen gesucht, sondern nach dem Aufbau: Jeder
 * Unique-Index, der genau diese zwei Spalten umfasst, faellt — unabhaengig
 * davon, wie er heisst. Ein Index ueber andere oder mehr Spalten bleibt
 * unberuehrt.
 */
return new class extends Migration
{
    private const TABLE = 'integration_connections';

    /** Die Spaltenkombination, die nicht mehr eindeutig sein darf. */
    private const COLUMNS = ['integration_id', 'owner_user_id'];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach ($this->matchingIndexes() as $index) {
            // Kein Schema::table()->dropUnique(): Laravel leitet daraus je nach
            // Treiber eigene Namen ab. Hier ist der Name bereits bekannt.
            DB::statement($this->dropStatement($index));

            Log::info('Alten Unique-Index auf integration_connections entfernt', ['index' => $index]);
        }
    }

    /**
     * Namen aller Unique-Indizes, die genau COLUMNS umfassen.
     *
     * @return array<int, string>
     */
    private function matchingIndexes(): array
    {
        $driver = Schema::getConnection()->getDriverName();

        return match ($driver) {
            'mysql', 'mariadb' => $this->mysqlIndexes(),
            'sqlite' => $this->sqliteIndexes(),
            default => [],
        };
    }

    /** @return array<int, string> */
    private function mysqlIndexes(): array
    {
        $rows = DB::select(
            'SELECT INDEX_NAME AS name, COLUMN_NAME AS column_name
               FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND NON_UNIQUE = 0',
            [DB::getDatabaseName(), self::TABLE]
        );

        $byIndex = [];

        foreach ($rows as $row) {
            $byIndex[$row->name][] = $row->column_name;
        }

        // PRIMARY nie anfassen — der haelt die Tabelle zusammen.
        unset($byIndex['PRIMARY']);

        return $this->exactMatches($byIndex);
    }

    /** @return array<int, string> */
    private function sqliteIndexes(): array
    {
        $byIndex = [];

        foreach (DB::select('PRAGMA index_list(' . self::TABLE . ')') as $index) {
            if ((int) $index->unique !== 1) {
                continue;
            }

            foreach (DB::select('PRAGMA index_info(' . $index->name . ')') as $column) {
                $byIndex[$index->name][] = $column->name;
            }
        }

        return $this->exactMatches($byIndex);
    }

    /**
     * @param array<string, array<int, string>> $byIndex
     * @return array<int, string>
     */
    private function exactMatches(array $byIndex): array
    {
        $wanted = self::COLUMNS;
        sort($wanted);

        $matches = [];

        foreach ($byIndex as $name => $columns) {
            $columns = array_values(array_unique($columns));
            sort($columns);

            if ($columns === $wanted) {
                $matches[] = (string) $name;
            }
        }

        return $matches;
    }

    private function dropStatement(string $index): string
    {
        $driver = Schema::getConnection()->getDriverName();
        $quoted = str_replace('`', '', $index);

        return $driver === 'sqlite'
            ? sprintf('DROP INDEX IF EXISTS "%s"', $quoted)
            : sprintf('ALTER TABLE `%s` DROP INDEX `%s`', self::TABLE, $quoted);
    }

    public function down(): void
    {
        // Bewusst leer. Den Index wiederherzustellen wuerde bei jedem, der
        // inzwischen eine zweite Verbindung angelegt hat, mit genau dem
        // Duplicate-Entry-Fehler scheitern, den diese Migration behebt.
    }
};
