[← README](../../README-FR.md)

# Événements

Le migrateur émet des événements Laravel que vous pouvez écouter pour des notifications, des métriques ou un journal d'audit. Chaque événement porte l'instance de migration, son nom et la méthode exécutée (`$method`, `up` ou `down`), à l'image des événements `MigrationStarted` et `MigrationEnded` de Laravel :

| Événement | Propriétés | Quand |
|-----------|------------|-------|
| `DataMigrationStarted` | `migration`, `name`, `method` | Juste avant l'exécution de `up()` ou `down()` |
| `DataMigrationEnded` | `migration`, `name`, `method`, `rowsAffected`, `durationMs` | Après la mise à jour de l'enregistrement de suivi |
| `DataMigrationFailed` | `migration`, `name`, `method`, `exception` | Avant que l'exception ne soit relancée |
| `NoPendingDataMigrations` | `method` | Quand une exécution ou un rollback ne trouve rien à faire |

```php
use Vherbaut\DataMigrations\Events\DataMigrationEnded;
use Vherbaut\DataMigrations\Events\DataMigrationFailed;

Event::listen(DataMigrationEnded::class, function (DataMigrationEnded $event) {
    Log::info("La migration de données {$event->name} ({$event->method}) a touché {$event->rowsAffected} lignes en {$event->durationMs} ms");
});

Event::listen(DataMigrationFailed::class, function (DataMigrationFailed $event) {
    Notification::route('slack', config('services.slack.ops'))
        ->notify(new DataMigrationFailedNotification($event->name, $event->exception));
});
```

Aucun événement n'est émis en mode simulation. Le migrateur reçoit le dispatcher lors de sa première résolution : dans les tests, appelez `Event::fake()` avant le premier appel Artisan, ou enregistrez un vrai listener avec `Event::listen()`.

## Utilisation de la Facade

```php
use Vherbaut\DataMigrations\Facades\DataMigrations;

// Obtenir les migrations en attente
$pending = DataMigrations::getPendingMigrations();

// Exécuter les migrations programmatiquement
$ran = DataMigrations::run(['dry-run' => false]);

// Rollback
$rolledBack = DataMigrations::rollback(['step' => 1]);

// Obtenir le repository
$repo = DataMigrations::getRepository();

// Enregistrements dont le fichier de migration n'existe plus
$orphaned = DataMigrations::getOrphanedMigrations();

// En test : enregistrer ce qui s'exécuterait sans rien exécuter (voir testing.md)
$fake = DataMigrations::fake();
```
