# Laravel Data Migrations

> **[Read in English](README.md)**

[![Latest Version on Packagist](https://img.shields.io/packagist/v/vherbaut/laravel-data-migrations.svg?style=flat-square)](https://packagist.org/packages/vherbaut/laravel-data-migrations)
[![Tests](https://img.shields.io/github/actions/workflow/status/vherbaut/laravel-data-migrations/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/vherbaut/laravel-data-migrations/actions/workflows/tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/vherbaut/laravel-data-migrations.svg?style=flat-square)](https://packagist.org/packages/vherbaut/laravel-data-migrations)
[![License](https://img.shields.io/packagist/l/vherbaut/laravel-data-migrations.svg?style=flat-square)](LICENSE)

**Des migrations de données pour Laravel que vous pouvez annuler.** Modifiez les données de production depuis des fichiers versionnés, exécutés une fois par environnement, suivis et réversibles comme vos migrations de schéma.

![data:migrate, data:status et data:rollback dans un terminal](art/demo.svg)

## Pourquoi

Vous ajoutez `first_name` et `last_name`, et 5 000 utilisateurs n'ont encore qu'un `full_name`. Les options habituelles :

- **Une migration de schéma.** Elle mélange structure et données, et se rejoue à chaque exécution des tests.
- **Une commande Artisan ponctuelle.** Quelqu'un doit penser à la lancer, une seule fois, sur chaque serveur.
- **Du SQL manuel en production.** Pas de relecture, pas de trace, pas de retour arrière.

Une migration de données est un fichier de votre dépôt. Elle est relue avec le code, s'exécute au déploiement, enregistre ses lignes et sa durée, et s'annule avec `data:rollback` si elle déclare un `down()`.

## Installation

```bash
composer require vherbaut/laravel-data-migrations
php artisan migrate
```

Nécessite PHP 8.2 ou plus et Laravel 10, 11, 12 ou 13. La suite de tests tourne sur SQLite, MySQL et PostgreSQL.

## Démarrage rapide

```bash
php artisan make:data-migration split_user_names --table=users
```

Complétez le fichier créé dans `database/data-migrations` :

```php
<?php

use Illuminate\Database\Query\Builder;
use Vherbaut\DataMigrations\Migration\DataMigration;

return new class extends DataMigration
{
    protected string $description = 'Split full_name into first_name and last_name';

    protected array $affectedTables = ['users'];

    public function up(): void
    {
        $this->startProgress($this->getEstimatedRows(), 'Splitting names...');

        $this->users()->whereNull('first_name')->lazyById($this->chunkSize)->each(function (object $user): void {
            [$firstName, $lastName] = array_pad(explode(' ', $user->full_name, 2), 2, '');

            $this->users()->where('id', $user->id)->update(['first_name' => $firstName, 'last_name' => $lastName]);

            $this->affected();
            $this->incrementProgress();
        });

        $this->finishProgress();
    }

    public function down(): void
    {
        $this->users()->whereNotNull('full_name')->update(['first_name' => null, 'last_name' => null]);
    }

    public function getEstimatedRows(): ?int
    {
        return $this->users()->whereNull('first_name')->count();
    }

    private function users(): Builder
    {
        return $this->db()->table('users');
    }
};
```

Exécutez-la, vérifiez-la, annulez-la :

```bash
php artisan data:migrate
php artisan data:status
php artisan data:rollback
```

```
+------------------------------------+-------+-----------+-------+----------+---------------------+
| Migration                          | Batch | Status    | Rows  | Duration | Ran At              |
+------------------------------------+-------+-----------+-------+----------+---------------------+
| 2026_12_01_093000_split_user_names | 1     | Completed | 5,000 | 179ms    | 2026-12-03 12:25:18 |
+------------------------------------+-------+-----------+-------+----------+---------------------+

Total: 1 | Pending: 0 | Completed: 1 | Failed: 0 | Orphaned: 0
```

Au déploiement, juste après les migrations de schéma :

```bash
php artisan migrate --force
php artisan data:migrate --force --isolated
```

## Ce que vous obtenez

- **Rollback.** Par dernier lot, par étapes ou par numéro de lot, pour les migrations déclarant `down()`.
- **Transactions.** Actives par défaut, désactivables par migration pour les grandes tables.
- **Grandes tables.** `chunk()`, `chunkLazy()` et `chunkUpdate()` parcourent la table par clé, avec une barre de progression.
- **Garde-fous.** Confirmation en production et au-delà d'un seuil de lignes, verrou partagé, sauvegarde optionnelle qui bloque la migration si elle échoue.
- **Interruptions bloquantes.** Une migration tuée en cours de route ne passe jamais pour terminée : l'exécution suivante échoue jusqu'à votre décision.
- **Tests.** Exécutez une migration dans vos tests avec `InteractsWithDataMigrations`, ou simulez le migrateur avec `DataMigrations::fake()`.
- **Événements et statut JSON** pour les notifications, l'audit et la CI.

## Quand ne pas l'utiliser

- **Tables trop grandes pour une étape de déploiement.** Les migrations s'exécutent au premier plan et une migration interrompue repart du début. Utilisez un package avec reprise et queue.
- **Tâches qui ne modifient pas de données** (préchauffage de cache, appels d'API). Un package d'opérations de déploiement convient mieux.
- **Données de développement.** Utilisez les [seeders](docs/fr/vs-seeders.md).
- **Un aperçu des changements.** `--dry-run` liste les migrations en attente et leurs métadonnées, il ne calcule pas de différences.

## Alternatives

D'après le README de chaque package en décembre 2026. « Non documenté » ne veut pas dire absent : vérifiez avant de choisir.

| | Ce package | [One-Time Operations](https://github.com/TimoKoerber/laravel-one-time-operations) | [Operations](https://github.com/DirectoryTree/Operations) | [Laravel Backfill](https://github.com/kstmostofa/laravel-backfill) |
|---|---|---|---|---|
| Rollback | `down()` | Non documenté | Non | Non documenté |
| Exécution en queue | Non | Oui | Via un job | Oui |
| Reprise après interruption | Non, repart du début | Non documenté | Points de reprise manuels | Oui |
| Simulation avec différences réelles | Non | Non documenté | Non documenté | Oui |
| Tableau de bord web | Non | Non documenté | Non documenté | Oui |

## Documentation

- [Commandes](docs/fr/commands.md) : toutes les commandes et options, relances
- [Écrire des migrations](docs/fr/writing-migrations.md) : propriétés, helpers, bonnes pratiques
- [Exemples](docs/fr/examples.md) : téléphones, champs calculés, RGPD, chiffrement, schéma
- [Sécurité](docs/fr/safety.md) : production, sauvegarde, timeout, verrou, interruptions
- [Tests](docs/fr/testing.md) : tester vos migrations, simuler le migrateur
- [Configuration](docs/fr/configuration.md) et [enchaînement après `migrate`](docs/fr/configuration.md#enchaîner-les-migrations-de-données-après-les-migrations-de-schéma)
- [Événements et facade](docs/fr/events.md)

## Contribution

Voir [CONTRIBUTING.md](CONTRIBUTING.md) et [CHANGELOG.md](CHANGELOG.md). Signalez une vulnérabilité à vincenth.lzh@gmail.com plutôt que dans les issues.

## Licence

Licence MIT. Voir [LICENSE](LICENSE).
