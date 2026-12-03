<?php

declare(strict_types=1);

namespace Vherbaut\DataMigrations\Contracts;

/**
 * Contract for backup services.
 */
interface BackupServiceInterface
{
    /**
     * Backup the specified tables before migration. Returning false aborts the migration.
     *
     * @param array<int, string> $tables
     * @param string $migrationName
     * @return bool
     */
    public function backupTables(array $tables, string $migrationName): bool;

    /**
     * Check if the backup service is available. Returning false aborts the migrations needing a backup.
     *
     * @return bool
     */
    public function isAvailable(): bool;
}
