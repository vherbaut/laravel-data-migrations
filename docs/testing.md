[← README](../README.md)

# Testing Your Migrations

The `InteractsWithDataMigrations` trait runs one data migration for real, in a batch of its own, and asserts its tracking status. It needs the tracking table, so use it with `RefreshDatabase`:

```php
use Illuminate\Foundation\Testing\RefreshDatabase;
use Vherbaut\DataMigrations\Testing\InteractsWithDataMigrations;

class SplitUserNamesTest extends TestCase
{
    use InteractsWithDataMigrations;
    use RefreshDatabase;

    public function test_it_splits_user_names(): void
    {
        DB::table('users')->insert(['full_name' => 'John Doe']);

        $this->runDataMigration('2024_06_01_120000_split_user_names');

        $this->assertDataMigrationRan('2024_06_01_120000_split_user_names');
        $this->assertDatabaseHas('users', ['first_name' => 'John', 'last_name' => 'Doe']);

        $this->rollbackDataMigration('2024_06_01_120000_split_user_names');

        $this->assertDataMigrationRolledBack('2024_06_01_120000_split_user_names');
    }
}
```

| Helper | Behaviour |
|--------|-----------|
| `runDataMigration($name)` | Runs the migration in its own batch. Throws `MigrationNotFoundException` when the file is missing and `LogicException` when it already ran |
| `runDataMigrations()` | Runs every pending migration, like `data:migrate` |
| `rollbackDataMigration($name)` | Rolls the migration back. Throws `LogicException` when it shares its batch with other migrations |
| `assertDataMigrationRan($name)`, `assertDataMigrationNotRan($name)`, `assertDataMigrationFailed($name)`, `assertDataMigrationRolledBack($name)` | Assert the tracking status |

### Faking the Migrator

To test code that triggers data migrations (a deployment command, a listener) without executing them, swap the migrator with a fake, like `Bus::fake()`. Runs and rollbacks are recorded, reads still hit the real repository:

```php
use Vherbaut\DataMigrations\Facades\DataMigrations;

public function test_deploy_command_runs_data_migrations(): void
{
    $fake = DataMigrations::fake();

    $this->artisan('app:deploy');

    $fake->assertRan('2024_06_01_120000_split_user_names');
    $fake->assertNothingRolledBack();
}
```

Available assertions: `assertRan($name)`, `assertNotRan($name)`, `assertNothingRan()`, `assertRolledBack($name)`, `assertNothingRolledBack()`, plus `ran()` and `rolledBack()` to inspect the recorded names. `fake()` also resets the Artisan console application, so commands resolved before the call pick up the fake.
