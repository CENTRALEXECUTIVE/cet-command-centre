<?php

namespace Tests\Feature;

use App\Models\Prospect;
use App\Models\ProspectActivity;
use App\Services\Outreach\OutreachBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Directors, 18 Dec 2026: partner chauffeur firms have brought no work, so far fewer emails go to them. */
class OutreachFewerPartnersTest extends TestCase
{
    use RefreshDatabase;

    private function prospect(array $a = []): Prospect
    {
        static $n = 0;
        $n++;

        return Prospect::create($a + [
            'company' => 'Firm '.$n, 'town' => 'Sheffield', 'contact_email' => "f{$n}@example.test",
            'email_subject' => 'Executive travel', 'email_body' => "Dear [Name],\n\nHello.\n\nKind regards,",
            'status' => 'new', 'fit_score' => 3,
        ]);
    }

    public function test_no_partner_top_up_when_businesses_run_out(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 08:00')); // Monday
        config(['outreach.batch.daily_limit' => 10, 'outreach.batch.max_new_partners' => 1]);
        foreach (range(1, 6) as $i) {
            $this->prospect(['segment' => 'Chauffeur company', 'fit_score' => 5]);
        }
        $this->prospect(['segment' => 'Law']);
        $this->prospect(['segment' => 'Accountancy']);

        $batch = app(OutreachBatch::class)->candidates();
        $this->assertSame(2, $batch->reject->isPartner()->count());
        $this->assertSame(1, $batch->filter->isPartner()->count(), 'a short batch, not one padded with chauffeur firms');
    }

    public function test_weekly_cap_on_new_partner_emails(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 08:00')); // Wednesday
        config(['outreach.batch.partner_weekly_limit' => 2, 'outreach.batch.max_new_partners' => 1]);
        foreach (range(1, 2) as $i) {
            $sent = $this->prospect(['segment' => 'Airport transfer platform', 'status' => 'emailed']);
            ProspectActivity::create(['prospect_id' => $sent->id, 'type' => 'emailed',
                'body' => OutreachBatch::SENT_PREFIX.' (first email, approved by Abdi). Next follow-up due Mon.']);
        }
        $this->prospect(['segment' => 'Chauffeur company', 'fit_score' => 5]);
        $this->prospect(['segment' => 'Law']);

        $batch = app(OutreachBatch::class)->candidates();
        $this->assertSame(0, $batch->filter->isPartner()->count(), 'two partners already this week');
        $this->assertSame(1, $batch->count());

        $this->travelTo(Carbon::parse('2026-12-28 08:00')); // next Monday: allowed again
        $this->assertSame(1, app(OutreachBatch::class)->candidates()->filter->isPartner()->count());
    }

    public function test_partners_get_one_follow_up_then_are_offered_to_close(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 08:00'));
        $partner = $this->prospect(['segment' => 'Chauffeur company', 'status' => 'follow_up_1', 'next_action_at' => '2026-12-18']);
        $firstFollowUp = $this->prospect(['segment' => 'Chauffeur company', 'status' => 'emailed', 'next_action_at' => '2026-12-18']);
        $business = $this->prospect(['segment' => 'Law', 'status' => 'follow_up_1', 'next_action_at' => '2026-12-18']);

        $ids = app(OutreachBatch::class)->candidates()->pluck('id');
        $this->assertNotContains($partner->id, $ids, 'no second follow-up to a partner');
        $this->assertContains($firstFollowUp->id, $ids, 'partners still get one follow-up');
        $this->assertContains($business->id, $ids, 'businesses keep both follow-ups');

        $this->assertTrue($partner->fresh()->suggestCloseNoReply());
        $this->assertFalse($business->fresh()->suggestCloseNoReply());
    }
}
