<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Multi-car jobs (directors, 9 Dec 2026): luggage can be split per car like
 * passengers, and every car's pay is set automatically to the standard share
 * (fare split across the cars, then 90%), editable per car.
 */
class ExtraCarSplitAndPayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
    }

    private function booking(array $attrs = []): Booking
    {
        return Booking::factory()
            ->forVehicleType(VehicleType::where('slug', 'v-class')->first() ?? VehicleType::first())
            ->create(array_merge([
                'customer_id' => Customer::factory()->create(['name' => 'Group Party'])->id,
                'pickup_at' => now()->addDay(),
                'passengers' => 10,
                'quoted_price' => 400,
                'final_price' => 400,
                'status' => BookingStatus::Allocated->value,
                'meta' => ['suitcases' => 6, 'hand_luggage' => 4],
            ], $attrs));
    }

    public function test_extra_car_gets_automatic_pay_and_lead_moves_to_one_cars_share(): void
    {
        $admin = User::factory()->admin()->create();
        $b = $this->booking();
        $b->applyDefaultDriverPay();
        $this->assertSame(360.0, $b->fresh()->driverPay()); // single car: 90% of £400

        $this->actingAs($admin)->post(route('bookings.extra-drivers.add', $b), ['name' => 'Sam Jones'])->assertRedirect();
        $b->refresh();
        $t = $b->extraDrivers()[0]['token'];

        $this->assertSame(180.0, $b->extraDriverPay($t)); // £400 / 2 × 90%
        $this->assertSame(180.0, $b->driverPay());        // lead follows to one car's share
    }

    public function test_hand_typed_car_pay_is_never_changed_automatically(): void
    {
        $admin = User::factory()->admin()->create();
        $b = $this->booking();
        $this->actingAs($admin)->post(route('bookings.extra-drivers.add', $b), ['name' => 'Car2']);
        $t = $b->fresh()->extraDrivers()[0]['token'];
        $this->actingAs($admin)->post(route('bookings.extra-drivers.payroll', $b), ['token' => $t, 'action' => 'set', 'amount' => '150'])->assertRedirect();

        // A third car is added: the auto pays re-split, the typed £150 stays.
        $this->actingAs($admin)->post(route('bookings.extra-drivers.add', $b), ['name' => 'Car3']);
        $b->refresh();
        $t3 = $b->extraDrivers()[1]['token'];
        $this->assertSame(150.0, $b->extraDriverPay($t));
        $this->assertSame(120.0, $b->extraDriverPay($t3)); // £400 / 3 × 90%
    }

    public function test_luggage_splits_per_car_and_lead_takes_the_rest(): void
    {
        $admin = User::factory()->admin()->create();
        $b = $this->booking();
        $this->actingAs($admin)->post(route('bookings.extra-drivers.add', $b), ['name' => 'Car2', 'passengers' => '4', 'suitcases' => '2', 'hand' => '1'])->assertRedirect();
        $b->refresh();
        $t = $b->extraDrivers()[0]['token'];

        $this->assertSame([2, 1], $b->extraDriverLuggage($t));
        $this->assertSame([4, 3], $b->leadCarLuggage()); // 6−2, 4−1

        $this->get(route('driver.car', $t))->assertOk()->assertSee('2 suitcases · 1 hand luggage in your car')->assertSee('Collect nothing');

        // Office edits the car's luggage on the booking page.
        $this->actingAs($admin)->post(route('bookings.extra-drivers.passengers', $b), ['token' => $t, 'passengers' => '4', 'suitcases' => '3', 'hand' => '0'])->assertRedirect();
        $b->refresh();
        $this->assertSame([3, 0], $b->extraDriverLuggage($t));
        $this->assertSame([3, 4], $b->leadCarLuggage());

        // Lead set by hand wins, and the lead's own link shows it.
        $this->actingAs($admin)->post(route('bookings.extra-drivers.passengers', $b), ['token' => 'lead', 'passengers' => '', 'suitcases' => '1', 'hand' => '2'])->assertRedirect();
        $b->refresh();
        $this->assertSame([1, 2], $b->leadCarLuggage());
        $this->get(route('driver.link', $b->driverLinkToken()))->assertOk()->assertSee('1 suitcase · 2 hand luggage in your car');
    }

    public function test_booking_page_shows_the_lead_car_box_readably(): void
    {
        $admin = User::factory()->admin()->create();
        $b = $this->booking();
        $this->actingAs($admin)->post(route('bookings.extra-drivers.add', $b), ['name' => 'Car2']);
        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()
            ->assertSee("What's in this lead car", false)
            ->assertDontSee('background:var(--panel,#f7f7f9)', false);
    }
}
