<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Support\What3Words;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** what3words in the exact-address box (10 Dec 2026): free link only, never sent to Google/Waze. */
class What3WordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_finds_links_and_strips_a_what3words_address(): void
    {
        $a = '///Filled.Count.Soap, Rose Cottage, Long Lane, Sheffield S6 9ZZ';
        $this->assertSame('filled.count.soap', What3Words::find($a));
        $this->assertSame('https://w3w.co/filled.count.soap', What3Words::url($a));
        $this->assertSame('Rose Cottage, Long Lane, Sheffield S6 9ZZ', What3Words::strip($a));
        $this->assertNull(What3Words::find('9 Harney Close, Sheffield S9 5BW'));
    }

    public function test_driver_sheet_shows_the_spot_and_waze_gets_a_clean_address(): void
    {
        $b = Booking::factory()->create(['pickup_address' => '///filled.count.soap, Rose Cottage, Long Lane, Sheffield S6 9ZZ', 'destination_address' => 'Heathrow Airport T5']);
        $this->assertSame('https://w3w.co/filled.count.soap', $b->what3wordsUrl('pickup'));
        $this->assertStringNotContainsString('filled', $b->wazeUrl('pickup'));
        $this->assertStringNotContainsString('filled', $b->mapsUrl('pickup'));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()->assertSee('https://w3w.co/filled.count.soap', false);
    }
}
