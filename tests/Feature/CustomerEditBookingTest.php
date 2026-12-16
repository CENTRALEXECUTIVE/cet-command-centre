<?php

namespace Tests\Feature;

use App\Http\Controllers\Widget\CustomerAccountController;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\WatchdogEvent;
use App\Services\CustomerRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerEditBookingTest extends TestCase
{
    use RefreshDatabase;

    private function trip(): array
    {
        $this->seed();
        $exec = \App\Models\VehicleType::where('slug', 'executive')->value('id') ?? \App\Models\VehicleType::value('id');
        $c = Customer::create(['name' => 'Claire Green', 'email' => 'claire@example.com']);
        $out = Booking::factory()->create(['customer_id' => $c->id, 'pickup_at' => now()->addDays(4)->setTime(9, 0),
            'pickup_address' => 'Sheffield S9 1DZ', 'destination_address' => 'Manchester Airport M90 1QX', 'passengers' => 1, 'quoted_price' => 105, 'vehicle_type_id' => $exec]);
        $ret = Booking::factory()->create(['customer_id' => $c->id, 'pickup_at' => now()->addDays(6)->setTime(15, 30),
            'pickup_address' => 'Manchester Airport M90 1QX', 'destination_address' => 'Sheffield S9 1DZ', 'passengers' => 1, 'quoted_price' => 105,
            'is_return_leg' => true, 'linked_booking_id' => $out->id, 'vehicle_type_id' => $out->vehicle_type_id]);
        $out->forceFill(['linked_booking_id' => $ret->id])->save();

        return [$c, $out->fresh(), $ret->fresh()];
    }

    public function test_customer_edits_trip_office_sees_changes_and_nothing_changes_until_applied(): void
    {
        Mail::fake();
        [$c, $out, $ret] = $this->trip();
        $session = [CustomerAccountController::SESSION_KEY => $c->id];

        // The return leg opens the whole trip, filled in.
        $this->withSession($session)->get(route('widget.account.edit', $ret))->assertOk()
            ->assertSee('Return journey')->assertSee('Manchester Airport M90 1QX');

        $tz = config('app.timezone');
        $this->withSession($session)->post(route('widget.account.edit.save', $ret), [
            'pickup_at' => $out->pickup_at->copy()->timezone($tz)->format('Y-m-d\TH:i'),
            'pickup_address' => 'Sheffield S9 1DZ', 'destination_address' => 'Manchester Airport M90 1QX',
            'passengers' => 1, 'suitcases' => $out->displaySuitcases(), 'hand_luggage' => $out->displayHandLuggage(),
            'return_pickup_at' => $ret->pickup_at->copy()->timezone($tz)->format('Y-m-d\TH:i'),
            'return_pickup_address' => 'Manchester Airport M90 1QX', 'return_destination_address' => 'Sheffield S9 1DZ',
            'return_via_stops' => ['Radisson Blu Hotel, Manchester Airport'],
            'return_passengers' => 2, 'return_suitcases' => 0, 'return_hand_luggage' => 4,
            'vehicle_type_id' => $out->vehicle_type_id,
            'note' => 'My colleague Guillaume joins on the return',
        ])->assertRedirect(route('widget.account'));

        $out->refresh();
        $ret->refresh();
        $this->assertSame([], $ret->viaStops(), 'nothing changed on the booking');
        $p = app(CustomerRequests::class)->proposal($out);
        $this->assertSame(['Radisson Blu Hotel, Manchester Airport'], $p['values']['return_via_stops']);
        $this->assertSame(2, $p['values']['return_passengers']);
        // Their current price + only the stop (£10), never a fresh re-price of the trip.
        $this->assertEqualsWithDelta((float) $p['was'] + 10, (float) $p['estimate'], 0.01);
        $this->assertTrue(WatchdogEvent::where('event_type', 'customer_request')->where('severity', 'critical')->exists());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('bookings.show', $out))
            ->assertSee('The customer edited the booking')->assertSee('Return: Stops')
            ->assertSee('Radisson Blu Hotel, Manchester Airport')->assertSee('My colleague Guillaume joins on the return')
            ->assertSee('Review &amp; apply changes', false);

        // Review & apply fills the office form with their changes.
        $this->actingAs($admin)->get(route('bookings.edit', ['booking' => $out, 'customer_change' => 1]))
            ->assertOk()->assertSee('apply_customer_change', false)->assertSee('Radisson Blu Hotel, Manchester Airport')
            // Their £210 + the £10 stop, on the return leg.
            ->assertSee('name="quoted_price" value="220.00"', false)
            ->assertSee('value="115.00" placeholder="live quote"', false);

        // Handled clears it.
        app(CustomerRequests::class)->markHandled($out, $admin);
        $this->assertNull(app(CustomerRequests::class)->proposal($out->fresh()));
    }

    public function test_cannot_edit_someone_elses_booking(): void
    {
        [, $out] = $this->trip();
        $other = Customer::create(['name' => 'Someone Else', 'email' => 'x@example.com']);
        $this->withSession([CustomerAccountController::SESSION_KEY => $other->id])
            ->get(route('widget.account.edit', $out))->assertForbidden();
    }

    public function test_no_change_and_no_note_is_refused_politely(): void
    {
        [$c, $out] = $this->trip();
        $out->forceFill(['linked_booking_id' => null])->save();
        Booking::where('is_return_leg', true)->delete();
        $tz = config('app.timezone');
        $this->withSession([CustomerAccountController::SESSION_KEY => $c->id])->post(route('widget.account.edit.save', $out), [
            'pickup_at' => $out->pickup_at->copy()->timezone($tz)->format('Y-m-d\TH:i'),
            'pickup_address' => $out->pickup_address, 'destination_address' => $out->destination_address,
            'passengers' => 1, 'suitcases' => $out->displaySuitcases(), 'hand_luggage' => $out->displayHandLuggage(),
            'vehicle_type_id' => $out->vehicle_type_id,
        ])->assertSessionHas('account_error');
        $this->assertNull(app(CustomerRequests::class)->proposal($out->fresh()));
    }
}
