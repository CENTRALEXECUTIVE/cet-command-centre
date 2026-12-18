<?php

/*
 * Outreach (B2B prospecting) — follow-up templates and the sign-off.
 *
 * Merge fields: {first_name} {company} {original_subject} {sender}
 * Placeholders [Name], [Signature] and [Opt-out line] in a drafted email are
 * expanded the same way. Wording follows docs/growth/sales/2026-10-28-emails.md.
 * Nothing here is ever sent by the server — it pre-fills the director's own
 * email app via a mailto: link.
 */
return [

    // A prospect whose segment contains one of these words gets the PARTNER
    // (operator-to-operator) follow-ups; everyone else gets the CORPORATE ones.
    'partner_keywords' => ['partner', 'operator', 'chauffeur', 'travel management', 'tmc', 'trade', 'ground transport', 'managed transport', 'airport transfer', 'transfer platform'],

    // Directors' choice (5 Nov 2026): drafts end at "Kind regards," and the mail
    // app adds their own signature (Matthew Green, Central Executive Transfers,
    // 0114 399 8242, website, logo). No opt-out line. Put text back here to
    // bring either back.
    'signature' => '',

    'opt_out' => '',

    // Approved daily batches (/outreach/batch): weekdays only, a director reviews
    // and taps Approve; nothing is ever sent on a timer. Sent from the app's normal
    // mailer (admin@, directors' choice 6 Nov 2026) with the signature below.
    'batch' => [
        'daily_limit' => (int) env('OUTREACH_DAILY_LIMIT', 10),
        // Directors (9 Nov 2026): mainly NEW emails. At most this many follow-ups a
        // day inside the daily limit; the rest wait (oldest first) for the next day.
        'max_follow_ups' => (int) env('OUTREACH_MAX_FOLLOW_UPS', 3),
        // Directors (12 Nov 2026): "too many chauffeuring companies — I want more
        // businesses". New emails go to BUSINESSES first; at most this many NEW emails a
        // day to partners (chauffeur / transfer / taxi firms, travel-management and
        // DMC agencies, marketplaces). Their follow-ups still go out when due.
        'max_new_partners' => (int) env('OUTREACH_MAX_NEW_PARTNERS', 1),
        // Directors (18 Dec 2026): "not had any success at all" with partner firms. At most
        // this many NEW partner emails a WEEK, never a top-up when businesses run out, and
        // partners get ONE follow-up (not two) before they're offered to close as no reply.
        'partner_weekly_limit' => (int) env('OUTREACH_PARTNER_WEEKLY_LIMIT', 2),
        'from_name' => 'Matthew Green | Central Executive Transfers',
        'signature' => [
            'name' => 'Matthew Green',
            'company' => 'Central Executive Transfers',
            'phone' => '0114 399 8242',
            'website' => 'www.centralexecutivetransfers.co.uk',
            'website_url' => 'https://www.centralexecutivetransfers.co.uk',
            'logo_url' => env('OUTREACH_LOGO_URL'),
        ],
    ],

    // Follow-ups follow docs/growth/sales/kit/email-style-guide.md: short, about
    // the reader, one easy question, no feature lists.
    // Follow-ups in the house style (docs/growth/sales/kit/house-email-style.md):
    // formal, confident, about the service, one polite closing question.
    'follow_ups' => [
        'corporate' => [
            'day_4' => [
                'label' => 'Day-4 follow-up',
                'subject' => 'Re: {original_subject}',
                'body' => "Dear {first_name},\n\n"
                    ."I wanted to follow up on my note about a corporate chauffeur account for {company}.\n\n"
                    ."Many of our clients use us for the journeys that matter most: collecting visiting customers from the airport, getting senior staff to meetings on time, and keeping a car on hand for site visits and events. Every journey is at a fixed fare agreed in advance, with one monthly VAT invoice.\n\n"
                    ."Would a short overview of the account service be helpful?\n\n"
                    ."Kind regards,\n[Signature]\n\n[Opt-out line]",
            ],
            'day_10' => [
                'label' => 'Day-10 follow-up',
                'subject' => 'Re: {original_subject}',
                'body' => "Dear {first_name},\n\n"
                    ."We appreciate you will be busy, so this will be our last note for now.\n\n"
                    ."Should {company} need executive transport in the future, whether an airport collection, a day of meetings or an event, we would be pleased to help. Simply reply to this email and we will take care of the rest.\n\n"
                    ."Kind regards,\n[Signature]\n\n[Opt-out line]",
            ],
        ],
        'partner' => [
            'day_4' => [
                'label' => 'Day-4 follow-up',
                'subject' => 'Re: {original_subject}',
                'body' => "Dear {first_name},\n\n"
                    ."I wanted to follow up on my note about a reciprocal partnership.\n\n"
                    ."We would be glad to support your bookings across South Yorkshire and North Derbyshire, including Manchester, East Midlands and Leeds Bradford Airport transfers, and to refer work in your area to you in return. We are happy to start with a single booking so you can see how we operate.\n\n"
                    ."Would you be open to exchanging operator details?\n\n"
                    ."Kind regards,\n[Signature]\n\n[Opt-out line]",
            ],
            'day_10' => [
                'label' => 'Day-10 follow-up',
                'subject' => 'Re: {original_subject}',
                'body' => "Dear {first_name},\n\n"
                    ."This will be our last note for now. Should you ever need reliable cover in Sheffield, South Yorkshire or the East Midlands, simply reply to this email and we will be pleased to help.\n\n"
                    ."Kind regards,\n[Signature]\n\n[Opt-out line]",
            ],
        ],
    ],
];
