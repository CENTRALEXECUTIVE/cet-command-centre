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

    public function test_vat_is_owed_on_everything_that_landed_in_the_ltd(): void
    {
        // VAT customer, £180 net → £216 gross, paid in full by card.
        $full = $this->vatBooking(180, false, now()->subDays(6)->toDateTimeString());
        $full->payments()->create(['method' => 'card', 'amount' => 216, 'status' => 'paid', 'paid_at' => now()]);
        // VAT customer who paid only £180 and the job is settled: VAT comes out of it.
        $short = $this->vatBooking(180, false, now()->subDays(5)->toDateTimeString());
        $short->payments()->create(['method' => 'card', 'amount' => 180, 'status' => 'paid', 'paid_at' => now()]);
        $short->forceFill(['payment_status' => 'paid'])->save();
        // VAT customer, nothing paid yet.
        $this->vatBooking(180, false, now()->subDays(4)->toDateTimeString());
        // Non-VAT customer who paid the Ltd £120 by card: VAT inside it is owed too.
        $plain = Booking::factory()->create(['quoted_price' => 120, 'pickup_at' => now()->subDays(3)]);
        $plain->payments()->create(['method' => 'card', 'amount' => 120, 'status' => 'paid', 'paid_at' => now()]);
        // NOT counted: paid to the PVT LTD (Stripe), paid in cash to the driver, paid from account credit.
        $pvt = Booking::factory()->create(['quoted_price' => 90, 'pickup_at' => now()->subDays(3), 'payment_status' => 'paid',
            'meta' => ['square_payment' => ['id' => 'cs_1', 'amount' => 90, 'entity' => 'chauffeurs', 'history' => [['id' => 'cs_1', 'amount' => 90, 'entity' => 'chauffeurs']]]]]);
        $cash = Booking::factory()->create(['quoted_price' => 70, 'pickup_at' => now()->subDays(2), 'payment_method' => 'cash']);
        $cash->payments()->create(['method' => 'cash', 'amount' => 70, 'status' => 'paid', 'paid_at' => now()]);
        $credit = Booking::factory()->create(['quoted_price' => 50, 'pickup_at' => now()->subDays(2)]);
        $credit->payments()->create(['method' => 'account', 'amount' => 50, 'status' => 'paid', 'paid_at' => now(), 'meta' => ['credit' => true]]);

        // Booked BEFORE the period (journey inside it): not on this report.
        $early = Booking::factory()->create(['quoted_price' => 100, 'pickup_at' => now()->subDays(2)]);
        $early->payments()->create(['method' => 'card', 'amount' => 100, 'status' => 'paid', 'paid_at' => now()]);
        $early->forceFill(['created_at' => now()->subMonths(3)])->save();

        $data = app(ReportService::class)->vatInvoices(now()->subMonth(), now());
        $rows = $data['rows']->keyBy('id');

        $this->assertArrayNotHasKey($early->id, $rows->all());
        $this->assertSame('paid', $rows[$full->id]['status']);
        $this->assertEqualsWithDelta(36.0, $rows[$full->id]['vat_due'], 0.01);
        $this->assertSame('paid_no_vat', $rows[$short->id]['status']);
        $this->assertEqualsWithDelta(30.0, $rows[$short->id]['vat_due'], 0.01);
        $this->assertSame('no_vat_invoice', $rows[$plain->id]['status']);
        $this->assertEqualsWithDelta(20.0, $rows[$plain->id]['vat_due'], 0.01);   // £120 / 6
        $this->assertArrayNotHasKey($pvt->id, $rows->all());
        $this->assertArrayNotHasKey($cash->id, $rows->all());
        $this->assertArrayNotHasKey($credit->id, $rows->all());
        $this->assertEqualsWithDelta(516.0, $data['received'], 0.01);             // 216 + 180 + 120
        $this->assertEqualsWithDelta(86.0, $data['vat_received'], 0.01);          // 516 / 6
        $this->assertEqualsWithDelta(36.0, $data['vat_outstanding'], 0.01);       // the unpaid VAT invoice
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
