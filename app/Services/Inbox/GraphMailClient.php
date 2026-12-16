<?php

namespace App\Services\Inbox;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Microsoft Graph mail client for the bookings mailbox. Reads unread messages
 * and marks them read. Unconfigured → returns nothing so ingestion is a no-op.
 */
class GraphMailClient
{
    public function configured(): bool
    {
        return filled(config('services.microsoft_graph.client_id'))
            && filled(config('services.microsoft_graph.client_secret'))
            && filled(config('services.microsoft_graph.tenant_id'));
    }

    /**
     * Fetch recent inbox messages — BOTH read and unread — within a date window.
     * The booking pipeline relies on the booking reference (not read/unread
     * status) to decide what to do, so an email opened/read by a human is still
     * picked up and put on the calendar if it isn't there yet.
     *
     * @return array<int, array{id:string, subject:string, body:string, from:?string}>
     */
    public function fetchRecent(int $days = 30, int $limit = 1000): array
    {
        if (! $this->configured()) {
            return [];
        }

        try {
            $token = $this->accessToken();
            if (! $token) {
                return [];
            }

            $since = now()->subDays($days)->utc()->format('Y-m-d\TH:i:s\Z');
            $mailbox = rawurlencode((string) config('services.microsoft_graph.mailbox'));
            $response = Http::withToken($token)->get(
                "https://graph.microsoft.com/v1.0/users/{$mailbox}/mailFolders/inbox/messages",
                [
                    '$filter' => "receivedDateTime ge {$since}",
                    '$orderby' => 'receivedDateTime desc',
                    '$top' => $limit,
                    '$select' => 'id,subject,body,from,receivedDateTime',
                ]
            );

            if (! $response->successful()) {
                Log::warning('Graph fetchRecent HTTP error', [
                    'status' => $response->status(), 'body' => substr($response->body(), 0, 500),
                ]);

                return [];
            }

            return collect($response->json('value', []))->map(fn ($m) => [
                'id' => $m['id'],
                'subject' => $m['subject'] ?? '',
                'body' => $this->bodyToText($m['body'] ?? []),
                'from' => $m['from']['emailAddress']['address'] ?? null,
                'from_name' => $m['from']['emailAddress']['name'] ?? null,
                'received' => $m['receivedDateTime'] ?? null,
            ])->all();
        } catch (\Throwable $e) {
            Log::warning('Graph fetchRecent failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Send a threaded reply to a message via Graph (needs Mail.Send). Returns
     * false when unconfigured or the send fails — the caller then falls back to
     * a mailto/copy flow, so a reply is never lost.
     */
    public function sendReply(string $messageId, string $bodyText): bool
    {
        if (! $this->configured()) {
            return false;
        }
        try {
            $token = $this->accessToken();
            if (! $token) {
                return false;
            }
            $mailbox = rawurlencode((string) config('services.microsoft_graph.mailbox'));
            $response = Http::withToken($token)->post(
                "https://graph.microsoft.com/v1.0/users/{$mailbox}/messages/{$messageId}/reply",
                ['comment' => $bodyText]
            );

            if (! $response->successful()) {
                Log::warning('Graph sendReply HTTP error', ['status' => $response->status(), 'body' => substr($response->body(), 0, 400)]);
            }

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Graph sendReply failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Send a brand-new email via Graph (needs Mail.Send). It goes out FROM the
     * configured M365 mailbox — your own account, as your own domain, with proper
     * SPF/DKIM and NO third-party branding. Returns false when unconfigured or the
     * send fails, so the mail transport can surface it like any other failure.
     *
     * @param  array<int,string>  $to
     * @param  array<int,string>  $cc
     * @param  array<int,array{name:string,contentType:string,contentBytes:string}>  $attachments
     */
    public function sendMail(array $to, string $subject, string $html, array $cc = [], ?string $replyTo = null, array $attachments = [], ?string $fromMailbox = null): bool
    {
        if (! $this->configured()) {
            return false;
        }
        try {
            $token = $this->accessToken();
            if (! $token) {
                return false;
            }
            // The API PATH mailbox MUST be a real licensed mailbox — the account
            // the app can actually open (the one that reads the ETO inbox). An alias
            // like bookings@, or an address on another domain, can't be a /users/
            // path, and THAT is what makes sendMail "refuse". So always send THROUGH
            // the real mailbox...
            $realMailbox = (string) config('services.microsoft_graph.mailbox');
            // ...but keep the requested address as the visible FROM when it's in the
            // same tenant domain (e.g. bookings@ as an alias of admin@). A different
            // domain (e.g. the PVT Google address) can't be sent as here, so the
            // visible From falls back to the real mailbox rather than failing.
            // Visible From: prefer the requested address when it's on the same tenant
            // domain (e.g. bookings@ as an alias of admin@); otherwise send as the
            // real mailbox.
            $domainOf = fn ($addr) => str_contains((string) $addr, '@') ? strtolower(substr(strrchr((string) $addr, '@'), 1)) : '';
            $sameTenant = filled($fromMailbox) && $domainOf($fromMailbox) === $domainOf($realMailbox);
            $sender = $sameTenant ? $fromMailbox : $realMailbox;
            $mailbox = rawurlencode($realMailbox);

            $recipients = fn (array $addrs) => array_values(array_filter(array_map(
                fn ($a) => filled($a) ? ['emailAddress' => ['address' => $a]] : null,
                $addrs
            )));

            $message = [
                'subject' => $subject,
                'body' => ['contentType' => 'HTML', 'content' => $html],
                'toRecipients' => $recipients($to),
            ];
            if ($cc !== []) {
                $message['ccRecipients'] = $recipients($cc);
            }
            if (filled($replyTo)) {
                $message['replyTo'] = $recipients([$replyTo]);
            }
            foreach ($attachments as $a) {
                $message['attachments'][] = [
                    '@odata.type' => '#microsoft.graph.fileAttachment',
                    'name' => $a['name'],
                    'contentType' => $a['contentType'],
                    'contentBytes' => $a['contentBytes'],
                ];
            }

            // One POST attempt with a given visible From.
            $attempt = function (string $senderAddr) use ($token, $mailbox, $message) {
                $message['from'] = ['emailAddress' => ['address' => $senderAddr]];

                return Http::withToken($token)->post(
                    "https://graph.microsoft.com/v1.0/users/{$mailbox}/sendMail",
                    ['message' => $message, 'saveToSentItems' => true]
                );
            };

            $response = $attempt($sender);

            // If Microsoft won't let us send AS the configured From (it's a separate
            // identity without Send-As rights), fall back to sending as the real
            // mailbox so the email STILL goes out rather than failing the booking.
            $code = (string) data_get($response->json(), 'error.code');
            if (! $response->successful()
                && strcasecmp($sender, $realMailbox) !== 0
                && stripos($code, 'SendAsDenied') !== false) {
                $response = $attempt($realMailbox);
                $sender = $realMailbox;
            }

            if (! $response->successful()) {
                // Pull Microsoft's own error text so the test shows WHY, not a guess.
                $gErr = (string) (data_get($response->json(), 'error.code').': '.data_get($response->json(), 'error.message'));
                $this->lastError = 'HTTP '.$response->status().' as '.$sender.' via '.$realMailbox
                    .($gErr !== ': ' ? ' — '.$gErr : ' — '.substr($response->body(), 0, 200));
                Log::warning('Graph sendMail HTTP error', ['status' => $response->status(), 'body' => substr($response->body(), 0, 400)]);
            }

            return $response->successful();
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            Log::warning('Graph sendMail failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** The last Microsoft error from a failed send, for surfacing on the test. */
    public ?string $lastError = null;

    /**
     * @return array<int, array{id:string, subject:string, body:string, from:?string}>
     */
    public function fetchUnread(int $limit = 25): array
    {
        if (! $this->configured()) {
            return [];
        }

        try {
            $token = $this->accessToken();
            if (! $token) {
                return [];
            }

            $mailbox = rawurlencode(config('services.microsoft_graph.mailbox'));
            $response = Http::withToken($token)->get(
                "https://graph.microsoft.com/v1.0/users/{$mailbox}/mailFolders/inbox/messages",
                ['$filter' => 'isRead eq false', '$top' => $limit, '$select' => 'id,subject,body,from']
            );

            if (! $response->successful()) {
                Log::warning('Graph fetchUnread HTTP error', [
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 500),
                ]);

                return [];
            }

            return collect($response->json('value', []))->map(fn ($m) => [
                'id' => $m['id'],
                'subject' => $m['subject'] ?? '',
                'body' => $this->bodyToText($m['body'] ?? []),
                'from' => $m['from']['emailAddress']['address'] ?? null,
            ])->all();
        } catch (\Throwable $e) {
            Log::warning('Graph fetchUnread failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Convert a Graph message body to plain text while PRESERVING the line and
     * cell structure ETO uses (label/value rows in an HTML table). A naive
     * strip_tags() collapses everything onto one line and the parser then can't
     * find the fields — so we turn row/line breaks into newlines and cell breaks
     * into a separator before stripping the remaining tags.
     *
     * @param  array<string, mixed>  $body
     */
    public function bodyToText(array $body): string
    {
        $content = (string) ($body['content'] ?? '');

        if (strcasecmp($body['contentType'] ?? 'text', 'html') !== 0 && ! preg_match('/<[a-z]/i', $content)) {
            return trim($content); // already plain text
        }

        // Block/line boundaries → newlines; table cell boundaries → colon+space
        // so "Pickup</td><td>Manchester" becomes "Pickup: Manchester".
        $content = preg_replace('#</(p|div|tr|h[1-6]|li|table)>#i', "\n", $content);
        $content = preg_replace('#<br\s*/?>#i', "\n", $content);
        $content = preg_replace('#</t[dh]>\s*<t[dh][^>]*>#i', ': ', $content);
        $content = preg_replace('#</?(td|th)[^>]*>#i', ' ', $content);

        $text = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xC2\xA0", ' ', $text);          // non-breaking spaces
        $text = preg_replace('/[ \t]+/', ' ', $text);          // collapse runs of spaces/tabs
        $text = preg_replace('/:[ \t]*:/', ':', $text);        // "Label:" + cell sep → avoid "::"
        $text = preg_replace('/ *\n */', "\n", $text);          // trim around newlines
        $text = preg_replace('/\n{2,}/', "\n", $text);          // collapse blank lines

        return trim($text);
    }

    /**
     * Raw unread messages (incl. body contentType and the converted text) for the
     * cet:dump-email diagnostic. Does not mark anything read.
     *
     * @return array<int, array{subject:string, contentType:string, raw:string, text:string}>
     */
    public function fetchUnreadRaw(int $limit = 25): array
    {
        if (! $this->configured()) {
            return [];
        }
        $token = $this->accessToken();
        if (! $token) {
            return [];
        }
        $mailbox = rawurlencode((string) config('services.microsoft_graph.mailbox'));
        $response = Http::withToken($token)->get(
            "https://graph.microsoft.com/v1.0/users/{$mailbox}/mailFolders/inbox/messages",
            ['$filter' => 'isRead eq false', '$top' => $limit, '$select' => 'id,subject,body,from']
        );
        if (! $response->successful()) {
            return [];
        }

        return collect($response->json('value', []))->map(fn ($m) => [
            'subject' => $m['subject'] ?? '',
            'contentType' => $m['body']['contentType'] ?? '',
            'raw' => (string) ($m['body']['content'] ?? ''),
            'text' => $this->bodyToText($m['body'] ?? []),
        ])->all();
    }

    public function markRead(string $messageId): void
    {
        if (! $this->configured()) {
            return;
        }
        try {
            $token = $this->accessToken();
            $mailbox = rawurlencode(config('services.microsoft_graph.mailbox'));
            Http::withToken($token)->patch(
                "https://graph.microsoft.com/v1.0/users/{$mailbox}/messages/{$messageId}",
                ['isRead' => true]
            );
        } catch (\Throwable $e) {
            Log::warning('Graph markRead failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Step-by-step connectivity check used by `cet:test-graph`. Never reveals the
     * secret — only whether each step works and the error if it doesn't.
     *
     * @return array<string, mixed>
     */
    public function diagnose(): array
    {
        $out = [
            'configured' => $this->configured(),
            'client_id' => filled(config('services.microsoft_graph.client_id')),
            'tenant_id' => filled(config('services.microsoft_graph.tenant_id')),
            'client_secret' => filled(config('services.microsoft_graph.client_secret')),
            'mailbox' => config('services.microsoft_graph.mailbox'),
        ];

        if (! $out['configured']) {
            return $out + ['result' => 'Not configured — fill the MS_GRAPH_* values in .env.'];
        }

        $tenant = config('services.microsoft_graph.tenant_id');
        $tokenResponse = Http::asForm()->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
            'client_id' => config('services.microsoft_graph.client_id'),
            'client_secret' => config('services.microsoft_graph.client_secret'),
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ]);

        $out['token_ok'] = $tokenResponse->successful();
        if (! $tokenResponse->successful()) {
            return $out + [
                'token_error' => $tokenResponse->json('error_description', $tokenResponse->body()),
                'result' => 'Token failed — usually a wrong/expired client secret or tenant id.',
            ];
        }

        $mailbox = rawurlencode((string) config('services.microsoft_graph.mailbox'));
        $mailResponse = Http::withToken($tokenResponse->json('access_token'))->get(
            "https://graph.microsoft.com/v1.0/users/{$mailbox}/mailFolders/inbox/messages",
            ['$filter' => 'isRead eq false', '$top' => 5, '$select' => 'id,subject']
        );

        $out['mail_http_status'] = $mailResponse->status();
        if (! $mailResponse->successful()) {
            return $out + [
                'mail_error' => substr($mailResponse->body(), 0, 400),
                'result' => 'Connected, but reading the mailbox failed — usually missing Mail.ReadWrite admin consent or wrong mailbox address.',
            ];
        }

        $messages = collect($mailResponse->json('value', []));

        return $out + [
            'unread_count' => $messages->count(),
            'unread_subjects' => $messages->pluck('subject')->all(),
            'result' => $messages->isEmpty()
                ? 'Connected OK — but there are no UNREAD emails in the inbox right now.'
                : 'Connected OK — found unread emails ready to process.',
        ];
    }

    /**
     * Client-credentials token for Graph. Returns null until credentials supplied.
     */
    protected function accessToken(): ?string
    {
        $tenant = config('services.microsoft_graph.tenant_id');
        try {
            $response = Http::asForm()->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
                'client_id' => config('services.microsoft_graph.client_id'),
                'client_secret' => config('services.microsoft_graph.client_secret'),
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ]);

            return $response->successful() ? $response->json('access_token') : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
