<?php

namespace Tests\Feature\Marketplace;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMarketplaceData;
use Tests\TestCase;

/**
 * Base class for marketplace feature tests (PostgreSQL only: triggers and partial indexes).
 *
 * The "must be a PostgreSQL test database" guard lives in Tests\TestCase so it protects every
 * RefreshDatabase test, not only these.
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
}
