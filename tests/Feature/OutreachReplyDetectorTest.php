<?php

namespace Tests\Feature;

use App\Models\Prospect;
use App\Models\User;
use App\Services\Inbox\GraphMailClient;
use App\Services\Outreach\OutreachReplyDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 30 Nov 2026: UKIFS and Derbyshire replied from personal addresses and stayed "Emailed". */
class OutreachReplyDetectorTest extends TestCase
{
    use RefreshDatabase;

    private function inbox(array $messages): void
    {
        config(['services.microsoft_graph.mailbox' => 'admin@centralexecutivetransfers.co.uk']);
        $this->app->instance(GraphMailClient::class, new class($messages) extends GraphMailClient {
            public function __construct(private array $m) {}

            public function fetchRecent(int $days = 30, int $limit = 1000): array
            {
                return $this->m;
            }
        });
    }

    private function prospect(string $company, string $email, string $status = 'emailed'): Prospect
    {
        return Prospect::create(['company' => $company, 'segment' => 'Test', 'contact_email' => $email, 'status' => $status,
            'last_contacted_at' => now()->subDays(6), 'next_action_at' => now()->addDay()]);
    }

    public function test_a_reply_from_anyone_at_the_company_domain_marks_it_replied(): void
    {
        User::factory()->admin()->create(['is_super_admin' => true]);
        $ukifs = $this->prospect('UK Industrial Fusion Solutions', 'info@ukifs.uk');
        $other = $this->prospect('Someone Else', 'hello@else.co.uk');
        $this->inbox([['id' => '1', 'subject' => 'RE: Transport for the STEP programme', 'body' => 'Sounds great', 'from' => 'katy.jarvis-morgan@ukifs.uk',
            'from_name' => 'Katy', 'received' => now()->subDays(3)->toIso8601String()]]);

        $r = app(OutreachReplyDetector::class)->scan();

        $this->assertSame(1, $r['replies']);
        $this->assertSame('replied', $ukifs->fresh()->status);
        $this->assertNotNull($ukifs->fresh()->replied_at);
        $this->assertSame('emailed', $other->fresh()->status);
        $this->assertDatabaseHas('watchdog_events', ['event_type' => 'outreach_reply']);
    }

    public function test_a_free_webmail_domain_never_ties_strangers_together(): void
    {
        $p = $this->prospect('Small Firm', 'owner@gmail.com');
        $this->inbox([['id' => '1', 'subject' => 'Hello', 'body' => 'x', 'from' => 'random.person@gmail.com', 'from_name' => null, 'received' => now()->toIso8601String()]]);
        app(OutreachReplyDetector::class)->scan();
        $this->assertSame('emailed', $p->fresh()->status);

        $this->inbox([['id' => '2', 'subject' => 'Re: travel', 'body' => 'yes', 'from' => 'owner@gmail.com', 'from_name' => null, 'received' => now()->toIso8601String()]]);
        app(OutreachReplyDetector::class)->scan();
        $this->assertSame('replied', $p->fresh()->status, 'the exact address still counts');
    }

    public function test_our_own_emails_and_closed_prospects_are_ignored(): void
    {
        $closed = $this->prospect('Closed Ltd', 'a@closed.co.uk', 'not_interested');
        $p = $this->prospect('Open Ltd', 'a@open.co.uk');
        $this->inbox([
            ['id' => '1', 'subject' => 'Re: x', 'body' => 'x', 'from' => 'admin@centralexecutivetransfers.co.uk', 'from_name' => null, 'received' => now()->toIso8601String()],
            ['id' => '2', 'subject' => 'Re: x', 'body' => 'x', 'from' => 'b@closed.co.uk', 'from_name' => null, 'received' => now()->toIso8601String()],
        ]);
        app(OutreachReplyDetector::class)->scan();
        $this->assertSame('not_interested', $closed->fresh()->status);
        $this->assertSame('emailed', $p->fresh()->status);
    }

    public function test_a_bounce_is_logged_on_the_prospect(): void
    {
        $p = $this->prospect('Transferz', 'transfercompanies@transferz.com');
        $this->inbox([['id' => '1', 'subject' => 'Undeliverable: Supplier partner', 'body' => 'Delivery has failed to these recipients: transfercompanies@transferz.com',
            'from' => 'postmaster@transferz.com', 'from_name' => null, 'received' => now()->toIso8601String()]]);
        $r = app(OutreachReplyDetector::class)->scan();
        $this->assertSame(1, $r['bounces']);
        $this->assertTrue($p->activities()->where('body', 'like', '%bounced%')->exists());
        $this->assertSame('emailed', $p->fresh()->status, 'a bounce is not a reply');
    }
}
