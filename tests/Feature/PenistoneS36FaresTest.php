<?php

namespace Tests\Feature;

use App\Models\VehicleType;
use App\Services\Pricing\DistanceService;
use App\Services\Pricing\QuoteService;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 10 Dec 2026: S36 (Penistone, Stocksbridge, Deepcar) was in no zone, so
 * Penistone → Heathrow priced by the mile (£365 a leg). It's now on Sheffield's fixed
 * fares, +£30 to Heathrow only (Executive £320).
 */
class PenistoneS36FaresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        $d = \Mockery::mock(DistanceService::class);
        $d->shouldReceive('resolve')->andReturn(['miles' => 14.0, 'minutes' => 30, 'source' => 'google']);
        $d->shouldReceive('configured')->andReturn(true);
        $this->app->instance(DistanceService::class, $d);
    }

    private function price(string $from, string $to): ?float
    {
        $q = app(QuoteService::class)->quote($from, $to, VehicleType::where('slug', 'executive')->firstOrFail());

        return isset($q['price']) ? (float) $q['price'] : null;
    }

    public function test_penistone_to_heathrow_is_320_both_ways(): void
    {
        $this->assertSame(320.0, $this->price('Penistone, Sheffield S36 9ZZ, UK', 'Heathrow Airport Terminal 5'));
        $this->assertSame(320.0, $this->price('Heathrow Airport Terminal 5', 'Penistone, Sheffield S36 9ZZ, UK'));
    }

    public function test_other_routes_from_s36_are_sheffield_fares(): void
    {
        $this->assertSame(105.0, $this->price('Stocksbridge, Sheffield S36 1AA', 'Manchester Airport'));
        $this->assertSame(290.0, $this->price('Sheffield S10 2PB', 'Heathrow Airport'), 'Sheffield itself unchanged');
    }
}
