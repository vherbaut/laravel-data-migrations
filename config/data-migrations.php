<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Data Migrations Path
    |--------------------------------------------------------------------------
    |
    | The directory where data migration files are stored. By default, they
    | are stored in database/data-migrations to keep them separate from
    | schema migrations.
    |
    */
    'path' => database_path('data-migrations'),

    /*
    |--------------------------------------------------------------------------
    | Data Migrations Table
    |--------------------------------------------------------------------------
    |
    | The table name used to track which data migrations have been run.
    | This is separate from Laravel's schema migrations table.
    |
    */
    'table' => 'data_migrations',

    /*
    |--------------------------------------------------------------------------
    | Default Chunk Size
    |--------------------------------------------------------------------------
    |
    | Not used: each migration sets its own chunk size with its $chunkSize
    | property (1000 by default).
    |
    */
    'chunk_size' => 1000,

    /*
    |--------------------------------------------------------------------------
    | Default Timeout
    |--------------------------------------------------------------------------
    |
    | Maximum execution time in seconds for a single data migration, checked
    | by the chunk helpers before each unit of work.
    | Set to 0 for unlimited. Individual migrations can override this.
    |
    */
    'timeout' => 0,

    /*
    |--------------------------------------------------------------------------
    | Transaction Mode
    |--------------------------------------------------------------------------
    |
    | Whether to wrap migrations in a database transaction by default.
    | Options: 'auto', 'always', 'never'
    | - auto: Use transaction unless migration explicitly disables it
    | - always: Always use transaction (may fail for large datasets)
    | - never: Never use transaction
    |
    */
    'transaction' => 'auto',

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Configure logging for data migrations.
    |
    */
    'logging' => [
        'enabled' => true,
        'channel' => env('DATA_MIGRATIONS_LOG_CHANNEL', 'stack'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Safety Checks
    |--------------------------------------------------------------------------
    |
    | Safety features to prevent accidental data loss.
    |
    */
    'safety' => [
        // Require --force flag in production
        'require_force_in_production' => true,

        // Maximum rows that can be affected without confirmation
        'confirm_threshold' => 10000,

        // Back the database up before migrations declaring $affectedTables, and
        // do not run them when it fails (requires spatie/laravel-backup)
        'auto_backup' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Concurrency Lock
    |--------------------------------------------------------------------------
    |
    | data:migrate, data:rollback and data:fresh share a single cache lock
    | when run with --isolated. Set "enabled" to true to take the lock even
    | without the option. "store" names the cache store holding the lock
    | (null uses the default store) and "ttl" is the number of seconds after
    | which a lock left behind by a killed process expires.
    |
    */
    'lock' => [
        'enabled' => false,
        'store' => null,
        'ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Run After Schema Migrations
    |--------------------------------------------------------------------------
    |
    | When enabled, "data:migrate --force" runs automatically once "migrate",
    | "migrate:fresh" or "migrate:refresh" completes successfully (not with
    | --pretend). This also applies when those commands are run through
    | Artisan::call(), for example by RefreshDatabase in tests.
    |
    */
    'run_after_migrate' => false,
];
