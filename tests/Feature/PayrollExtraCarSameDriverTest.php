<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 13 Dec 2026: Majid's Car 2 job (typed "Majid" on the extra car) showed
 * on its own payroll card instead of on Majid Ali's card. An extra car is matched to
 * the driver by phone first, so it folds into their normal card.
 */
class PayrollExtraCarSameDriverTest extends TestCase
{
    use RefreshDatabase;

    public function test_extra_car_typed_with_a_short_name_lands_on_the_drivers_own_card(): void
    {
        $admin = User::factory()->admin()->create();
        $majid = User::factory()->driver()->create(['name' => 'Majid Ali', 'phone' => '07700 900111']);
        $c = Customer::factory()->create();

        Booking::factory()->create([
            'customer_id' => $c->id, 'driver_id' => $majid->id, 'pickup_at' => now()->startOfMonth()->addDays(2)->setTime(10, 30),
            'quoted_price' => 95, 'status' => BookingStatus::Complete->value,
            'meta' => ['payroll' => ['pay' => 95]],
        ]);
        Booking::factory()->create([
            'customer_id' => $c->id, 'pickup_at' => now()->startOfMonth()->addDays(5)->setTime(20, 0),
            'quoted_price' => 660, 'status' => BookingStatus::Complete->value,
            'meta' => ['extra_drivers' => [['token' => 'car2', 'name' => 'Majid', 'phone' => '+44 7700 900111', 'pay' => 297]]],
        ]);

        $drivers = $this->actingAs($admin)->get(route('payroll.index', [
            'from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString(),
        ]))->assertOk()->viewData('drivers');

        $names = collect($drivers)->pluck('name')->all();
        $this->assertNotContains('Majid', $names, 'no separate card for the extra car');
        $card = collect($drivers)->firstWhere('name', 'Majid Ali');
        $this->assertNotNull($card);
        $this->assertCount(1, $card['car_jobs']);
        $this->assertEqualsWithDelta(297 + (float) collect($card['jobs'])->sum(fn ($b) => $b->driverPay()), $card['pay'], 0.01);
    }

    public function test_extra_car_without_a_phone_still_matches_the_full_name(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->driver()->create(['name' => 'Sam Jones', 'phone' => '07700 900222']);
        Booking::factory()->create([
            'customer_id' => Customer::factory()->create()->id, 'pickup_at' => now()->startOfMonth()->addDays(3),
            'quoted_price' => 400, 'status' => BookingStatus::Complete->value,
            'meta' => ['extra_drivers' => [['token' => 'c2', 'name' => 'Sam Jones', 'pay' => 180]]],
        ]);

        $drivers = $this->actingAs($admin)->get(route('payroll.index', [
            'from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString(),
        ]))->viewData('drivers');

        $this->assertSame(['Sam Jones'], collect($drivers)->pluck('name')->unique()->values()->all());
    }

    public function test_mark_all_paid_also_pays_the_extra_car(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Abdi']);
        $majid = User::factory()->driver()->create(['name' => 'Majid Ali', 'phone' => '07700 900111']);
        $c = Customer::factory()->create();
        $lead = Booking::factory()->create([
            'customer_id' => $c->id, 'driver_id' => $majid->id, 'pickup_at' => now()->startOfMonth()->addDays(2)->setTime(10, 30),
            'quoted_price' => 125, 'status' => BookingStatus::Complete->value,
            'meta' => ['payroll' => ['pay' => 112.50]],
        ]);
        $multi = Booking::factory()->create([
            'customer_id' => $c->id, 'pickup_at' => now()->startOfMonth()->addDays(5)->setTime(20, 0),
            'quoted_price' => 660, 'status' => BookingStatus::Complete->value,
            'meta' => ['extra_drivers' => [['token' => 'car2', 'name' => 'Majid', 'phone' => '+44 7700 900111', 'pay' => 297]]],
        ]);
        $period = ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()];

        $this->actingAs($admin)->post(route('payroll.mark-driver-paid'), $period + ['payee' => 'Majid Ali'])->assertRedirect();

        $this->assertSame(0.0, $multi->fresh()->extraDriverPayRemaining('car2'));
        $this->assertSame(0.0, (float) $lead->fresh()->driverPayRemaining());
        $card = collect($this->actingAs($admin)->get(route('payroll.index', $period))->viewData('drivers'))->firstWhere('name', 'Majid Ali');
        $this->assertSame(0.0, (float) $card['remaining']);
    }
}
