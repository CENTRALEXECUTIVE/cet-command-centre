<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CalendarEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** CET-FC1A88 (9 Dec 2026): customer changed the luggage; the page said 2, the driver offer said 3. */
class OfferLuggageMatchesBookingTest extends TestCase
{
    use RefreshDatabase;

    private function booking(array $meta): Booking
    {
        $b = Booking::factory()->create(['meta' => $meta, 'pickup_at' => now()->addDays(5)]);
        CalendarEvent::create(['booking_id' => $b->id, 'title' => 'x', 'start_at' => $b->pickup_at, 'end_at' => $b->pickup_at->copy()->addHour(),
            'timezone' => 'Europe/London', 'description' => "📑 Booking Confirmation\n• Luggage: 3 Suitcases + 3 Hand Luggage\n• Passengers: 2"]);

        return $b->fresh();
    }

    public function test_an_edited_booking_offers_its_own_luggage(): void
    {
        $b = $this->booking(['suitcases' => 2, 'hand_luggage' => 2, 'edited_fields' => ['luggage']]);
        $this->assertStringContainsString('🧳 2 Suitcases + 2 Hand Luggage', $b->driverOfferMessage());
        $this->assertStringNotContainsString('3 Suitcases', $b->driverOfferMessage());
    }

    public function test_an_unedited_booking_keeps_the_calendar_wording(): void
    {
        $b = $this->booking(['suitcases' => 3, 'hand_luggage' => 3]);
        $this->assertStringContainsString('🧳 3 Suitcases + 3 Hand Luggage', $b->driverOfferMessage());
    }
}
