<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 5 Dec 2026: Geoffrey Bowen showed "First booking" while two older records held his trips. */
class CustomerDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_person_on_three_records_is_flagged_listed_and_merged(): void
    {
        $old1 = Customer::create(['name' => 'Geoff Bowen', 'phone' => '+447756830994']);
        $old2 = Customer::create(['name' => 'Geoff Bowen', 'email' => 'geoff.bowen@hotmail.co.uk', 'phone' => '+447756830994']);
        $new = Customer::create(['name' => 'Geoffrey Bowen', 'email' => 'geoff.bowen@hotmail.co.uk', 'phone' => '07756830994']);
        $old1->forceFill(['created_at' => now()->subMonths(8)])->save();
        $stranger = Customer::create(['name' => 'Jane Smith', 'phone' => '+447756830994']); // same phone, other surname: not flagged
        foreach ([$old1, $old2, $old2, $old2] as $c) {
            Booking::factory()->create(['customer_id' => $c->id, 'status' => 'complete', 'pickup_at' => now()->subMonths(3)]);
        }
        $b = Booking::factory()->create(['customer_id' => $new->id, 'status' => 'allocated', 'pickup_at' => now()->addDay()]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()
            ->assertSee('Same person on 3 records')->assertSee('with 4 more trips');

        $page = $this->actingAs($admin)->get(route('customers.duplicates'))->assertOk();
        $page->assertSee('Geoff Bowen')->assertSee('Geoffrey Bowen')->assertDontSee('Jane Smith');

        $this->actingAs($admin)->post(route('customers.duplicates.merge'), ['keep' => $new->id, 'others' => [$old1->id, $old2->id]])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertSame(5, Booking::where('customer_id', $new->id)->count());
        $this->assertStringContainsString('merged into #'.$new->id, $old1->fresh()->name);
        $this->assertTrue($new->fresh()->created_at->lt(now()->subMonths(7)), 'customer since = first record');
        $this->assertTrue($new->fresh()->lookalikes()->isEmpty());
        $this->actingAs($admin)->get(route('bookings.show', $b))->assertSee('returning customer')->assertDontSee('Same person on');
        $this->assertNotNull($stranger->fresh()->phone);
    }
}
