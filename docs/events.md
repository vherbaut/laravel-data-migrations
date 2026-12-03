[← README](../README.md)

# Events

The migrator dispatches Laravel events you can listen to for notifications, metrics or audit logs. Each event carries the migration instance, its name and the method being run (`$method`, either `up` or `down`), mirroring Laravel's own `MigrationStarted` and `MigrationEnded` events:

| Event | Properties | When |
|-------|------------|------|
| `DataMigrationStarted` | `migration`, `name`, `method` | Right before `up()` or `down()` runs |
| `DataMigrationEnded` | `migration`, `name`, `method`, `rowsAffected`, `durationMs` | After the tracking record was updated |
| `DataMigrationFailed` | `migration`, `name`, `method`, `exception` | Before the exception is rethrown |
| `NoPendingDataMigrations` | `method` | When a run or a rollback finds nothing to do |

```php
use Vherbaut\DataMigrations\Events\DataMigrationEnded;
use Vherbaut\DataMigrations\Events\DataMigrationFailed;

Event::listen(DataMigrationEnded::class, function (DataMigrationEnded $event) {
    Log::info("Data migration {$event->name} ({$event->method}) affected {$event->rowsAffected} rows in {$event->durationMs}ms");
});

Event::listen(DataMigrationFailed::class, function (DataMigrationFailed $event) {
    Notification::route('slack', config('services.slack.ops'))
        ->notify(new DataMigrationFailedNotification($event->name, $event->exception));
});
```

No event is dispatched during a dry run. The migrator receives the dispatcher when it is first resolved, so in tests call `Event::fake()` before the first Artisan call, or register a real listener with `Event::listen()`.

## Using the Facade

```php
use Vherbaut\DataMigrations\Facades\DataMigrations;

// Get pending migrations
$pending = DataMigrations::getPendingMigrations();

// Run migrations programmatically
$ran = DataMigrations::run(['dry-run' => false]);

// Rollback
$rolledBack = DataMigrations::rollback(['step' => 1]);

// Get repository
$repo = DataMigrations::getRepository();

// Records whose migration file no longer exists
$orphaned = DataMigrations::getOrphanedMigrations();

// In tests: record what would run without executing anything (see testing.md)
$fake = DataMigrations::fake();
```
