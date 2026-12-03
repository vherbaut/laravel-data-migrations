[← README](../../README-FR.md)

# Configuration

Publiez le fichier de configuration :

```bash
php artisan vendor:publish --tag=data-migrations-config
```

### Référence complète de configuration

```php
<?php
// config/data-migrations.php

return [
    /*
    |--------------------------------------------------------------------------
    | Chemin des migrations
    |--------------------------------------------------------------------------
    |
    | Le répertoire où les fichiers de migration de données sont stockés.
    |
    */
    'path' => database_path('data-migrations'),

    /*
    |--------------------------------------------------------------------------
    | Table des migrations
    |--------------------------------------------------------------------------
    |
    | La table de base de données utilisée pour suivre les migrations exécutées.
    |
    */
    'table' => 'data_migrations',

    /*
    |--------------------------------------------------------------------------
    | Taille de lot par défaut
    |--------------------------------------------------------------------------
    |
    | Non utilisé : chaque migration définit sa taille avec $chunkSize (1000 par défaut).
    |
    */
    'chunk_size' => 1000,

    /*
    |--------------------------------------------------------------------------
    | Mode de transaction
    |--------------------------------------------------------------------------
    |
    | Comment gérer les transactions de base de données :
    | - 'auto' : Utilise la propriété $withinTransaction de la migration
    | - 'always' : Toujours encapsuler dans une transaction (ignore le paramètre migration)
    | - 'never' : Ne jamais utiliser de transactions (ignore le paramètre migration)
    |
    */
    'transaction' => 'auto',

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | Secondes accordées à une migration, vérifiées par les helpers de lots. Définir à 0 ou null pour aucune limite.
    | Les migrations individuelles peuvent surcharger avec la propriété $timeout.
    |
    */
    'timeout' => 0,

    /*
    |--------------------------------------------------------------------------
    | Configuration des logs
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'enabled' => true,
        'channel' => env('DATA_MIGRATIONS_LOG_CHANNEL', 'stack'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuration de sécurité
    |--------------------------------------------------------------------------
    */
    'safety' => [
        /*
        | Exiger le flag --force lors de l'exécution en production
        */
        'require_force_in_production' => true,

        /*
        | Demander confirmation si les lignes estimées dépassent ce seuil.
        | Définir à 0 pour désactiver.
        */
        'confirm_threshold' => 10000,

        /*
        | Sauvegarder la base avant chaque migration déclarant $affectedTables.
        | La migration n'est pas exécutée si la sauvegarde échoue.
        | Nécessite le package spatie/laravel-backup.
        */
        'auto_backup' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Verrou de concurrence
    |--------------------------------------------------------------------------
    */
    'lock' => [
        /*
        | Prendre le verrou partagé même sans l'option --isolated.
        */
        'enabled' => false,

        /*
        | Store de cache qui porte le verrou (null = store par défaut).
        */
        'store' => null,

        /*
        | Secondes après lesquelles un verrou laissé par un processus tué expire.
        */
        'ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Enchaînement après les migrations de schéma
    |--------------------------------------------------------------------------
    */
    'run_after_migrate' => false,
];
```

### Enchaîner les migrations de données après les migrations de schéma

Mettez `run_after_migrate` à `true` pour que `data:migrate --force` s'exécute automatiquement dès que `php artisan migrate`, `migrate:fresh` ou `migrate:refresh` se termine avec succès, afin qu'un déploiement ne nécessite qu'une seule commande :

```php
// config/data-migrations.php
'run_after_migrate' => true,
```

Le hook écoute l'événement console `CommandFinished` de Laravel. Il est ignoré après `--pretend`, après une commande en échec, et dans l'environnement `testing`, où Laravel n'émet pas les événements console (une suite de tests avec `RefreshDatabase` n'exécutera pas vos migrations de données).

Un `data:migrate` en échec affiche son erreur mais ne change pas le code de sortie de `migrate`. Appelez `data:migrate` vous-même si le déploiement doit s'arrêter.
