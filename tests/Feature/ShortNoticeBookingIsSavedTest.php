<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\WatchdogEvent;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 18 Dec 2026: a website booking inside the 8-hour notice window was refused
 * and lost. Now it's saved with every detail as a request, no card taken, the office gets
 * an urgent "call them now" alert and the customer is told we'll contact them.
 */
class ShortNoticeBookingIsSavedTest extends TestCase
{
    use RefreshDatabase;

    private function base(array $o = []): array
    {
        return array_merge([
            'pickup_address' => 'Hallam Towers, Fulwood Road, Sheffield', 'pickup_postcode' => 'S10 3AZ',
            'destination_address' => 'Rotherham S60 5WG', 'destination_postcode' => 'S60 5WG',
            'pickup_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'passengers' => 1,
            'suitcases' => 0, 'hand_luggage' => 0,
            'customer_first_name' => 'Sam', 'customer_surname' => 'Short',
            'customer_phone' => '07700900321', 'customer_email' => 'sam@example.com', 'payment_method' => 'card',
        ], $o);
    }

    public function test_a_short_notice_booking_is_saved_as_a_request_and_the_office_is_alerted(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        User::factory()->admin()->create();
        $res = $this->post(route('widget.book.store'), $this->base())->assertSessionHasNoErrors()->assertOk();

        $b = Booking::latest('id')->first();
        $this->assertNotNull($b, 'saved, never refused');
        $this->assertTrue((bool) ($b->meta['short_notice'] ?? false));
        $this->assertSame('Sam Short', $b->customer->name);
        $res->assertSee('our office will contact you shortly to confirm')->assertDontSee('Pay now');
        $this->assertTrue(WatchdogEvent::where('booking_id', $b->id)->where('title', 'like', '%SHORT NOTICE%')->where('severity', 'critical')->exists());
    }

    public function test_a_normal_booking_is_unchanged(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $this->post(route('widget.book.store'), $this->base(['pickup_at' => now()->addDays(5)->format('Y-m-d\TH:i')]))->assertSessionHasNoErrors();
        $this->assertEmpty(Booking::latest('id')->first()->meta['short_notice'] ?? null);
    }

    public function test_a_time_already_passed_is_sent_back_with_a_clear_message(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $this->post(route('widget.book.store'), $this->base(['pickup_at' => now()->subHours(2)->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors(['pickup_at' => 'That pickup time has already passed. Please check the date and the time (hour and minutes) and try again.']);
        $this->assertSame(0, Booking::count());
    }

    public function test_the_book_page_saves_short_notice_too(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $payload = [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Manchester Airport M90 1QX',
            'pickup_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'passengers' => 1,
            'customer_first_name' => 'Jo', 'customer_surname' => 'Smith', 'customer_phone' => '07700900123', 'customer_email' => 'jo@example.com',
        ];
        $this->post(route('public.book.store'), $payload)->assertRedirect(route('public.book.thanks'));
        $b = Booking::latest('id')->first();
        $this->assertTrue((bool) ($b->meta['short_notice'] ?? false));
        $this->assertTrue(WatchdogEvent::where('booking_id', $b->id)->where('title', 'like', '%SHORT NOTICE%')->exists());
        $this->get(route('public.book.thanks'))->assertSee('our office will', false)->assertSee('contact you shortly', false);

        $this->post(route('public.book.store'), array_merge($payload, ['pickup_at' => now()->subHour()->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('pickup_at');
        $this->assertSame(1, Booking::count());
    }
}
