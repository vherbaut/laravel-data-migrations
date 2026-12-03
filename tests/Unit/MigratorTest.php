<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Vherbaut\DataMigrations\Contracts\BackupServiceInterface;
use Vherbaut\DataMigrations\Contracts\MigrationFileResolverInterface;
use Vherbaut\DataMigrations\Contracts\MigrationInterface;
use Vherbaut\DataMigrations\Contracts\MigrationRepositoryInterface;
use Vherbaut\DataMigrations\Exceptions\MigrationException;
use Vherbaut\DataMigrations\Exceptions\TimeoutException;
use Vherbaut\DataMigrations\Migration\Migrator;

beforeEach(function (): void {
    $this->artisan('migrate');

    Schema::create('widgets', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    $this->backup = new class implements BackupServiceInterface
    {
        public bool $available = true;

        public bool $result = true;

        /** @var array<int, array{0: array<int, string>, 1: string}> */
        public array $calls = [];

        public function backupTables(array $tables, string $migrationName): bool
        {
            $this->calls[] = [$tables, $migrationName];

            return $this->result;
        }

        public function isAvailable(): bool
        {
            return $this->available;
        }
    };

    $this->migrator = new Migrator(
        app(MigrationRepositoryInterface::class),
        app('db'),
        app(MigrationFileResolverInterface::class),
        $this->backup,
    );
});

afterEach(function (): void {
    set_time_limit(0);
});

it('rolls back the migration changes when a migration throws inside a transaction in auto mode', function (): void {
    $this->createTestMigration('failing_in_transaction', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']); throw new RuntimeException('boom');",
    ));

    expect(fn () => $this->migrator->run())->toThrow(RuntimeException::class, 'boom')
        ->and(DB::table('widgets')->count())->toBe(0)
        ->and(DB::table('data_migrations')->value('status'))->toBe('failed')
        ->and(DB::table('data_migrations')->value('error_message'))->toBe('boom');
});

it('keeps the migration changes when withinTransaction is false in auto mode', function (): void {
    $this->createTestMigration('failing_without_transaction', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']); throw new RuntimeException('boom');",
        'protected bool $withinTransaction = false;',
    ));

    expect(fn () => $this->migrator->run())->toThrow(RuntimeException::class)
        ->and(DB::table('widgets')->count())->toBe(1)
        ->and(DB::table('data_migrations')->value('status'))->toBe('failed');
});

it('always wraps the migration in a transaction in always mode', function (): void {
    config()->set('data-migrations.transaction', 'always');

    $this->createTestMigration('failing_forced_transaction', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']); throw new RuntimeException('boom');",
        'protected bool $withinTransaction = false;',
    ));

    expect(fn () => $this->migrator->run())->toThrow(RuntimeException::class)
        ->and(DB::table('widgets')->count())->toBe(0);
});

it('never wraps the migration in a transaction in never mode', function (): void {
    config()->set('data-migrations.transaction', 'never');

    $this->createTestMigration('failing_forbidden_transaction', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']); throw new RuntimeException('boom');",
        'protected bool $withinTransaction = true;',
    ));

    expect(fn () => $this->migrator->run())->toThrow(RuntimeException::class)
        ->and(DB::table('widgets')->count())->toBe(1);
});

it('sets the PHP time limit one minute after the migration timeout', function (): void {
    $this->createTestMigration('with_timeout', dataMigrationContent('', 'protected ?int $timeout = 300;'));

    $this->migrator->run();

    expect(ini_get('max_execution_time'))->toBe('360');
});

it('applies the config timeout when the migration timeout is zero', function (): void {
    config()->set('data-migrations.timeout', 250);

    $this->createTestMigration('with_config_timeout', dataMigrationContent('', 'protected ?int $timeout = 0;'));

    $this->migrator->run();

    expect(ini_get('max_execution_time'))->toBe('310');
});

it('leaves the time limit untouched when the migration timeout is null', function (): void {
    set_time_limit(400);

    $this->createTestMigration('without_timeout', dataMigrationContent('', 'protected ?int $timeout = null;'));

    $this->migrator->run();

    expect(ini_get('max_execution_time'))->toBe('400');
});

it('backs up the affected tables before running when auto backup is enabled', function (): void {
    config()->set('data-migrations.safety.auto_backup', true);

    $file = $this->createTestMigration('with_backup', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']);",
        "protected array \$affectedTables = ['widgets'];",
    ));

    $this->migrator->run();

    expect($this->backup->calls)->toBe([[['widgets'], $this->migrator->getMigrationName($file)]])
        ->and($this->migrator->getNotes())->toContain('<info>Backup created successfully.</info>')
        ->and(DB::table('widgets')->count())->toBe(1);
});

it('does not call the backup service when auto backup is disabled', function (): void {
    config()->set('data-migrations.safety.auto_backup', false);

    $this->createTestMigration('without_backup', dataMigrationContent('', "protected array \$affectedTables = ['widgets'];"));

    $this->migrator->run();

    expect($this->backup->calls)->toBe([]);
});

it('skips the backup when the migration declares no affected tables', function (): void {
    config()->set('data-migrations.safety.auto_backup', true);

    $this->createTestMigration('backup_without_tables', dataMigrationContent(''));

    $this->migrator->run();

    expect($this->backup->calls)->toBe([]);
});

it('aborts the migration when the backup service is unavailable', function (): void {
    config()->set('data-migrations.safety.auto_backup', true);
    $this->backup->available = false;

    $this->createTestMigration('backup_unavailable', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']);",
        "protected array \$affectedTables = ['widgets'];",
    ));

    expect(fn () => $this->migrator->run())->toThrow(MigrationException::class, 'backup service is not available')
        ->and($this->backup->calls)->toBe([])
        ->and(DB::table('widgets')->count())->toBe(0)
        ->and(DB::table('data_migrations')->value('status'))->toBe('failed');
});

it('aborts the migration when the backup fails', function (): void {
    config()->set('data-migrations.safety.auto_backup', true);
    $this->backup->result = false;

    $this->createTestMigration('backup_failing', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']);",
        "protected array \$affectedTables = ['widgets'];",
    ));

    expect(fn () => $this->migrator->run())->toThrow(MigrationException::class, 'Backup failed')
        ->and(DB::table('widgets')->count())->toBe(0)
        ->and(DB::table('data_migrations')->value('status'))->toBe('failed');
});

it('runs a migration without affected tables when the backup service is unavailable', function (): void {
    config()->set('data-migrations.safety.auto_backup', true);
    $this->backup->available = false;

    $this->createTestMigration('backup_not_needed', dataMigrationContent("DB::table('widgets')->insert(['name' => 'one']);"));

    $this->migrator->run();

    expect(DB::table('widgets')->count())->toBe(1);
});

it('fails a migration whose chunk loop outlives the timeout and rolls its changes back', function (): void {
    DB::table('widgets')->insert([['name' => 'one'], ['name' => 'two'], ['name' => 'three']]);

    $file = $this->createTestMigration('slow_chunks', dataMigrationContent(
        "\$this->chunk('widgets', function (object \$widget): void {
            DB::table('widgets')->where('id', \$widget->id)->update(['name' => 'seen']);
            usleep(600000);
        });",
        'protected ?int $timeout = 1;',
    ));

    expect(fn () => $this->migrator->run())
        ->toThrow(TimeoutException::class, "Migration '{$this->migrator->getMigrationName($file)}' exceeded the timeout limit of 1 seconds.")
        ->and(DB::table('widgets')->where('name', 'seen')->count())->toBe(0)
        ->and(DB::table('data_migrations')->value('status'))->toBe('failed');
});

it('fails a migration whose chunkUpdate outlives the timeout', function (): void {
    DB::table('widgets')->insert([['name' => 'one'], ['name' => 'two'], ['name' => 'three']]);

    $this->createTestMigration('slow_chunk_update', dataMigrationContent(
        "\$this->chunkUpdate('widgets', ['name' => 'seen'], function (): void { usleep(300000); }, 1);",
        'protected ?int $timeout = 1;',
    ));

    expect(fn () => $this->migrator->run())->toThrow(TimeoutException::class);
});

it('leaves a migration timed out outside a transaction as running so that it is not replayed by itself', function (): void {
    DB::table('widgets')->insert([['name' => 'one'], ['name' => 'two'], ['name' => 'three']]);

    $this->createTestMigration('slow_without_transaction', dataMigrationContent(
        "\$this->chunk('widgets', function (object \$widget): void {
            DB::table('widgets')->where('id', \$widget->id)->update(['name' => \$widget->name.'!']);
            usleep(600000);
        });",
        'protected ?int $timeout = 1; protected bool $withinTransaction = false;',
    ));

    expect(fn () => $this->migrator->run())->toThrow(TimeoutException::class)
        ->and(DB::table('data_migrations')->value('status'))->toBe('running')
        ->and($this->migrator->run())->toBe([])
        ->and(DB::table('widgets')->orderBy('id')->pluck('name')->all())->toBe(['one!', 'two!', 'three']);
});

it('treats out of range timeouts as unlimited', function (string $timeout): void {
    DB::table('widgets')->insert(['name' => 'one']);

    $this->createTestMigration('odd_timeout', dataMigrationContent(
        "\$this->chunk('widgets', function (): void {});",
        "protected ?int \$timeout = {$timeout};",
    ));

    $this->migrator->run();

    expect(DB::table('data_migrations')->value('status'))->toBe('completed');
})->with(['-1', 'PHP_INT_MAX']);

it('runs the backup under the time limit of its own migration', function (): void {
    config()->set('data-migrations.safety.auto_backup', true);

    $limits = [];
    $backup = new class($limits) implements BackupServiceInterface
    {
        /** @param array<int, string> $limits */
        public function __construct(public array &$limits) {}

        public function backupTables(array $tables, string $migrationName): bool
        {
            $this->limits[] = (string) ini_get('max_execution_time');

            return true;
        }

        public function isAvailable(): bool
        {
            return true;
        }
    };
    $migrator = new Migrator(app(MigrationRepositoryInterface::class), app('db'), app(MigrationFileResolverInterface::class), $backup);

    $tables = "protected array \$affectedTables = ['widgets'];";
    $this->createTestMigration('a_short', dataMigrationContent('', "{$tables} protected ?int \$timeout = 90;"));
    $this->createTestMigration('b_long', dataMigrationContent('', "{$tables} protected ?int \$timeout = 3600;"));

    $migrator->run();

    expect($limits)->toBe(['90', '3600']);
});

it('keeps an explicit count of zero after chunkUpdate', function (): void {
    DB::table('widgets')->insert(['name' => 'one']);

    $this->createTestMigration('explicit_zero', dataMigrationContent(
        "\$this->chunkUpdate('widgets', ['name' => 'seen'], function (): void {}); \$this->affected(0);",
    ));

    $this->migrator->run();

    expect(DB::table('data_migrations')->value('rows_affected'))->toBe(0);
});

it('only releases an interrupted migration right before running it', function (): void {
    $failing = $this->createTestMigration('a_failing', dataMigrationContent("throw new RuntimeException('boom');"));
    $interrupted = $this->createTestMigration('b_interrupted', dataMigrationContent());
    insertDataMigrationRecord(basename($interrupted, '.php'), 1, 'running');

    expect(fn () => $this->migrator->run(['retry' => [$interrupted]]))->toThrow(RuntimeException::class);

    expect(DB::table('data_migrations')->where('migration', basename($interrupted, '.php'))->value('status'))->toBe('running')
        ->and(DB::table('data_migrations')->where('migration', basename($failing, '.php'))->value('status'))->toBe('failed');
});

it('completes a migration whose work is already done when the timeout elapses', function (): void {
    $this->createTestMigration('late_single_statement', dataMigrationContent(
        "DB::table('widgets')->insert(['name' => 'one']); usleep(1100000); \$this->affected(1);",
        'protected ?int $timeout = 1;',
    ));

    $this->migrator->run();

    expect(DB::table('data_migrations')->value('status'))->toBe('completed');
});

it('keeps supporting migrators overriding applyTimeout with its original signature', function (): void {
    $migrator = new class(app(MigrationRepositoryInterface::class), app('db'), app(MigrationFileResolverInterface::class), $this->backup) extends Migrator
    {
        protected function applyTimeout(MigrationInterface $migration): void {}
    };

    $this->createTestMigration('custom_migrator', dataMigrationContent());

    expect($migrator->run())->toHaveCount(1);
});

it('records the rows updated by chunkUpdate when the migration never calls affected', function (): void {
    DB::table('widgets')->insert([['name' => 'one'], ['name' => 'two']]);

    $this->createTestMigration('chunk_update_rows', dataMigrationContent(
        "\$this->chunkUpdate('widgets', ['name' => 'seen'], function (): void {}, 1);",
    ));

    $this->migrator->run();

    expect(DB::table('data_migrations')->value('rows_affected'))->toBe(2);
});

it('does not count the rows of chunkUpdate twice when the migration calls affected', function (): void {
    DB::table('widgets')->insert([['name' => 'one'], ['name' => 'two']]);

    $this->createTestMigration('chunk_update_counted', dataMigrationContent(
        "\$this->affected(\$this->chunkUpdate('widgets', ['name' => 'seen'], function (): void {}, 1));",
    ));

    $this->migrator->run();

    expect(DB::table('data_migrations')->value('rows_affected'))->toBe(2);
});

it('does not log a start record during a dry run', function (): void {
    $file = $this->createTestMigration('dry_run', dataMigrationContent("DB::table('widgets')->insert(['name' => 'one']);"));

    $ran = $this->migrator->run(['dry-run' => true]);

    expect($ran)->toBe([$file])
        ->and(DB::table('data_migrations')->count())->toBe(0)
        ->and(DB::table('widgets')->count())->toBe(0)
        ->and($this->migrator->getNotes())->toContain("<comment>[DRY RUN]</comment> {$this->migrator->getMigrationName($file)}");
});

it('returns the ran files and records completed migrations', function (): void {
    $file = $this->createTestMigration('completed', dataMigrationContent(
        '$this->affected(3);',
        "protected string \$description = 'Counts widgets';",
    ));

    $ran = $this->migrator->run();

    $record = DB::table('data_migrations')->first();

    expect($ran)->toBe([$file])
        ->and($record->status)->toBe('completed')
        ->and($record->rows_affected)->toBe(3)
        ->and($record->duration_ms)->not->toBeNull()
        ->and(json_decode((string) $record->metadata, true))->toBe(['description' => 'Counts widgets']);
});

it('notes a missing file on rollback and leaves the record untouched', function (): void {
    insertDataMigrationRecord('missing_migration', 1, 'completed');

    $rolledBack = $this->migrator->rollback();

    expect($rolledBack)->toBe([])
        ->and($this->migrator->getNotes())->toContain('<fg=yellow>Migration file not found:</> missing_migration')
        ->and(DB::table('data_migrations')->value('status'))->toBe('completed');
});

it('returns records whose migration file is missing as orphaned', function (): void {
    $file = $this->createTestMigration('present', dataMigrationContent());
    insertDataMigrationRecord(basename($file, '.php'), 1, 'completed');
    insertDataMigrationRecord('vanished_completed', 1, 'completed');
    insertDataMigrationRecord('vanished_failed', 2, 'failed');

    expect($this->migrator->getOrphanedMigrations()->pluck('migration')->all())
        ->toBe(['vanished_failed', 'vanished_completed']);
});

it('returns no orphaned migrations when every record has a file', function (): void {
    $file = $this->createTestMigration('present', dataMigrationContent());
    insertDataMigrationRecord(basename($file, '.php'), 1, 'completed');

    expect($this->migrator->getOrphanedMigrations())->toBeEmpty();
});

it('returns no orphaned migrations when the table is empty', function (): void {
    expect($this->migrator->getOrphanedMigrations())->toBeEmpty();
});
