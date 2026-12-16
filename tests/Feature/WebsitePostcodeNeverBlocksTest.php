<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Directors, 3 Dec 2026: a Doncaster → Stansted customer gave up at "add the pickup postcode". */
class WebsitePostcodeNeverBlocksTest extends TestCase
{
    use RefreshDatabase;

    private function book(): \Illuminate\Testing\TestResponse
    {
        $this->seed(VehicleTypeSeeder::class);

        return $this->post(route('widget.book.store'), [
            'pickup_address' => '2, Hollywell Drive, Doncaster, UK', 'pickup_postcode' => '',
            'destination_address' => 'Stansted Airport London (STN), Bassingbourn Road, Stansted, UK', 'destination_postcode' => 'CM24 1QW',
            'pickup_at' => now()->addDays(8)->setTime(6, 0)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'passengers' => 3,
            'customer_name' => 'Pat Example', 'customer_email' => 'pat@example.com', 'customer_phone' => '07700900888',
            'payment_method' => 'card', 'vat_invoice' => '0',
        ]);
    }

    public function test_the_postcode_is_looked_up_from_the_address(): void
    {
        config(['services.google_maps.key' => 'test-key']);
        Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => [['address_components' => [
            ['long_name' => 'DN4 6UN', 'types' => ['postal_code']]]]]])]);

        $this->book()->assertOk()->assertSessionHasNoErrors();
        $b = Booking::firstWhere('source', 'web');
        $this->assertNotNull($b);
        $this->assertStringContainsString('DN4 6UN', (string) $b->pickup_address.' '.$b->pickup_postcode);
        $this->assertStringNotContainsString('Pickup postcode missing', implode(' ', $b->meta['passed_through'] ?? []));
    }

    public function test_no_postcode_found_still_saves_and_flags_it(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ZERO_RESULTS', 'results' => []])]);

        $this->book()->assertOk()->assertSessionHasNoErrors();
        $b = Booking::firstWhere('source', 'web');
        $this->assertNotNull($b, 'a missing postcode never loses the booking');
        $this->assertStringContainsString('Pickup postcode missing', implode(' ', $b->meta['passed_through'] ?? []));
    }

    public function test_the_form_no_longer_stops_on_a_missing_postcode(): void
    {
        $this->get(route('widget.book'))->assertOk()
            ->assertDontSee("showErr(1, 'Please add the pickup postcode", false)
            ->assertSee('placeholder="Postcode"', false);
    }
}
