<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 11 Dec 2026: a booker's page counted only jobs filed under her own record (19), not
 * the ones she booked for colleagues, which sit on the passenger's record.
 */
class CustomerBookedForOthersTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_page_counts_and_lists_jobs_booked_for_others(): void
    {
        $booker = Customer::create(['name' => 'Jane Booker', 'email' => 'jbooker@example.com']);
        $colleague = Customer::create(['name' => 'Tom Traveller', 'email' => 'tom@example.com']);
        $other = Customer::create(['name' => 'Amy Other', 'email' => 'amy@example.com']);

        Booking::factory()->create(['customer_id' => $booker->id, 'status' => 'complete', 'pickup_at' => now()->subMonths(2)]);
        Booking::factory()->create(['customer_id' => $booker->id, 'status' => 'complete', 'pickup_at' => now()->subMonth()]);
        // Booked by Jane for Tom: by booker name (ETO import) and by booker email (website).
        $byName = Booking::factory()->create(['customer_id' => $colleague->id, 'status' => 'complete',
            'pickup_at' => now()->subWeeks(3), 'meta' => ['booker_name' => 'Jane  Booker', 'lead_name' => 'Tom Traveller']]);
        $byEmail = Booking::factory()->create(['customer_id' => $colleague->id, 'status' => 'allocated',
            'pickup_at' => now()->addWeek(), 'meta' => ['booked_by' => 'Someone', 'booker_email' => 'JBooker@example.com']]);
        // Cancelled: listed, not counted. Another Jane-ish booker: not matched.
        $cancelled = Booking::factory()->create(['customer_id' => $colleague->id, 'status' => 'cancelled',
            'pickup_at' => now()->subWeek(), 'meta' => ['booked_by' => 'Jane Booker']]);
        $notHers = Booking::factory()->create(['customer_id' => $other->id, 'status' => 'complete',
            'pickup_at' => now()->subWeek(), 'meta' => ['booked_by' => 'Jane Bookerton']]);

        // ETO keeps the company in front of the booker, and the email parser uses customer_email.
        $etoStyle = Booking::factory()->create(['customer_id' => $colleague->id, 'status' => 'cancelled',
            'pickup_at' => now()->subDays(3), 'meta' => ['booker_name' => 'ACME UK - Jane Booker']]);
        $parserStyle = Booking::factory()->create(['customer_id' => $colleague->id, 'status' => 'cancelled',
            'pickup_at' => now()->subDays(2), 'meta' => ['customer_email' => 'jbooker@example.com']]);

        $found = $booker->bookedForOthers()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$byName->id, $byEmail->id, $cancelled->id, $etoStyle->id, $parserStyle->id], $found);
        $this->assertNotContains($notHers->id, $found);
        $this->assertSame([], $colleague->bookedForOthers()->all());

        // Trips = her own 2 + the 2 live ones she booked for Tom (cancelled not counted).
        $facts = collect($booker->adminFacts())->keyBy(0);
        $this->assertSame('4 — returning customer', $facts['Trips'][1]);
        $this->assertArrayNotHasKey('Booked for others', $facts->all());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('customers.show', $booker))
            ->assertOk()
            ->assertDontSee('Booked for others')
            ->assertSee('for Tom Traveller')
            ->assertSee($byName->reference)
            ->assertSee($byEmail->reference)
            ->assertDontSee($notHers->reference);
    }
}
