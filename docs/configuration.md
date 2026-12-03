[← README](../README.md)

# Configuration

Publish the configuration file:

```bash
php artisan vendor:publish --tag=data-migrations-config
```

### Full Configuration Reference

```php
<?php
// config/data-migrations.php

return [
    /*
    |--------------------------------------------------------------------------
    | Migration Path
    |--------------------------------------------------------------------------
    |
    | The directory where data migration files are stored.
    |
    */
    'path' => database_path('data-migrations'),

    /*
    |--------------------------------------------------------------------------
    | Migration Table
    |--------------------------------------------------------------------------
    |
    | The database table used to track which migrations have run.
    |
    */
    'table' => 'data_migrations',

    /*
    |--------------------------------------------------------------------------
    | Default Chunk Size
    |--------------------------------------------------------------------------
    |
    | Not used: each migration sets its own size with $chunkSize (1000 by default).
    |
    */
    'chunk_size' => 1000,

    /*
    |--------------------------------------------------------------------------
    | Transaction Mode
    |--------------------------------------------------------------------------
    |
    | How to handle database transactions:
    | - 'auto': Use migration's $withinTransaction property
    | - 'always': Always wrap in transaction (overrides migration setting)
    | - 'never': Never use transactions (overrides migration setting)
    |
    */
    'transaction' => 'auto',

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | Seconds granted to a migration, checked by the chunk helpers. Set to 0 or null for no limit.
    | Individual migrations can override this with the $timeout property.
    |
    */
    'timeout' => 0,

    /*
    |--------------------------------------------------------------------------
    | Logging Configuration
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'enabled' => true,
        'channel' => env('DATA_MIGRATIONS_LOG_CHANNEL', 'stack'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Safety Configuration
    |--------------------------------------------------------------------------
    */
    'safety' => [
        /*
        | Require --force flag when running in production
        */
        'require_force_in_production' => true,

        /*
        | Ask for confirmation if estimated rows exceed this threshold.
        | Set to 0 to disable.
        */
        'confirm_threshold' => 10000,

        /*
        | Back the database up before each migration declaring $affectedTables.
        | The migration does not run when the backup fails.
        | Requires spatie/laravel-backup package.
        */
        'auto_backup' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Concurrency Lock
    |--------------------------------------------------------------------------
    */
    'lock' => [
        /*
        | Take the shared lock even when --isolated is not passed.
        */
        'enabled' => false,

        /*
        | Cache store holding the lock (null = default store).
        */
        'store' => null,

        /*
        | Seconds after which a lock left behind by a killed process expires.
        */
        'ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Run After Schema Migrations
    |--------------------------------------------------------------------------
    */
    'run_after_migrate' => false,
];
```

### Running Data Migrations After Schema Migrations

Set `run_after_migrate` to `true` to have `data:migrate --force` run automatically once `php artisan migrate`, `migrate:fresh` or `migrate:refresh` completes successfully, so a deployment needs a single command:

```php
// config/data-migrations.php
'run_after_migrate' => true,
```

The hook listens to Laravel's `CommandFinished` console event. It is skipped after `--pretend`, after a failed command, and in the `testing` environment, where Laravel does not dispatch console events (a `RefreshDatabase` test suite will not run your data migrations).

A failing `data:migrate` prints its error but does not change the exit code of `migrate`. Call `data:migrate` yourself when the deployment must stop.
