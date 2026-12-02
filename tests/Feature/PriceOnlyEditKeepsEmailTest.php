<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 2 Dec 2026 (CET-34EEF9): a website booking made for someone else, with
 * the booker's email; the office changed ONLY the price on Edit and the email vanished.
 * Replays the real Edit page: every field exactly as the form shows it, price changed.
 */
class PriceOnlyEditKeepsEmailTest extends TestCase
{
    use RefreshDatabase;

    /** Every field the Edit form would submit, read from its HTML. */
    private function formFields(string $html): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xp = new \DOMXPath($dom);
        $form = null;
        foreach ($xp->query('//form') as $f) {
            if (str_contains((string) $f->getAttribute('action'), '/bookings/') && $xp->query('.//input[@name="_method"][@value="PUT"]', $f)->length) {
                $form = $f;
                break;
            }
        }
        $this->assertNotNull($form, 'edit form found');
        $out = [];
        foreach ($xp->query('.//input|.//select|.//textarea', $form) as $el) {
            $name = $el->getAttribute('name');
            if ($name === '' || $el->hasAttribute('disabled')) {
                continue;
            }
            $type = strtolower($el->getAttribute('type'));
            if (in_array($type, ['checkbox', 'radio'], true) && ! $el->hasAttribute('checked')) {
                continue;
            }
            if ($el->nodeName === 'select') {
                $sel = $xp->query('.//option[@selected]', $el)->item(0) ?? $xp->query('.//option', $el)->item(0);
                $val = $sel ? $sel->getAttribute('value') : '';
            } elseif ($el->nodeName === 'textarea') {
                $val = $el->textContent;
            } else {
                $val = $el->getAttribute('value');
            }
            if (str_ends_with($name, '[]')) {
                $out[substr($name, 0, -2)][] = $val;
            } else {
                $out[$name] = $val;
            }
        }

        return $out;
    }

    public function test_changing_only_the_price_keeps_the_bookers_email(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Langar Hall, Church Lane, Langar, Nottingham NG13 9HG', 'pickup_postcode' => 'NG13 9HG',
            'destination_address' => 'Sofitel London Heathrow, TW6 2GD',
            'pickup_at' => now()->addDays(7)->setTime(20, 0)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'passengers' => 1,
            'suitcases' => 1, 'hand_luggage' => 1, 'payment_method' => 'card',
            'customer_first_name' => 'Marty', 'customer_surname' => 'Neese', 'customer_name' => 'Marty Neese',
            'customer_phone' => '+16723373681', 'customer_email' => 'oscar.example@ballard.example',
            'booking_for_other' => 1, 'lead_passenger_name' => 'Ralph Robinett', 'lead_passenger_phone' => '+17373007310',
        ])->assertOk();
        $b = Booking::firstWhere('source', 'web');
        $this->assertSame('oscar.example@ballard.example', $b->customer->email);

        $admin = User::factory()->admin()->create();
        $html = $this->actingAs($admin)->get(route('bookings.edit', $b))->assertOk()->getContent();
        $fields = $this->formFields($html);
        $fields['quoted_price'] = '320.00';

        $this->actingAs($admin)->put(route('bookings.update', $b), $fields)->assertSessionHasNoErrors()->assertRedirect();

        $b = $b->fresh();
        $this->assertSame('oscar.example@ballard.example', $b->customer?->email, 'email kept after a price-only edit');
        $this->assertSame('Marty Neese', $b->customer?->name);
        $this->assertEqualsWithDelta(320.0, (float) ($b->final_price ?? $b->quoted_price), 0.01);
    }
}
