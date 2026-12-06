<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Services\Reporting\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The VAT report lists every VAT invoice in a period with net / VAT / gross and
 * whether the VAT has been received — the figures for the VAT return.
 */
class VatReportTest extends TestCase
{
    use RefreshDatabase;

    private function vatBooking(float $net, bool $vatPaid, string $when): Booking
    {
        $b = Booking::factory()->create(['quoted_price' => $net, 'pickup_at' => \Carbon\Carbon::parse($when)]);
        $meta = ['vat_invoice_requested' => true];
        if ($vatPaid) {
            $meta['vat_paid'] = true;
        }
        $b->forceFill(['meta' => $meta])->save();

        return $b->fresh();
    }

    public function test_vat_is_the_vat_inside_the_money_received(): void
    {
        // £180 net → £36 VAT → £216 gross (directors, 6 Dec 2026).
        $full = $this->vatBooking(180, false, now()->subDays(6)->toDateTimeString());
        $full->payments()->create(['method' => 'card', 'amount' => 216, 'status' => 'paid', 'paid_at' => now()]);
        // Paid only the net £180 (no VAT added) and the job is settled: VAT comes out of it.
        $short = $this->vatBooking(180, false, now()->subDays(5)->toDateTimeString());
        $short->payments()->create(['method' => 'card', 'amount' => 180, 'status' => 'paid', 'paid_at' => now()]);
        $short->forceFill(['payment_status' => 'paid'])->save();
        // Nothing paid yet.
        $this->vatBooking(180, false, now()->subDays(3)->toDateTimeString());
        // A non-VAT booking in range is ignored.
        Booking::factory()->create(['quoted_price' => 100, 'pickup_at' => now()->subDays(2)]);

        $data = app(ReportService::class)->vatInvoices(now()->subMonth(), now());
        $rows = $data['rows']->keyBy('id');

        $this->assertSame(3, $data['count']);
        $this->assertSame('paid', $rows[$full->id]['status']);
        $this->assertEqualsWithDelta(36.0, $rows[$full->id]['vat_due'], 0.01);
        $this->assertSame('paid_no_vat', $rows[$short->id]['status']);
        $this->assertEqualsWithDelta(30.0, $rows[$short->id]['vat_due'], 0.01);   // £180 / 6
        $this->assertEqualsWithDelta(36.0, $rows[$short->id]['absorbed'], 0.01);
        $this->assertEqualsWithDelta(0.0, $rows[$short->id]['vat_outstanding'], 0.01);
        $this->assertEqualsWithDelta(396.0, $data['received'], 0.01);
        $this->assertEqualsWithDelta(66.0, $data['vat_received'], 0.01);           // £396 / 6
        $this->assertEqualsWithDelta(36.0, $data['vat_outstanding'], 0.01);        // only the unpaid job
    }

    public function test_the_page_and_csv_render_for_an_admin(): void
    {
        $this->vatBooking(180, false, now()->subDay()->toDateTimeString());
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('reports.vat'))->assertOk()->assertSee('VAT report');
        $this->actingAs($admin)->get(route('reports.vat', ['csv' => 1]))
            ->assertOk()
            ->assertDownload();
    }

    public function test_non_admins_cannot_open_it(): void
    {
        $this->actingAs(User::factory()->driver()->create())
            ->get(route('reports.vat'))->assertForbidden();
    }
}
