<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Runs after the application boots (so config() works) but before Laravel's database
     * traits refresh, migrate or truncate anything. Guarding here protects every test,
     * including the starter kit's own tests, not only the marketplace ones.
     */
    protected function setUpTraits(): void
    {
        if ($this->usesDatabaseTraits()) {
            $this->guardAgainstNonTestDatabase();
        }

        parent::setUpTraits();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /** @return bool Whether this test (or a parent) uses a database-destroying trait. */
    private function usesDatabaseTraits(): bool
    {
        $uses = class_uses_recursive(static::class);

        return isset($uses[RefreshDatabase::class])
            || isset($uses[DatabaseMigrations::class])
            || isset($uses[DatabaseTruncation::class]);
    }

    /**
     * A wrong phpunit.xml could wipe the development database. Refuse to touch anything
     * that is not PostgreSQL and does not look like a test database.
     */
    private function guardAgainstNonTestDatabase(): void
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection !== 'pgsql' || ! str_contains(strtolower($database), 'test')) {
            throw new RuntimeException("Refusing to modify database '{$database}' on '{$connection}'. Point phpunit.xml at PostgreSQL and a database whose name contains 'test' (see docs/SETUP_WINDOWS.md).");
        }
    }
}
