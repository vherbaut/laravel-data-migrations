<?php

declare(strict_types=1);

namespace Vherbaut\DataMigrations\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Vherbaut\DataMigrations\DataMigrationsServiceProvider;

/**
 * Base test case for package tests.
 */
abstract class TestCase extends BaseTestCase
{
    // The tests create tables: MySQL commits implicitly on DDL, which rules RefreshDatabase out.
    use DatabaseMigrations;

    /**
     * Get package providers.
     *
     * @param Application $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            DataMigrationsServiceProvider::class,
        ];
    }

    /**
     * Define environment setup.
     *
     * @param Application $app
     * @return void
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', $this->getTestConnection());

        $app['config']->set('cache.default', 'array');

        $app['config']->set('data-migrations.path', $this->getTestMigrationPath());
        $app['config']->set('data-migrations.table', 'data_migrations');
    }

    /**
     * Get the database connection, SQLite in memory unless TEST_DB_DRIVER says otherwise.
     *
     * The whole database is dropped before each test: never point TEST_DB_DATABASE to one you want to keep.
     *
     * @return array<string, mixed>
     */
    protected function getTestConnection(): array
    {
        $driver = (string) env('TEST_DB_DRIVER', 'sqlite');

        if ($driver === 'sqlite') {
            return [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ];
        }

        return [
            'driver' => $driver,
            'host' => env('TEST_DB_HOST', '127.0.0.1'),
            'port' => env('TEST_DB_PORT'),
            'database' => env('TEST_DB_DATABASE', 'data_migrations_test'),
            'username' => env('TEST_DB_USERNAME'),
            'password' => env('TEST_DB_PASSWORD'),
            'charset' => $driver === 'mysql' ? 'utf8mb4' : 'utf8',
            'prefix' => '',
        ];
    }

    /**
     * Define database migrations.
     *
     * @return void
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    /**
     * Get the test migration path.
     *
     * @return string
     */
    protected function getTestMigrationPath(): string
    {
        $path = __DIR__.'/fixtures/migrations';

        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }

        return $path;
    }

    /**
     * Clean up test fixtures.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->cleanupTestMigrations();
        $this->app?->detectEnvironment(fn (): string => 'testing');
        parent::tearDown();
    }

    /**
     * Remove test migration files.
     *
     * @return void
     */
    protected function cleanupTestMigrations(): void
    {
        $path = $this->getTestMigrationPath();

        if (is_dir($path)) {
            $files = glob($path.'/*.php');

            if ($files !== false) {
                foreach ($files as $file) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * Create a test migration file.
     *
     * @param string $name
     * @param string $content
     * @return string
     */
    protected function createTestMigration(string $name, string $content): string
    {
        $path = $this->getTestMigrationPath();
        $filename = date('Y_m_d_His').'_'.$name.'.php';
        $filepath = $path.'/'.$filename;

        file_put_contents($filepath, $content);

        return $filepath;
    }
}
