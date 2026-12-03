<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vherbaut\DataMigrations\Commands\DataMigrateCommand;
use Vherbaut\DataMigrations\Contracts\MigratorInterface;
use Vherbaut\DataMigrations\Events\DataMigrationEnded;
use Vherbaut\DataMigrations\Facades\DataMigrations;

beforeEach(function (): void {
    // Ensure data migrations table exists
    $this->artisan('migrate');
});

it('shows nothing to migrate when no pending migrations', function (): void {
    $this->artisan('data:migrate')
        ->assertSuccessful();
});

it('runs pending migrations', function (): void {
    $content = <<<'PHP'
<?php

use Vherbaut\DataMigrations\Migration\DataMigration;

return new class extends DataMigration {
    protected string $description = 'Test migration';
    protected array $affectedTables = ['users'];

    public function up(): void
    {
        $this->affected(10);
    }
};
PHP;

    $this->createTestMigration('run_test_migration', $content);

    $this->artisan('data:migrate')
        ->expectsOutputToContain('Migrating:')
        ->expectsOutputToContain('Migrated:')
        ->assertSuccessful();

    $this->assertDatabaseHas('data_migrations', [
        'status' => 'completed',
    ]);
});

it('supports dry run mode', function (): void {
    $content = <<<'PHP'
<?php

use Vherbaut\DataMigrations\Migration\DataMigration;

return new class extends DataMigration {
    protected string $description = 'Dry run test';
    protected array $affectedTables = ['users'];

    public function up(): void
    {
        $this->affected(5);
    }
};
PHP;

    $this->createTestMigration('dry_run_test', $content);

    $this->artisan('data:migrate', ['--dry-run' => true])
        ->expectsOutputToContain('DRY RUN MODE')
        ->expectsOutputToContain('[DRY RUN]')
        ->assertSuccessful();

    // Should not have recorded the migration
    $this->assertDatabaseMissing('data_migrations', [
        'migration' => 'dry_run_test',
    ]);
});

it('requires force flag in production', function (): void {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('data:migrate')
        ->expectsConfirmation('You are about to run data migrations in production. Do you wish to continue?', 'no')
        ->assertFailed();
});

it('proceeds in production with force flag', function (): void {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('data:migrate', ['--force' => true])
        ->assertSuccessful();
});

it('can retry a failed migration', function (): void {
    $content = <<<'PHP'
<?php

use Vherbaut\DataMigrations\Migration\DataMigration;

return new class extends DataMigration {
    protected string $description = 'Retry test migration';
    protected array $affectedTables = ['users'];

    public function up(): void
    {
        $this->affected(10);
    }
};
PHP;

    $filepath = $this->createTestMigration('retry_failed_migration', $content);
    $migrationName = pathinfo($filepath, PATHINFO_FILENAME);

    // Simulate a failed migration by inserting a failed record
    DB::table('data_migrations')->insert([
        'migration' => $migrationName,
        'batch' => 1,
        'status' => 'failed',
        'error_message' => 'Simulated failure',
        'started_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->assertDatabaseHas('data_migrations', [
        'migration' => $migrationName,
        'status' => 'failed',
    ]);

    // Running migrate again should retry the failed migration
    $this->artisan('data:migrate')
        ->expectsOutputToContain('Migrating:')
        ->expectsOutputToContain('Migrated:')
        ->assertSuccessful();

    $this->assertDatabaseHas('data_migrations', [
        'migration' => $migrationName,
        'status' => 'completed',
    ]);

    // Should only have one record for this migration
    $count = DB::table('data_migrations')
        ->where('migration', $migrationName)
        ->count();

    expect($count)->toBe(1);
});

it('can retry a rolled back migration', function (): void {
    $content = <<<'PHP'
<?php

use Vherbaut\DataMigrations\Migration\DataMigration;

return new class extends DataMigration {
    protected string $description = 'Retry rolled back migration';
    protected array $affectedTables = ['users'];

    public function up(): void
    {
        $this->affected(5);
    }
};
PHP;

    $filepath = $this->createTestMigration('retry_rolled_back_migration', $content);
    $migrationName = pathinfo($filepath, PATHINFO_FILENAME);

    // Simulate a rolled back migration
    DB::table('data_migrations')->insert([
        'migration' => $migrationName,
        'batch' => 1,
        'status' => 'rolled_back',
        'started_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->assertDatabaseHas('data_migrations', [
        'migration' => $migrationName,
        'status' => 'rolled_back',
    ]);

    // Running migrate again should re-run the rolled back migration
    $this->artisan('data:migrate')
        ->expectsOutputToContain('Migrating:')
        ->expectsOutputToContain('Migrated:')
        ->assertSuccessful();

    $this->assertDatabaseHas('data_migrations', [
        'migration' => $migrationName,
        'status' => 'completed',
    ]);
});

it('assigns a distinct batch number to each migration with --step', function (): void {
    $content = <<<'PHP'
<?php

use Vherbaut\DataMigrations\Migration\DataMigration;

return new class extends DataMigration {
    public function up(): void {}
};
PHP;

    $this->createTestMigration('step_a', $content);
    $this->createTestMigration('step_b', $content);

    $this->artisan('data:migrate', ['--step' => true, '--force' => true])
        ->assertSuccessful();

    expect(DB::table('data_migrations')->orderBy('migration')->pluck('batch')->all())->toBe([1, 2]);
});

it('assigns the same batch number to every migration without --step', function (): void {
    $content = <<<'PHP'
<?php

use Vherbaut\DataMigrations\Migration\DataMigration;

return new class extends DataMigration {
    public function up(): void {}
};
PHP;

    $this->createTestMigration('step_a', $content);
    $this->createTestMigration('step_b', $content);

    $this->artisan('data:migrate', ['--force' => true])
        ->assertSuccessful();

    expect(DB::table('data_migrations')->orderBy('migration')->pluck('batch')->all())->toBe([1, 1]);
});

it('dispatches data migration events through the application dispatcher', function (): void {
    $received = [];
    Event::listen(DataMigrationEnded::class, function (DataMigrationEnded $event) use (&$received): void {
        $received[] = $event->name;
    });
    $file = $this->createTestMigration('command_events', dataMigrationContent('$this->affected(1);'));

    $this->artisan('data:migrate', ['--force' => true])->assertSuccessful();

    expect($received)->toBe([basename($file, '.php')]);
});

it('fails without running anything when a migration is left running', function (): void {
    $name = basename($this->createTestMigration('interrupted', dataMigrationContent('$this->affected(1);')), '.php');
    insertDataMigrationRecord($name, 1, 'running');
    $pending = basename($this->createTestMigration('pending', dataMigrationContent()), '.php');

    $this->artisan('data:migrate', ['--force' => true])
        ->expectsOutputToContain('Still recorded as running')
        ->expectsOutputToContain($name)
        ->expectsOutputToContain('--retry-interrupted')
        ->assertFailed();

    $this->assertDatabaseHas('data_migrations', ['migration' => $name, 'status' => 'running']);
    $this->assertDatabaseMissing('data_migrations', ['migration' => $pending]);
});

it('reports the migrations left running during a dry run without failing', function (): void {
    $name = basename($this->createTestMigration('interrupted', dataMigrationContent()), '.php');
    insertDataMigrationRecord($name, 1, 'running');

    $this->artisan('data:migrate', ['--dry-run' => true])
        ->expectsOutputToContain('Still recorded as running')
        ->assertSuccessful();
});

it('does not warn when no migration is left running', function (): void {
    $this->createTestMigration('regular', dataMigrationContent());

    $this->artisan('data:migrate', ['--force' => true])
        ->doesntExpectOutputToContain('--retry-interrupted')
        ->assertSuccessful();
});

it('runs interrupted migrations again with --retry-interrupted', function (): void {
    $name = basename($this->createTestMigration('interrupted', dataMigrationContent('$this->affected(7);')), '.php');
    insertDataMigrationRecord($name, 1, 'running');

    $this->artisan('data:migrate', ['--force' => true, '--retry-interrupted' => true])
        ->expectsOutputToContain('Migrated:')
        ->assertSuccessful();

    expect(DB::table('data_migrations')->count())->toBe(1);
    $this->assertDatabaseHas('data_migrations', ['migration' => $name, 'status' => 'completed', 'rows_affected' => 7]);
});

it('leaves interrupted migrations untouched when the row threshold is declined', function (): void {
    config()->set('data-migrations.safety.confirm_threshold', 10);
    $name = basename($this->createTestMigration('interrupted', dataMigrationContent(
        '',
        'public function getEstimatedRows(): ?int { return 50; }',
    )), '.php');
    insertDataMigrationRecord($name, 1, 'running');

    $this->artisan('data:migrate', ['--retry-interrupted' => true])
        ->expectsConfirmation('Do you wish to continue?', 'no')
        ->assertFailed();

    $this->assertDatabaseHas('data_migrations', ['migration' => $name, 'status' => 'running']);
});

it('does not touch interrupted migrations during a dry run', function (): void {
    $name = basename($this->createTestMigration('interrupted', dataMigrationContent()), '.php');
    insertDataMigrationRecord($name, 1, 'running');

    $this->artisan('data:migrate', ['--dry-run' => true, '--retry-interrupted' => true])
        ->expectsOutputToContain("[DRY RUN] {$name}")
        ->assertSuccessful();

    $this->assertDatabaseHas('data_migrations', ['migration' => $name, 'status' => 'running']);
});

it('ignores interrupted migrations whose file is outside the given paths', function (): void {
    insertDataMigrationRecord('2020_01_01_000000_elsewhere', 1, 'running');

    $this->artisan('data:migrate', ['--force' => true, '--retry-interrupted' => true])->assertSuccessful();

    $this->assertDatabaseHas('data_migrations', ['migration' => '2020_01_01_000000_elsewhere', 'status' => 'running']);
});

it('does not write to the tracking table with --retry-interrupted when the migrator is faked', function (): void {
    $name = basename($this->createTestMigration('interrupted', dataMigrationContent()), '.php');
    insertDataMigrationRecord($name, 1, 'running');
    DataMigrations::fake();

    $this->artisan('data:migrate', ['--force' => true, '--retry-interrupted' => true])->assertSuccessful();

    $this->assertDatabaseHas('data_migrations', ['migration' => $name, 'status' => 'running']);
});

it('keeps running for subclasses redeclaring the signature without --retry-interrupted', function (): void {
    $command = new class(app(MigratorInterface::class)) extends DataMigrateCommand
    {
        protected $signature = 'app:data-migrate {--dry-run} {--force} {--step} {--no-confirm} {--path=*} {--realpath}';
    };
    app(Kernel::class)->registerCommand($command);
    $this->createTestMigration('from_subclass', dataMigrationContent());

    $this->artisan('app:data-migrate', ['--force' => true])->assertSuccessful();

    $this->assertDatabaseHas('data_migrations', ['status' => 'completed']);
});
