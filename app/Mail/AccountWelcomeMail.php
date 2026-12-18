<?php

namespace App\Mail;

use App\Models\CorporateAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Welcome, here's your account" (directors, 18 Dec 2026): account number, how to book on
 * account, how billing works, where to see bookings and invoices, and our terms. Sent only
 * when the office presses the button or ticks the box. Never automatic.
 */
class AccountWelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CorporateAccount $account, public ?string $contactName = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Welcome to your Central Executive Transfers business account');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-welcome', with: [
            'account' => $this->account,
            'first' => trim(explode(' ', trim((string) $this->contactName))[0] ?? ''),
            'bookUrl' => url('/widget/book'),
            'accountUrl' => url('/my-account'),
            'terms' => config('cet.links.terms'),
            'cancellation' => config('cet.links.cancellation'),
            'phone' => config('cet.company.phone', '0114 399 8242'),
            'email' => config('cet.company.email', 'admin@centralexecutivetransfers.co.uk'),
        ]);
    }
}
