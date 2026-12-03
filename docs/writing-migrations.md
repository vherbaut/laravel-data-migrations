[← README](../README.md)

# Writing Data Migrations

### Migration Properties

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$description` | `string` | `''` | Human-readable description of what this migration does |
| `$affectedTables` | `array` | `[]` | List of tables this migration modifies (for documentation/backup) |
| `$withinTransaction` | `bool` | `true` | Whether to wrap the migration in a database transaction |
| `$chunkSize` | `int` | `1000` | Default chunk size for chunked operations |
| `$chunkColumn` | `string` | `'id'` | Key column used by `chunk()`, `chunkLazy()` and `chunkUpdate()` to paginate |
| `$idempotent` | `bool` | `false` | Whether this migration is safe to run multiple times |
| `$connection` | `?string` | `null` | Database connection to use (null = default) |
| `$timeout` | `?int` | `0` | Maximum execution time in seconds (0 = use config, null = unlimited) |

### Basic Migration

```php
return new class extends DataMigration
{
    protected string $description = 'Deactivate users who haven\'t logged in for a year';

    protected array $affectedTables = ['users'];

    public function up(): void
    {
        $affected = DB::table('users')
            ->where('status', 'active')
            ->where('last_login_at', '<', now()->subYear())
            ->update(['status' => 'inactive']);

        $this->affected($affected);
    }
};
```

### Chunked Migration (Large Datasets)

For large datasets, use chunked processing to avoid memory issues and long-running transactions:

```php
return new class extends DataMigration
{
    protected string $description = 'Recalculate order totals';

    protected array $affectedTables = ['orders'];

    protected int $chunkSize = 500;

    protected bool $withinTransaction = false; // Important for large datasets

    public function up(): void
    {
        $total = $this->getEstimatedRows();
        $this->startProgress($total, "Processing {$total} orders...");

        $this->chunk('orders', function ($order) {
            $newTotal = DB::table('order_items')
                ->where('order_id', $order->id)
                ->sum('price');

            DB::table('orders')
                ->where('id', $order->id)
                ->update(['total' => $newTotal]);

            $this->affected();
        });

        $this->finishProgress();
    }

    public function getEstimatedRows(): ?int
    {
        return DB::table('orders')->count();
    }
};
```

### Idempotent Migration

Migrations that are safe to run multiple times:

```php
return new class extends DataMigration
{
    protected string $description = 'Normalize email addresses to lowercase';

    protected bool $idempotent = true;

    public function up(): void
    {
        // Only process records that haven't been normalized
        DB::table('users')
            ->whereRaw('email != LOWER(email)')
            ->cursor()
            ->each(function ($user) {
                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['email' => strtolower($user->email)]);

                $this->affected();
            });
    }
};
```

### Reversible Migration

Implement `down()` to enable rollback:

```php
return new class extends DataMigration
{
    protected string $description = 'Flag old orders as archived';

    protected array $affectedTables = ['orders'];

    public function up(): void
    {
        $affected = DB::table('orders')
            ->where('status', 'shipped')
            ->where('shipped_at', '<', '2025-01-01')
            ->update(['status' => 'archived']);

        $this->affected($affected);
    }

    public function down(): void
    {
        // Only the rows up() may have touched
        DB::table('orders')
            ->where('status', 'archived')
            ->where('shipped_at', '<', '2025-01-01')
            ->update(['status' => 'shipped']);
    }
};
```

`down()` runs on today's data, not on the data of that day. Only write a `down()` when you can tell which rows `up()` changed and restore their exact value. A rounded calculation (`price * 1.1` then `price / 1.1`) or a `truncate()` is not a rollback.

> **Note:** Generated migrations do not declare `down()`. A migration without `down()` is skipped by `data:rollback`. Do not add an empty `down()` method: it would mark the migration as rolled back without reverting any data.

### Using a Specific Database Connection

```php
return new class extends DataMigration
{
    protected ?string $connection = 'tenant';

    public function up(): void
    {
        $this->db()->table('settings')->update(['migrated' => true]);
    }
};
```

### Setting Execution Timeout

```php
return new class extends DataMigration
{
    protected ?int $timeout = 3600; // 1 hour maximum

    public function up(): void
    {
        $this->chunk('orders', fn ($order) => $this->process($order));
    }
};
```

The limit is checked by `chunk()`, `chunkLazy()` and `chunkUpdate()` before each unit of work. See [Timeout](safety.md#timeout-protection).

## Available Methods

### Database Access

```php
// Get the configured database connection
$this->db()->table('users')->get();
```

### Progress Tracking

```php
// Start a progress bar
$this->startProgress(1000, 'Processing records...');

// Increment by 1
$this->incrementProgress();

// Increment by N
$this->addProgress(10);

// Set absolute progress
$this->setProgress(500);

// Finish and clear the progress bar
$this->finishProgress();

// Get current percentage
$percentage = $this->getProgressPercentage();
```

### Chunk Processing

```php
// Process records one at a time, paginated by key (chunkById under the hood)
$processed = $this->chunk('table_name', function ($record) {
    // Process each record
    // Progress is automatically incremented
});

// Memory-efficient lazy iteration (lazyById under the hood)
$processed = $this->chunkLazy('table_name', function ($record) {
    // Process each record
});

// Mass update in chunks (for UPDATE queries)
$affected = $this->chunkUpdate(
    'table_name',
    ['status' => 'processed'],
    function ($query) {
        $query->where('status', 'pending');
    }
);

// Optional chunk size and key column (defaults: $chunkSize and $chunkColumn)
$processed = $this->chunk('legacy_table', fn ($record) => $this->process($record), 500, 'legacy_id');
```

All three helpers walk the table by key, so the key column must be unique and the callback must not change it. `chunkUpdate()` selects the keys of the next matching rows, then updates that key range: every row is visited once and the loop ends even when the update leaves the rows matching the predicate. Wrap `OR` conditions in a closure inside the callback, as with `chunkById()`.

The rows updated by `chunkUpdate()` are recorded as affected rows as long as the migration never calls `affected()`. Once it does, only its own count is kept.

### Row Counting

```php
// Increment affected rows by 1
$this->affected();

// Increment by a specific amount
$this->affected(100);

// Get total affected rows (used in logging)
$count = $this->getRowsAffected();
```

### Console Output

```php
// Info message (console only)
$this->info('Processing complete!');

// Warning message
$this->warn('Some records were skipped.');

// Error message
$this->error('Failed to process record.');

// Log message (to configured log channel + console)
$this->log('Migration completed successfully.');
$this->log('An error occurred.', 'error');
```

### Dry Run Information

Override `dryRun()` to provide detailed information during `--dry-run`:

```php
public function dryRun(): array
{
    return [
        'description' => $this->getDescription(),
        'affected_tables' => $this->affectedTables,
        'estimated_rows' => $this->getEstimatedRows(),
        'reversible' => $this->isReversible(),
        'idempotent' => $this->idempotent,
        'uses_transaction' => $this->withinTransaction,
    ];
}
```

## Best Practices

### General Guidelines

1. **Always test in staging first**. Run the migration on a copy of the data. `--dry-run` lists what is about to run, not the changes
2. **Keep migrations focused**. One logical change per migration
3. **Document with `$description`**. Future you will thank you
4. **Set `$affectedTables`**. Enables auto-backup and documentation

### For Large Datasets

1. **Disable transactions**. Set `$withinTransaction = false` to prevent lock timeouts
2. **Use chunks**. Process records in batches to avoid memory exhaustion
3. **Implement `getEstimatedRows()`**. Enables progress tracking and confirmation prompts
4. **Use `chunkLazy()`**. More memory-efficient than `chunk()` for very large datasets

### For Safety

1. **Make migrations idempotent**. Safe to re-run if interrupted
2. **Implement `down()` when possible**. Enables rollback
3. **Use row counting**. Call `$this->affected()` for accurate logging
4. **Enable auto-backup**. For critical data transformations

### For Debugging

1. **Use `$this->log()`**. Logs to file and console
2. **Run with `-v` flag**. See stack traces on errors
3. **Check `data:status`**. View migration history and failures
