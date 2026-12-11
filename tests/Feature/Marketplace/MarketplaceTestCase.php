<?php

namespace Tests\Feature\Marketplace;

use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\CreatesMarketplaceData;
use Tests\TestCase;

/**
 * Base class for marketplace feature tests (PostgreSQL only: triggers and partial indexes).
 */
abstract class MarketplaceTestCase extends TestCase
{
    use CreatesMarketplaceData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite(); // no built assets needed to render Inertia pages in tests
    }

    /**
     * RefreshDatabase wipes the whole database. Refuse to run against anything that does not look like a test DB,
     * so a missing phpunit.xml change can never erase your development data.
     */
    protected function beforeRefreshingDatabase(): void
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection !== 'pgsql' || ! str_contains(strtolower($database), 'test')) {
            throw new RuntimeException("Refusing to refresh database '{$database}' on '{$connection}'. Point phpunit.xml at PostgreSQL and a database whose name contains 'test' (see docs/SETUP_WINDOWS.md).");
        }
    }
}
