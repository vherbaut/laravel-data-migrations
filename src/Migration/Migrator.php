<?php

declare(strict_types=1);

namespace Vherbaut\DataMigrations\Migration;

use Illuminate\Console\OutputStyle;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Collection;
use Throwable;
use Vherbaut\DataMigrations\Contracts\BackupServiceInterface;
use Vherbaut\DataMigrations\Contracts\EnforcesTimeout;
use Vherbaut\DataMigrations\Contracts\MigrationFileResolverInterface;
use Vherbaut\DataMigrations\Contracts\MigrationInterface;
use Vherbaut\DataMigrations\Contracts\MigrationRepositoryInterface;
use Vherbaut\DataMigrations\Contracts\MigratorInterface;
use Vherbaut\DataMigrations\DTO\MigrationRecord;
use Vherbaut\DataMigrations\Events\DataMigrationEnded;
use Vherbaut\DataMigrations\Events\DataMigrationFailed;
use Vherbaut\DataMigrations\Events\DataMigrationStarted;
use Vherbaut\DataMigrations\Events\NoPendingDataMigrations;
use Vherbaut\DataMigrations\Exceptions\MigrationException;
use Vherbaut\DataMigrations\Exceptions\TimeoutException;

/**
 * Orchestrates data migration execution.
 */
class Migrator implements MigratorInterface
{
    /**
     * Seconds left to a migration to stop by itself before PHP kills the process.
     *
     * @var int
     */
    protected const TIMEOUT_GRACE_SECONDS = 60;

    /**
     * The migration repository implementation.
     *
     * @var MigrationRepositoryInterface
     */
    protected MigrationRepositoryInterface $repository;

    /**
     * The database connection resolver.
     *
     * @var ConnectionResolverInterface
     */
    protected ConnectionResolverInterface $resolver;

    /**
     * The migration file resolver.
     *
     * @var MigrationFileResolverInterface
     */
    protected MigrationFileResolverInterface $fileResolver;

    /**
     * The backup service.
     *
     * @var BackupServiceInterface
     */
    protected BackupServiceInterface $backupService;

    /**
     * The event dispatcher, when events are wanted.
     *
     * @var Dispatcher|null
     */
    protected ?Dispatcher $events = null;

    /**
     * Selects the records a rollback targets.
     *
     * @var RollbackTargetSelector
     */
    protected RollbackTargetSelector $rollbackTargets;

    /**
     * The console output instance.
     *
     * @var OutputStyle|null
     */
    protected ?OutputStyle $output = null;

    /**
     * The notes collected during migration.
     *
     * @var array<int, string>
     */
    protected array $notes = [];

    /**
     * Create a new migrator instance.
     *
     * @param MigrationRepositoryInterface $repository
     * @param ConnectionResolverInterface $resolver
     * @param MigrationFileResolverInterface $fileResolver
     * @param BackupServiceInterface $backupService
     * @param Dispatcher|null $events
     */
    public function __construct(
        MigrationRepositoryInterface $repository,
        ConnectionResolverInterface $resolver,
        MigrationFileResolverInterface $fileResolver,
        BackupServiceInterface $backupService,
        ?Dispatcher $events = null
    ) {
        $this->repository = $repository;
        $this->resolver = $resolver;
        $this->fileResolver = $fileResolver;
        $this->backupService = $backupService;
        $this->events = $events;
        $this->rollbackTargets = new RollbackTargetSelector($repository);
    }

    /**
     * Run the pending migrations.
     *
     * @param array<string, mixed> $options
     * @return array<int, string>
     * @throws Throwable
     */
    public function run(array $options = []): array
    {
        $this->notes = [];

        /** @var array<int, string> $retried */
        $retried = $options['retry'] ?? [];
        $migrations = $this->getPendingMigrations();

        if ($retried !== []) {
            $migrations = $this->sortMigrationFiles([...$migrations, ...$retried]);
        }

        if (count($migrations) === 0) {
            $this->note('<info>Nothing to migrate.</info>');
            $this->fireEvent(new NoPendingDataMigrations('up'));

            return [];
        }

        $batch = $this->repository->getNextBatchNumber();
        $step = (bool) ($options['step'] ?? false);

        $this->note('<info>Running data migrations...</info>');

        $ran = [];

        foreach ($migrations as $file) {
            if (in_array($file, $retried, true)) {
                $this->releaseInterruptedMigration($file, $options);
            }

            $this->runMigration($file, $batch, $options);
            $ran[] = $file;

            if ($step) {
                $batch++;
            }
        }

        return $ran;
    }

    /**
     * Sort migration files by name, whatever their directory.
     *
     * @param array<int, string> $files
     * @return array<int, string>
     */
    private function sortMigrationFiles(array $files): array
    {
        $files = array_values(array_unique($files));

        usort($files, fn (string $left, string $right): int => strcmp(basename($left), basename($right)));

        return $files;
    }

    /**
     * Record an interrupted migration as failed, so that its run can be logged again.
     *
     * @param string $file
     * @param array<string, mixed> $options
     * @return void
     */
    private function releaseInterruptedMigration(string $file, array $options): void
    {
        if ($options['dry-run'] ?? false) {
            return;
        }

        $this->repository->logFailed($this->getMigrationName($file), 'Interrupted before completion.');
    }

    /**
     * Whether the next run may replay the migration by itself: a migration timed out outside a
     * transaction stays recorded as running, its first rows would be transformed twice.
     *
     * @param MigrationInterface $migration
     * @param Throwable $exception
     * @return bool
     */
    private function canBeReplayed(MigrationInterface $migration, Throwable $exception): bool
    {
        if (! $exception instanceof TimeoutException) {
            return true;
        }

        return $this->shouldUseTransaction($migration);
    }

    /**
     * Run a single migration file.
     *
     * @param string $file
     * @param int $batch
     * @param array<string, mixed> $options
     * @return void
     * @throws Throwable
     */
    public function runMigration(string $file, int $batch, array $options = []): void
    {
        $name = $this->getMigrationName($file);
        $migration = $this->resolve($file);

        if ($this->output !== null) {
            $migration->setOutput($this->output);
        }

        $dryRun = (bool) ($options['dry-run'] ?? false);

        if ($dryRun) {
            $this->runDryRun($name, $migration);

            return;
        }

        $this->note("<comment>Migrating:</comment> {$name}");

        $this->repository->logStart($name, $batch);
        $this->fireEvent(new DataMigrationStarted($migration, $name, 'up'));
        $startTime = microtime(true);

        try {
            $this->runMigrationUp($migration, $name, $options);

            $durationMs = (int) ((microtime(true) - $startTime) * 1000);

            $this->repository->logComplete(
                $name,
                $migration->getRowsAffected(),
                $durationMs,
                ['description' => $migration->getDescription()]
            );

            $this->note("<info>Migrated:</info> {$name} ({$durationMs}ms, {$migration->getRowsAffected()} rows)");
            $this->fireEvent(new DataMigrationEnded($migration, $name, 'up', $migration->getRowsAffected(), $durationMs));
        } catch (Throwable $e) {
            if ($this->canBeReplayed($migration, $e)) {
                $this->repository->logFailed($name, $e->getMessage());
            }

            $this->note("<error>Failed:</error> {$name} - {$e->getMessage()}");
            $this->fireEvent(new DataMigrationFailed($migration, $name, 'up', $e));

            throw $e;
        }
    }

    /**
     * Run the migration's up method.
     *
     * @param MigrationInterface $migration
     * @param string $name
     * @param array<string, mixed> $options
     * @return void
     * @throws Throwable
     */
    protected function runMigrationUp(MigrationInterface $migration, string $name, array $options): void
    {
        $this->applyTimeout($migration);
        $this->runAutoBackup($migration, $name);
        $this->enforceTimeout($migration, $name);

        $useTransaction = $this->shouldUseTransaction($migration);

        if ($useTransaction) {
            $this->resolver
                ->connection($migration->getConnection())
                ->transaction(function () use ($migration): void {
                    $migration->up();
                });
        } else {
            $migration->up();
        }
    }

    /**
     * Apply timeout limit for the migration.
     *
     * @param MigrationInterface $migration
     * @return void
     */
    protected function applyTimeout(MigrationInterface $migration): void
    {
        $timeout = $this->resolveTimeout($migration);

        if ($timeout === null) {
            return;
        }

        set_time_limit($timeout);
    }

    /**
     * Let the migration stop by itself once its timeout has elapsed, before PHP kills the process.
     *
     * @param MigrationInterface $migration
     * @param string $name
     * @return void
     */
    protected function enforceTimeout(MigrationInterface $migration, string $name): void
    {
        $timeout = $this->resolveTimeout($migration);

        if ($timeout === null) {
            return;
        }

        if ($migration instanceof EnforcesTimeout) {
            $migration->enforceTimeout($name, $timeout);
            set_time_limit(min($timeout, PHP_INT_MAX - self::TIMEOUT_GRACE_SECONDS) + self::TIMEOUT_GRACE_SECONDS);
        }
    }

    /**
     * Get the timeout in seconds from the migration, or from the config when it is 0 (null or negative = no limit).
     *
     * @param MigrationInterface $migration
     * @return int|null
     */
    private function resolveTimeout(MigrationInterface $migration): ?int
    {
        $timeout = $migration->getTimeout();

        if ($timeout === 0) {
            /** @var int|null $timeout */
            $timeout = config('data-migrations.timeout', 0);
        }

        return $timeout > 0 ? $timeout : null;
    }

    /**
     * Run auto backup if enabled.
     *
     * @param MigrationInterface $migration
     * @param string $name
     * @return void
     * @throws MigrationException
     */
    protected function runAutoBackup(MigrationInterface $migration, string $name): void
    {
        /** @var bool $autoBackup */
        $autoBackup = config('data-migrations.safety.auto_backup', false);

        if (! $autoBackup) {
            return;
        }

        $tables = $migration->getAffectedTables();

        if (count($tables) === 0) {
            return;
        }

        if (! $this->backupService->isAvailable()) {
            throw new MigrationException('Auto backup is enabled but the backup service is not available. The migration was not run.');
        }

        $this->note('<comment>Creating backup before migration...</comment>');

        if (! $this->backupService->backupTables($tables, $name)) {
            throw new MigrationException('Backup failed. The migration was not run.');
        }

        $this->note('<info>Backup created successfully.</info>');
    }

    /**
     * Perform a dry run of the migration.
     *
     * @param string $name
     * @param MigrationInterface $migration
     * @return void
     */
    protected function runDryRun(string $name, MigrationInterface $migration): void
    {
        $info = $migration->dryRun();

        $this->note("<comment>[DRY RUN]</comment> {$name}");
        $this->note('  Description: '.($info['description'] !== '' ? $info['description'] : 'N/A'));
        $this->note('  Affected tables: '.(count($info['affected_tables']) > 0 ? implode(', ', $info['affected_tables']) : 'N/A'));
        $this->note('  Estimated rows: '.($info['estimated_rows'] ?? 'Unknown'));
        $this->note('  Reversible: '.($info['reversible'] ? 'Yes' : 'No'));
        $this->note('  Idempotent: '.($info['idempotent'] ? 'Yes' : 'No'));
        $this->note('  Uses transaction: '.($info['uses_transaction'] ? 'Yes' : 'No'));
        $this->note('');
    }

    /**
     * Rollback the last batch of migrations.
     *
     * @param array<string, mixed> $options
     * @return array<int, string>
     */
    public function rollback(array $options = []): array
    {
        $this->notes = [];
        $migrations = $this->rollbackTargets->select($options);

        if ($migrations->isEmpty()) {
            $this->note('<info>Nothing to rollback.</info>');
            $this->fireEvent(new NoPendingDataMigrations('down'));

            return [];
        }

        return $this->rollbackMigrations($migrations, $options);
    }

    /**
     * Rollback the given migrations.
     *
     * @param Collection<int, MigrationRecord> $migrations
     * @param array<string, mixed> $options
     * @return array<int, string>
     * @throws Throwable
     */
    protected function rollbackMigrations(Collection $migrations, array $options = []): array
    {
        $rolledBack = [];

        foreach ($migrations as $migration) {
            $file = $this->findMigrationFile($migration->migration);

            if ($file === null) {
                $this->note("<fg=yellow>Migration file not found:</> {$migration->migration}");

                continue;
            }

            if ($this->rollbackMigration($migration, $file, $options)) {
                $rolledBack[] = $file;
            }
        }

        return $rolledBack;
    }

    /**
     * Rollback a single migration.
     *
     * @param MigrationRecord $migration
     * @param string $file
     * @param array<string, mixed> $options
     * @return bool
     * @throws Throwable
     */
    protected function rollbackMigration(MigrationRecord $migration, string $file, array $options): bool
    {
        $instance = $this->resolve($file);

        if (! $instance->isReversible()) {
            $this->note("<fg=yellow>Skipping (not reversible):</> {$migration->migration}");

            return false;
        }

        if ($this->output !== null) {
            $instance->setOutput($this->output);
        }

        $this->note("<comment>Rolling back:</comment> {$migration->migration}");
        $this->fireEvent(new DataMigrationStarted($instance, $migration->migration, 'down'));

        $startTime = microtime(true);

        try {
            $useTransaction = $this->shouldUseTransaction($instance);

            if ($useTransaction) {
                $this->resolver
                    ->connection($instance->getConnection())
                    ->transaction(function () use ($instance): void {
                        $instance->down();
                    });
            } else {
                $instance->down();
            }

            $this->repository->logRollback($migration->migration);

            $durationMs = (int) ((microtime(true) - $startTime) * 1000);
            $this->note("<info>Rolled back:</info> {$migration->migration} ({$durationMs}ms)");
            $this->fireEvent(new DataMigrationEnded($instance, $migration->migration, 'down', $instance->getRowsAffected(), $durationMs));

            return true;
        } catch (Throwable $e) {
            $this->note("<error>Rollback failed:</error> {$migration->migration} - {$e->getMessage()}");
            $this->fireEvent(new DataMigrationFailed($instance, $migration->migration, 'down', $e));

            throw $e;
        }
    }

    /**
     * Get pending migrations.
     *
     * @return array<int, string>
     */
    public function getPendingMigrations(): array
    {
        $files = $this->getMigrationFiles();
        $ran = $this->repository->getRan();

        return Collection::make($files)
            ->reject(fn (string $file): bool => in_array($this->getMigrationName($file), $ran, true))
            ->values()
            ->all();
    }

    /**
     * Get the tracking records whose migration file no longer exists.
     *
     * @return Collection<int, MigrationRecord>
     */
    public function getOrphanedMigrations(): Collection
    {
        $names = array_map(
            fn (string $file): string => $this->getMigrationName($file),
            $this->getMigrationFiles(),
        );

        return $this->repository->getMigrations()
            ->reject(fn (MigrationRecord $record): bool => in_array($record->migration, $names, true))
            ->values();
    }

    /**
     * Get all migration files.
     *
     * @return array<int, string>
     */
    public function getMigrationFiles(): array
    {
        return $this->fileResolver->getMigrationFiles();
    }

    /**
     * Find a migration file by name.
     *
     * @param string $name
     * @return string|null
     */
    protected function findMigrationFile(string $name): ?string
    {
        return $this->fileResolver->findMigrationFile($name);
    }

    /**
     * Resolve a migration instance from a file.
     *
     * @param string $file
     * @return MigrationInterface
     */
    public function resolve(string $file): MigrationInterface
    {
        return $this->fileResolver->resolve($file);
    }

    /**
     * Get the migration name from file path.
     *
     * @param string $file
     * @return string
     */
    public function getMigrationName(string $file): string
    {
        return $this->fileResolver->getMigrationName($file);
    }

    /**
     * Determine if migration should use transaction.
     *
     * @param MigrationInterface $migration
     * @return bool
     */
    protected function shouldUseTransaction(MigrationInterface $migration): bool
    {
        /** @var string $configMode */
        $configMode = config('data-migrations.transaction', 'auto');

        return match ($configMode) {
            'always' => true,
            'never' => false,
            default => $migration->shouldRunInTransaction(),
        };
    }

    /**
     * Dispatch an event when a dispatcher was provided.
     *
     * @param object $event
     * @return void
     */
    protected function fireEvent(object $event): void
    {
        $this->events?->dispatch($event);
    }

    /**
     * Add a note/message.
     *
     * @param string $message
     * @return void
     */
    protected function note(string $message): void
    {
        $this->notes[] = $message;

        if ($this->output !== null) {
            $this->output->writeln($message);
        }
    }

    /**
     * Get the notes.
     *
     * @return array<int, string>
     */
    public function getNotes(): array
    {
        return $this->notes;
    }

    /**
     * Set the output instance.
     *
     * @param OutputStyle $output
     * @return static
     */
    public function setOutput(OutputStyle $output): static
    {
        $this->output = $output;

        return $this;
    }

    /**
     * Get the repository.
     *
     * @return MigrationRepositoryInterface
     */
    public function getRepository(): MigrationRepositoryInterface
    {
        return $this->repository;
    }
}
