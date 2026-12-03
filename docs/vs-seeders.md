[← README](../README.md)

# Data Migrations vs Seeders

A common question: *"Why not just use Laravel Seeders?"*

Seeders and Data Migrations serve **fundamentally different purposes**:

| Aspect | Seeders | Data Migrations |
|--------|---------|-----------------|
| **Purpose** | Populate dev/test data | Transform production data |
| **Environment** | Development, testing | Production, staging |
| **Tracking** | None, can run multiple times | Versioned, runs once per environment |
| **Rollback** | Not supported | For migrations declaring `down()` |
| **History** | No record of execution | Complete audit trail (when, rows affected, duration) |
| **Team sync** | Manual coordination | Automatic, like schema migrations |
| **Progress** | No feedback | Progress bars, row counts |
| **Safety** | No safeguards | Dry-run, confirmations, backups* |

_*Backup feature requires [spatie/laravel-backup](https://github.com/spatie/laravel-backup)_

### When to use Seeders

```php
// Seeders: Populate test data for development
class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->count(100)->create();  // Creates fake users
    }
}
```

Use seeders when you need to:
- Generate fake data for local development
- Reset your database to a known state
- Create test fixtures

### When to use Data Migrations

```php
// Data Migrations: Transform real production data
return new class extends DataMigration
{
    protected string $description = 'Migrate legacy status values to new enum';

    public function up(): void
    {
        // Transforms existing production data
        $affected = DB::table('orders')
            ->where('status', 'pending_payment')
            ->update(['status' => 'awaiting_payment']);

        $this->affected($affected);
    }

    public function down(): void
    {
        DB::table('orders')
            ->where('status', 'awaiting_payment')
            ->update(['status' => 'pending_payment']);
    }
};
```

Use data migrations when you need to:
- Transform existing production data
- Backfill new columns with calculated values
- Normalize or clean up legacy data
- Migrate data between schema changes
- Ensure all team members/environments apply the same data changes

### The Problem with Using Seeders for Data Transformations

```php
// DON'T DO THIS: using seeders for production data changes
class FixUserEmailsSeeder extends Seeder
{
    public function run(): void
    {
        // Problems:
        // 1. No tracking: might run twice and corrupt data
        // 2. No rollback if something goes wrong
        // 3. No audit trail: when was this run?
        // 4. Team members don't know if they need to run it
        // 5. No progress feedback on large datasets
        DB::table('users')->update([
            'email' => DB::raw('LOWER(email)')
        ]);
    }
}
```

**Data Migrations solve all these problems** by treating data changes with the same rigor as schema changes.
