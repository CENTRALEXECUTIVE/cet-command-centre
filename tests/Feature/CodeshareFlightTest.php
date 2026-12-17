<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Directors, 17 Dec 2026: DL5980 (sold by Delta, flown by Virgin as VS128) showed
 * "No flights found" on Flightradar24; easyJet Europe (EJU…) the same. The button
 * must just work: the system knows the real flight. No real API is called here.
 */
class CodeshareFlightTest extends TestCase
{
    use RefreshDatabase;

    private function flightJob(string $flight): Booking
    {
        return Booking::factory()->create([
            'flight_number' => $flight, 'status' => BookingStatus::Accepted->value, 'pickup_at' => now()->addHours(20),
        ]);
    }

    private function fakeApi(): void
    {
        Http::fake(['api.aviationstack.com/*' => Http::response(['data' => [[
            'flight_date' => now()->toDateString(),
            'flight' => ['iata' => 'DL5980', 'codeshared' => ['airline_iata' => 'vs', 'flight_iata' => 'vs128']],
        ]]], 200)]);
    }

    public function test_a_codeshare_opens_the_plane_that_actually_flies_it(): void
    {
        Setting::set('flight_api_key', 'test-key', 'string', 'integrations');
        $this->fakeApi();
        $b = $this->flightJob('DL5980');

        $this->artisan('cet:resolve-codeshares')->assertSuccessful();

        $b->refresh();
        $this->assertSame('VS128', $b->operatingFlight());
        $this->assertSame('https://www.flightradar24.com/data/flights/vs128', $b->flightRadarUrl());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'flight_iata=DL5980') && ! str_contains($r->url(), 'flight_date'));
    }

    public function test_each_flight_is_looked_up_once_and_again_only_if_the_number_changes(): void
    {
        Setting::set('flight_api_key', 'test-key', 'string', 'integrations');
        $this->fakeApi();
        $b = $this->flightJob('DL5980');

        $this->artisan('cet:resolve-codeshares');
        $this->artisan('cet:resolve-codeshares');
        Http::assertSentCount(1);

        $b->forceFill(['flight_number' => 'BA1234'])->save();
        $this->assertNull($b->fresh()->operatingFlight(), 'an old lookup never applies to a new flight number');
        $this->assertSame('https://www.flightradar24.com/data/flights/ba1234', $b->fresh()->flightRadarUrl());
    }

    public function test_nothing_is_looked_up_without_a_key(): void
    {
        Http::fake();
        $this->flightJob('DL5980');
        $this->artisan('cet:resolve-codeshares')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_the_delay_watcher_stays_off_until_switched_on(): void
    {
        Setting::set('flight_api_key', 'test-key', 'string', 'integrations');
        Http::fake();
        Booking::factory()->create(['flight_number' => 'BA1234', 'status' => BookingStatus::Accepted->value, 'pickup_at' => now()->addHours(2)]);

        $this->artisan('cet:check-flights')->expectsOutputToContain('off')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_sister_airline_codes_open_the_right_flight(): void
    {
        $this->assertSame('https://www.flightradar24.com/data/flights/ec1234', Booking::flightRadarLink('EJU1234'));
        $this->assertSame('https://www.flightradar24.com/data/flights/ds1234', Booking::flightRadarLink('EZS1234'));
        $this->assertSame('https://www.flightradar24.com/data/flights/w91234', Booking::flightRadarLink('WUK1234'));
        $this->assertSame('https://www.flightradar24.com/data/flights/u2542', Booking::flightRadarLink('EZY542'));
    }

    public function test_driver_and_office_see_flown_as(): void
    {
        $b = $this->flightJob('DL5980');
        $b->recordCodeshare('VS128');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()->assertSee('flown as')->assertSee('VS128')
            ->assertSee('flightradar24.com/data/flights/vs128', false);
        $this->get(route('driver.link', $b->driverLinkToken()))->assertOk()->assertSee('VS128');
    }

    public function test_the_key_is_saved_from_settings_and_never_shown_back(): void
    {
        $super = User::factory()->admin()->create(['is_super_admin' => true]);
        $this->actingAs($super)->put(route('settings.update'), ['flight_api_key' => 'abc123secret', 'flight_settings_form' => '1'])->assertRedirect();

        $this->assertSame('abc123secret', Setting::get('flight_api_key'));
        $this->assertSame('0', Setting::get('flight_monitoring_enabled'));
        $this->actingAs($super)->get(route('settings.index'))->assertOk()->assertDontSee('abc123secret')->assertSee('Key saved');
    }
}
