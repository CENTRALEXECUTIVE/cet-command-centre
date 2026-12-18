<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\VehicleType;
use App\Services\Payments\InvoicePdf;
use App\Services\Payments\InvoiceService;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Directors, 18 Dec 2026: account invoice in the booking-invoice style, with our bank and a titled card link. */
class AccountInvoiceLookAndPayLinkTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(): Invoice
    {
        $this->seed(VehicleTypeSeeder::class);
        $acc = CorporateAccount::create(['name' => 'Accent Wire Ltd', 'slug' => 'accent', 'account_code' => 'ACC59582', 'billing_email' => 's@example.com',
            'billing_address' => 'Oxspring', 'payment_terms_days' => 7, 'is_active' => true]);
        $c = Customer::create(['name' => 'Steve', 'email' => 's@example.com']);
        Booking::create(['reference' => 'CET-L1', 'customer_id' => $c->id, 'corporate_account_id' => $acc->id, 'vehicle_type_id' => VehicleType::first()->id,
            'pickup_address' => 'MAN T2', 'destination_address' => 'Oxspring', 'pickup_at' => '2027-01-08 09:40', 'passengers' => 1,
            'status' => 'complete', 'payment_method' => 'account', 'payment_status' => 'pending', 'quoted_price' => 165]);
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-02-01 06:00'));

        return app(InvoiceService::class)->generateForAccount($acc, Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31 23:59:59'));
    }

    public function test_a_titled_card_link_is_made_with_the_invoice(): void
    {
        config(['services.square.access_token' => 'x', 'services.square.location_id' => 'L1']);
        Http::fake(['*' => Http::response(['payment_link' => ['url' => 'https://square.link/u/T3st']])]);
        $inv = $this->invoice();

        $this->assertSame('https://square.link/u/T3st', $inv->fresh()->payment_link);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'payment-links')
            && data_get($r->data(), 'order.line_items.0.name') === 'Invoice '.$inv->invoice_number.' · Account ACC59582 · 01 Feb 2027'
            && data_get($r->data(), 'order.line_items.0.base_price_money.amount') === 19800
            && data_get($r->data(), 'order.reference_id') === 'COVER-ACCINV-'.$inv->invoice_number);
    }

    public function test_no_square_means_no_link_and_the_invoice_still_goes(): void
    {
        $inv = $this->invoice();
        $this->assertNull($inv->fresh()->payment_link);
        $this->assertSame('issued', $inv->fresh()->status);
    }

    public function test_the_pdf_carries_the_bank_details_and_link(): void
    {
        config(['services.square.access_token' => 'x', 'services.square.location_id' => 'L1']);
        Http::fake(['*' => Http::response(['payment_link' => ['url' => 'https://square.link/u/T3st']])]);
        $inv = $this->invoice();
        $html = view('pdf.invoice', ['invoice' => $inv->fresh()->load('corporateAccount', 'items.booking'), 'logo' => null, 'fontDir' => base_path('resources/fonts'),
            'company' => \App\Support\InvoiceProfile::company(), 'bank' => config('cet.account_bank'), 'footerNote' => ''])->render();
        foreach (['Central Executive Transfers LTD', '04-06-05', '25560929', 'https://square.link/u/T3st', 'ACC59582', 'Amount due', 'Bill to'] as $s) {
            $this->assertStringContainsString($s, $html);
        }
        $this->assertStringStartsWith('%PDF', app(InvoicePdf::class)->render($inv->fresh()));
    }

    public function test_paying_the_card_link_marks_the_invoice_paid(): void
    {
        $inv = $this->invoice();
        $ref = new \ReflectionMethod(\App\Http\Controllers\WebhookController::class, 'settleCoverByReference');
        $ref->setAccessible(true);
        $this->assertTrue($ref->invoke(app(\App\Http\Controllers\WebhookController::class), 'ACCINV-'.$inv->invoice_number, 'square'));
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame('paid', Booking::firstWhere('reference', 'CET-L1')->payment_status);
    }
}
