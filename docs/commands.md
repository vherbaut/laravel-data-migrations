[← README](../README.md)

# Console Commands

| Command | Description |
|---------|-------------|
| `make:data-migration {name}` | Create a new data migration file |
| `data:migrate` | Run all pending data migrations |
| `data:rollback` | Rollback the last batch of migrations |
| `data:status` | Display the status of all migrations |
| `data:fresh` | Reset and re-run all data migrations |
| `data:prune` | Remove tracking records whose migration file no longer exists |

### make:data-migration

Create a new data migration file.

```bash
php artisan make:data-migration {name} [options]
```

| Option | Description |
|--------|-------------|
| `--table=` | Specify the table being migrated |
| `--chunked` | Use the chunked migration template |
| `--idempotent` | Mark the migration as idempotent |
| `--path=` | Directory where the file is created, relative to the base path unless `--realpath` |
| `--realpath` | Treat `--path` as an absolute path |

**Examples:**

```bash
# Basic migration
php artisan make:data-migration update_user_statuses

# Chunked migration for large datasets
php artisan make:data-migration process_orders --table=orders --chunked

# Idempotent migration (safe to re-run)
php artisan make:data-migration normalize_emails --idempotent
```

### data:migrate

Run pending data migrations.

```bash
php artisan data:migrate [options]
```

| Option | Description |
|--------|-------------|
| `--dry-run` | List the pending migrations with their declared metadata (description, tables, estimate, reversibility) without running them |
| `--force` | Force execution in production environment |
| `--step` | Assign a separate batch number to each migration so they can be rolled back individually |
| `--no-confirm` | Skip row count confirmation prompts |
| `--retry-interrupted` | Run again the migrations a killed process left recorded as `running` |
| `--isolated[=CODE]` | Skip the run when another data migration command holds the shared lock, optionally exiting with `CODE` (see [Concurrency Lock](safety.md#concurrency-lock)) |
| `--path=*` | Only use the data migrations found in these directories (repeatable, relative to the base path unless `--realpath`) |
| `--realpath` | Treat `--path` values as absolute paths |

#### Retrying failed or rolled back migrations

Migrations recorded as `failed` or `rolled_back` are treated as pending: the next `data:migrate` runs them again and replaces the previous record. `data:rollback` only targets `completed` (or still `running`) migrations.

#### Retrying interrupted migrations

A process killed during a migration (restart, out of memory, deployment) leaves the record as `running`. `data:migrate` cannot know whether another process is still at work: it reports these migrations and exits with code 1 without running anything, because the next ones may depend on them. Check that nothing is running anymore and what state the data is in, then run:

```bash
php artisan data:migrate --retry-interrupted
```

The migration starts over. Work already committed (outside a transaction) is not undone, so `up()` must be safe to replay. With several servers, pass `--isolated` so that a server does not fail because another one is still migrating.

### data:rollback

Rollback data migrations.

```bash
php artisan data:rollback [options]
```

| Option | Description |
|--------|-------------|
| `--step=N` | Rollback the last N migrations |
| `--batch=N` | Rollback a specific batch number |
| `--force` | Force execution in production environment |
| `--isolated[=CODE]` | Skip the run when another data migration command holds the shared lock, optionally exiting with `CODE` (see [Concurrency Lock](safety.md#concurrency-lock)) |
| `--path=*` | Only use the data migrations found in these directories (repeatable, relative to the base path unless `--realpath`) |
| `--realpath` | Treat `--path` values as absolute paths |

**Examples:**

```bash
# Rollback the last batch
php artisan data:rollback

# Rollback the last 3 migrations
php artisan data:rollback --step=3

# Rollback batch number 2
php artisan data:rollback --batch=2
```

### data:status

Display the status of all data migrations.

```bash
php artisan data:status [options]
```

| Option | Description |
|--------|-------------|
| `--pending` | Only show pending migrations |
| `--ran` | Only show completed migrations |
| `--json` | Print the list as a JSON array (one object per migration with `name`, `status`, `batch`, `rows_affected`, `duration_ms`, `ran_at`, `orphaned`) |

Records whose migration file has been deleted are listed too, flagged `(orphaned)` in the table and counted in the summary line. Remove them with `data:prune`.

### data:fresh

Reset and re-run all data migrations.

```bash
php artisan data:fresh [options]
```

| Option | Description |
|--------|-------------|
| `--force` | Force execution in production environment |
| `--isolated[=CODE]` | Skip the run when another data migration command holds the shared lock, optionally exiting with `CODE` (see [Concurrency Lock](safety.md#concurrency-lock)) |

> **Warning:** This command will delete all migration records and re-run every migration. Use with caution.

### data:prune

Delete the tracking records whose migration file no longer exists (the ones `data:status` flags as orphaned).

```bash
php artisan data:prune [options]
```

| Option | Description |
|--------|-------------|
| `--force` | Force execution in production environment |

The command refuses to run when the migrations directory contains no file at all while records exist, so a misconfigured `path` cannot wipe the table.
