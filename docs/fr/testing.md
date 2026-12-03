[← README](../../README-FR.md)

# Tester vos migrations

Le trait `InteractsWithDataMigrations` exécute réellement une migration de données, dans un lot dédié, et vérifie son statut de suivi. Il a besoin de la table de suivi, utilisez-le donc avec `RefreshDatabase` :

```php
use Illuminate\Foundation\Testing\RefreshDatabase;
use Vherbaut\DataMigrations\Testing\InteractsWithDataMigrations;

class SplitUserNamesTest extends TestCase
{
    use InteractsWithDataMigrations;
    use RefreshDatabase;

    public function test_it_splits_user_names(): void
    {
        DB::table('users')->insert(['full_name' => 'Jean Dupont']);

        $this->runDataMigration('2024_06_01_120000_split_user_names');

        $this->assertDataMigrationRan('2024_06_01_120000_split_user_names');
        $this->assertDatabaseHas('users', ['first_name' => 'Jean', 'last_name' => 'Dupont']);

        $this->rollbackDataMigration('2024_06_01_120000_split_user_names');

        $this->assertDataMigrationRolledBack('2024_06_01_120000_split_user_names');
    }
}
```

| Helper | Comportement |
|--------|--------------|
| `runDataMigration($name)` | Exécute la migration dans un lot dédié. Lève `MigrationNotFoundException` si le fichier manque et `LogicException` si elle a déjà été exécutée |
| `runDataMigrations()` | Exécute toutes les migrations en attente, comme `data:migrate` |
| `rollbackDataMigration($name)` | Annule la migration. Lève `LogicException` si elle partage son lot avec d'autres migrations |
| `assertDataMigrationRan($name)`, `assertDataMigrationNotRan($name)`, `assertDataMigrationFailed($name)`, `assertDataMigrationRolledBack($name)` | Vérifient le statut de suivi |

### Simuler le migrateur

Pour tester du code qui déclenche des migrations de données (une commande de déploiement, un listener) sans les exécuter, remplacez le migrateur par un fake, comme `Bus::fake()`. Les exécutions et rollbacks sont enregistrés, les lectures passent toujours par le vrai repository :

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

Assertions disponibles : `assertRan($name)`, `assertNotRan($name)`, `assertNothingRan()`, `assertRolledBack($name)`, `assertNothingRolledBack()`, plus `ran()` et `rolledBack()` pour inspecter les noms enregistrés. `fake()` réinitialise aussi l'application console Artisan, afin que les commandes résolues avant l'appel utilisent le fake.
