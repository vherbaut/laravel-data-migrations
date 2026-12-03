[← README](../README.md)

# Safety Features

### Production Protection

By default, running migrations in production requires the `--force` flag:

```bash
# This will prompt for confirmation in production
php artisan data:migrate

# This will run without prompting
php artisan data:migrate --force
```

### Row Count Confirmation

When a migration estimates it will affect more rows than `confirm_threshold`, you'll be prompted:

```
Estimated rows to be affected: 150,000
This exceeds the confirmation threshold of 10,000 rows.
Do you wish to continue? (yes/no) [no]:
```

Skip with `--no-confirm` or `--force`:

```bash
php artisan data:migrate --no-confirm
```

### Auto Backup

Enable automatic database backup before migrations (requires [spatie/laravel-backup](https://github.com/spatie/laravel-backup)):

```bash
composer require spatie/laravel-backup
```

```php
// config/data-migrations.php
'safety' => [
    'auto_backup' => true,
],
```

The backup runs before each migration declaring `$affectedTables`. It covers every database configured in spatie/laravel-backup, not only these tables. When it fails, or when the package is missing, the migration does not run and is recorded as `failed`.

### Timeout Protection

Prevent runaway migrations with timeout limits:

```php
// config/data-migrations.php
'timeout' => 300, // 5 minutes global limit

// Or per-migration
protected ?int $timeout = 600; // 10 minutes for this migration
```

The `chunk()`, `chunkLazy()` and `chunkUpdate()` helpers check the elapsed time before each row or batch and throw a `TimeoutException`. Inside a transaction, the changes are rolled back and the migration is recorded as `failed`, so the next run starts it again. Without a transaction, the rows already processed stay modified: the migration stays `running` and is only run again with `--retry-interrupted`. A single SQL query is not interrupted: use the limits of your database server for that.

As a last resort, `set_time_limit()` stops the process one minute after the limit. On Linux, PHP does not count the time spent waiting for the database there.

### Interrupted Migrations

A migration whose process was killed, or which timed out outside a transaction, stays `running`. `data:migrate` fails, without running anything, until you pass `--retry-interrupted`. See [Retrying interrupted migrations](commands.md#retrying-interrupted-migrations).

### Concurrency Lock

Two `data:migrate` processes started at the same time would both try to insert the same tracking record. Pass `--isolated` to `data:migrate`, `data:rollback` or `data:fresh` to take a cache lock first, exactly like `php artisan migrate --isolated`:

```bash
# Skips the run (exit code 0) when another data migration command holds the lock
php artisan data:migrate --isolated

# Same, but exits with code 12 instead of 0 when the lock is held
php artisan data:migrate --isolated=12
```

The three commands share one lock named `data-migrations`, so `data:rollback --isolated` also waits for a running `data:migrate --isolated`. `data:fresh --isolated` keeps the lock while it runs `data:migrate` internally. The lock lives in the cache store given by `lock.store` (the default store when `null`) and expires after `lock.ttl` seconds if the process is killed. Set `lock.enabled` to `true` to take the lock without passing the option:

```php
// config/data-migrations.php
'lock' => [
    'enabled' => true,
    'store' => 'redis',
    'ttl' => 7200,
],
