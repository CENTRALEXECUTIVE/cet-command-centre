<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\ProxyEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaudeMaskingBookingReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_per_booking_masking_report_is_key_locked_and_number_free(): void
    {
        $super = User::factory()->admin()->create(['is_super_admin' => true]);
        $this->actingAs($super)->post(route('claude-access.generate'));
        $key = session('claude_new_key');
        auth()->logout();

        $c = Customer::factory()->create(['phone' => '+447896582970']);
        $b = Booking::factory()->create(['customer_id' => $c->id, 'external_reference' => 'PVFK8T', 'pickup_at' => now()]);
        ProxyEvent::create(['booking_id' => null, 'event_type' => 'Voice', 'payload' => ['inboundParticipantIdentifier' => '+447896582970', 'outOfSessionCallback' => 'true'], 'occurred_at' => now()]);

        $this->getJson(route('claude.report.masking', ['ref' => 'PVFK8T']))->assertNotFound();
        $res = $this->getJson(route('claude.report.masking', ['ref' => 'PVFK8T']), ['Authorization' => 'Bearer '.$key])->assertOk();

        $this->assertSame('…970', $res->json('customer_contact'));
        $this->assertCount(1, $res->json('unmatched_events_around_pickup'));
        $this->assertStringNotContainsString('7896582970', $res->getContent());
    }
}
