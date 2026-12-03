# Laravel Data Migrations

> **[Lire en Français](README-FR.md)**

[![Latest Version on Packagist](https://img.shields.io/packagist/v/vherbaut/laravel-data-migrations.svg?style=flat-square)](https://packagist.org/packages/vherbaut/laravel-data-migrations)
[![Tests](https://img.shields.io/github/actions/workflow/status/vherbaut/laravel-data-migrations/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/vherbaut/laravel-data-migrations/actions/workflows/tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/vherbaut/laravel-data-migrations.svg?style=flat-square)](https://packagist.org/packages/vherbaut/laravel-data-migrations)
[![License](https://img.shields.io/packagist/l/vherbaut/laravel-data-migrations.svg?style=flat-square)](LICENSE)

**Data migrations for Laravel that you can roll back.** Change production data from versioned files, run once per environment, tracked and reversible like your schema migrations.

![data:migrate, data:status and data:rollback in a terminal](art/demo.svg)

## Why

You add `first_name` and `last_name`, and 5,000 users still only have a `full_name`. The usual options:

- **A schema migration.** It mixes structure and data, and it replays in every test run.
- **A one-off Artisan command.** Somebody has to remember to run it, once, on each server.
- **Manual SQL in production.** No review, no trace, no way back.

A data migration is a file in your repository. It is reviewed with the code, runs on deployment, records its rows and duration, and reverts with `data:rollback` when it declares a `down()`.

## Installation

```bash
composer require vherbaut/laravel-data-migrations
php artisan migrate
```

Requires PHP 8.2 or higher and Laravel 10, 11, 12 or 13. The test suite runs on SQLite, MySQL and PostgreSQL.

## Quick Start

```bash
php artisan make:data-migration split_user_names --table=users
```

Fill in the file created in `database/data-migrations`:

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

Run it, check it, revert it:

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

On deployment, right after the schema migrations:

```bash
php artisan migrate --force
php artisan data:migrate --force --isolated
```

## What You Get

- **Rollback.** By batch, by step or by batch number, for the migrations declaring `down()`.
- **Transactions.** On by default, off per migration for large tables.
- **Large tables.** `chunk()`, `chunkLazy()` and `chunkUpdate()` walk the table by key, with a progress bar.
- **Guard rails.** Confirmation in production and above a row threshold, shared lock, optional backup that aborts the migration when it fails.
- **Interrupted runs block.** A migration killed halfway is never taken for done: the next run fails until you decide.
- **Tests.** Run one migration in your test suite with `InteractsWithDataMigrations`, or fake the migrator with `DataMigrations::fake()`.
- **Events and JSON status** for notifications, audit and CI.

## When Not to Use It

- **Tables too large for one deployment step.** Migrations run in the foreground and an interrupted one starts over. Use a resumable, queued package.
- **Tasks that do not change data** (cache warm-up, API calls). A deployment operations package fits better.
- **Development data.** Use [seeders](docs/vs-seeders.md).
- **A preview of the changes.** `--dry-run` lists the pending migrations and their metadata, it does not compute a diff.

## Alternatives

According to the README of each package in December 2026. "Not documented" does not mean absent: check before choosing.

| | This package | [One-Time Operations](https://github.com/TimoKoerber/laravel-one-time-operations) | [Operations](https://github.com/DirectoryTree/Operations) | [Laravel Backfill](https://github.com/kstmostofa/laravel-backfill) |
|---|---|---|---|---|
| Rollback | `down()` | Not documented | No | Not documented |
| Queued execution | No | Yes | Through a job | Yes |
| Resume after an interruption | No, starts over | Not documented | Manual checkpoints | Yes |
| Dry run with real diffs | No | Not documented | Not documented | Yes |
| Web dashboard | No | Not documented | Not documented | Yes |

## Documentation

- [Commands](docs/commands.md): every command and option, retries
- [Writing data migrations](docs/writing-migrations.md): properties, helpers, best practices
- [Examples](docs/examples.md): phone numbers, backfill, GDPR, encryption, schema changes
- [Safety](docs/safety.md): production, backup, timeout, lock, interruptions
- [Testing](docs/testing.md): test your migrations, fake the migrator
- [Configuration](docs/configuration.md) and [running after `migrate`](docs/configuration.md#running-data-migrations-after-schema-migrations)
- [Events and facade](docs/events.md)

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) and [CHANGELOG.md](CHANGELOG.md). Report a vulnerability to vincenth.lzh@gmail.com rather than in the issue tracker.

## License

The MIT License (MIT). See [LICENSE](LICENSE).
