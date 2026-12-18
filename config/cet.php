<?php

/**
 * Central Executive Transfers — company & system configuration.
 *
 * Secrets (API keys/tokens) live ONLY in .env. This file exposes operational
 * configuration and the brand/company constants used across the system.
 */
return [
    'company' => [
        'name' => 'Central Executive Transfers Ltd',
        'number' => '15749931',
        'operator_licence' => '',
        'licensing_authority' => 'Sheffield City Council',
        'website' => 'centralexecutivetransfers.co.uk',
        // VAT registration number — set CET_VAT_NUMBER in .env once you have it
        // (e.g. "GB123456789"). Shown on customer receipts and VAT invoices.
        'vat_number' => env('CET_VAT_NUMBER', ''),
        // Registered/correspondence address + contact for invoices. Best set in
        // the app (Settings → Company & invoice details), which overrides these.
        'address' => env('CET_COMPANY_ADDRESS', ''),
        'phone' => env('CET_COMPANY_PHONE', '0114 399 8242'),
        'email' => env('CET_COMPANY_EMAIL', 'admin@centralexecutivetransfers.co.uk'),
    ],

    // The SISTER company used for NON-VAT invoices: Central Executive Transfers
    // PVT LTD (payments taken via Stripe). Shown on a non-VAT customer's invoice
    // in place of the VAT-registered Ltd. Number/address best set in Settings →
    // Company & invoice details (they override these). No VAT number (not VAT
    // registered).
    // The day PVT LTD's Stripe account took its first payment. Non-VAT jobs booked
    // before this were paid into the Ltd (Tide); after it into PVT LTD.
    'pvt_live_from' => env('CET_PVT_LIVE_FROM', '2026-10-25'),

    'company_novat' => [
        'name' => env('CET_NOVAT_COMPANY_NAME', 'Central Executive Transfers PVT LTD'),
        'number' => env('CET_NOVAT_COMPANY_NUMBER', ''),
        'address' => env('CET_NOVAT_COMPANY_ADDRESS', ''),
        // The PVT LTD company's own sending address (kept SEPARATE from the VAT
        // company). Non-VAT emails send from here when PVT sending is enabled.
        'email' => env('CET_NOVAT_COMPANY_EMAIL', 'admin@centralexecutivetransferspvt.co.uk'),
    ],

    // Bank details printed on account (BACS) invoices. Set in Settings → Company
    // & invoice details, or via .env. Shown only when a sort code + account are set.
    // Where business accounts pay their monthly invoice (directors, 18 Dec 2026).
    // Printed on every account invoice; not a secret (it's on every invoice sent).
    'account_bank' => [
        'name' => env('CET_ACCOUNT_BANK_NAME', 'Central Executive Transfers LTD'),
        'sort_code' => env('CET_ACCOUNT_BANK_SORT', '04-06-05'),
        'account_number' => env('CET_ACCOUNT_BANK_ACCOUNT', '25560929'),
    ],

    'bank' => [
        'name' => env('CET_BANK_NAME', ''),
        'sort_code' => env('CET_BANK_SORT', ''),
        'account_number' => env('CET_BANK_ACCOUNT', ''),
    ],

    // Public policy pages linked from the booking widget (customer-facing).
    'links' => [
        'terms' => env('CET_TERMS_URL', 'https://www.centralexecutivetransfers.co.uk/terms-and-conditions'),
        'privacy' => env('CET_PRIVACY_URL', 'https://www.centralexecutivetransfers.co.uk/privacy-policy'),
        'cancellation' => env('CET_CANCELLATION_URL', 'https://www.centralexecutivetransfers.co.uk/cancellation-policy'),
    ],

    // VAT switched ON the day the company registered. When true, fares are treated
    // as VAT-inclusive for the public (the price the customer sees already
    // contains VAT) and net + VAT is shown separately on corporate invoices.
    'vat_registered' => (bool) env('CET_VAT_REGISTERED', true),

    // Displayed on all customer-facing pages (GDPR requirement).
    'ico_registration_number' => env('CET_ICO_NUMBER', ''),

    // Where "new web booking" office emails go.
    'ops_email' => env('CET_OPS_EMAIL', 'admin@centralexecutivetransfers.co.uk'),

    // Sender for the office's OWN notifications (new booking / payment received).
    // When this differs from the ops inbox, Gmail/Outlook no longer label the
    // office copy "Note to self". Set it to a send-enabled alias such as
    // no-reply@ or bookings@centralexecutivetransfers.co.uk. Falls back to the
    // global mail "from" address when left blank.
    'office_from' => env('CET_OFFICE_FROM', ''),

    'brand' => [
        'gold' => '#FBBA2A',
        'black' => '#0b0b0b',
        'font' => 'Inter',
    ],

    'calendar' => [
        'id' => env('CET_CALENDAR_ID', 'admin@centralexecutivetransfers.co.uk'),
        'timezone' => 'Europe/London',
    ],

    'privacy_policy_version' => env('CET_PRIVACY_POLICY_VERSION', '1.0'),

    // GPS data retention (GDPR): pruned automatically after this many days.
    'gps_retention_days' => 90,

    // ETO audit: bookings with a pickup BEFORE this date are historical (they
    // predate the live-calendar era), so the audit classes them "old" and never
    // raises calendar/sync errors for them — they're archive, not live work.
    'audit_cutoff' => env('CET_AUDIT_CUTOFF', '2026-03-01'),

    // AI features use this model exclusively.
    'ai_model' => env('CET_AI_MODEL', 'claude-opus-4-8'),

    // Bump on every deploy that changes CSS/JS — cache-busts the stylesheet
    // link so phones can never render new pages with old styles.
    'asset_version' => '40',

    // Google Ads budget alert thresholds.
    'ads_alert_thresholds' => [
        'conversions' => 40,
        'jobs' => 100,
        'revenue' => 14000,
    ],

    // UK standard VAT rate (20%). Applied system-wide once vat_registered is on:
    // broken out of VAT-inclusive public fares, and added to net corporate invoices.
    'vat_rate' => (float) env('CET_VAT_RATE', 0.20),

    // Flat uplift added to every free-roam (distance) fare to cover VAT — the
    // Price Guide rates are VAT-exclusive; fixed routes were raised in the matrix.
    // (estate_over_executive lives further down with the other pricing rules.)
    'freeroam_vat_uplift' => (float) env('CET_FREEROAM_VAT_UPLIFT', 10),

    // GPS ping cadence while a driver is on an active job.
    'gps_ping_seconds' => 300, // every 5 minutes (fallback/other uses)
    // Live tracking on the job screen streams continuously (watchPosition) but
    // only WRITES to the server at most this often, to keep it smooth without
    // hammering the database.
    'gps_live_seconds' => (int) env('CET_GPS_LIVE_SECONDS', 20),

    // How close (metres) a driver must be to the pickup / drop-off before Arrived,
    // Passenger-on-board or Completed is accepted. 1.5 miles (~2414 m) — roughly a
    // 5-minute drive out, generous enough to cover every terminal at the airports we
    // run to — plus the phone's own GPS accuracy on top, so a driver who's genuinely
    // there is never blocked; only a clearly-far tap is rejected. If CET can't
    // geocode the point we can't verify, so that case fails OPEN. (Location being
    // OFF is always blocked — GPS is mandatory.)
    'arrival_radius_metres' => (int) env('CET_ARRIVAL_RADIUS_M', 2414),
    // Airports: the address is one point but terminals are miles apart (Heathrow T5).
    'airport_radius_metres' => (int) env('CET_AIRPORT_RADIUS_M', 4023),

    // Free waiting time the customer gets once the driver has arrived at the
    // pickup. The waiting timer on the driver's job screen only starts counting
    // billable time AFTER this grace period elapses.
    'waiting_grace_minutes' => (int) env('CET_WAITING_GRACE_MINUTES', 15),
    // Airport pickups: free waiting after the flight lands (directors, 7 Dec 2026: 1 hour, as the website says).
    'waiting_airport_grace_minutes' => (int) env('CET_WAITING_AIRPORT_GRACE_MINUTES', 60),

    // Free waiting at each VIA STOP before it starts billing (a multi-drop job
    // waits at each stop until the driver continues). Default 0 — the meter runs
    // from arrival at the stop, per the ops rule "waiting starts after each one".
    'waiting_stop_grace_minutes' => (int) env('CET_WAITING_STOP_GRACE_MINUTES', 0),

    // Safety cap on AUTO-computed billable waiting minutes. If a driver forgets to
    // tap POB / Complete, the clock would otherwise run for hours/days and invent
    // an absurd charge. The automatic figure is capped here (default 3h); the
    // office can still set a longer wait by hand on the booking page. 0 = no cap.
    'waiting_max_auto_minutes' => (int) env('CET_WAITING_MAX_AUTO_MINUTES', 180),

    // Waiting-time CHARGE (GBP per hour, pro-rated per minute) applied only after
    // the free grace above AND any minutes the customer already paid for (the
    // booking's "waiting time included" tick-box). Keyed by vehicle-type slug; any
    // type not listed uses 'default'. £20/hr executive & estate, £30/hr for the
    // bigger vehicles (8-seater, XL, V-Class) and the Rolls.
    'waiting_charge_per_hour' => [
        'default' => (float) env('CET_WAITING_CHARGE_DEFAULT', 20),
        'minibus-8' => (float) env('CET_WAITING_CHARGE_MINIBUS', 30),
        'minibus-8-xl' => (float) env('CET_WAITING_CHARGE_MINIBUS_XL', 30),
        'v-class' => (float) env('CET_WAITING_CHARGE_VCLASS', 30),
        'rolls-royce-ghost' => (float) env('CET_WAITING_CHARGE_ROLLS', 30),
    ],

    // Compliance: how many days before expiry an item becomes "due soon" and a
    // WhatsApp renewal reminder is sent.
    'compliance_warn_days' => 30,

    // Operations number that receives compliance/ops alerts (falls back to the
    // directors' own numbers, then to the log transport).
    'ops_whatsapp' => env('CET_OPS_WHATSAPP', ''),

    // Emergency AUTO-CALL for a job at risk of being missed. When the assigned
    // driver still hasn't set off past the safe time, the watchdog rings this
    // number (repeating until someone answers and presses a key). Silent no-op
    // until a voice-capable Twilio "from" number and a "to" number are set.
    // How long a director's "hold my alerts" toggle lasts before auto-expiring.
    'alerts_hold_minutes' => (int) env('CET_ALERTS_HOLD_MINUTES', 180),

    // SCOPE for the getting-ready checkpoint + at-risk escalation.
    //   scope: 'all' (default — every driver), 'super_admins' (just Abdi),
    //          or a comma-list of specific login emails.
    // The getting-ready prompt + push now goes to EVERY driver. If a driver
    // hasn't set off in decent time, the office gets a CRITICAL alert.
    //
    // The getting-ready checkpoint + AT RISK push/alert apply to every driver
    // (scope 'all'). The emergency PHONE CALL is separate and narrower — it only
    // rings for jobs whose assigned driver is in `call_scope`. Default:
    // 'super_admins' = BOTH directors (their driver accounts are abdi@ and maj@ —
    // NOT admin@), so the automated call rings for either director's own jobs.
    // Widen with 'all' or a comma-list of login emails. route_to_backup off = the
    // call only ever rings the assigned driver, never hands off to the other
    // director.
    'checkpoint' => [
        'scope' => (string) env('CET_CHECKPOINT_SCOPE', 'all'),
        'route_to_backup' => (bool) env('CET_CHECKPOINT_ROUTE_TO_BACKUP', false),
        'emergency_call' => (bool) env('CET_CHECKPOINT_EMERGENCY_CALL', true),
        'call_scope' => (string) env('CET_CHECKPOINT_CALL_SCOPE', 'super_admins'),
        // Who the emergency call rings: 'office' (the business line, office_call_number
        // — it forwards to the on-call director) or 'driver' (the assigned driver's
        // own phone first, then the backup director when route_to_backup is on).
        // This is the FALLBACK; office_call_drivers below routes per-driver.
        'call_target' => (string) env('CET_CHECKPOINT_CALL_TARGET', 'office'),
        // Per-driver routing (emails, comma-separated): a job whose driver is in
        // this list rings the BUSINESS LINE (which forwards to the on-call
        // director); everyone else is rung DIRECTLY on their own phone. Default:
        // the owner, abdi@… — his jobs ring the office line; the other director's
        // (maj@…) ring him directly.
        'office_call_drivers' => (string) env('CET_CHECKPOINT_OFFICE_CALL_DRIVERS', 'abdi@centralexecutivetransfers.co.uk'),
    ],

    // Driver "getting ready" checkpoint, driven by each booking's LEAD TIME —
    // the clock time the driver would set their alarm for this job (set on the
    // booking page). At the lead time the driver is prompted (button on the job
    // screen + a push) to tap "Getting ready", so we never alert BEFORE their
    // alarm. If they haven't confirmed AND haven't set off by ESCALATE_GRACE
    // minutes after the lead time, the emergency escalation goes live (loud
    // office alert + the driver-first auto-call). No "can't make it" option —
    // it's a confirmation, not a decline; setting off auto-confirms it.
    //
    // Every booking always has a lead time: the operator's explicit one, else
    // the watchdog's smart drive-time estimate, else pickup − DEFAULT_LEAD as a
    // last-resort placeholder.
    'getting_ready' => [
        'default_lead_minutes' => (int) env('CET_GET_READY_DEFAULT_LEAD', 90),
        'escalate_grace_minutes' => (int) env('CET_GET_READY_ESCALATE_GRACE', 5),
    ],

    // Minimum notice for a CUSTOMER online booking (public form + widget). A
    // booking can't be made within this many hours of now — anything sooner has
    // to go through the office by phone. Does not affect office-made bookings.
    'public_min_lead_hours' => (int) env('CET_PUBLIC_MIN_LEAD_HOURS', 8),

    // Max HAND luggage per vehicle for the customer booking cards (suitcases come
    // from the vehicle's luggage_capacity). Keyed by slug; falls back to 2.
    'hand_luggage_capacity' => [
        'executive' => 2,
        'estate' => 4,
        'v-class' => 4,
        'minibus-8' => 4,
        'minibus-8-xl' => 4,
        'rolls-royce-ghost' => 2,
    ],

    // Who to ring — the business line (forwards to the other director on no-answer).
    'office_call_number' => env('CET_OFFICE_CALL_NUMBER', '+447405172435'),
    // The number customers SEE when the office rings them from the Command Centre
    // ("Call from office line"). Must be a Twilio number or a Twilio Verified Caller ID.
    'office_caller_id' => env('CET_OFFICE_CALLER_ID', '+441143998242'),
    // Caller ID / "from" — a voice-capable Twilio number. Left blank, it uses the
    // driver switchboard line (see OfficeAlertCall::from()), so no env is needed.
    'alert_call_from' => env('CET_ALERT_CALL_FROM', ''),

    // Minutes after a job is marked complete before the review request is sent.
    'review_delay_minutes' => 30,

    // How far back to backfill review requests for already-completed jobs that
    // never got one (ETO imports, older completions). Kept sane so we don't ask
    // for a review on an ancient trip. Manual-send only — nothing auto-sends.
    'review_backfill_days' => (int) env('CET_REVIEW_BACKFILL_DAYS', 21),

    // Customer messages are only sent during waking hours (08:00–22:00). A
    // reminder whose ideal time falls outside this window is shifted to the
    // nearest edge (before start → start; after end → end) so nothing lands
    // overnight — e.g. a 05:00 night pickup is reminded at 08:00 the day before,
    // never between midnight and the morning.
    'send_window' => [
        'start' => env('CET_SEND_WINDOW_START', '08:00'),
        'end' => env('CET_SEND_WINDOW_END', '22:00'),
    ],

    // Pickup REMINDERS are never scheduled to go out after this time — an evening
    // or late-night pickup (e.g. an 11pm job) would otherwise be reminded at 11pm
    // the day before, which reads as unprofessional. Any reminder whose ideal time
    // is later than this is pulled back to it (e.g. sent by 19:00 instead).
    'reminder_cutoff' => env('CET_REMINDER_CUTOFF', '19:00'),

    // Quote extras (GBP) — mirrors the ETO Item Surcharge price list, so a CET
    // quote matches what ETO would have charged. Editable via env if rates move.
    'surcharges' => [
        'meet_greet' => (float) env('CET_SURCHARGE_MEET_GREET', 10),
        'child_seat' => (float) env('CET_SURCHARGE_CHILD_SEAT', 10),
        'booster_seat' => (float) env('CET_SURCHARGE_BOOSTER_SEAT', 10),
        'infant_seat' => (float) env('CET_SURCHARGE_INFANT_SEAT', 10),
        'wheelchair' => (float) env('CET_SURCHARGE_WHEELCHAIR', 0),
        'waiting_after_landing' => (float) env('CET_SURCHARGE_WAITING', 0),
        'stopover' => (float) env('CET_SURCHARGE_STOPOVER', 10),
        'ribbons_car' => (float) env('CET_SURCHARGE_RIBBONS_CAR', 30),
        'ribbons_minibus' => (float) env('CET_SURCHARGE_RIBBONS_MINIBUS', 50),
    ],

    // Driver rotation — same-customer continuity. If a customer already has a
    // rotation job with one of the two directors within this many days of the new
    // job's pickup (their outbound/return of the same trip, even when booked as a
    // separate booking rather than a formally linked leg), the SAME driver takes
    // it and the pointer does NOT advance again. Keeps a customer's paired legs
    // with one driver while leaving genuinely independent one-way trips to normal
    // rotation.
    'rotation' => [
        'continuity_days' => (int) env('CET_ROTATION_CONTINUITY_DAYS', 3),
    ],

    // Holiday / rush-hour surcharge — mirrors ETO's date-range factor multipliers.
    // Each: label, factor (>1 raises, <1 lowers), and an inclusive date window.
    // The FIRST window that contains the pickup time applies to the base fare.
    // Festive & special-event surcharges — RECURRING EVERY YEAR (matched on
    // month-day + time of day, no year). Each is a multiplier on the base fare
    // for a pickup whose time falls in the window (first match wins; windows are
    // non-overlapping). A "+60%" uplift is factor 1.60. Days not listed (e.g.
    // 18–23 Dec, 27–30 Dec, 2 Jan onwards) are the normal fare. Bounds are
    // "MM-DD HH:MM"; a window never crosses year-end.
    'holiday_surcharges' => [
        // Halloween — all day +60%.
        ['label' => 'Halloween',         'factor' => 1.60, 'from' => '10-31 00:00', 'to' => '10-31 23:59'],
        // Christmas period.
        ['label' => 'Christmas Eve',     'factor' => 1.25, 'from' => '12-24 00:00', 'to' => '12-24 23:59'],
        // Directors' published 2026/27 table: Christmas Day is +50% (was wrongly +75%).
        ['label' => 'Christmas Day',     'factor' => 1.50, 'from' => '12-25 00:00', 'to' => '12-25 23:59'],
        ['label' => 'Boxing Day',        'factor' => 1.50, 'from' => '12-26 00:00', 'to' => '12-26 23:59'],
        // New Year's Eve — +25% before 6pm, +50% from 6pm to midnight.
        ["label" => "New Year's Eve",     'factor' => 1.25, 'from' => '12-31 00:00', 'to' => '12-31 17:59'],
        ["label" => "New Year's Eve (evening)", 'factor' => 1.50, 'from' => '12-31 18:00', 'to' => '12-31 23:59'],
        // New Year's Day — +80% midnight to 6am, +50% from 6am onwards.
        ["label" => "New Year's Day (early hours)", 'factor' => 1.80, 'from' => '01-01 00:00', 'to' => '01-01 05:59'],
        ["label" => "New Year's Day",     'factor' => 1.50, 'from' => '01-01 06:00', 'to' => '01-01 23:59'],
    ],

    // Estate is always priced at the Executive fare PLUS this uplift (default
    // £10). Derived at quote time so a stored Estate figure can never drift (the
    // ETO matrix had some rows at +£5 by mistake — this makes it always +£10).
    'estate_over_executive' => (float) env('CET_ESTATE_OVER_EXECUTIVE', 10),

    // "Paste a booking": the free deterministic parser always runs first and
    // costs nothing. Set true ONLY if you also want the paid AI to fill gaps
    // on messy unstructured messages (uses the Anthropic API = costs money).
    'intake_use_ai' => env('CET_INTAKE_USE_AI', false),

    // Public link customers are sent to leave a review (the Google review page).
    'review_url' => env('CET_REVIEW_URL', 'https://g.page/r/CYo2748zMiu5EBM/review'),

    // Website shown in the review request sign-off.
    'website' => env('CET_WEBSITE', 'www.centralexecutivetransfers.co.uk'),

    // Shared secret guarding inbound webhooks (e.g. Twilio missed-call).
    'webhook_secret' => env('CET_WEBHOOK_SECRET', ''),

    // Where staff password-reset links ALSO go for admin accounts (director logins
    // abdi@/maj@ aren't real mailboxes). 24 Nov 2026.
    'recovery_email' => env('CET_RECOVERY_EMAIL', 'admin@centralexecutivetransfers.co.uk'),

    // AI phone agent (23 Nov 2026). Twilio number -> /webhooks/ai-voice?secret=...
    // voice: any Twilio <Say> voice (Google.* / Polly.* neural). transfer: numbers to ring
    // when a caller wants a person (comma separated, +44...); empty = the super-admins' phones.
    'ai_voice' => [
        'enabled' => env('CET_AI_VOICE_ENABLED', true),
        'model' => env('CET_AI_VOICE_MODEL'),
        'voice' => env('CET_AI_VOICE_VOICE', 'Google.en-GB-Neural2-C'),
        'agent_name' => env('CET_AI_VOICE_NAME', 'Sophie'),
        'transfer' => env('CET_AI_VOICE_TRANSFER', ''),
        'max_turns' => 40,
        // A masked-line call that can't connect goes to the agent (finds the booking,
        // connects the caller to the driver) instead of straight to the office line.
        'masked_handover' => env('CET_AI_MASKED_HANDOVER', true),
    ],

    // Flight delay (minutes) that triggers an automatic pickup adjustment, and
    // how many hours BEFORE pickup to start watching a flight. A tighter window
    // means far fewer API calls — enough to stay inside a free flight-data tier.
    'flight_delay_threshold' => 15,
    'flight_monitor_window_hours' => env('CET_FLIGHT_WINDOW_HOURS', 6),

    // Driver "home base" for the set-off watchdog. When a driver hasn't shared
    // live GPS yet, the watchdog estimates the drive from here (Sheffield) to the
    // pickup and adds a 10-minute buffer, so the "time to set off" nudge fires at
    // the right time (a distant airport gets a long head start; a local pickup a
    // short one). Background only — never shown in the UI. Env-overridable.
    'base' => [
        'lat' => (float) env('CET_BASE_LAT', 53.3811),   // Sheffield city centre
        'lng' => (float) env('CET_BASE_LNG', -1.4701),
        'buffer_minutes' => (int) env('CET_BASE_BUFFER', 10), // "Sheffield + 10 mins"
        // A text address for the base, used to price the empty "dead mileage" run
        // out to a far pickup (Google needs text, not just coords). Env-overridable.
        'address' => (string) env('CET_BASE_ADDRESS', 'Sheffield, UK'),
    ],

    // Out-of-area "dead mileage": when a pickup is a long empty run from base, we
    // charge for getting the car there as well as the booked journey. The office
    // can change both figures from Settings → Free-roam rates; these are the
    // fallback defaults. free_radius_miles = our normal coverage (no dead mileage
    // charged inside it); then BANDS: rate_per_mile for the miles up to band_miles,
    // rate2_per_mile for every mile beyond (40 mi out = 15×£1 + 10×£2 = £35).
    // Drag of this many miles or more (both ends far from home) → the website sends a
    // quote request instead of taking payment; the office prices it (20 Nov 2026).
    'office_quote_drag_miles' => (float) env('CET_OFFICE_QUOTE_DRAG_MILES', 40),

    'dead_mileage' => [
        'rate_per_mile' => (float) env('CET_DEADMILE_RATE', 1.00),
        'free_radius_miles' => (float) env('CET_DEADMILE_RADIUS', 15.0),
        // Bands (directors, 20 Nov 2026): free → rate_per_mile up to band_miles → rate2_per_mile beyond.
        'band_miles' => (float) env('CET_DEADMILE_BAND', 30.0),
        'rate2_per_mile' => (float) env('CET_DEADMILE_RATE2', 2.00),
    ],
];
