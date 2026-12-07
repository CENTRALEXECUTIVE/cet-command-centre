<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\WatchdogEvent;
use App\Services\BookingStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 25 Nov 2026: a £105 card-link payment came in and nothing appeared on the dashboard. */
class PaymentReceivedAlertTest extends TestCase
{
    use RefreshDatabase;

    private function pay(Booking $b, string $id, float $amount): void
    {
        $b->markFarePaid($id, $amount, 'chauffeurs');
        $b->save();
        app(BookingStatusService::class)->onFarePaid($b->fresh());
    }

    public function test_a_card_payment_on_an_office_booking_alerts_the_office_once(): void
    {
        $b = Booking::factory()->create(['source' => 'office', 'payment_method' => 'card', 'quoted_price' => 105, 'final_price' => 105]);
        $this->pay($b, 'cs_test_1', 105);

        $alerts = WatchdogEvent::where('event_type', 'payment_received')->get();
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('£105.00', $alerts->first()->title);
        $this->assertSame($b->id, $alerts->first()->booking_id);

        // The same payment reported again (webhook retry, booking opened) doesn't repeat it.
        app(BookingStatusService::class)->onFarePaid($b->fresh());
        $this->assertSame(1, WatchdogEvent::where('event_type', 'payment_received')->count());
    }

    public function test_an_old_payment_never_raises_an_alert(): void
    {
        $b = Booking::factory()->create(['source' => 'office', 'payment_method' => 'card', 'quoted_price' => 80, 'final_price' => 80]);
        $this->travel(-3)->days();
        $b->markFarePaid('cs_old', 80, 'chauffeurs');
        $b->save();
        $this->travelBack();
        app(BookingStatusService::class)->onFarePaid($b->fresh());
        $this->assertSame(0, WatchdogEvent::where('event_type', 'payment_received')->count());
    }

    public function test_the_alert_names_the_booker_who_paid_not_the_passenger(): void
    {
        // CET-2B85BB, 7 Dec 2026: Claire paid for Guillaume's trip, the alert said Guillaume.
        $claire = \App\Models\Customer::create(['name' => 'Claire Green', 'email' => 'claire@jw.example']);
        $b = Booking::factory()->create(['customer_id' => $claire->id, 'source' => 'office', 'payment_method' => 'card',
            'quoted_price' => 12, 'final_price' => 12, 'meta' => ['lead_name' => 'Guillaume Woringer']]);
        $this->pay($b, 'cs_test_cg', 12);

        $alert = WatchdogEvent::where('event_type', 'payment_received')->first();
        $this->assertStringContainsString('from Claire Green', $alert->title);
        $this->assertStringContainsString('Claire Green paid £12.00', (string) $alert->body);
        $this->assertStringContainsString('(Guillaume Woringer, ', (string) $alert->body);
    }

    public function test_an_old_job_filed_under_the_passenger_names_the_booker_from_meta(): void
    {
        $g = \App\Models\Customer::create(['name' => 'Guillaume Woringer']);
        $b = Booking::factory()->create(['customer_id' => $g->id, 'source' => 'office', 'payment_method' => 'card',
            'quoted_price' => 50, 'final_price' => 50, 'meta' => ['booked_by' => 'Claire Green', 'lead_name' => 'Guillaume Woringer']]);
        $this->pay($b, 'cs_test_old', 50);

        $this->assertStringContainsString('from Claire Green', WatchdogEvent::where('event_type', 'payment_received')->first()->title);
    }
}
