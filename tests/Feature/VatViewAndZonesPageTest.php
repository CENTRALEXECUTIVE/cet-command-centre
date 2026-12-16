<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Directors, 10 Dec 2026: Ex/Inc VAT view toggle on New booking; special rules on Zones. */
class VatViewAndZonesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_booking_has_the_ex_inc_vat_toggle(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('bookings.create'))->assertOk()
            ->assertSee('data-vat-view="ex"', false)->assertSee('data-vat-view="inc"', false);
    }

    public function test_zones_page_lists_the_special_rules_including_s36(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('zones.index'))->assertOk()
            ->assertSee('Special pricing rules')->assertSee('S36 Penistone')->assertSee('+£30 to Heathrow', false);
    }
}
