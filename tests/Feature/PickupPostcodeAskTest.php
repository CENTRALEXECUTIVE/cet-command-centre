<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Directors, 3 Dec 2026: a missing pickup postcode is an office-only marker. */
class PickupPostcodeAskTest extends TestCase
{
    use RefreshDatabase;

    private function booking(array $o = []): Booking
    {
        $c = Customer::create(['name' => 'Pat Example', 'email' => 'pat@example.com', 'phone' => '07700900888']);

        return Booking::factory()->create($o + ['customer_id' => $c->id, 'reference' => 'CET-PC0001', 'status' => 'pending',
            'pickup_address' => '2, Hollywell Drive, Doncaster, UK', 'pickup_postcode' => null,
            'destination_address' => 'Stansted Airport (STN), CM24 1QW', 'pickup_at' => now()->addDays(8)->setTime(6, 0)]);
    }

    public function test_missing_postcode_shows_in_the_email_and_on_the_booking_page(): void
    {
        $b = $this->booking();
        $this->assertTrue($b->pickupPostcodeMissing());

        $html = (new BookingConfirmationMail($b->fresh()))->render();
        $this->assertStringNotContainsString('postcode needed', $html, 'nothing extra goes to the customer');
        if ($dir = getenv('CET_SHOT_DIR')) {
            file_put_contents($dir.'/pc-email.html', $html);
        }

        $page = $this->actingAs(User::factory()->admin()->create())->get(route('bookings.show', $b))->assertOk()
            ->assertSee('Pickup postcode missing')->assertDontSee('Ask for postcode')->getContent();
        if ($dir = getenv('CET_SHOT_DIR')) {
            file_put_contents($dir.'/pc-page.html', $page);
        }
    }

    public function test_nothing_shows_when_there_is_a_postcode_or_its_an_airport(): void
    {
        $this->assertFalse($this->booking(['pickup_postcode' => 'DN4 6UN'])->pickupPostcodeMissing());
        $this->assertFalse((new Booking(['pickup_address' => 'Manchester Airport (MAN) Terminal 2']))->pickupPostcodeMissing());
        $this->assertFalse((new Booking(['pickup_address' => '2 Hollywell Drive, Doncaster DN4 6UN']))->pickupPostcodeMissing());
    }
}
