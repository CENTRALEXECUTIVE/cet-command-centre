<?php

namespace App\Services\Outreach;

use App\Models\Prospect;
use App\Services\Inbox\GraphMailClient;
use App\Services\Watchdog\AdminAlerts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Spots replies to our outreach in the inbox (directors, 30 Nov 2026). Replies were
 * only ever ticked by hand, so UKIFS and Derbyshire County Council answered from a
 * person's own address and were left "Emailed", still due automatic follow-ups.
 *
 * A message counts as a reply when it comes from the address we emailed OR from
 * anyone at the same company domain (never a free webmail domain like gmail). The
 * prospect is marked Replied (so no more automatic follow-ups), logged, and the
 * directors are told. Bounces are logged on the prospect too.
 */
class OutreachReplyDetector
{
    /** Shared webmail domains: a match on these would tie strangers together. */
    private const FREE = ['gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.co.uk', 'outlook.com', 'live.com', 'live.co.uk',
        'yahoo.com', 'yahoo.co.uk', 'icloud.com', 'me.com', 'aol.com', 'btinternet.com', 'sky.com', 'msn.com', 'gmx.com', 'protonmail.com'];

    public function __construct(private readonly GraphMailClient $mail, private readonly AdminAlerts $alerts) {}

    /** @return array{replies:int, bounces:int} */
    public function scan(int $days = 30): array
    {
        $out = ['replies' => 0, 'bounces' => 0, 'undone' => 0];
        $own = Str::lower(Str::after((string) config('services.microsoft_graph.mailbox'), '@')) ?: 'centralexecutivetransfers.co.uk';
        $out['undone'] = $this->undoAutoReplies();
        $older = [];

        // Only prospects we have actually emailed and who haven't replied or closed.
        $open = Prospect::whereIn('status', ['emailed', 'follow_up_1', 'follow_up_2'])->get();
        if ($open->isEmpty()) {
            return $out;
        }

        foreach ($this->mail->fetchRecent($days) as $m) {
            $from = Str::lower(trim((string) ($m['from'] ?? '')));
            $domain = Str::after($from, '@');
            if ($from === '' || $domain === $own || str_ends_with($domain, '.'.$own)) {
                continue;
            }

            // Bounce: "Undeliverable" from a mail server; the failed address is in the body.
            if (preg_match('/^(postmaster|mailer-daemon)@/', $from) || Str::startsWith(Str::lower((string) $m['subject']), ['undeliverable', 'delivery status notification', 'mail delivery failed'])) {
                foreach ($open as $p) {
                    if ($p->contact_email && str_contains(Str::lower((string) $m['body']), Str::lower($p->contact_email))
                        && ! $p->activities()->where('body', 'like', '%bounced%')->exists()) {
                        $p->log('note', '⚠ Email bounced: '.$p->contact_email.' does not exist. Find a new address.');
                        $p->next_action_at = null;
                        $p->save();
                        $out['bounces']++;
                    }
                }

                continue;
            }

            // Out-of-office and "thanks for contacting us" auto-responses are not replies
            // (30 Nov 2026: Vulcan Seals, Marcegaglia and Clarity were marked from these).
            if (self::isAutoReply((string) $m['subject'], (string) $m['body'])) {
                continue;
            }

            $p = $this->match($open, $from, $domain);
            if (! $p) {
                continue;
            }
            $at = ! empty($m['received']) ? Carbon::parse($m['received']) : now();
            // A message from before we first emailed them isn't a reply to us.
            $firstSent = $p->activities()->where('type', 'emailed')->min('created_at');
            if ($firstSent && $at->lt(Carbon::parse($firstSent))) {
                continue;
            }

            $was = $p->statusLabel();
            $p->status = 'replied';
            $p->replied_at = $at;
            $p->next_action_at = Carbon::today()->toDateString(); // answer them today
            $p->save();
            $p->log('status', $was.' → Replied · reply spotted in the inbox from '.$from.' ("'.Str::limit((string) $m['subject'], 80).'")');
            // A fresh reply gets its own alert; older ones found on a look-back get one summary.
            if ($at->gt(now()->subDay())) {
                $this->alerts->notifyDirectors('outreach_reply', '💬 Outreach reply: '.$p->company,
                    ($m['from_name'] ?: $from).' replied: "'.Str::limit((string) $m['subject'], 80).'". Automatic follow-ups stopped. Reply from Outreach.', 'info');
            } else {
                $older[] = $p->company;
            }
            $open = $open->reject(fn ($o) => $o->id === $p->id)->values();
            $out['replies']++;
        }

        if ($older) {
            $this->alerts->notifyDirectors('outreach_reply', '💬 '.count($older).' earlier outreach '.Str::plural('reply', count($older)).' found',
                'Marked as Replied (follow-ups stopped): '.implode(', ', array_slice($older, 0, 12)).(count($older) > 12 ? '…' : '').'.', 'info');
        }

        return $out;
    }

    /** Out-of-office / automatic acknowledgements, recognised by subject or wording. */
    public static function isAutoReply(string $subject, string $body): bool
    {
        $s = Str::lower(trim($subject));
        if (preg_match('/^(automatic reply|auto[- ]?reply|autoreply|auto:|auto response|out of (the )?office|ooo\b|away from|on leave|annual leave|thank you for (your email|contacting)|we have received your|received:)/', $s)) {
            return true;
        }
        $b = Str::lower(Str::limit($body, 600, ''));

        return (bool) preg_match('/(out of (the )?office|on annual leave|i am (currently )?(away|on leave)|automatic reply|auto-?response|this is an automated|do not reply to this|this inbox is (for|not monitored)|limited access to (my )?emails?)/', $b);
    }

    /** Put back prospects that an earlier version marked Replied from an auto-reply. */
    private function undoAutoReplies(): int
    {
        $n = 0;
        $labels = array_flip(Prospect::STATUSES);
        foreach (Prospect::where('status', 'replied')->get() as $p) {
            $last = $p->activities()->where('type', 'status')->latest('id')->first();
            if (! $last || ! str_contains((string) $last->body, 'reply spotted in the inbox')) {
                continue;
            }
            preg_match('/\("(.*)"\)\s*$/', (string) $last->body, $mm);
            if (! self::isAutoReply($mm[1] ?? '', '')) {
                continue;
            }
            $back = $labels[trim(Str::before((string) $last->body, '→'))] ?? 'emailed';
            $p->status = $back;
            $p->replied_at = null;
            $p->save();
            $p->log('status', 'Replied → '.$p->statusLabel().' · undone: that was an automatic out-of-office reply, not a real one');
            $n++;
        }

        return $n;
    }

    private function match($open, string $from, string $domain): ?Prospect
    {
        $exact = $open->first(fn (Prospect $p) => in_array($from, array_filter([Str::lower((string) $p->contact_email), Str::lower((string) $p->cc_email)]), true));
        if ($exact || in_array($domain, self::FREE, true)) {
            return $exact;
        }

        return $open->first(function (Prospect $p) use ($domain) {
            $domains = array_filter(array_map(fn ($e) => Str::lower(Str::after((string) $e, '@')), [$p->contact_email, $p->cc_email]));
            $site = Str::lower((string) parse_url((string) $p->website, PHP_URL_HOST) ?: (string) $p->website);
            $site = preg_replace('/^www\./', '', trim($site, '/'));
            if ($site !== '') {
                $domains[] = $site;
            }

            return collect($domains)->filter(fn ($d) => $d !== '' && ! in_array($d, self::FREE, true))
                ->contains(fn ($d) => $domain === $d || str_ends_with($domain, '.'.$d));
        });
    }
}
