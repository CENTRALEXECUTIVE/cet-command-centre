<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Reporting\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Directors, 7 Dec 2026: a cover job counts in earnings only as our margin. */
class CoverJobEarningsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cover_jobs_earn_only_the_margin(): void
    {
        $normal = Booking::factory()->create(['status' => 'complete', 'final_price' => 100, 'pickup_at' => now()->subDay()]);
        $zero = Booking::factory()->create(['status' => 'complete', 'final_price' => 130, 'pickup_at' => now()->subDay(),
            'meta' => ['cover_for' => ['name' => 'Silverline Ltd', 'amount' => 130], 'payroll' => ['pay' => 130]]]);
        $margin = Booking::factory()->create(['status' => 'complete', 'final_price' => 60, 'pickup_at' => now()->subDay(),
            'meta' => ['cover_for' => ['name' => 'Silverline Ltd', 'amount' => '80'], 'payroll' => ['pay' => 60]]]);

        $this->assertSame(100.0, $normal->earnedRevenue());
        $this->assertSame(0.0, $zero->earnedRevenue());
        $this->assertSame(20.0, $margin->earnedRevenue());

        $sql = (float) Booking::whereIn('id', [$normal->id, $zero->id, $margin->id])->sum(DB::raw(Booking::revenueSql()));
        $this->assertEqualsWithDelta(120.0, $sql, 0.001);
    }
}
