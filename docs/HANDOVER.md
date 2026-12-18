# Handover — the shared memory for every Claude session

Read with `CLAUDE.md` (rules) and `docs/growth/BUSINESS_FACTS.md` (facts). Branch:
`claude/cet-command-centre-guide-r1azew` (staging auto-deploys it; push = deploy;
the directors approve every deploy by saying "deploy"). Updated 4 Nov 2026.

**The directors run more than one Claude account. This file is how they stay in sync.**
- At the START of a session: `git fetch origin claude/cet-command-centre-guide-r1azew`,
  pull/rebase onto it, then read the Session log below before doing anything.
- With EVERY deploy (push): add a dated line to the Session log (what changed, what the
  directors decided, what's still open) and update "Still open". Commit it with the work.
- Decisions made only in chat (no code) still go in the log, e.g. "stopped ads".
- Only one session should push at a time; fetch right before pushing.

## START HERE if you are a new Claude account (updated 11 Dec 2026, late evening)

**The toolkit is in git, so you already have it.** `.claude/` holds 44 agents, 52 skills and the SEO vendor kit;
it loads automatically when Claude Code opens this repo on this branch.
- Agents (`.claude/agents/`): pa, customer-comms, b2b-sales-hunter, social-media-manager, reviews-retention,
  google-ads-strategist, ops-booking-qa, product-strategist, business-analyst, startup-analyst, ui-designer,
  design-system-architect, accessibility-expert, seo-local-search + 30 `seo-*` agents (technical, local, schema,
  content, content-auditor, geo, sxo, maps, sitemap, visual, performance, backlinks, keyword-strategist, meta-optimizer…).
- Skills (`.claude/skills/`): pa, reply, monday-brief, social-week, ads-review, marketing-council (the advisory board),
  copywriting, copy-editing, humanizer, cold-email, content-strategy, social, referrals, video, video-edit,
  marketing-psychology, ad-creative, schema, seo + ~30 `seo-*` skills, frontend-design, responsive-design, etc.
- Vendor: `.claude/vendor/claude-seo` (see `.claude/vendor/README-CET.md`). Brand/positioning: `.claude/product-marketing.md`.
- Not in git on purpose: the Claude office API key (Settings → Claude access in the Command Centre; ask the director).

**Website state (11 Dec 2026, ~22:00):**
- **12 Dec: polish update also LIVE; Force HTTPS ON.** Earlier: **Website update is LIVE (11 Dec ~22:35):** `cet-website-update-LIVE.zip` extracted; all 29 pages checked against the approved
  version (match), booking iframe OK, redirects OK. Still to do: cPanel Force HTTPS; acme cron; submit sitemap in Search Console.
- Upload-ready update: `docs/website-update/2026-12-11-upload/` on `backup/work-in-progress`. Use
  `cet-website-update-LIVE.zip` (only `resources/` + `public/`, files 644 / dirs 755, built on the live Blade source,
  every page render-checked; restored live site verified identical to the build base, 29/29 pages).
  Restore: `RESTORE-original-files.zip` (same paths, correct permissions). Guide: `UPLOAD-GUIDE.md`.
  Steps: public_html must contain NO other zips → upload → extract ONLY that zip into /public_html → check pages.
  Force HTTPS in cPanel (Domains) only after the pages check out.
- The director has cPanel **Terminal** (cPanel → Terminal). Cloud Claude sessions cannot reach cPanel/SSH/FTP
  (proxy allows only port 443 and there is no 443 cPanel host), so guide the director; never ask for passwords.

**11 Dec incident (do not repeat):** at 20:31 an old zip already sitting in public_html (`cet-command-centre.zip` or
`CET-site-update-FLAT.zip`) was extracted along with the update and overwrote the live site's `routes/web.php`,
`config/`, `bootstrap/`, parts of `app/` (incl. the provider that registers `x-frontend::app`), composer files and
`public/index.php|css`. Homepage became the Command Centre login, then 404/500. A restore zip I built gave
`public/.htaccess` mode 0600 → 403 on everything until set to 0644 (my error). Fixed by: web.php from the
director's morning copy; `bootstrap/`, `config/`, `app/` copied back from `~/recover/public_html` (old ones kept as
`*-broken`, `routes/web-broken.php`); those zips deleted. Lessons: no zips left in public_html; every file shipped
has explicit 644/755; the live app files = `~/recover/public_html` (Oct snapshot) + `routes/web.php` from 11 Dec.
- Same night, staging's Let's Encrypt cert EXPIRED (21:25) → Command Centre + website booking iframe "offline".
  Renewed via Terminal: `~/.acme.sh/acme.sh --renew -d staging.centralexecutivetransfers.co.uk --ecc --force`
  (deploys to cPanel via UAPI; www.staging install warns, staging OK). Its cron never ran (renew due 11 Nov);
  director to run `~/.acme.sh/acme.sh --install-cronjob` and confirm `crontab -l | grep acme`. Next renewal ~9 Feb 2027.
- Agent SEO reviews of the update: `agent-technical.md`, `agent-onpage.md`, `agent-local.md` in the same folder.
  Director decisions: open-account "front of the queue" stays (selling point); "reviewed within one working day" true.
  Still for the directors: GBP service area/posts, citations, gallery alt text in the old site admin.

## NEXT JOB: Sophie, the AI phone agent (directors, 12 Dec 2026). Start a FRESH session for this.
Already built (see Session log 24 Nov–5 Dec): Twilio voice route `/webhooks/ai-voice?secret=…`, tools (quote, booking,
my_booking, request_change, find my driver, message), ElevenLabs tool endpoints `/webhooks/voice-tools/*` + post-call
`/webhooks/elevenlabs`, setup page **AI phone calls → Voice setup** (`/phone-calls/setup`: prompt, tools, URLs to paste),
**Test Sophie** (`/phone-calls/test`, type as a caller; shows the AI error reason if it fails).
To finish, in order (mostly director clicks):
1. Test Sophie in the Command Centre; if "trouble on the line", read the shown reason (key / model / credit / timeout) and fix that first.
2. Quick trial without the human voice: point the spare Twilio number 07700 159929 "A call comes in" webhook at the
   URL shown in Voice setup → Quick start. Ring it and test quote / booking / "where's my driver".
3. Human voice: create the ElevenLabs agent, paste the prompt + tool URLs from Voice setup, import the Twilio number
   in ElevenLabs (no Twilio keys go into our app), set ELEVENLABS_WEBHOOK_SECRET.
4. Only when happy: move the office landline/forwarding to Sophie. Keep the "nothing auto-sends to customers" rule.

## Session log (newest first, one line each)
- 18 Dec 2026 (m): Short-notice note on the website form is now a gold info box (was red error style); thank-you text: 'our office will contact you shortly to confirm your driver, then we'll send your payment link' (the customer sees the normal price at step 2; no payment taken until confirmed). NOTE: AiFindMyDriverTest 'surname and rough pickup time' fails when run near midnight UTC (times cross midnight), pre-existing, not a regression.
- 18 Dec 2026 (l): Short notice saved as a request on the standalone /book page too (same as /widget/book). False 'X has declined location' alert fixed (Tayyab set off then got it): cet-track.js only reports a decline the phone confirms via the Permissions API and never while the page is hidden; reports 'granted' on any GPS fix; server sends no 'declined' alert if a DriverLocation fix arrived in the last 10 min. Phone location OFF still alerts. cet-track.js v=20261218, sw cache v40.
- 18 Dec 2026 (k): Website short notice is NEVER refused (directors, after a customer was lost: Hallam Towers S10 3AZ -> Harley Street Clinic W1G 7AE, gave up at step 1, no contact details). Inside the 8-hour window the widget lets them continue with a note; the booking is saved with every detail, meta['short_notice'], no card link; critical office alert '⏱ SHORT NOTICE — call them now'; done page says the office will contact them. Only a time already passed is sent back ('That pickup time has already passed…'). CLAUDE.md resilience rule updated. The older /book public form (PublicBookingController) still applies the 8h rule.
- 18 Dec 2026 (j): Welcome email now leads with 'email us at admin@ with the journey details + account number and we'll book it in'; online booking and call/WhatsApp follow as alternatives. Account invoice: larger journey text, PO on the date line, rows never split, 'Page X of Y' when longer than one page (15 journeys = 3 pages). Directors about to create Accent Wire's account (Steve Webster) and send the welcome.
- 18 Dec 2026 (i): Monthly account invoice redesigned in the booking-invoice style (pdf/invoice.blade.php), one page, with the business-account bank (config cet.account_bank: Central Executive Transfers LTD, 04-06-05, 25560929) and a Square card link titled 'Invoice CET-YYYY-NNNN · Account ACC##### · DD Mon YYYY' (invoices.payment_link, needs migrate 2026_12_18_000003; order ref COVER-ACCINV-<number>; webhook marks the invoice + jobs paid and alerts). Draft Business Account Terms in docs/legal/business-account-terms-draft.md; directors chose NOT to send formal terms to clients (keep on file). Website T&Cs line 'Invoices are due within 30 days' to be changed by the directors (public_html is off limits to us; paste-ready wording given in chat).
- 18 Dec 2026 (h): New business accounts default to payment 7 days after the monthly invoice (directors: due by the 8th); legal suffix tidied (ltd->Ltd, plc->PLC); invoice lines no longer repeat the date. Team advice: 7 days standard, 14 as a concession, 30 only for big clients who insist (with credit limit + right to pause). NOTE: public T&Cs say 'Invoices are due within 30 days' — directors to change that line on the website (not touched by us) or let the account terms override it. Check Settings -> Invoice details for VAT no., registered address, bank.
- 18 Dec 2026 (g): Foreign-passenger changes deployed (directors approved after screenshots). Driver details to a passenger with a non-UK number open 'This is the Central Executive Transfers office.' and give one number to CALL the driver (texts can't reach them); the reminder's airport-arrival line tells any foreign-number passenger (passenger's number OR booker's) to message the office once landed; the masked-line transcript on the booking page has '📲 Send to passenger on WhatsApp' on each driver text when the passenger's number isn't UK (manual wa.me, prefixed 'Message from your driver X, sent via the office'). Nothing sends automatically.
- 18 Dec 2026 (f): Business account numbers are now ACC + 5 random digits (ACC40318; directors: CET would be confused with bookings CET-01949A and invoices CET-2026-0001; random so the count isn't revealed). Existing MP numbers (MEPS MP1001 etc.) unchanged. The New account form reserves the number on open (hidden account_code, shown on the form), Preview email shows it, Create keeps it unless taken/malformed.
- 18 Dec 2026 (e): '👁 Preview email' on the New business account form (renders the welcome email from the boxes as typed; account no. shown as MP·····) and on each account page (accounts.welcome-preview). Sends nothing. Steve Webster (Accent Wire) account about to be created by the directors.
- 18 Dec 2026 (d): Deployed (needs migrate: 2026_12_18_000001 settle old account invoices, 000002 cover_drivers.company). (1) Welcome email for business accounts (AccountWelcomeMail: account no., how to book on account incl. 'email/call/WhatsApp and we'll book it in', billing, My account, T&Cs + cancellation links); office-only send via 'Send welcome email' on the account page or the approve/create tick. My account shows the account box, each booking's payment (paid by card / on account / invoiced / paid) and the account's invoice PDFs (own account only). (2) Monthly invoices now take every account journey in the month except cancelled (left-open and no-shows included), never one already invoiced/paid. Directors said nobody owes us but Silverline: one-off migration marked all account invoices issued before 18 Dec paid and cleared the JELD-WEN overdue alerts. (3) Alerts: alerts with no booking link to their page (WatchdogEvent::url(), AdminAlerts::notifyLink for pushes); an unpaid CARD web booking gets ONE urgent alert (no +2/+5 repeats) and its web_booking/new_booking_repeat/unpaid_* alerts are acknowledged when the fare is paid (BookingStatusService::clearUnpaidAlerts). Unpaid 24h (amber) and 3h (red) reminders unchanged. (4) Drivers directory 'Works for (company)'; Naveed + Hamza Mazhar = Silverline, Mercedes EQS (guarded single-match migration). Their pay lands on one Silverline payroll card; Silverline's unpaid cover jobs are listed as 'Less what Silverline owes us' with the net; Mark all paid settles those cover jobs by offset (oldest first, never beyond the pay). Still held: foreign-passenger commit.
- 18 Dec 2026 (c): Account invoices: Invoices page has Outstanding/Overdue totals + tabs, Mark paid (date, undo; the invoice's jobs follow; no email). cet:invoices-overdue daily 09:10 flags past-due invoices and alerts the OFFICE once (alert type invoice_overdue), Monday reminder of all still overdue; customers are never chased automatically. Account page shows unpaid/overdue. Office booking form: 'Account (invoiced)' hidden until a business account is chosen (auto-picked from the customer's email via the option's data-emails). Customer page: 'Make this into an account' opens the New account form pre-filled (contact from the customer, company/address from last VAT details or a 'X Ltd, …' booking address). Directors' question open: a fuller welcome email for new accounts (terms, bookings).
- 18 Dec 2026 (b): Business accounts from the office: Accounts -> '+ New business account' (company + main contact, approve-now default on; contact emailed ONLY if ticked). Account page: Edit details (terms, VAT, invoice email, cost code) and Add/Remove booker (a booker's email unlocks 'Account' online; their customer record is linked). Office booking with Payment = Account and no Corporate account: filled from the customer's account by email, else refused, so an account job never misses the monthly invoice (cet:generate-invoices, 1st 06:00, auto-emails the PDF to the billing email). Steve Webster / Accent Wire asked for an account; Bob's return CET-01949B moved to 10:30 (Zee ok).
- 18 Dec 2026: Outreach deploy. (1) Partner chauffeur firms have brought no work (directors): new partner emails capped at 2 a WEEK (config outreach.batch.partner_weekly_limit / OUTREACH_PARTNER_WEEKLY_LIMIT; 0 stops them), still max 1 a day, NO top-up with partners when businesses run out (shorter batch instead), and partners get ONE follow-up then 'Close - no reply?' (businesses keep two). (2) Outreach 'Reach on LinkedIn (never emailed)' view: open prospects never emailed, for the LinkedIn people finder. (3) docs/growth/sales/batch-M-wealthy-client-partners-dec-2026.csv: 18 firms serving wealthy clients (prestige dealers, prime estate agents, wealth managers, schools, golf clubs, venues), 8 published emails; referral rates marked [CONFIRM with directors]. Held, NOT deployed (directors: 'leave for later'): foreign-passenger changes (office-signed driver details, reminder fix, WhatsApp relay button) - on the session backup branch.
- 17 Dec 2026 (g): Outreach: 'People to reach on LinkedIn' on every prospect page. Companies House (free official API, key in Settings → Companies House, write-only) finds the CURRENT people officers (resigned + corporate officers left out); bulk `php artisan cet:outreach-find-directors --limit=50` uses EXACT active name matches only (unsure ones are picked by hand). Role searches (Commercial Director, MD, EA, PA, Office Manager, Ops Director, HR, Travel), a ≤200-char connection note + follow-up message per person, paste-profile + status tracking (prospect_contacts table, migration 2026_12_17_000001; prospects.companies_house_number). The system NEVER searches or messages LinkedIn itself (LinkedIn restricts automated accounts) — a person clicks and sends. Batch L prospects: docs/growth/sales/batch-L-whole-area-dec-2026.csv (+ batch-L-import-ready.csv for Outreach → Import; the full CSV's email_source_url column would make the importer fill-only).
- 17 Dec 2026 (f): Driver ring-only note no longer says 'US/Canada' (directors: drivers only see the UK masked number). Now: 'Ring the customer only. Texts don't reach this passenger.' Directors said NO to the driver-link notification banner changes (left as they were).
- 17 Dec 2026 (e): Driver job screen: on a US/Canada (+1) passenger number (Booking::passengerTextsDontDeliver, the number the masked line reaches) a red 'Ring the customer only. Texts don't deliver' row. Team review (product, comms, ops agents): do NOT build an automatic WhatsApp relay (passenger would think the office WhatsApp is the driver; breaks no-auto-send; deferred Sep 2026). Directors to check Twilio Voice geo-permissions US/Canada + one test call; set WhatsApp Business away message 'This is the CET office. To reach your driver, call +44 7575 583899'.
- 17 Dec 2026 (d): Directors: DRIVER messages go to the PASSENGER being met. Driver details, 'driver arrived' and the tracking link use Booking::driverMessageNumber() (lead passenger's own mobile, else the booker); already-queued driver-details/tracking messages follow it (Message::recipientNumber) and Customer Comms shows who each message goes to. Confirmations, invoices, pay links, passenger-on-board stay with the booker. Masked SMS: a text matched to a job that FAILS to send (Twilio 21612 = UK line can't text a US number; Zee -> Bob Feeser 08:54, and 14 Dec WHSmith T3) now alerts 'Text NOT delivered' on the booking and replies to the sender 'non-UK number... ring them on this same number'. It used to say 'not linked to a live job' / 'couldn't connect'. Twilio can't text US numbers from the UK line - drivers must RING foreign passengers.
- 17 Dec 2026 (c): Masking panel (booking page): booked for someone else, it now shows the PASSENGER (lead number, flag + place, 'the driver's masked line connects to this number', foreign-number note) with its own 'Call passenger from office line' (office-call who=passenger), and the BOOKER separately. It labelled the booker's number 'Customer' (CET-01949A: Steve's UK number shown, Bob's US number missing). Routing was already right: the switchboard dials currentCustomerContactNumber() = the lead passenger. Open: driver-details/arrived/reminder WhatsApps still go to the booker - directors to decide if they go to the passenger.
- 17 Dec 2026 (b): Flightradar24 button opens the RIGHT flight by itself. Codeshares (DL5980 sold by Delta, flown by Virgin as VS128 - FR24 only files the operating flight): hourly `cet:resolve-codeshares` asks AviationStack once per flight number (upcoming 3 days) and stores meta['codeshare']; flightRadarUrl() follows it and the job shows 'flown as VS128'. Sister airlines added to the ICAO->IATA map (EJU->EC easyJet Europe, EZS->DS, WUK->W9, WMT->W4, JAF->TB, TUI->X3, TFL->OR, LDM->OE, RYS->RR, AMQ->AL, LOG->LM, NOZ->DY, EWG, VLG, AEE, BCY, JBU, WJA). Key lives in Settings -> Flight data (DB, write-only, never in git). The DELAY watcher (cet:check-flights, every 15 min, moves pickup times) stays OFF unless the Settings tick-box is on - it would burn the free ~100/month plan. FR24's own search is Cloudflare-blocked for servers (not usable).
- 17 Dec 2026: Driver LOCATION STATE reported to the office (directors: 'how do I know if Zee declined it or already had it off?'). The job screen / driver link posts what the phone says (granted / prompt = not answered / denied = declined or blocked for the site / off = phone location switched off / unsupported browser) once per change to job/{token}/loc-state or driver/jobs/{id}/loc-state -> meta['loc_state']. Shown on the booking page (Driver row) and dispatch board; a 'location_blocked' alert fires when it turns denied/off/unsupported on a live job (once per change) and the blocked-tap alert now names the case. A declined site permission can't be re-prompted by any website: the alert/driver screen give the phone-settings steps. sw.js CACHE_VERSION v39 (cet-track.js changed).
- 16 Dec 2026 (e): Directors: a 10-digit number is NOT a UK number (UK = 11 digits with a 0). Bare 10 digits become +1 only when they can ONLY be US/Canada (real area code, valid exchange, can't start a UK number - e.g. 2125550123); anything that could be UK-missing-its-0 or another country is kept as typed and the office is asked ('add the 0 if UK, +1 if US'). Google libphonenumber shows 42% of UK mobiles typed without the 0 are valid US numbers, so guessing either way risks the wrong person. Checked: 38,984 inputs - 38,110 correct, 874 held with a warning, 0 saved wrong. Numbers ALREADY on file as bare 7xxxxxxxxx are still dialled as UK mobiles (Phone::storedE164 - masked line, Twilio, WhatsApp resend) so existing calls keep connecting; WhatsApp resend refuses any other bare 10-digit number.
- 16 Dec 2026 (d): Edit booking, return trip: tapping a vehicle card now takes that card's price for BOTH legs (the return leg's old figure is cleared so it follows the live quote). CET-3D497A: Executive card £220 tapped but the old £52.50 return kept the total at £105. A locked outbound price (keep_out_price) is untouched. Directors: re-open CET-3D497A, tap Executive, save.
- 16 Dec 2026 (c): PHONE ACCURACY (checked overnight against Google libphonenumber, ~39,000 typed inputs from 90 countries; wrong saves 1,740 -> 28, those 28 = rare bare US 5xx/6xx numbers, now WARNED not silently saved). Lead passenger number box has NO country picker: the system recognises the country (data-phone-auto + GET /phone/lookup, office-only) and tidies the layout on leaving the box. Fixed: '+353 (0)85...' style kept the 0 for every country but UK (live bug, can't dial/WhatsApp) - stored ones listed by READ-ONLY `php artisan cet:phone-audit`, correct by hand; numbers written with +/00 never re-read as bare; bare 10 digits UK unless they can't be UK and have a real US/Caribbean area code (2125550123, Cleveland 440); UK landline missing a digit now warned; return leg no longer loses its own lead number on an outbound edit; two numbers / extension in one field shown as typed; masked line, Twilio proxy/log and WhatsApp resend read numbers via Phone. NOT changed on purpose: the website's in-browser number check (cet-phone-check.js) - making it stricter would block more website bookings (directors: a phone number never blocks a booking). Business review: docs/growth/business-improvements-2026-12-16.md.
- 16 Dec 2026 (b): Phone numbers are laid out the way their country writes them (+1 (203) 274-0294, 0114 399 8242, 020 7946 0018, +353 86 088 9895, +33 6 12 34 56 78) and foreign numbers say where they're from (US/Canada by area code: 203 = Connecticut) - App\Support\Phone::display()/location(), area codes in App\Support\PhoneAreaCodes (generated from Google libphonenumber geocoding data, Apache 2.0, plain PHP so no composer step). Booked for someone else: the CUSTOMER confirmation shows the lead passenger's mobile only, never the booker's number (booker reached by email) - directors, 16 Dec 2026 (Steve Webster / Bob Feeser). Office email + booking page still show both, with flag + place for foreign numbers.
- 16 Dec 2026: Reassign an ACCEPTED job to a different driver: the job history now records accepted -> allocated with 'acceptance cleared, new driver must accept' (it logged accepted -> accepted though the status was already reset to Allocated since 25 Nov). Directors asked: once re-allocated, the acceptance goes and the new driver must accept again.
- 15 Dec 2026 (b): Office menu combined (directors: 'too many sections doing the same job'). ~47 items -> 27, defined once in App\Support\AdminNav; related pages are one item with tabs on the page (partials/admin-page-tabs), no URL removed. Sections by daily use: Today, Money, Customers, Drivers & fleet, Growth, Admin. Red counts (unallocated next 48h, new enquiries, unpaid invoices, documents to review/expiring), 'Pages' in the search, one section open at a time, and per-director Customise menu (/menu: up to 6 pins + 4 phone bottom-bar buttons, stored in settings 'nav_prefs.{id}', no migration). Calendar untouched; driver/corporate menus unchanged. Test: AdminMenuTest. Also: US lead-passenger numbers save correctly (+1...) and the masked line connects the driver to the lead passenger; US texts still fail (21612), so call instead.
- 15 Dec 2026: Cancellation email no longer lists a COMPLETED journey under 'Still booked' (CET-507515: return cancelled after the outbound ran). Test: ReturnTripChangesTest. Also 15 Dec: business card designs (navy Option A in six font pairings A1–A6, print-ready PDFs) on backup/work-in-progress in docs/growth/business-cards/options; directors liked navy, removed company no./licence, added 'Chauffeur Service'; font choice pending. JELD-WEN (Claire) asked to cancel Christian Michel's return CET-72E85B and keep it as account credit: office told how (cancel return only, tick 'keep as account credit').
- 14 Dec 2026 (g): Return trips: the office now PICKS which journeys say UPDATED. Tick-boxes by 'Email the customer the updated booking' on the booking page, pre-ticked with the app's guess; Preview updated uses the same ticks; the tick wins over detection (none ticked = no tags). Fixes CET-72E85A/B (untick the outbound). Test: ReturnTripChangesTest.
- 14 Dec 2026 (f): New-booking email PREVIEW now shows the lead passenger (and booker) when 'Booking for someone else' is ticked (Bob Feeser / Steve Webster were missing; the saved booking always had it). Test: AdminReturnAddressTest. Open: CET-72E85A/B still tagged both legs UPDATED (edit saved before the fix); office told to use the normal Resend confirmation for it.
- 14 Dec 2026 (e): S Class added as an OFFICE-ONLY vehicle type (Backend only: never on the website/widget/corporate portal; quote-only, price typed by hand; no rotation; paste-a-booking maps 'S Class'). Needs `php artisan migrate` (2026_12_14_000001, uses `VehicleType::ensureSClass()`). Test: SClassOfficeOnlyTest.
- 14 Dec 2026 (d): UPDATED tag, final: the edit form marks only the leg(s) whose customer-facing details changed (meta changed_for_customer, set in BookingController::update/setPrice, cleared by Booking::markCustomerEmailed); the updated email tags exactly those. Older-trip fallback compares values not formats. Directors: 'only the leg I edited says UPDATED, keep the other clear'. Test: ReturnTripChangesTest (real edit form). S Class (office-only vehicle type) built and on backup/work-in-progress, awaiting deploy (has a migration).
- 14 Dec 2026 (c): UPDATED tag on older trips (emailed before snapshots, e.g. CET-72E85A/B) now reads the edit history (audit log, `Booking::customerFacingChangedSince()`) since the trip was last emailed (latest stamp on ANY leg), so a leg that was only re-saved isn't tagged. Test added to ReturnTripChangesTest.
- 14 Dec 2026 (b): Updated-booking email tags UPDATED only on the leg whose details changed: every customer email saves a snapshot per leg (meta customer_email_fingerprint, `Booking::markCustomerEmailed()`), compared at send time. Older bookings without a snapshot keep the edit-time rule until their next email. Directors decided: no US Twilio number / A2P registration / RCS for masked texts (masked SMS can't reach +1 numbers, error 21612). Overseas customers: driver calls the masked line, office WhatsApps. Open: optional 'overseas number: call, don't text' warning on the driver screen (offered, not yet asked for). Test: ReturnTripChangesTest.
- 14 Dec 2026: Top search finds a driver by name, number or reg (their car, Drivers directory, or a reg typed on a job / extra car); each result shows number + reg to confirm, and opens every job they've done. A vehicle result (e.g. BO55 XXN) names its driver and opens their jobs. The driver's job list now includes jobs they ran as an extra car. No migration. Test: DriverSearchByRegTest.
- 13 Dec 2026 (b): Payroll "Mark all paid" now also pays the extra cars on that driver's card (it left Majid's Car 2 £297 owed after the card merge). Test added to PayrollExtraCarSameDriverTest.
- 13 Dec 2026: Payroll: an extra car's pay now lands on the driver's own card, matched by phone (last 10 digits, like the driver app) before the typed name — Majid's Car 2 job (typed "Majid") showed as a separate card from Majid Ali. Test: PayrollExtraCarSameDriverTest. Also 12–13 Dec: Sentura Chauffeurs competitor research (public sources; young Chesterfield operator, ~39 reviews, many SEO town pages, no evidence of high volume) in docs/growth/competitors/sentura on backup/work-in-progress; new personal cloud environment 'cet-command-centre' (staging + TikTok hosts allowed). Open: Sophie test needs the X-CET-Secret network secret added to that environment.
- 12 Dec 2026 (b): 'Our Fleet' (/gallery) added to the main menu on every page (desktop + phone), menu never wraps at mid widths; robots.txt now has the Sitemap line; /booking-success sends X-Robots-Tag noindex (public/.htaccess). Live SEO retest by seo-technical agent: all 29 sitemap pages pass (report docs/website-update/2026-12-11-upload/seo-retest.md on backup branch). acme cron installed (4x daily). Director submitting sitemap in Search Console. Remaining limits are off-site: citations/links, Google reviews, recrawl time.
- 12 Dec 2026: Website polish LIVE + verified (29/29 pages vs approved, phone screenshots): scroll/entrance animations (reduced-motion safe), review carousel (arrows/dots/swipe) on Manchester/Heathrow/Executive/Corporate, unique 'Meeting your driver at X' + town-fares FAQ (with schema) on all 10 airport pages, booking 'Included in your fare' removed, event hero swapped, layout fixes (<style> restore, <picture> display:contents, gallery eager, table overflow). Two ui-designer agents reviewed every page (no blockers; reports in docs/website-update/2026-12-11-upload/review-*.md on backup/work-in-progress). cPanel Force HTTPS ON for the main domain (http/www -> https, 1 hop). Open: Search Console sitemap submit; acme --install-cronjob; one footer/CTA across all pages; real photos. Source of truth for the site: pkg built by docs/website-update/2026-12-11-upload/tools (polish.py + rebuild.sh) on backup branch.
- 11 Dec 2026 (d, ~22:35): Website update LIVE and verified (29/29 pages, booking form, redirects). Old backup zips moved out of public_html. Open: Force HTTPS, acme --install-cronjob, Search Console sitemap.
- 11 Dec 2026 (c, late): Live site broken ~20:31 by an old zip extracted into public_html, restored ~21:40 (see START HERE). Staging cert expired and renewed. Website update rebuilt as `cet-website-update-LIVE.zip` (permissions fixed), ready to upload. Customer page "booked for others" fix deployed earlier.
- 11 Dec 2026 (b): Booked-for-others also matches ETO's "JELD-WEN UK - Claire Green" booker form and the email parser's customer_email (page went 19 -> 20 only). Expect ~32 outbound trips on Claire's page.
- 11 Dec 2026: Customer page Trips count + Trip history now include jobs the customer BOOKED for others (filed under the passenger; matched on booker email / booked_by / booker_name / "Booked by" in calendar notes, Customer::bookedForOthers), shown as "for {passenger}" in the one list, no separate section (directors: Claire Green always books for others; page said 19, true total ~36). Migration merges duplicate Claire Green #340 into #614 (guarded). Checked the 18 May ETO CSV: every real booking is in the system except WKA9WQ (30 May, £115, completed+paid) - one-row import file given to the office; VFMMYEb never happened. Erin/Cashel trade reply drafted (Outlook connector is read-only). Test: CustomerBookedForOthersTest.
- **10 Dec 2026** — Settings → Zones: S36 added to Sheffield in the saved list and every built-in zone synced (merge only, office edits kept, no fare changed — migration 2026_12_10_000001); a read-only "Special pricing rules" panel lists the rules that live in code (S36 Heathrow +£30, S25/S26 MAN uplift, deep zones, London, mileage towns, meet & greet, holidays) so Maj can check them. New booking: Ex VAT / Inc VAT view toggle on the vehicle prices + "Inc VAT: £x" under the total (display only, never changes the saved price; remembered per browser).
- **10 Dec 2026** — Pricing: S36 (Penistone, Stocksbridge, Deepcar) now on Sheffield's fixed fares, +£30 to Heathrow only (Executive £320 each way; was mileage £365/leg). QuoteService zone prefixes + localUplift; PenistoneS36FaresTest.
- **10 Dec 2026** — Website form last page: optional "Exact address" box (house name/number, directions, what3words) shown only when the picked address has no house number; goes on the FRONT of the address (both legs). Driver gets a free what3words link; Waze/Maps/geocoding get the address without it. Extras folded into one white "Extras" card; wedding ribbons show only the price for the chosen vehicle (minibus/V-Class £50, car £30) and are NOT offered/charged on the Rolls-Royce. Extra-details hint no longer asks for the address. OPEN: S36 (Penistone/Stocksbridge) is in NO fixed-fare zone, so it prices by the mile (Penistone→Heathrow quoted £365/leg).
- **10 Dec 2026** — Booking form Customer step: Full name, Mobile number, Email first; then a "Booking for someone else" tick that opens Lead passenger name + Lead passenger number (ticked automatically when a booking already has them; unticking clears them).
- **10 Dec 2026** — FIX: creating a return (CET-65F12A) 500'd — the copy kept the outbound's UNIQUE driver_link_token (and tip_token); every *_token column is now cleared on the new leg. A new return added via Edit now starts UNPAID (no deposit, no outside reference) — it was copying the outbound's "paid". The form's total bar now follows outbound (locked) + return price. Tests add the live-only token columns (ReturnLegUniqueTokensTest); verified end-to-end in a real browser.
- **10 Dec 2026** — Create return on a finished job: that job's price is locked on the form (keep_out_price) and the trip total = it + the return price (Kevin Mullen: £105 + £115 = £220; it showed £105). Confirmation emails never list a journey that's already FINISHED, so a return added to a completed job is confirmed on its own (its details, price, pay link).
- **10 Dec 2026** — "↩ Create return leg" now opens the FULL Edit form with Return picked and every return field filled from the outbound (ends swapped, same passengers/luggage/names/vehicle/payment/VAT); the office adds the time/flight/price and saves. A finished job's price never changes (no 50/50 split); the new return gets the outbound driver. "⛓ Match existing return" is its own button. Edit never emails the customer.
- **10 Dec 2026** — Returns: "Create return leg" now also on COMPLETED one-way jobs (none of the finished run, pay or settlement carried over). A created OR office-matched return follows its outbound: passengers, luggage, passenger name/mobile, booker, vehicle, child seats and the SAME driver (rotation: paired return inherits, no advance; non-rotation: same driver). Office-edited fields on the return are kept; running/finished returns never touched. Note: "Pending" = not yet allocated to a driver, not unpaid (Usha CET-69551A/B is paid).
- **10 Dec 2026** — Booking form: new optional **Passenger's mobile** (meta lead_phone) under Passenger name on New/Edit booking; the website's "booking for someone else" passenger mobile is now saved there too. Masking connects the DRIVER to the passenger's mobile (Booking::leadContactNumber); confirmations/invoices/pay links stay with the booker. Shown on the booking page with Call/WhatsApp. Directors: never say "the directors drive"/owner-run in any public copy (CLAUDE.md, sales kit, product-marketing). Marketing Council skill added (.claude/skills/marketing-council, MIT); sessions in docs/growth/council/ on backup/work-in-progress.
- **9 Dec 2026** — Website booking form: VAT number is now OPTIONAL on a VAT-invoice booking (business name + address still required) — it stopped real bookings (Usha Champaneri / Morningside, Abi Atkin). Booked Usha's return CET-69551A/B via the Claude API from the booking log, nothing sent to the customer.
- **9 Dec 2026** — Driver app: a driver added as an EXTRA car (matched on phone, last 10 digits) now sees that job in My jobs ("Car 2 · Allocated"), opening their car sheet — Maj couldn't see his Car 2 job.
- **9 Dec 2026** — Multi-car jobs: readable "What's in this lead car" box; per-car luggage split (suitcases + hand luggage, lead takes the rest); automatic per-car driver pay = fare ÷ cars × 90% for lead AND extra cars (re-splits on add/remove/fare change, typed or paid figures untouched); extra car sheet says "Collect nothing" and shows its own car/reg.
- 9 Dec 2026: Top search finds any piece of a reference, with/without the dash, reference matches ranked first. Driver offer luggage uses the booking's own counts once luggage was changed (CET-FC1A88 page 2, offer said 3). Booking::rotationGroupKey(): a linked leg counts in the FIRST leg's rotation group (local job + Heathrow return = free roam; the LHR leg is not in the LHR order). New rule: unapproved work goes on backup/work-in-progress (never deploys). DKIM steps sent to directors (pending).
- **9 Dec 2026** — Driver app: "I've arrived at stop" now uses the same GPS buffer as pickup/drop-off (1.5 mi, airports 2.5 mi) instead of 200 m — a driver was blocked at the Manchester Airport P3 car park (CET-2B85BB). Website round 2 (design, readability, compliance, SEO) is on `backup/work-in-progress` only, preview v5; director decisions listed in its CHANGES.md. PVT Gmail now sends as "Central Executive Transfers".
- 9 Dec 2026: Top search (QuickSearchController) matches lead passenger, booker and cover-operator names in any letter case (MySQL JSON values compared case-sensitively: 'Jwave' missed 'JWave'). Email junk: Ltd domain centralexecutivetransfers.co.uk has NO DKIM (M365) — directors to enable in Defender + 2 GoDaddy CNAMEs; PVT domain (Resend) has SPF/DKIM/DMARC reject OK, junking likely new-domain reputation + pay links. Website update v1–v3 commits were lost (unpushed, container replaced); rebuild from the preview artifact (W1cNj5QS7zdLLmGTvZHW2D) + the pushed website backup.
- 7 Dec 2026: Drag rule (directors): an airport/destination we already cover (Heathrow, MAN, London, ports…: QuoteService::airportKeyIn) never carries the drag when both ends are away; only the run to the OTHER end counts. Langar Hall → Heathrow ~£330 (was £570); Kidderminster ↔ MAN unchanged £400. PricingAccuracySweepTest and CLAUDE.md updated.
- 7 Dec 2026: Office booking form: when the office's own price is kept (Edit / deals / hand-priced quote requests), the breakdown shows 'Live quote for this route £X' and 'Your price (kept) £Y' instead of a 'Total' contradicting the big figure (CET-34EEF9 £330 kept vs £570 live). Migration 2026_12_07_000007 fixes 'Booked by' on past QUOTE REQUESTS from the booking log (CET-34EEF9: Oscar Cetnarowski typed his own name; it said Marty Neese).
- 7 Dec 2026: Earnings count a cover job only as our margin (cover_for amount − payroll pay, floor 0): Booking::earnedRevenue() + Booking::revenueSql() (MySQL JSON_UNQUOTE/JSON_VALID-guarded, SQLite json_extract) used by ReportService, DashboardController and the Review page. Normal jobs unchanged.
- 7 Dec 2026: CET-E193A5 (8 Dec 09:00 SMP S4 7UR -> MAN T2, 5 pax, Standard Minibus) booked via the Claude API as a Silverline cover job: migration 2026_12_07_000005 sets cover_for Silverline £130, payroll pay £130, card (not account), £130, NON-VAT (PVT LTD), and moves the flight line out of driver-visible special requests into the office note. Migration 2026_12_07_000006 fixes 'Booked by' on all past website bookings from the booking log's typed name (CET-34EEF9 said Marty Neese, booked by Oscar Cetnarowski). Calendar events untouched: fix 'Booked by' there by hand. OPEN: directors want cover jobs counted in earnings only as our margin (cover amount - driver pay), not the gross.
- 7 Dec 2026: Phone box (office/web/widget, Phone::normalise + cet-phone-check.js v4 + _phone-input): reads pasted numbers like ETO did — country from +/00 anywhere in the paste ('Tel: +33 …'), from an 11+ digit number with no leading 0 (33664200656, 12162009800), or US 3-3-4 formatting (216-200-9800 → +1; Forged Solutions' Cleveland contact had saved as +44216…). The UK warning now sits under the number row (it crushed the box) and re-checks when the country changes. Known quirk left: a London number typed without its 0 ('20 7946 …') reads as Egypt +20.
- 7 Dec 2026: CET-2B85BB still showed £12 owed after the ledger fix: the booking page only reconciled jobs already marked paid. Now it also reconciles when card money is recorded (BookingController::show). Migration 2026_12_07_000004 settles CET-2B85BB and stamps that payment's customer/office emails + alert as already sent (directors: send nothing more). Motion Transport (operator, +44 7849 073283) NYE 31 Dec 23:30 S3 8AS -> The Warehouse Leeds LS1 2RG for artist jWave: book as a cover job, invoice via Ltd + 20% VAT (quoted ex VAT).
- 7 Dec 2026: A card payment with no open ledger line to tick now gets its own 'Paid online' line (Booking::reconcileLedgerFromFarePaid) — CET-2B85BB's £12 stop balance (first £138 paid from account credit) kept showing BALANCE OWED; clears on next page view. Balance-owed banner is now a thin one-line strip (directors: big box too ugly). Website update pages being reworked: directors say too much text — keep the originals, add only the essentials.
- 7 Dec 2026: (1) Payment alerts name the BOOKER who paid (bookerName), passenger in brackets — CET-2B85BB said 'Guillaume paid' when Claire paid; migration 2026_12_07_000003 backfills meta booked_by/lead_name on old jobs whose calendar notes say 'Booked by X' (customer record/prices/calendar untouched, tagged booker_backfilled). (2) Website 'Booked by' = the name typed on the form, not the matched record (Abi Atkin on TJ Curran's LB Foster record); migration fixes CET-1C1C26. (3) Drivers never see office-only lines (Booked by, 'Passenger: name (phone)', Discount code) — Booking::driverFacing(); office email keeps full notes (officeNotes). Remaining old jobs with no 'Booked by' evidence: fix by Edit (customer = booker, lead = passenger).
- 7 Dec 2026: Outreach: Pryor Marking Technology (Sheffield) and Hesley Group (Doncaster) added to batch K (emails from their own site/brochure), loaded by migration 2026_12_07_000001; they join the next batch. Directors to drop Fellowes (order inbox) and Batt Cables (Kent branch email) from today's batch by clearing their email. Liberty Steel Rotherham ruled out (in liquidation).
- 7 Dec 2026: Backup of the live website's public pages (all 32 sitemap pages + assets, read-only download, offline-viewable): docs/website-backup/2026-12-07/ and website-backup-2026-12-07.zip. Rendered pages only, NOT the server source/.env/database (use the host's cPanel backup for that).
- 7 Dec 2026: Airport pickups get 60 min free waiting (from the landing/pickup time), every other pickup keeps 15 (cet.waiting_airport_grace_minutes; Booking::waitingGraceMinutes checks airport_id or an airport pickup address). Matches the website's '1 hour free at the airport'. Waiting stays office-only (drivers see no counter).
- 6 Dec 2026: SEO revamp audit by 5 installed agents (read-only, directors approved reading public pages): docs/growth/seo/revamp-2026-12/00-START-HERE.md (10 ordered actions) + 01 technical (favicon set points at old logo.png/apple-touch-icon; 14 orphan pages; titles/descriptions too long; town pages ~88% identical), 02 local/GBP/schema/directories, 03 intent + rewritten airport page + 301 merges, 04 titles/descriptions for all 32 pages, 05 keywords/FAQs/content plan. Directors to confirm: Manchester £105 vs £100, free airport waiting minutes, DBS claim, remove hard-coded 5.0/104 rating, address to show, remove Doncaster Sheffield Airport.
- 6 Dec 2026: Installed third-party SEO agents (directors asked for the best from GitHub): AgriciDaniel/claude-seo (20 agents incl. seo-local, seo-maps, seo-technical, seo-content, seo-schema, seo-sxo, seo-geo + 29 skills, scripts in .claude/vendor/claude-seo, hooks NOT installed; its seo-audit = seo-site-audit) and wshobson/agents' 10 SEO agents (meta, keywords, structure, snippets, content writer/planner/auditor, authority, cannibalisation, refresher). See .claude/vendor/README-CET.md. Live site still off-limits; outputs are files for the directors.
- 6 Dec 2026: Search Console (1 Nov–4 Dec): 95 clicks / 7,928 impressions, flat; staging.centralexecutivetransfers.co.uk was showing in Google (home, /widget/book, /my-account). Every Command Centre response now sends X-Robots-Tag: noindex, nofollow (NoSearchIndexing middleware; not robots.txt, so Google sees it). Live-site findings for the directors/host (public_html untouched): www and non-www both indexed (needs one 301), money pages ranking 30–55.
- 6 Dec 2026: VAT report goes by BOOKING DATE (when the booking came through, created_at; ETO imports carry ETO's 'Created at'), from 1 Oct by default, not the journey date. Each row shows booked date + journey date.
- 6 Dec 2026: VAT report now covers EVERYTHING that landed in the Ltd (directors), every customer, from 1 Oct 2026 by default: Ltd card (Square / Tide link), invoice/bank, deposits, jobs marked paid by hand (⚠ flagged to check); NOT Stripe (PVT LTD, entity 'chauffeurs'), cash to the driver, or account credit. VAT to pay = 1/6 of money into the Ltd. Non-VAT-invoice customers show 'VAT taken from payment'. Split: from VAT customers / other customers. ReportService::vatInvoices + moneyIntoLtd. Not yet deployed (held for directors to check).
- 6 Dec 2026: VAT report recalculated (directors: everything a VAT customer paid into the Ltd INCLUDES VAT; customers who paid without VAT 'got away with it' and we take the hit). Per VAT-invoice job: Received (paid ledger/online + deposit + VAT top-up, capped at gross), VAT to pay = received × rate/(1+rate) (1/6 at 20%), Status Paid / Paid without VAT (−£short, never outstanding) / Part paid / Not paid yet; VAT outstanding only on money still to come. Old version said 'Outstanding' on fully paid jobs (it only trusted the separate vat_paid flag). CSV matches. Test: VatReportTest. Open question to directors: should non-VAT-invoice customers who paid INTO THE LTD (before the PVT/Stripe split) be on the report too?
- 6 Dec 2026: Directors: ALL waiting hidden from drivers. The via-stop "⏱ Waiting at stop" counter is gone from the driver job screen (shows "✅ Arrived at this stop"); stop and pickup times are still recorded and the office sees everything (waiting log + charge chips).
- 6 Dec 2026: Admin sees the waiting on EVERY booking, charged or not (Booking::waitingLog from the driver's taps): "⏱ Pickup: 20:36 → 21:08 · 32 min waited" (Arrived → Passenger on board) and "⏱ Stop 1: … 21:40 → 21:52 · 12 min waited", live "still waiting" while it runs. Office only; charging rules unchanged. Test: WaitingLogTest.
- 5 Dec 2026: Waiting on a COVER job is added to the operator's invoice on top of the agreed price (coverForAmount = agreed/fare + waitingCharge; invoice line says "incl. waiting £X"). Waiting itself is recorded as on any job (pickup wait frozen at Passenger on board when GPS confirmed at the pickup; each stop's wait from arrive → continue).
- 5 Dec 2026: Cover jobs (meta cover_for) are never "NOT PAID / BALANCE OWED": the passenger paid the other company, which owes us on the cover invoice (unpaidCardAmount → null). Booked CET-6B1E8D tonight via the Claude API (Silverline Ltd cover, Hogg Hall S32 2HL → 9 Celandine Gardens S17 4JJ → 10 Cardoness Drive S10 5RW, £60, Abdi driving; directors: full £60 to the driver). Migration 2026_12_05_000001 marks it cover for Silverline (£60), contact copied from their last cover job.
- 5 Dec 2026: Office form: when there's no price because the pickup or drop-off is empty, it says so above the vehicle cards ("Add a drop-off address to see prices"). ⇅ on the LAST stop with an empty drop-off moves that stop into the drop-off.
- 5 Dec 2026: (1) Duplicate customers: Geoffrey Bowen was on 3 records (#1 phone-only, #55 email, #584 web login) so his booking said "First booking". New Customers > Possible duplicates (/customers-duplicates; same email, or same phone + surname; choose which to keep; Merge moves bookings, credit, login, fills missing email/phone, keeps the earliest 'customer since', retires the others) and an amber "Same person on N records … Merge them" note on the booking/customer page (Customer::lookalikes, CustomerMerger::duplicateGroups/mergeInto). Test: CustomerDuplicatesTest. (2) Test Sophie said "trouble on the line" (AI returned nothing). The reason was only in the server log; AnthropicService now records the last failure (Setting ai_last_error) and Test Sophie shows it ('[TEST: the AI did not answer. Reason: …]'); Test Sophie waits 30s (live calls keep 12s). Tool schemas and history checked: valid. Cause still to confirm from the shown reason (key / model / credit / timeout).
- 5 Dec 2026: Outreach review: ~166 emailed, 10 replied (~6%), 92 of 256 researched firms have no published email. Call list for those 92 (switchboard where known: 48; who to ask for; LinkedIn people/company search links): docs/growth/sales/call-list-no-email-dec-2026.md/.csv. Docs only.
- 4 Dec 2026: Directors: drivers won't install Traccar Client, so the setup card is OFF the driver pages (partial driver/partials/background-gps kept; /webhooks/traccar stays dormant and harmless). The customer arrival-time / last-seen display covers GPS gaps instead.
- 4 Dec 2026: (1) Customer tracking page shows an arrival time instead of a frozen dot (`Services\Tracking\ArrivalEstimate`, free straight-line × 1.3, 20/40 mph): "Your driver is about 10 minutes away · updated 1 min ago"; after 3 min with no ping: "on the way · last seen near Howard Town, High Peak at 15:45" (postcodes.io reverse lookup, free, cached 6h). (2) Background GPS via the free Traccar Client app: `/webhooks/traccar` (GET/POST, OsmAnd query or JSON), device id = signed `cet-{userId}-{hmac}` (no storage), pings kept ONLY on a live job (recordPing rule). One-time setup card with copy buttons on My jobs + the driver job link (when the job has a driver account). Not yet tested with the real app on a phone. Tests: BackgroundGpsAndEtaTest.
- 4 Dec 2026: Booking page: a card trip that's PART-paid (price went up after payment, e.g. Claire's £10 stop) shows an amber "💷 BALANCE OWED: £X — paid £Y of £Z" instead of "NOT PAID", on every leg of the trip, with a "Request £X" button that goes to Email payment request on the leg that owes it (#email-payment-request). Directors: no driver push on job changes (office tells them). Tracking ideas discussed: Wake Lock, Traccar Client (free background GPS), ETA on the track page.
- 4 Dec 2026: ⇅ swap no longer pops open the Google address suggestions on both boxes (it fired an 'input' event; now 'change' only + blur).
- 4 Dec 2026: Customer email: (1) "UPDATED" only on a leg that really changed (legFingerprint before/after the Edit save; editing the return used to stamp the untouched outbound too); migration 2026_12_04_000002 clears the wrong mark on CET-2B85BA. (2) Each trip price line says what it includes: "incl. extra stop £10.00 + VAT" (VAT trips list ex-VAT lines, then VAT).
- 4 Dec 2026: ⇅ now shows on ANY stop with an address. With one stop it swaps the stop and the drop-off (stop first, or drop-off first; drop-off postcode follows); with 2+ stops it reorders them. Office (both legs), website and My Account.
- 4 Dec 2026: REAL cause of "added a stop, price didn't change": a pick from the Google address list fires a NON-bubbling change, so return stops picked from the list never re-priced. Now caught in the capture phase. Stop rows: one small ⇅ button (first stop moves down, others up; only shown with 2+ stops) + small ✕, so the address box is full width (office, website, My Account).
- 4 Dec 2026: Office form prices fixed (tested driving the real form): (1) the return is charged for exactly the stops in its own box; picking Return fills it with the outbound's stops reversed, and an emptied box = no return stops (return_stops_set); (2) your own price (Edit, or a typed deal) stays and any change shows at once as its difference (+/- stop, address, time, extras) instead of only a "Use £X" hint; (3) Edit quotes on load so the saved price is the starting point. Review & apply puts the customer's change cost on the right leg. Customer side no longer quotes prices on their edit (directors: "let them add it and we'll check").
- 4 Dec 2026: ↑ ↓ arrows to reorder stops (the order they're driven) on the office form (outbound + return), the website booking form (outbound + return) and the customer's My Account edit page. Saved in the order shown.
- 4 Dec 2026: Office form: every stop row (outbound and return) has a ✕ to remove it (the last one clears); the price re-quotes. Stops couldn't be removed before.
- 4 Dec 2026: Customers can REOPEN and edit a booking already made (My Account → ✏️ Edit this booking; a return opens the whole trip): times, addresses, stops per leg, passengers, bags, flight, vehicle + a note. Directors chose OFFICE APPROVES: nothing changes on the booking until an admin taps "Review & apply changes" (opens the office Edit form with the customer's values filled in; saving marks the request handled) or Handled (don't apply). Stored in meta proposed_change; the never-missed customer-request alert fires (critical, every 10 min). Price estimate = their current price + only the difference the change makes (e.g. +£10 stop). Customer gets a "changes received" email. Old free-text request stays as "Cancel, or send the office a message". Styles shared in widget/partials/account-styles. Tests: CustomerEditBookingTest.
- 4 Dec 2026: Return stops are now priced. The office form sends `return_stops` to the live quote (PricingController prices the return leg with them; none typed = the outbound's stops). On Edit, where the office's own return price is kept, adding/removing a return stop adds/removes the stop charge (+£10) on top. Test in AdminPricingStripTest.
- 4 Dec 2026: Customer change/cancel requests can't be missed (directors: "we MUST get notified"). `Services\CustomerRequests`: My Account and phone (Sophie) requests push to EVERY admin as critical (ignores alert prefs and "hold my alerts"), email the office, log a critical feed row, show a red banner on the booking (#customer-requests) plus a badge in Bookings and Dispatch, and re-push every 10 min (watchdog) until an admin taps ✓ Handled. Nothing changes on the booking automatically. Test: CustomerRequestAlertsTest.
- 4 Dec 2026: (1) Office form: the RETURN leg has its own "Return stops" (return_via_stops[]); create and Edit save them on the return only (Edit used to wipe/overwrite return stops with the outbound's). (2) Return vehicle cards use the same fit rule as the outbound (suitcase = 1.5 cabin bags, so Executive takes 3 carry-ons). Directors say luggage figures are wrong for most vehicles: real capacities still to confirm. (3) Changing the outbound's driver moves the linked return too (when it was on the same driver or none). (4) Running order: Turn / out-of-turn markers removed (directors). Test: ReturnStopsAndDriverTest.
- 4 Dec 2026: My Account (widget) follows a merged record to the live one, so Claire sees all her bookings (incl. office-made CET-2B85BA/B) and can request changes on them.
- 4 Dec 2026: ROOT CAUSE of JELD-WEN website bookings vanishing: the hidden anti-spam trap box was named "company"; browsers autofilled it with the customer's company, the booking was thrown away and the customer still saw "request received" (Claire: 2 Dec 18:43 full return, 4 Dec 11:43 return leg, both logged "spam"). Trap renamed cet_hp_note (autocomplete new-password) on the widget, public book and open-account forms; a filled trap now SAVES the booking and flags it (meta possible_spam, passed_through), never discards. Old "company" input ignored.
- 4 Dec 2026: FIX after the Claire merge: she was still signed in on the website as the retired "(merged into #614)" record. Customer::canonical() follows the merge, so the website session, phone matches and office bookings land on the live record; CustomerMerger now moves the website login and clears the phone on retired records; migration 2026_12_04_000001 fixes existing ones. Her 11:41 attempt (9 Dec 15:30 Bessemer → MAN, one-way) duplicates CET-2B85BB, already booked and paid; it stopped at passengers/luggage not chosen.
- 4 Dec 2026: Sophie answers questions about a caller's OWN booking (my_booking: matched on caller ID, or reference+surname, or surname+date; pickup time/place, vehicle, driver first name only within 24h, whether a balance is owed; never numbers) and passes CHANGE/CANCEL requests to the office (request_change: only a booking matched on that call; critical alert + office email; nothing changed). Both Twilio voice and ElevenLabs (new /webhooks/voice-tools/my-booking and /change-request, listed on Voice setup). Services\Voice\BookingLookup. Test: SophieExistingBookingTest. Directors to create the ElevenLabs agent for the human voice (C).
- 4 Dec 2026: Unpaid marker (directors, Matt Carr): a live CARD job with money owed shows a big red "🛑 NOT PAID: £X owed — don't carry out this job until it's paid" banner on the booking page (whole-trip total on a return, Request payment button), and a red "🛑 UNPAID £X" badge in the bookings list and on the dispatch board. Cash/account/no-price/finished jobs never show it. Booking::unpaidCardAmount. Test: UnpaidBookingMarkerTest.
- 4 Dec 2026: Booking page rotation order is now COMPLETE (Booking::rotationOrder): every live executive job on the route in the last 120 days, outbound AND return, matched by the address (not only "(MAN)"), newest first, up to 40. Shows Did it (driver on the job) and Turn (replayed strict Abdi/Maj order per car type; return legs follow the outbound) with ⚠ out of turn. Old logs with swapped from/to are no longer trusted for "whose turn". Test: RotationOrderCompleteTest.
- 3 Dec 2026: Research round 2: Fellowes UK HQ (Doncaster iPort) and Symphony Group (Barnsley) added to batch K (loader 2026_12_03_000003). LinkedIn target list for big firms with no published email: docs/growth/sales/linkedin-targets-dec-2026.md.
- 3 Dec 2026: Directors: missing pickup postcode = ADMIN marker only (banner on the booking page). No customer email notice, no ask-buttons.
- 3 Dec 2026: Missing pickup postcode is asked for afterwards: a yellow "Pickup postcode needed" box in the customer confirmation email, and an office banner on the booking page with Ask for postcode (WhatsApp / SMS, manual). Booking::pickupPostcodeMissing. Test: PickupPostcodeAskTest.
- 3 Dec 2026: A missing pickup postcode NEVER blocks a website booking (a Doncaster → Stansted customer gave up at "Please add the pickup postcode"). The server looks it up from the address (GeocodingService); if none, the booking saves with a "Pickup postcode missing" flag in meta passed_through. Test: WebsitePostcodeNeverBlocksTest.
- 3 Dec 2026: Batch K (South Yorkshire, "greater Sheffield region") loaded via migration 2026_12_03_000002: Sheffield Forgemasters, Gripple, Outokumpu Sheffield, Nuclear AMRC, AMRC Factory 2050, Westfield Health. Emails from their own sites. Research continues.
- 3 Dec 2026: Care companies (Cygnet, Voyage Care, Ariya Neuro Care…) also NOT target; whole-word match so Carey (partner) is safe; private hospitals and case-management firms are exempt. Closed by the same migration if not yet emailed.
- 3 Dec 2026: Directors: councils / public-sector passenger transport (school, SEND, DPS frameworks) are NOT our target market. Outreach never picks them (Prospect::isNotTarget); migration 2026_12_03_000001 closes un-emailed ones (Sheffield CC SEND, Barnsley DPS). Derbyshire DPS (already replied) left alone.
- 2 Dec 2026: Confirmation email for a booking made for someone else: "Name" is the booker (Claire Green) and a "Lead passenger" row shows the traveller (Guillaume Woringer).
- 2 Dec 2026: FIX: a booking paid by account credit showed double (£276 on £138): the page's ledger tidy ticked the automatic card line paid too. Now it counts credit; useCredit removes/shrinks the open card line it covers. Confirmation says the whole-trip amount and "from your account credit". New admin-only Office note (meta office_note; Claude API office_note param). Migration 2026_12_02_000005 fixes CET-2B85BA/B (notes → office note, removes the false card lines). Test in ClaudeOfficeAccessTest.
- 2 Dec 2026: Claude booked CET-2B85BA/B (Claire Green / JELD-WEN for Guillaume Woringer, MAN T2 8 Dec 07:30 ↔ Bessemer Park 9 Dec 15:30, U24629/U24630, Exec, VAT, £264) on the directors' instruction and paid it from her £264 account credit (balance now £0). No customer email sent. Rotation allocated Majid Ali.
- 2 Dec 2026: Booking FOR someone else: the booker is found by EMAIL (Customer::bestByEmail prefers the record with credit, then most bookings); the phone typed is the passenger's and is saved as that booking's contact (meta contact_override), never on the booker's record. Claire Green had two records because Bill's (+1 704) and Guillaume's (+33) numbers were stored as hers; migration 2026_12_02_000004 merges them into the £264-credit record (each booking keeps its number). CustomerMerger::mergeByEmail for future duplicates. Test: BookerByEmailPassengerPhoneTest.
- 2 Dec 2026: Claude office access (ClaudeOfficeController): read booking log, customers (with credit) and bookings; make a booking / use credit only when "Claude can make bookings" is switched on in Settings → Claude access. No customer messages; every write alerts the directors. Test: ClaudeOfficeAccessTest. Claire Green 8–9 Dec MAN return: website booking was stopped at 18:38 by the VAT Yes/No question; not booked yet.
- 2 Dec 2026: Booking page shows a "Full journey — £X due" box on a return trip with both legs unpaid (Booking::tripAmountDue, same rule as widget.pay): Email payment request for the full amount, WhatsApp full amount, Copy message + link. The lower Email payment request button shows the full-journey amount too. Test: FullJourneyPaymentRequestTest.
- 2 Dec 2026: ROOT CAUSE of CET-34EEF9 losing its email: the hourly cet:check-customer-links --fix re-filed a booking made FOR someone else (booker Marty, passenger Ralph, new phone) onto a new "Ralph Robinett" record with no email. The price edit was unrelated. Fixed: bookings whose booked_by matches the record are never moved. Tests: CheckCustomerLinksTest, PriceOnlyEditKeepsEmailTest (replays the real Edit form).
- 2 Dec 2026: FIX: editing a booking so it moves to an older customer record for the same person (matched by phone, no email) dropped the email the office typed; page then said "No customer email on file" though a confirmation had gone to oscar@ballard. Now the typed email is kept on that record. Test in BookerOnPassengerNumberTest.
- 2 Dec 2026: Website booking form now REQUIRES an email (directors: confirmations, prices, pay links all go by email; CET-34EEF9 was phone-only and could not be sent the quote). Phone stays optional. Test: test_a_website_booking_always_needs_an_email. Also: CET-34EEF9 Langar NG13 → Sofitel Heathrow quoted £320 (decided by directors).
- 2 Dec 2026: Cancellation email greets the BOOKER ("Dear Claire Green,") and names the lead passenger when different ("the journeys below for Bill Christensen have been cancelled").
- 2 Dec 2026: Website bookings now use account credit automatically (CustomerAccount::autoUseOnWebBooking): outbound then return, only what is held, skipped on quote requests and likely double clicks. Card bookings pay only what is left; the done screen says "£X credit taken off". The monthly account invoice deducts credit used (negative line). Cancelling a credit-paid job puts the credit back on account (never a card refund). Test: WebsiteUsesAccountCreditTest.
- 2 Dec 2026: Claire still showed £402 after the first fix. Credit is now also capped at the trip price; one-off migration 2026_12_02_000003 sets CET-14053A/B credit to exactly £264 (£220 + VAT, directors) with a correction line. Root cause of why the general fix missed it still to confirm.
- 2 Dec 2026: FIX: keep-as-credit counted a return paid once on the outbound twice (Claire Green / JELD-WEN CET-14053A/B: £402 credited for a £264 trip). Credit now counts each payment once (CustomerAccount::tripTaken). One-off migration 2026_12_02_000002 adds a visible correction line to over-credited cancelled trips; the cancellation email reads the credit from the account ledger. Directors: check Claire shows £264 before sending her email.
- 2 Dec 2026: Cancelling the two legs of a trip one at a time with "keep as credit" now credits the trip exactly once (counts the leg cancelled earlier, never re-credits). Credit tick box also shows on the second leg. Test in CustomerAccountBalanceTest.
- 2 Dec 2026: Cancellation email wording. Office picks "Customer cancelled" or "Our fault: apologise" (cancel form radio + a selector beside Preview/Send for already-cancelled jobs, stored as meta cancelled_by). "Our fault" drops "Thank you for letting us know" and apologises (Denise, 29 Nov). A cancellation kept as account credit now says "£X kept as credit on your account" instead of a refund. Test: CancellationEmailToneTest.
- 2 Dec 2026: Customer ACCOUNT BALANCE (migration 2026_12_02_000001 customer_balance_entries; auto-deploy runs migrate). + = credit we hold, − = they owe. Customer page '💷 Account balance' (add credit / they owe, reason, history; super-admin can remove a line). Booking page: green 'Use £X on this booking' (paid 'Account credit' ledger line, method account; on a CASH job also a paid deposit so the driver collects only the rest) or red 'owes £X, don't carry out this job until paid' + 'Add to this booking's bill' (pending extra charge). Cancel form: 'Keep what they've paid as account credit (no refund)'. Booking created by a customer with a balance -> alert (critical if they owe). Cases: Milton Stewart +£220 (May holiday price), Andrea Llamazares owes £150 soiling, Claire Green/JELD-WEN Mon+Tue cancellation -> credit. Services\Accounts\CustomerAccount, CustomerAccountBalanceTest.
- 1 Dec 2026: Website minibus swap bug: minibusToggle() added suitcases + cabin bags and compared with the Standard Minibus SUITCASE limit (5), so 3 cases + 3 cabin bags (Jennifer Dorffeld CET-FC1A88, Sheffield to Heathrow Marriott) hid the Standard and showed only the XL. Now uses the same fit rule as every vehicle card (VehicleType::fitsLuggage: suitcases <= limit and cases x1.5 + cabin <= space). Office to move CET-FC1A88 to Standard Minibus / re-price before she pays.
- 30 Nov 2026: Voice setup page now has a 'Quick start' box with the exact Twilio 'A call comes in' webhook (/webhooks/ai-voice?secret=…) and status callback, so a spare Twilio number (07700 159929) can be pointed at Sophie (Twilio voice, all tools incl. find my driver) to hear her before the landline is moved.
- 30 Nov 2026: Reply detector fix. First run counted OUT-OF-OFFICE auto-replies as replies (Vulcan Seals, Marcegaglia, Clarity, likely B. Braun/Addison Lee) and alerted for each. Now: auto-replies ignored (subject 'Automatic reply'/OOO/'thank you for contacting', or out-of-office wording); prospects wrongly marked from an auto-reply are put back to their previous step on the next run; look-back finds (older than 24h) get ONE summary alert.
- 30 Nov 2026: Outreach replies were only ever ticked by hand (system showed 1 reply in 14 days; inbox had UKIFS/STEP West Burton (Katy Jarvis-Morgan, adding us as supplier) + Derbyshire CC (Paul Munday) replying from personal addresses, still 'Emailed' and due auto follow-ups). New cet:outreach-detect-replies (every 10 min, scans 30 days of the admin@ inbox via Graph): a message from the emailed address OR anyone at the company's domain (contact/cc email or website; never gmail-type webmail) marks the prospect Replied (stops auto follow-ups, next action today), logs it and alerts directors ('outreach_reply'). Bounces (postmaster/Undeliverable) logged on the prospect (Transferz). Services\Outreach\OutreachReplyDetector, OutreachReplyDetectorTest. Deployed with Test Sophie.
- 29 Nov 2026: '🧪 Test Sophie' (AI phone calls > Test Sophie, /phone-calls/test): type as a caller, Sophie replies with her real prompt/tools (real prices and booking search). Scenarios: office number / unknown phone on driver cover number / on customer cover number, optional caller number. Nothing real: transfers and driver connects are shown as notes, call_sid 'test-…', needs_action off, hidden from the AI calls list. TestSophieTest. Directors want to hear and test her fully before pointing the landline at her.
- 29 Nov 2026: '📞 Call from office line' on the booking page (Contact row + Contact numbers fold) and customer page. Twilio rings the ADMIN's own mobile (users.phone) first; on answer it dials the customer with caller ID = office landline (cet.office_caller_id / Setting office_caller_id, default +441143998242). The landline must be a Twilio Verified Caller ID (Phone Numbers > Verified Caller IDs) until it's ported from Bonline; Twilio error 21210 gives that instruction. Logged on the booking as an office_call. Services\Telephony\OfficeDialler, Admin\OfficeCallController, OfficeCallTest. Directors plan: port 0114 399 8242 from Bonline to Twilio.
- 29 Nov 2026: Sophie find_my_booking also matches surname + rough pickup time (within 45 min), and is told never to insist on a flight number (callers often don't know it).
- 29 Nov 2026: AI 'find my driver'. A masked-line call that can't connect now REDIRECTS to the AI phone agent (Twilio loop, /webhooks/ai-voice?via=masked-customer|masked-driver; cet.ai_voice.masked_handover, default on; office-line forward stays as the fallback when AI is off). New agent tools find_my_booking (live jobs -8h..+12h; matches caller number, reference, or name PLUS flight/pickup place; never returns numbers) and connect_to_driver (only the booking matched on that call) -> <Dial> driver, caller ID = CET driver line. Driver no answer -> SMS from driver line + push to driver, critical director alert, agent offers transfer. Driver-line unknown callers are never connected to the passenger (transfer/message). Services\Voice\DriverConnect, AiFindMyDriverTest. Also: WhatsApp removed from masked customer line 07575 583899 (registered 18 Sep via Meta).
- 29 Nov 2026: PROVEN from the Twilio calls CSV (Denise CET-4E07C0): 6 calls 08:29-08:37 from Denise's HUSBAND's phone to the customer line and 2 calls 08:49/08:54 from the GMH (cover company) boss's phone to the driver line, 4-7 s each = 'could not connect'. Neither Denise's number nor Ansar's saved phone ever rang a masked line; no texts. Root cause: callers used numbers not on the booking. Refund £160 done. Deployed: unconnectable masked calls go to the office line (cet.office_call_number) with the caller's number shown. Open: extra numbers per booking (passenger mobile, cover-company number); which phone takes forwarded calls (currently +447405172435).
- 29 Nov 2026: Added /reports/claude/masking?ref=REF (Claude key): one booking's masked line in detail (sessions opened/closed, driver/customer lines, status history, Twilio callbacks for the booking + UNMATCHED callbacks around pickup, call alerts). Last 3 digits only, no content. To diagnose Denise CET-4E07C0/PVFK8T (no calls shown; alerts unmatched; directors say first time ever).
- 29 Nov 2026: Denise Glover CET-4E07C0 (PVFK8T, MAN arrival ET728, driver Ansar): both numbers on the booking were valid, so the 6 unrecognised calls 08:31–08:54 were almost certainly the arriving passenger ringing from their OWN phone (not on the booking) and hearing 'could not connect'. Fix: any masked call that can't bridge (unknown caller, too early, closed, missing number) is now PUT THROUGH TO THE OFFICE LINE (cet.office_call_number) with the caller's own number shown; alerts say so. Twilio SMS export confirmed no texts that morning (27 Nov 13:40 + 18 Sep Ansar also hit 'couldn't connect').
- 29 Nov 2026: Denise's booking (MAN → Chesterfield minibus cover job): 6 calls 08:31–08:54 showed only 'Call on a masked line' (no ref) = the switchboard didn't recognise the caller, so they didn't connect. Cause: the switchboard only recognises the customer when the job's driver has a phone saved (likely missing on the cover job), or the caller rang from a number not on the booking. Fix: a known party whose counterpart has no number is now tied to the booking: alert '📵 Call NOT connected: REF: the driver on this job has no phone number saved. Call them back', caller told to ring the office; the unknown-caller alert gives the last 3 digits. Open: directors to check the driver number on Denise's booking.
- 29 Nov 2026: Masked-line calls missing on a booking (MAN → Chesterfield minibus) though calls happened. The switchboard lookup asked Twilio for calls FROM the exact stored number, so a number in another format (+44 (0)7…, 447…) or a missing driver number hid them. Now: fetch by masked line and match the caller on the last 9 digits (calls and texts), and the voice webhook records every switchboard call against its booking (proxy_events 'switchboard_call': call id + who rang, no numbers) so it's always listed.
- 28 Nov 2026: Booking log showed 3 website customers stopped (10:33/10:35 Grimsell Cres S6 → EMA return 16 Dec, LS3008; 20:19 ibis Sheffield → Worksop 10 Dec, VAT). Causes: return date left blank (hour picked, minutes left on '--' so no date was set) and suitcases/cabin bags left on '—'. Fixes: picking the hour fills :00 minutes; the step errors now name exactly what's missing ('Please fill in: suitcases (choose 0 if none), …'), and the log records that list.
- 28 Nov 2026: Edit = the WHOLE trip (directors: 'edit everything, outbound or return, no limitations'). Editing either leg opens the outbound with Journey type = Return and the Return step filled from the return leg; Save updates both legs (each keeps its own price: return = return price box, outbound = total - return). Picking Return on a one-way adds the return leg (…B). Switching a return trip to One way leaves the return leg alone (cancel it on its page). BookingController edit/update + splitTripEdit/afterLegEdit/makeReturnLeg; EditWholeTripTest.
- 28 Nov 2026: Booking for someone else on the PASSENGER's mobile (Laura books for Matt, CET-CCD4AA): the typed booker name+email now stick. When both differ from the number owner's record, the booking files under the booker (by email or a new record), on create AND edit, and the other leg follows. Edit shows a clear 'This is the OUTBOUND/RETURN leg' box with a link to edit the other leg; a one-way gets 'Add a return journey' (opens Create return leg). Also deployed the phone Confirm-bar fix.
- 28 Nov 2026: Office form (phone): the Confirm booking bar no longer stays hidden after typing. It comes back when the keyboard closes or on any tap off a box (iPhone kept the box focused).
- 28 Nov 2026: Office New booking form: the return flight box is highlighted with a 'Needed' note when the return collects from an airport, and saving without the outbound/return airport flight number asks 'Save without it?' (can still save).
- 28 Nov 2026 (ll): Office New booking on PHONES: step 2 'Return' was blank — the step wizard (bookings/partials/form-v2) only knew the old built-in return card, so after #return-section was added (24 Nov) the return fields fell through to the last step. retSec now = #return-section. Browser-checked at phone width.
- 27 Nov 2026 (kk): Pricing safety for building names: fixed fares read the postcode (a '23 Brearley Hall, ' prefix gives the identical fare — test); DistanceService now retries Google with just each end's postcode when the full address can't be placed, before falling back to an estimate.
- 27 Nov 2026 (jj): Address boxes (website + office, shared public/js/cet-forms.js, v=39): choosing a Google suggestion now KEEPS a house number / building name typed before the street ('23 Brearley Hall, ' + 'Woodmere Drive, Old Whittington, Chesterfield S41 9TA'), and when the full typed text finds nothing it searches the street part (after the first comma / without the first words). Free typing always worked — the pick used to wipe it. Browser-tested.
- 27 Nov 2026 (ii): Booking-form review (docs/BOOKING_FORM_REVIEW.md) — directors chose 1,3,5,6 (2,7,8 no; 4 maybe). Built: (1) optional 'PO number / cost code' on the website when VAT = Yes → booking cost_code on both legs (on invoices; booking page shows 'PO / cost code' for any booking); (3) VAT company details pre-fill from the customer's last VAT booking — website (company emails only, widget.vat-details) and office New booking (customers.vat-details); (5) short-notice message offers WhatsApp/call and email; (6) Return page has its own stops, pre-filled with the outbound's reversed (the directors' Nov rule stays the default), editable/removable, each leg charged £10 per its own stop (TripPricer return_stopovers). Stops are a flat £10 each (CET_SURCHARGE_STOPOVER); the detour distance isn't priced.
- 27 Nov 2026 (hh): Emails on a VAT return (CET-14053A/B): office 'Payment received' now shows each journey EX-VAT ('Fare (excl. VAT)' £115/£105) and the payment block Subtotal £220 + VAT £44 = Total £264 (was £138 inc. VAT per leg); customer paid confirmation says 'Payment received: £264.00' — the other leg's share is recorded as '<id>-L<leg>' so the template now groups on the base payment id (it showed £138).
- 27 Nov 2026 (gg): Claire Green booked CET-14053A/B (MAN→JELD-WEN 7 Dec + return), paid £264 by Square 16:53; she was emailed the on-hold/pay-link email (15:50) and the paid confirmation with VAT invoice (16:53). Fixes: ONE office 'Payment received' per trip payment (the cascade now stamps the other leg's office flag; it used to send one per leg); booking page email history covers BOTH legs of a trip (tagged by leg) and shows '✓ <type> emailed to <customer> on <date>' or 'No confirmation has been emailed yet' — the confirmation is sent from the paid leg, so the other leg looked unsent; office notices to the PVT inbox are logged as office, not customer.
- 27 Nov 2026 (ff): Widget: ONE date box on an airport pickup — 'Pickup date & time' becomes 'Flight landing date & time' (Return page: 'Return flight landing date & time') and the separate landing box is hidden but kept in step; server takes the landing time from the pickup time if it's missing. Calendar time starts blank (--:--) and Done stays disabled until day + hour + minutes are chosen; the pickup box is no longer pre-filled with the earliest allowed time (it caused 00:00/01:00 bookings to slip through). Browser-tested.
- 27 Nov 2026 (ee): Booking widget calendar: stays open after a day tap (the redraw made the outside-click handler close it), moves to the time, and closes only on a new gold 'Done ✓' button (or a tap outside). Open date box no longer turns white with faint text in dark mode. Browser-tested.
- 27 Nov 2026 (dd): Directors: the FLIGHT goes on whichever leg COLLECTS at an airport. Widget: outbound airport pickup → flight number + landing time on the Journey page (b-out-flight); return airport pickup → return_flight_number + return_flight_landing_at on the Return page; both → both; optional departure flight stays on the details page. Each landing time is paired with its leg's pickup time (pairTimes). Server requires per leg (error keys flight_* / return_flight_*), stores each leg's own flight + landing; an old page sending one flight for a home→airport return is mapped onto the return leg. Fixed a load-order crash found in browser testing (airportIn ran before AIR_NAME existed). Health check sends the return flight the new way.
- 27 Nov 2026 (cc): Booking widget: a RETURN now has its own page (Journey → Return → Vehicle → Details; one-way stays 3 steps). Return page = return date/time + return pickup + return drop-off + return passengers/suitcases/cabin bags (copied from step 1, editable; vehicle must fit the bigger leg; saved on the return leg), pre-filled as the outbound reversed and editable. Prices (widget.prices return_pickup/return_destination) and the saved return leg use those addresses (TripPricer already supported them); meet & greet + the met flight follow the return collection point; summary shows return date/time and addresses. Browser-tested locally (no JS errors).
- 27 Nov 2026 (bb): AI phone agent brought up to the 27 Nov booking standard (still NOT live — waiting on the directors' ElevenLabs agent + Twilio number, steps at /phone-calls/setup): phone booking requests, messages and 'needs you' calls alert CRITICAL; every request/message is emailed to the office with every detail FIRST (VAT → admin@, else PVT), so a failed save can't lose it; booking tool now takes flight landing time, return pickup address/flight, child seats, VAT invoice + company/VAT no/address (re-add the new parameters in ElevenLabs if the agent was already set up); call page shows every detail and 'Review and confirm booking' carries return/VAT/landing/seats into Paste a booking notes (PhoneCall::intakeFields) — intake is single-leg, so the return leg is added after confirming.
- 27 Nov 2026 (aa): Customer page shows 🏢 business account (Active/Pending/none) + 🔑 online login set/not set; business account contacts list shows Online login. (Claude can't see the live DB — this lets the directors check Claire/everyone themselves.)
- 27 Nov 2026 (z): Business accounts page now has ✅ Approve account / Suspend (accounts.approve / accounts.suspend). Self-registered company accounts start 'Pending approval' and previously could not be switched on in the app. Approve emails the main contact once (how to book on account, monthly VAT invoice, terms). Our VAT number per the 16 Nov Sixt reply: GB527220417 (invoices read CET_VAT_NUMBER from .env — confirm it's set).
- 27 Nov 2026 (y): Gap review closed (every form field incl. via stops now kept in the log; Make booking from this carries stops and seats): (a) the BROWSER phone check also no longer blocks (it was still stopping presses before they reached the server); (b) 'Page expired' (419 token) on /widget/book or /book is captured in bootstrap/app.php: logged with every detail, critical alert + office email, customer sent back with details kept; (c) a red message that stops a press in the browser is logged ('blocked') via POST /widget/book/beacon; (d) a form filled in and left without booking is logged ('abandoned') and cet:abandoned-bookings (every 5 min) alerts the office after 15 min if no booking arrived from that email/phone. Open: customer confirmation emails for NORMAL web bookings still depend on Settings → widget customer emails (off by default) — confirm it's on.
- 27 Nov 2026 (x): NEW RULES (directors, after JELD-WEN failed to book twice): (1) A LOST BOOKING IS WORSE THAN A DUPLICATE — the website never blocks a 'repeat press'; every press saves, a likely double click is labelled 'Possible duplicate of CET-…' (booking page + alert + office email). (2) A PHONE NUMBER NEVER BLOCKS A BOOKING (any customer): a wrong-looking number is saved and flagged in meta['passed_through'] (booking page, alert, office email 'Check before confirming'); every other check unchanged — directors rejected relaxing notice/flight/VAT/cash-on-return rules. (Claire's +33 number was always valid, so it wasn't her blocker.) (3) cet:booking-health-check: a test customer books MAN→JELD-WEN (VAT) and a Sheffield⇄MAN return through the real form every 15 min and after every auto-deploy, inside a rolled-back transaction with mail/alerts off; critical alert to both directors if it fails. (4) Booking form shows 'Having trouble booking? Email/WhatsApp us'. Claire Green emailed by the office for her details 27 Nov 11:58.
- 27 Nov 2026 (w): Backups completed (App\Support\UnsavedBookingBackup): a website press that saves no booking OR crashes, on the widget AND the /book page, sends a critical 'Website booking NOT saved' alert + an office email with every detail typed (VAT → admin@, else PVT). Spam-bot honeypot presses are logged as 'spam' and never alert; an invalid voucher on /book is logged as refused. VAT number display on the booking page was built then dropped at the directors' request (it's on the VAT invoice).
- 27 Nov 2026 (v): Directors: Rolls-Royce 'On request' is only notified when the customer actually SUBMITS it (quote request, critical); price look-ups showing Rolls-only On request are never alerted or listed (hidden in every Booking log view). Quote requests now ALWAYS email the customer a 'Quote request received' copy (same layout as the confirmation: chosen vehicle, full journey, 'not a confirmed booking', price to be confirmed) even with automatic customer emails off; once the office prices it the normal confirmation wording returns. Rule exception added to CLAUDE.md.
- 27 Nov 2026 (u): Claire Green's 27 Nov rebook (MAN T2 → Bessemer Park, 7 Dec) logged as a press with NO booking: most likely her phone reopened an old copy of the page whose one-off code pointed at an earlier booking, so it was treated as a repeat. Fix: a repeat now only counts if it's the SAME journey (pickup + time) made in the last 30 min, otherwise a new booking is made; a press that saves nothing sends a critical alert AND emails the office every detail typed (VAT → admin@, else PVT). Booking log: every entry has Full details (everything typed, never passwords) and "Make booking from this" (prefills New booking, nothing saved until the office saves). Rolls-Royce-only On request rows hidden. Claire's trip to be entered by hand.
- 27 Nov 2026 (t): New website bookings + quote requests alert as CRITICAL (never muted by 'critical only'; repeats too). Booking log: phone cards with Open booking button, always records chosen vehicle, Rolls-Royce-only 'On request' not logged, repeat presses linked by email. Matt Bruce + Rebecca Fielding warm emails sent 09:20 as Abdi (OutreachMail fromName/signature). Claire Green (JELD-WEN) rebooked 27 Nov — booked without card step (account or non-VAT); her log row was a repeat press.
- 27 Nov 2026 (s): Business leads page (Admin & data → Business leads, /business-leads): past customers with company email domains not on an account, grouped by domain, most trips first — warm leads for personal open-account emails. Batch J (UHY Hacker Young Sheffield, Royston Parkin) loaded into Outreach via migration. Open-account link auto-added to outreach FOLLOW-UPS/replies only. Account sign-up alerts verified live (office email + welcome email). Warm leads: Matt Bruce (Hawsons), Rebecca Fielding (Gradconsult) — personal emails, Abdi signs. DKIM not enabled for the domain (SPF ok, DMARC p=none).
- 27 Nov 2026 (r): Live push to both directors when a website customer sees 'On request' for a normally-priced car (price_on_request). Source tracking: website bookings now save fbclid/ttclid/msclkid and the CET website page the form was opened from (ref_page, from the iframe referrer; never another site); Booking::heardAboutKey adds meta / microsoft_ads / website ('Website (Google search or direct)'); booking page shows 'Source: … · booked from …'; the existing sources report picks these up. No migrations.
- 26 Nov 2026 (q): Silent booking log (`booking_attempts` table, MIGRATION): every widget + /book submit recorded as booked / quote_request / refused (with errors) / error / submitted, plus every price lookup that showed 'On request' (once per route per 10 min). Admin & data → Booking log (/booking-log, admins). 90-day retention via cet:prune-gps.
- 26 Nov 2026 (p): 24/7 price watch `cet:price-watch` every 15 min (standard MAN/LBA/EMA ↔ Sheffield/Rotherham/Barnsley/JELD-WEN/Courtyard journeys, both ways; critical push to both directors if 'On request', wrong fare or Google Maps not answering; alert type price_watch). Directors' rule restated: VAT ticked = admin@ (Ltd), no VAT = PVT inbox, whoever the customer is (company-based VAT reverted).
- 26 Nov 2026 (o): JELD-WEN (Claire Green) MAN→Sheffield return became a website QUOTE REQUEST. Cause confirmed live: choosing the plain 'Sheffield, UK' (no street/postcode) when Google can't measure it → 'On request'. Fix: an address naming Sheffield/Rotherham/Barnsley/Chesterfield as its town keeps the fixed airport fare (QuoteService::namesHomeTown; HomeTownFixedFareWithoutGoogleTest). Quote requests now a sticky dashboard warning, pushes say 'price needed', email subject 'QUOTE REQUEST: price needed'. Inboxes: admin@ = VAT bookings, PVT inbox = non-VAT (directors). Staging shows full error traces publicly (APP_DEBUG) and Imunify360 bot protection serves a 'One moment please' page — both worth fixing on the host. No migrations.
- 26 Nov 2026 (n): STEP / UK Fusion Energy (was UKIFS; Katy Jarvis-Morgan) replied to outreach, sent their (UKAEA-template) new supplier form; filled + CET letterhead, signed by Abdirazak Hassan, sent 26 Nov. They don't pay proforma: PO number on every job, VAT invoice after, 30 days. Business cards: print-ready PDF in docs/growth/print/business-card/ (plain navy/gold, QR to website, solid gold lines). Rules: email REPLIES short (house-email-style.md REPLIES section; Hi/Kind regards Matthew); no question/poll social posts; ChatGPT image prompt per graphic. Hourly inbox check scheduled task created but needs the Microsoft 365 connector added in claude.ai Routines; Outlook connector is read-only (no drafts/attachments until Mail.ReadWrite granted). GMH drivers who drive two cars = one directory entry per car (name includes car type).
- 25 Nov 2026 (m): Independent review of (k)+(l) before deploy, fixes: web booking keeps the phone the customer TYPED on the booking (meta contact_override, `Customer::typedPhoneIfDifferent`) when the email matches an existing record; phone matching accepts any stored format (Phone::variants); a CANCELLED return is not collected on the outbound; a price/method edit keeps a deposit that only lives in the payment text (`Booking::paidTowardsFare`); driver notes: old number pattern restored + catch-all hides the note if any number remains; REVERTED (locked rules / not asked for): return-leg cash collection, rotation auto-allocating office bookings (stays Pending), clock-change time handling (times save exactly as before — directors: never refuse or flag a booking for its time); office "Send" message and compliance alerts to the office deliver again (`deliver_now`). NEW: 💳 'Payment received' alert (dashboard + push, `payment_received`) for every fresh card payment on any booking, once per payment, only payments < 2h old. Alert pop-ups capped at 3 + '+N more'. Faster profit/payroll/bookings list (eager loading). No migrations. Open: driver error messages shown twice; widget has no wheelchair option; /rotation has a 'set next' form though documented read-only; 'Collected today (paid)' counts only bookings MADE today (ask directors).
- 25 Nov 2026 (l): Full-system QA, office/dispatch/back-end tracks — fixed: MONEY office cash returns (non-airport) now collect both legs on the outbound; a cash trip starting with an airport pickup collects the return on the return leg; profit counts driver pay once; account jobs billed by the Ltd; payment line refreshed after an edit (payment_edited_at) · PRIVACY driver notes/car link blank every phone format (driverSafeText) · SECURITY confirm() prompts JS-escaped (JsText::q, 16 views); Settings keys/payments super-admin only; password change needs current password + signs out other sessions; no email ever attached to an existing customer from a web booking · RULE customer WhatsApp never auto-delivered (status manual) · RELIABILITY per-route rate limits (ThrottlePerRoute — a shared counter 429'd real bookings); refused-booking alert needs a real person + per-IP cap; ETO import comma/BOM/£ + never invents a pickup; 3 admin 500s · DISPATCH drivers can only decline offers (office alerted); stuck open jobs don't silence alerts + "Job still open" alert; rotation allocations are real allocations, skip expired docs, no crash without a pool airport; Pending clears the driver; reassign re-offers + pushes; drivers always get a profile; unpaid alerts spaced; ack repeat marks seen; return leg takes its own airport; hourly edits/titles; company clients book on their own account; Paste a booking reads party/luggage + sets driver pay; phone country returns to UK. Open: return-vehicle price in the office price strip; N+1 queries on reports/bookings/dashboard; GPS-lost alert does not exist (CLAUDE.md updated).
- 25 Nov 2026 (k): Full-system QA, website forms (63 browser runs). Fixed: (1) SECURITY register-at-checkout with an existing phone set a password on THAT customer + signed the stranger in -> only for records created by this booking; web customer matching = email first, phone only if record has no email (`Customer::matchForWebBooking`, used by widget + /book); (2) hourly hire could never submit (hidden drop-off still required); (3) 8-hour notice used the browser clock -> UK time (ukParts/ukMs); (4) after a refusal ALL choices are restored (pax/luggage/VAT/vehicle/stops/seats/payment/terms) + plain-English messages; client blocks return-before-outbound; (5) airport pickup/landing kept in step both ways + server keeps airport-collection legs on the landing time; (6) account bookings show the VAT-inclusive price (priceVatOn); (7) doubled postcode collapsed (JS + server); (8) /book never says "payment successful" without a payment; invalid discount code shown to the customer. Test WebsiteFormQaFixesTest. Left: same phone in different formats can still make separate customers; a non-existent clock-change time (01:30 on the spring-forward night) saves as 02:30.
- 24 Nov 2026 (j): Office New/Edit booking: the Return journey (date, addresses, return vehicle/price/pax/flight) is now its own step AFTER Passengers & Vehicle (#return-section; form-v2 no longer builds its own card before the vehicle). Airport box auto-fills from the address (MAN/LHR/LGW/STN/LTN/EMA/LBA/BHX/LPL) unless set by hand. Website date boxes now always show the value that will be sent (picker re-syncs on change).
- 24 Nov 2026 (i): Office New/Edit booking: when the PICKUP is an airport, the flight number + landing time move up to sit straight under the pickup date & time, amber-flagged "needed" with a note; never required (office can save and add it later). Moves back if the pickup stops being an airport. Test AdminAirportFlightPromptTest.
- 24 Nov 2026 (h): Directors: "notify us immediately on a red-box rejection". `App\Support\RejectedBookingAlert`: any server refusal on /widget/book or /book -> CRITICAL push to both directors (alert type web_rejected, passes critical-only) + email to cet.ops_email with name/phone/email/journey/reason (reply-to = customer). One per person per minute. The airport-return fix (g) was deployed first, straight away.
- 24 Nov 2026 (g): WEBSITE BOOKING BUG (customer Graham Bonner, US, MAN arrival 23 Dec + return 28 Dec, £220, emailed admin@ "TRYING TO BOOK"): on a RETURN starting at an airport the widget copied the flight landing time into the RETURN pickup -> server rule return after pickup failed -> widget had NO error display and reloaded empty, so the customer could never book. Fixed: landing time fills the outbound when pickup is the airport (return only when the airport is the drop-off); widget now shows server errors in a red box and keeps the typed details (old()). Test WidgetBookingErrorsShownTest. Any other airport-arrival returns since the landing-time copy was added would have failed silently too. Open: book Graham in by hand + reply.
- 24 Nov 2026 (f): Full display sweep (every page x admin/driver/corporate/public x light/dark x 390/360 px, automated split-word / off-screen / clipped / contrast checks + CSS review agent + driver flow walk). Fixed: night-mode search box & pickers dark-on-navy, pale status chips, red/green badges, driver-screen faint text in light mode, invisible password Show, page titles + refs splitting mid-word (search is an icon on phones; refs nowrap), sidebar shadow strip, Completed button contrast, darker gold links (#8a6100). Left: long emails/URLs may wrap where they must; minor 3-4.4:1 greys on Settings/health pages. CSS v39. Sweep script: scratchpad sweep.js (not in repo).
- 24 Nov 2026 (e): Fix: driver job details labels were splitting mid-word ("PICKU P") because the readability pass set overflow-wrap:anywhere on every card. Now break-word (wraps at spaces only); only .mono emails/refs may break anywhere. CSS v35.
- 24 Nov 2026 (d): Security: drivers could open /invoices (all company invoices + PDFs) and /jobs/day (every job of the day with customers) by typing the address. Both now admin (invoices: admin or that corporate client) only. Sidebar was already role-filtered (drivers see Dashboard, My jobs, My documents). Test DriverCannotSeeOfficePagesTest.
- 24 Nov 2026 (c): Driver job screen fix: header Home icon restored on phones (job screen has no bottom bar), and menu/Home/title are light on the always-dark driver header in light mode (they were invisible). CSS v34.
- 24 Nov 2026 (b): Small design polish (directors said keep current layout, no big redesign; Chronograph concept dropped): phone header tidier (menu icon spaced, no duplicate Home icon, search shrinks so Sign out fits), dashboard tiles compact on phones (mobile CSS was being overridden), bookings filters fold behind one "Filters" button on phones (open on desktop / when a filter is set), booking refs no longer split. CSS v33. Open: settings to super-admin only + audit log, director break-glass CLI, logout other devices, uptime monitor, off-site backups, 2FA.

- **24 Nov 2026 — Full UI audit + readability pass.** Playwright audit of 75 staff pages × light/dark at phone width with an automatic contrast scan. Dark mode failures 1000+ → 83 (token overrides in app.css: --muted/--gold-dark/--line for dark, dispatch cards, calendar cells, inline greys/greens/reds, pale inline panels, date pickers). Fixed sideways scroll (dashboard, bookings, settings), one-line phone header title, deeper WhatsApp green, cookie banner removed from the staff app (kept on public/login pages). asset_version 32. Gap audit findings (backups off-site, 2FA, settings audit trail, etc.) reported to directors; not built yet.

- **24 Nov 2026 — Forgot password for staff.** Abdi got logged out and Maj was unreachable. Login page "Forgot password?" → one-hour single-use reset link emailed to the account email AND (admins) to `cet.recovery_email` (CET_RECOVERY_EMAIL, default admin@) because abdi@/maj@ aren't real mailboxes. Never reveals whether an account exists. `Auth\StaffPasswordResetController`, routes password.request/email/reset/reset.update. Also: awaiting-payment box restyled (was dark-on-dark).

- **24 Nov 2026 — New-booking repeat alerts + never lose unpaid bookings.** Every new WEB booking pushes now (title says PAID / CASH / awaiting payment), then again at +2 and +5 min until a director opens it (booking page sets meta seen_at; acknowledging the alert does too). Unpaid card/quote web bookings: dashboard box "💳 Awaiting payment" (Call / WhatsApp pay link / Mark paid / Open) + pushes (new alert type awaiting_payment) at +1h, 9am daily, 24h and 3h (critical) before pickup. Never auto-cancelled. Watchdog passes `newBookingRepeatsPass` / `awaitingPaymentPass` (needs schedule:run cron).

- **24 Nov 2026 — Unpaid card/quote web bookings off the Jobs list.** Directors: they aren't jobs until paid; cash/account web bookings are. `Booking::scopeAwaitingWebPayment` / `notAwaitingWebPayment`; Jobs day view + dashboard schedule exclude them and show a folded "N website bookings awaiting payment" list. They were never pushed to Google Calendar (the Jobs view IS the office calendar now). Office-made bookings unchanged.

- **24 Nov 2026 — Surname required on website bookings (option A).** Widget + public book page: separate First name / Surname boxes (customer and, when booking for someone else, the passenger), both required; server joins them via `App\Support\FullName::merge` and rejects a one-word name. Office forms unchanged.

- **24 Nov 2026 — Phone number recheck (like ETO).** Directors: a web booking came in with 0789456123 (digit missing). `Phone::problem()` (+ mirror `public/js/cet-phone-check.js`): too short/long/not real. Website widget + public book page BLOCK and ask the customer to recheck (customer and passenger mobiles, server-side too). Admin forms (New/Edit booking, Paste a booking) only WARN and still save. International numbers with + are allowed (8–15 digits).

- **24 Nov 2026 — Calendar title uses the TOWN, not the house number.** CET-04008C read "Awais 80"; `CalendarEventBuilder::placeWord()` skips numbered street parts, postcodes and the country (now SALISBURY). Applies to titles built from now on; existing Google events are never edited automatically. Directors suspect CET-04008C is fake (10-digit number 0789456123, same for booker and passenger).

- **24 Nov 2026 — No reminder nudges for unpaid quote requests.** Directors (CET-04008C, Swindon→Salisbury V-Class): a pending website quote request the customer hasn't paid must not show "Send reminder". New `Booking::scopeReminderWorthy` used by the watchdog reminder alert and the dashboard reminders list. Office bookings unchanged.

- **24 Nov 2026 — Masked-line alerts on every call/text + health report.** Directors: "notify me if there's a call or message". New `Telephony\MaskedActivity::notify` now also pings for switchboard (fallback) CALLS and for calls/texts not linked to a live job (Proxy out-of-session, unmatched SMS). Body-free, 20s dedup. New read-only Claude report `/reports/claude/masking` (counts/timestamps only) so Claude can check Twilio is opening lines and events arrive.

- **24 Nov 2026 — AI phone agent v2: ElevenLabs realtime voice.** Directors said yes; they have a spare Twilio number. ElevenLabs = voice/ears (native Twilio import in their dashboard, no Twilio keys in our app), Command Centre = brain: `Webhooks/VoiceToolsController` tools /webhooks/voice-tools/{time,quote,booking,message} (?secret=, caller_id/conversation_id via ElevenLabs dynamic variables) + post-call webhook /webhooks/elevenlabs (secret or ElevenLabs-Signature HMAC, ELEVENLABS_WEBHOOK_SECRET). Super-admin setup page /phone-calls/setup has the prompt, tools and URLs to paste. Booking requests/messages alert live (ai_call). No migration.

- **24 Nov 2026 — AI phone agent (v1, Twilio speech + Claude).** Directors' choices: answer + quote + take booking (office confirms via Paste a booking), ring directors when needed (else take a message), new Twilio number, NO texts to callers. `Services/Voice/PhoneAgent` (quotes ONLY via QuoteService+TripPricer like the widget), `Webhooks/AiVoiceController` (/webhooks/ai-voice, /turn, /dial-done, /status, ?secret=), `phone_calls` table (migration 2026_11_24_000001), admin page /phone-calls (sidebar AI phone calls), alert type ai_call. Config cet.ai_voice.* (CET_AI_VOICE_*). Not live until a Twilio number points at it. Open: directors want a human-sounding voice like a TikTok demo; v1 uses Twilio <Say> + <Gather>, so 2-3s gaps. Next step proposed: ElevenLabs/Vapi-style realtime voice calling our tools.

- **23 Nov 2026 — Softer plate blur on all 149 posts.** Directors: the pixel-block blur looked unprofessional. New `scripts/cet_soft_blur.py` (feathered gaussian, keeps the plate's shape, still unreadable) used by `genn.py`. Next: rewrite posts as location/route posts (e.g. Heathrow T3 Upper Class Wing) in the izec style once directors confirm photo locations.

- **23 Nov 2026 — Batch 3 social posts from 9 new photos.** 14 images in `resources/social-media/b3/` (boot with 2 big cases, rear seats/water/USB, E-Class at dawn, hotel entrance), NIGHT theme, all plates blurred (pre-blurred copies b1–b9 in the photo library). Captions/schedule 16–29 Jan 2027 via migration `2026_11_23_000003_social_batch_three` (needs migrate; auto-deploy runs it). `genn.py` gained `band` for wide photos.

- **23 Nov 2026 — Social posts redone in the NIGHT theme (all 135).** Directors rejected the white design; studied competitor (izec) + TikTok design-skill videos (UI/UX Pro Max, Impeccable, Taste). Dark full-bleed photo, Archivo Bold headlines (directors chose C6), solid gold key word, gold Book online button, no phones, plates blurred. VAT story now uses the office-block fleet photo. New `cards/genn.py` + `scripts/cet_snap_reel.py` (TikTok-style fast-cut Reel: ivory title cards, one-word gold caption chips); demo `resources/social-media/prep-snap-reel.mp4`. Open: directors to film a talking-head clip for the split-screen format; decide on scheduled morning/evening briefs.

- **23 Nov 2026 — Driver job showed the booker, not the passenger (CET-B3411F).** Editing the booking saved the booker's name as the name override, so My Jobs still said "Claire Green". `Booking::passengerNotBooker()` now swaps any name matching a known booker (booked_by / booker_name / "Booked by X" in calendar notes, whitespace-insensitive) for the passenger (lead_name, else calendar Customer Name). Contact form no longer overwrites a known passenger with the booker. Tests added. No migration.
- **23 Nov 2026 (6)** — Directors chose reel ending C "headlights" (from 4 options: name board, arrivals board,
  headlights, number plate): all 12 reels now end on templates/end-headlights.mp4 ("Your driver is waiting.").
- **23 Nov 2026 (5)** — CET-B3411F: (1) notes phone parser was UK-only and cut the passenger's German mobile
  "0049 151 204 22619" to "0049 151 204 22" — now reads international numbers in full (+, 00, up to 15 digits);
  (2) driver job showed the BOOKER (Claire Green) not the passenger: when booked_by + lead_name differ, the
  passenger now always wins in displayName()/displayCustomerName(). Office must re-pick the full number on that
  booking ("Use this number") and set the name to the passenger.
- **23 Nov 2026 (4)** — Reel ending redesigned to be memorable (directors: old end card "boring and dry"): the
  meet & greet NAME BOARD with the CENTRAL logo rises over the car at night, then "Your driver is waiting." + website
  pill + "Book online 24/7" (.claude/skills/video-edit/templates/end-nameboard.mp4, applied to all 12 reels with
  scripts/cet_swap_end.py). Audi photo removed from batch 2 (old car, not fleet) — b2/06 now an E-Class at the terminal.
- **23 Nov 2026 (3)** — Reel end card ("Book online or call 0114 399 8242" in cet_tiktok_text.end_card_png) changed to
  "Book online 24/7"; the 6 slideshow reels re-rendered and the 4 footage reels (prep, fleet, wedding, courtyard) had
  just that line patched (edit unchanged). No phone number left on any social media image or video.
- **23 Nov 2026** — Social batch 2 (directors: "use all the photos"): 24 posts / 49 rows, Wed 16 Dec → Fri 15 Jan, from the unused photos (Ghost, The Grand, rainy wedding cars, Sheffield landmarks, fleet, airports) in the gold/black concierge cards. 3 carousels, 2 Stories + 2 music-free Reels, 4 LinkedIn, 4 Google. Migration `2026_11_23_000002_social_batch_two` (needs `migrate`), images `resources/social-media/b2/`, spec `cards-batch2.json`. Plates and bystander faces blurred; book-online CTA only. Open: the shared `cet_photo_reel.py` end card still says "call 0114…" (batch-2 reels skip it; older reels carry it).
- **9 Nov 2026** — Multi-vehicle bookings: new-booking form has **Vehicles** (1–5, next to Passengers). Price =
  per-vehicle live quote × vehicles (cards show "£330.00 (2 cars)"), seats/luggage checks × vehicles, saved as
  meta `vehicle_count`; `Booking::vehicleCount()/vehicleLabel()` show "2 × V Class" on the booking page, calendar
  title/details, confirmation, office and payment-link emails; the booking page says "1 more car to add under
  🚗 Extra cars" until the second driver is added. Editing keeps 10 pax valid. MultiVehicleBookingTest + browser
  check (10 pax, 2 × V Class, VAT: £330 + £66 = £396). For Forged Solutions Fri 13 Nov (Nicola Wright).
- **9 Nov 2026** — Outreach batch can now send SPACED: the approve bar has "One every 5 minutes" (default) /
  10 / "All now". Approving queues the ticked emails (setting `outreach_queue`, no migration) and
  `cet:outreach-send-queued` (every minute) sends each at its time, re-checking it's still due, not opted out,
  a weekday and within today's limit (a prospect marked Replied meanwhile is dropped). Needs the schedule:run cron.
- **9 Nov 2026** — Batch proof-read (QA agent + named-contact research, published sources only). Fixes in
  migration 2026_11_09_000004 + config: NCM UK head office is Todwick (not Kiveton Park); AMRC greets
  "Dear AMRC Team,"; Castle Square -> kevan.shaw@ (Managing Partner, published); IFA mcarlisle@ = Michael
  Carlisle; corporate day-4 follow-up says "visiting customers… site visits and events" in the first person;
  partner day-4 geography fixed (South Yorkshire and North Derbyshire). Scheduled Outlook sends FAILED: the
  Microsoft 365 connector is read-only (no Mail.Send / Mail.ReadWrite), so outreach goes from the batch page.
  Inbox 9 Nov: Forged Solutions (Nicola Wright) booking request, 10-seater minibus Fri 13 Nov 18:15 Browns
  Brasserie S1 2JL -> Magna S60 1FD (asked about a return); CMS Julie Pepper (Senior Facilities Manager) passed
  us to their Senior Travel & Operations Manager, use local taxis for now, keeping us on file.

- **4 Nov 2026** — DECISION: Google Ads stopped completely (can't afford it). Pause the
  campaign (don't delete; GTM + "CET web booking" conversion stay, they're free). Focus now
  = free social media + winning corporate/partner accounts. 90-day social plan deployed
  (`docs/growth/social/90-day-growth-plan.md`); its £60 paid boost is ON HOLD (no paid
  spend). Shared-memory rule added (this section).
- **4 Nov 2026** — Favicon (done by the directors by hand on the live site): Google showed
  the old "CENTRAL" logo because the live layout's icon links point to
  `public/assets/favicons/favicon.jpg` and line 20 to `assets/images/logo.png` (not
  favicon.ico). They uploaded a circle-C `favicon.jpg` (192px) and changed line 20 of
  `resources/views/layouts/app.blade.php` to favicon.jpg. `app.blade (3).php` there is an
  unused 11 July backup copy; leave it. Google refreshes the icon in days to ~3 weeks.
  Search Console: batch 2 (~2 Nov) and batch 3 (4 Nov: airport-transfer-company, corporate
  travel, VIP, event, long distance, V-Class, minibus, prom/wedding, open-account, gallery)
  DONE. Every sitemap page has been requested; legal pages left to the sitemap.
- **4 Nov 2026** — Directors confirmed DONE: Kidderminster £64.80 balance link sent, web
  VAT double-charge audit/refunds done, Stripe PVT verification uploaded, Stripe webhook
  registered, Google Ads paused (no new charges). Google reviews are already requested
  from every completed customer (standing practice, not a to-do).
- **4 Nov 2026** — ETO is no longer used (directors). Removed the dashboard's monthly
  "export from EasyTaxiOffice / Google Ads" banner (test updated). Do not suggest ETO
  imports/audits as routine work any more.
- **5 Nov 2026** — Outreach: added B. Braun (Sheffield UK head office, Thorncliffe Park)
  from `docs/growth/sales/batch-H-direct.csv` via migration 2026_11_05_000001; email
  customercare.bbmuk@bbraun.co.uk was given to us by B. Braun. Greeting "Dear B. Braun
  Team,"; house-style business email with the enhanced-DBS line (medical).
- **5 Nov 2026** — Social pack for 9–15 Nov written (`docs/growth/social/2026-11-09-week.md`
  + `.csv`): 10 organic posts, B2B/LinkedIn-weighted plus festive build-up; Sunday 8 Nov
  14:00 shoot list. Raw video editing waits on the environment allowing WeTransfer
  (wetransfer.com, *.wetransfer.com, we.tl, *.wetransfer.net) and huggingface.co.
- **5 Nov 2026** — Week pack revised (festive wording, no directors). New **Growth
  dashboard** (Marketing & reports → Growth dashboard, `/marketing/growth`,
  `Services\Growth\GrowthDashboard`): bookings by channel per week (social = web booking
  with utm_source facebook/instagram/linkedin/tiktok/gbp; ads = gclid), new vs returning,
  outreach emailed/replies/accounts, review requests, and a hand-typed weekly social/reviews
  log stored in the `growth_social_log` setting (no migration). No-ads growth plan with
  projections: `docs/growth/GROWTH-PLAN-NO-ADS.md`.
- **5 Nov 2026** — Directors said the projections looked too extreme. Reality check added
  (section 3.0): ETO history shows ~12–18 journeys/month before ads (Oct 25–Feb 26) vs
  80–110 after ads started (Mar 26). Planning case now ~20% below the with-ads line all
  winter (Nov 65, Dec 69, Jan 54, Feb 62, Mar 69, Apr 82); accounts/partners are the lever.
- **5 Nov 2026** — TBR Global Chauffeuring replied (Barrie Bradley, Head of Supplier
  Management EMEA) pointing to their partner form; directors SUBMITTED the TBR partner
  application the same day (1–3 years trading). Prospect should be set to "Replied" so no
  follow-up goes; wait for TBR's vetting contact. Their reply opened "Hi Matthew": check the
  display name on the sending mailbox.
- **5 Nov 2026** — Boeing Sheffield replied: no executive transport needed (staff use hire/
  pool cars; VIP visits arranged by their Westminster office). Mark "Not interested" (not
  DNC). Second reply in a day addressed "Hi Matthew"; not from our templates (checked), so
  it's the mail app/account name or a signature: directors to check.
- **5 Nov 2026** — Solved: the directors sign outreach as **Matthew Green** (mail app
  signature + CENTRAL logo), hence "Hi Matthew". Drafts now end at "Kind regards," with no
  signature block or opt-out line (`config/outreach.php` signature/opt_out = ''); house
  style doc and CLAUDE.md updated.
- **6 Nov 2026** — "Export for review" button (Growth dashboard + Review page,
  `marketing.growth.export`, `Services\Growth\BookingReviewExport`): detailed bookings CSV
  by date came in (default last 6 months) with channel/UTM/ad click, dates, weekday, lead
  time, vehicle, airport, postcode DISTRICT only, fare ex-VAT, VAT, payment, account, new vs
  returning + booking number. No names/phones/emails/full addresses, so the directors can
  send it to Claude for analysis. ETO-imported rows carry the IMPORT date as booked date.
- **6 Nov 2026** — First review export analysed (1 Oct to 6 Nov): ~12 trips booked/week in Oct
  with ads (~£9–10k/month), 57% new customers; week of 2 Nov (after ads stopped) = 2 trips.
  Plan section 3.00 rebuilt: no-ads realistic ~29 trips Nov, 33 Dec, 26 Jan (~£5–6k/month).
  Lean £10/day ads restart (brand, Sheffield to MAN exact, Heathrow) offered as a directors'
  option, decide after the week of 9 Nov.
- **6 Nov 2026** — Outreach follow-ups never land on a weekend: `Prospect::workingDay()` moves
  Sat/Sun to Monday when "Mark emailed" sets the next date; migration 2026_11_06_000001 moved
  existing weekend dates. Contact-email research for the 166 prospects with no email running
  (published addresses only, with source URL).
- **6 Nov 2026** — Contact research pass 3 done (4 agents, search-snippet sources; company
  sites themselves are blocked by this environment's network): +65 published emails and 103
  phone numbers written into `docs/growth/sales/contacts.csv` (new `phone` column), loaded
  fill-only by migration 2026_11_06_000002. Now 148 of 256 prospects have an email (+ B. Braun,
  TBR in the app). 10 found addresses deliberately NOT loaded (investor relations, press,
  consumer care, affiliate inboxes; GetTransfer and Jayride have supplier-payment warnings);
  reasons are in each row's note. 54 more have a phone number only. Several "general" inboxes
  come from third-party pages; the note column says which to double-check.
- **6 Nov 2026** — Cash crunch review: `docs/growth/BUSINESS-REVIEW-2026-11.md` (business-analyst
  agent from wshobson/agents, MIT, installed with finance skills; see .claude/THIRD_PARTY.md).
  Cash £890 + £797 due vs ~£3.4k owed/committed (mostly to Director A). Ads were 12.7% of
  card income vs a 10% company cut. Pay order: external drivers first, directors last;
  ring-fence prepaid driver share in Tide Budgets. Suggested (directors decide): 15% company
  share on external-driver jobs from 1 Dec, a company-kept booking fee, ads off unless weeks of
  9 and 16 Nov are both <=5 trips. OPEN: no VAT payments seen from Ltd Jun-Oct, ask the
  accountant. New **PA** (`pa` agent, `/pa`, `docs/pa/todo.md` money board + to-dos).
  Auto-sending outreach: proposed a one-tap daily batch via Workspace (weekdays, capped),
  ideally from a separate sending address; awaiting directors' answer.
- **6 Nov 2026** — Full future-jobs check (all bookings since Jan): 23 future legs, £3,797 fares,
  £3,552 already card-paid; driver share ~£3,200 (unallocated ~£2,095, Director A ~£1,020,
  Director M ~£300). Cash + due in = £1,687 → gap ~£3,400 (prepaid money spent, mainly ads).
  Plan: pay external drivers per job from new prepayments, rebuild a ~£2,100 float before any
  director back pay. Export now has "by pickup date" + "All future jobs" button.
- **6 Nov 2026** — PVT Stripe payouts 20 Oct to 3 Nov = £1,983.72 (+£177.10 on 10 Nov); PVT
  paid Director M £927 + ~£463 other, balance £593.72. Directors said "deploy everything".
- **6 Nov 2026** — Default environment network set to UNRESTRICTED (directors approved) so
  company websites and WeTransfer load. Website scan (`scratchpad sitescan`, own-site pages
  only, source saved): +16 emails for existing prospects (contacts.csv) and +8 for the new
  **batch I** (30 owner-managed professional/manufacturing firms whose directors travel,
  after a Hawsons director met in a cab said he flies from Heathrow 7-8x a year). Loaded by
  migration 2026_11_06_000003. 11 scanned addresses rejected (press, IR, product safety,
  safeguarding, random staff). Hawsons was ALREADY a prospect (batch B, Sheffield@hawsons.co.uk):
  treat as a warm lead, personal follow-up to the director, not the cold template.
  Agent Reach skill (panniantong/agent-reach) NOT installed: needs the directors' own
  LinkedIn/X session cookies (account-ban risk, LinkedIn forbids scraping) and a mirror was
  flagged suspicious; revisit only if the directors accept that.
- **6 Nov 2026** — **Approved daily outreach batch** (directors asked): Outreach → "📨 Today's
  batch" (`/outreach/batch`, `Services\Outreach\OutreachBatch`, `Mail\OutreachMail`). Lines up
  to 10 a weekday (due follow-ups first, then best-fit new prospects with an email); a director
  ticks "I have checked these emails" and taps Approve; sent from admin@ (directors' choice,
  warned about sharing reputation with customer mail) as "Matthew Green | Central Executive
  Transfers" with the signature + CENTRAL logo (`public/images/cet-email-signature.png`). Each
  send advances the sequence like "Mark emailed" (weekday follow-ups). Never on a timer, never at
  weekends, never DNC/closed, daily cap counted across the day. Replies land in admin@; mark them
  "Replied" so follow-ups stop. Hawsons warm lead: Matt Bruce (MD, Hawsons Data Protection &
  Cyber Security); personal follow-up drafted in chat, his direct email isn't in the page source.
- **6 Nov 2026** — **My assistant** page in the Command Centre (`/assistant`, top of the menu,
  `Services\Assistant\AssistantBoard`): today/tomorrow jobs, no-driver jobs (7 days), prepaid
  future jobs with external vs directors' driver share (live) against typed-in cash, outreach today,
  money board (Ltd/PVT/incoming, owed to us, we owe; settings `pa_money`) and a shared to-do list
  (`pa_todos`). Pre-filled once by migration 2026_11_06_000004 only if empty. The Claude `/pa`
  agent still works for drafting and planning.
- **7 Nov 2026** — Booking form: meet & greet now auto-ticks when the RETURN leg picks up at an
  airport (S10 <-> MAN = £105 + £115; test in AdminPricingStripTest). Form redesign v2
  (`bookings/partials/form-v2.blade.php`, presentation only, all field ids/names/JS hooks
  unchanged): segmented journey type, compact inputs/vehicle rows, passengers/bags in one row,
  hints hidden, VAT company fields really hidden until ticked ([hidden] fix), slim fixed total
  bar on phones (tap for breakdown/preview/cancel). Global fix: the mobile header "Sign out"
  made every page ~25-35px wider than the phone (app.css, + overflow-x clip backstop).
- **7 Nov 2026** — Vehicle cards had vanished after the [hidden] fix (an old `strip.hidden = true`
  with no un-hide); now always visible + guard test. Phones/tablets (<1100px) get a STEP-BY-STEP
  booking: Customer → Journey → Return (own card, only for returns) → Vehicle & extras →
  Payment & confirm; Next checks the step's required fields; a blocked submit jumps to the step
  with the problem; Confirm shows on the last step. Desktop stays one page with the sticky panel.
- **7 Nov 2026** — Return step now has its own **vehicle cards** (starts on "Same as outbound",
  greys out vehicles too small for the return party) and its own **passengers / suitcases / cabin
  bags** (`return_passengers|suitcases|hand_luggage`, validated in StoreBookingRequest, saved by
  `BookingService::buildLeg`, shown in the email preview). They follow the outbound until changed;
  "Match the outbound again" resets. Tested end to end in a phone browser (one way → return,
  return party 4/5 + V Class: saved OUT Exec 2 pax £105 / RET V Class 4 pax 5 cases £175 with
  meet & greet) + AdminReturnPartyAndVehicleTest.
- **7 Nov 2026** — Phone steps reordered for quoting a caller: Journey → Return → Vehicle & price →
  Customer → Payment & confirm; tap the progress bar to jump to any step (Confirm still checks all
  required fields and jumps to the step that's missing something).
- **7 Nov 2026** — Steps now: **Outbound** (journey + vehicle cards + passengers/luggage + extras on
  ONE page) → **Return** (same again: return journey, vehicles, passengers/luggage) → Customer →
  Payment & confirm. Guard test against a fixed step index (it broke the page once in testing).
- **7 Nov 2026** — Breakdown now labels the leg that carries meet & greet ("Return leg (Standard
  Minibus) · incl. meet & greet £150"); the £10 was already charged, just not shown. Overflow
  backstop changed to `body{overflow-x:hidden}` (+`clip` where supported) because older iPhones
  ignore `clip`; mobile bar buttons wrap and the bar is capped at the screen width.
- **8 Nov 2026** — Price strip returns `leg_extras` (out/ret) so a return's breakdown says what each
  leg includes ("Return leg · incl. meet & greet, child seat"); one-way already itemises. Checked:
  EveryPageLoadsTest (all GET pages, no 5xx) green, and a phone-browser crawl of all 59 menu pages +
  booking/edit/assistant/growth/batch with every fold opened: no JS errors. Christmas Eve check:
  minibus MAN→Sheffield 24 Dec = £140 × 1.25 + £10 meet & greet = £185 (correct per cet.php).
- **8 Nov 2026** — DECISION: any fare with a holiday/time rate (festive table, night rate, office
  dated uplift) is rounded UP to the next £5 (`TimeSurcharges::forStandardFare`), e.g. Exec MAN
  24 Dec £131.25 → £135, Christmas Day £157.50 → £160, NYD early £189 → £190. Flat extras (meet &
  greet, seats, ribbons) added after, unrounded. Shared by the website and the admin form (parity
  tests updated).
- **8 Nov 2026** — Office booking email (`OfficeBookingMail`) now shows the WHOLE trip for a return:
  total for both journeys, each leg's details + fare + reference, paid/remaining, and "Take payment"
  for the whole trip (it showed only the outbound's £105 on a £290 return). One-way unchanged.
- **8 Nov 2026** — Payroll (`/payroll`) now opens on THIS week, Monday–Sunday (director's choice;
  dates still editable, `?month=` still works). New "⬇ Export" button downloads a CSV of the
  chosen dates (`payroll.export`): one row per job, a TOTAL row per driver, ALL DRIVERS TOTAL;
  same figures as the page. Admin only. No migration.
- **8 Nov 2026** — Payment link email (`PaymentLinkMail`) says what the money is: a part payment is
  a "£10 deposit" with "the remaining £95 is paid in cash to your driver on the day" (cash job) or "is
  due before your journey, we'll send a link" (card job); clearing the fare after a deposit = "the
  balance"; otherwise "pay for it". Adds a Your journey block (pick-up, from, to, vehicle; both legs
  on a return).
- **8 Nov 2026** — Card deposit on a CASH job is now automatic: when a card payment (Stripe/Square
  webhook or a card line marked paid) covers PART of the fare, it's recorded as the paid deposit
  (`Booking::syncCardDepositOnCashJob`, meta deposit `auto`), so the driver collects fare − deposit
  (£105 − £10 = £95) with no office edit. An office-typed deposit is never changed (only ticked paid).
  BUG FIXED: any online payment on a cash job used to make the driver collect £0
  (`businessCollectedCash`); now only when the card covers the fare. CardDepositOnCashJobTest.
- **8 Nov 2026** — Payment history: a card line reads "Link created" until the link actually goes to
  the customer ("Link sent (email / WhatsApp / SMS)", meta sent_via); status value unchanged. Method
  shows "Card / Stripe" on PVT bookings. Row Actions → "👁 Preview the email" shows the exact card-link
  email (deposit wording, journey, recipient) without creating a link or sending anything.
- **8 Nov 2026** — Emails after a card deposit on a cash job: office copy pill says "£95.00 cash to
  driver" (`cashDueToDriver`, was a bare "Cash to driver" under a £105 total); customer confirmation
  says "Pay the driver £95.00 in cash on the day" (was "Pay the driver on the day (cash)").
- **9 Nov 2026** — DECISION: ITM Power removed from outreach (financial difficulty, won't move supplier):
  migration 2026_11_09_000001 marks it Not interested. First batch review: untick TBR (already applied
  via their partner form 5 Nov; mark Replied), AMRC greets "Dear Ben" on a generic inbox (clear the
  contact name), DocFest and SCS were house-style picks on 3 Nov so may have been sent by hand already.
- **9 Nov 2026** — Outreach follow-ups: managed ground transport / transfer platforms (CMAC, First Travel
  Solutions, Suntransfers, Jayride, Holiday Taxis, Transferz, Kiwitaxi, NXTS, GroundSpan) were getting the
  CORPORATE follow-up ("corporate chauffeur account… monthly VAT invoice"); partner_keywords now include
  ground transport / managed transport / airport transfer / transfer platform so they get the partner
  follow-ups. Council/NHS transport prospects still get the corporate follow-up (open: own wording?).
  Batch cap: follow-ups due come first and count inside the 10/day, never on top.
- **9 Nov 2026** — Outreach greetings: a name is used only when the address reaches that person
  (`Prospect::greetingName`): shared inboxes (enquiries@, info@, sales@…) or someone else's address
  (charles@ for contact Garry at SCS; rob.burton@ for Kevan) greet "Dear {Company} Team," (13 prospects).
  DECISION: batch mainly NEW: at most 3 follow-ups a day inside the 10 (`outreach.batch.max_follow_ups`),
  the rest wait oldest-first. TBR marked Replied (migration 2026_11_09_000002).
- **9 Nov 2026** — Microsoft 365 connector live (Claude can read admin@ Outlook). Sent Items showed 16+ first
  emails sent BY HAND on 3/5/6 Nov (Flint Bishop, First Travel, CMAC, Birchwood, SCS, Rolls-Royce, Uni
  Corporate Events, Addison Lee, Bekaert, DocFest, SMP, Clarity, Cooper & Turner, Corporé, Cutlers' Hall,
  Danieli, plus Sheffield Forgemasters and Carey International found in a second sweep) that the app didn't know about: today's batch would have re-sent first emails to 6 of them.
  Migration 2026_11_09_000003 records them (status Emailed, day-4 due on a weekday, subject = the one
  actually used so "Re:" matches) and replies: Blacklane Replied (Sheffield not on their list; apply via
  partner portal), CMS Replied (Tanya Holt passed us to Julie Pepper: reply to Julie), Boeing Not interested.
  Rule: send outreach from the batch page, or tap "Mark emailed" after sending by hand, or duplicates go out.
- **9 Nov 2026** — Edit booking now has the New-booking options: Vehicles (2 × V Class etc., capacity ×
  count), Meet & greet with name board + meeting point, Wheelchair, How it came in, and (Payment section)
  Corporate account + optional cost code + PO/reference. Only fields the form sends are touched. No
  migration. Test: EditBookingMoreOptionsTest. Earlier today: multi-vehicle bookings, cost code optional,
  luggage-0 edit now sticks (Nicola Wright / Forged Solutions, 2 × V Class, VAT, £240).
- **9 Nov 2026** — New booking: pickup date & time reminder (directors kept forgetting it). Amber note
  under the field while it's empty; Next / Confirm without it turns it red, pops up a reminder and
  jumps to the field. Front-end only.
- **10 Nov 2026** — Claude read-only outreach report: super admin makes a key on Settings → Claude
  access (hash stored only, shown once); Claude reads `GET /reports/claude/outreach` with
  `Authorization: Bearer <key>` (today's sent/queued/batch awaiting approval, replies, due follow-ups,
  pipeline). No bookings/customers/money; changes nothing. No migration. Test: ClaudeReportTest.
  Also: social planner artifact (posts + ChatGPT prompts + first two real Reels), video skill styles.
- **10 Nov 2026** — Batch check before approval: First Travel already replied 3 Nov (registration link,
  supplier.fts-tech.co.uk/register) → Replied. Vulcan Seals is an existing customer → first email goes to
  Jane McGuinness personally (VAT registered, all travel nationwide, account; no closing question, directors'
  wording). William Cook first email mentions a recent Parkway Avenue visitor we looked after (no customer
  named, GDPR; Josh Polesky is Solar Turbines, not William Cook). Migration 2026_11_10_000001.
- **10–11 Nov 2026** — Bounce fixes (B. Braun → info.bbmuk@bbraun.com, bbraun.co.uk has no MX; Unipart → cs@;
  Irwin Mitchell on hold; Jane follow-up 18 Nov). 11 Nov: directors asked Claude to approve and schedule the day's
  batch ("do it yourself… start sending for 9am"): migration 2026_11_11_000001 fixes Addison Lee's follow-up to
  partnerships@ + the original subject and queues the 10 from 09:00, 5 min apart (approver Abdi). Social: planner
  artifact with 3 Reels (Remotion styles: futuristic HUD, editorial airport, fleet slideshow), GitHub fonts
  (Hubot Sans/Mona Sans/Geist Mono), bright natural grade, royalty-free Mixkit house music baked in.
- **11 Nov 2026 (pm)** — Outreach email font: tried Aptos 16px (12:43) but it looked massive on the phone;
  directors chose the original **Arial 14px** (the Forgemasters email look) — reverted, keep it. Also live today:
  all-London fixed fares (ETO Central London + £20, built in), no drag from home, return-time reminder on
  new booking. Open: Mercure Sheffield bounced (need a contact / hold); regenerate the Claude report key.
- **11 Nov 2026 (eve)** — Booking confirmations, cancellations and invoices now show the office LANDLINE
  0114 399 8242 (was the 07405 mobile); invoices use Settings → Invoice phone if set. WhatsApp links stay on the
  mobile. Open: switch other customer pages (thanks/book/paid/error) to the landline? — directors to confirm.
- **11 Nov 2026 (late)** — Contact number: ETO-style country picker (flag + code) on new/edit booking; saved
  as +E.164 read in the picked country (`Phone::normalise`), '+'/'00' auto-picks the country. Old 07… customers
  still matched (`Phone::variants`) so no duplicates.
- **11 Nov 2026 (late)** — Confirmation email money (directors): VAT bookings list each journey EX-VAT, then
  Subtotal (excl. VAT), VAT (20%), Total — replaces the "Includes VAT" note. US numbers display +1 734 629 2334.
- **11 Nov 2026 (late)** — Outreach: EG Chauffeurs marked Replied (no auto follow-up); Mercure H6628@accor.com
  bounced → on hold, no address (migration 2026_11_11_000002 — needs `migrate`). Pricing review agent run: findings
  being fixed with the directors (no-postcode = Sheffield default, PA3/Oban collision, Doncaster→Exeter typo).
- **11 Nov 2026 (night)** — Pricing (directors): fixed fares for the home catchment only (Sheffield/S20,
  Rotherham, Barnsley, Chesterfield on Sheffield fares). Doncaster/Worksop/Mansfield/Matlock/Bakewell → mileage
  guide. Radius stays 15 mi; near-end drag = £1/mile of the extra run when the nearer end is ≤35 mi (Doncaster →
  Heathrow ~£370, was £515); both ends >35 mi keep full furthest-end drag (Kidderminster £330). No-postcode
  addresses only get Sheffield fares if measured inside 15 mi; PA3 exact (Oban fix). Exeter typo now moot.
  Directors to confirm: Southend = Gatwick price, Bristol/V-Class long-run rates (agent review list).
- **11 Nov 2026 (late night)** — S25/S26 → Manchester Airport only: Exec £125, Estate £135, Minibus £165,
  XL £180, V-Class £190 (other routes unchanged). Sales kit prices updated to live fares. Outreach: EG reply now
  counted (replied_at, migration 2026_11_11_000003 — needs `migrate`); Claude report lists due/overdue follow-ups
  (dashboard showed 10 due — check which are real follow-ups vs replied prospects with a stale date).
- **11 Nov 2026 (late night)** — Outreach page: new "Total emails sent" box (every emailed activity) and every
  stat box is a link to its list (`?view=sent|week|replied|meetings|accounts|contacted`). Of the 10 "due": 2 real
  (Clarity, Corporé — capped at 3 follow-ups/day), 7 have no email (SMP, Rolls-Royce, Carey, Birchwood, Bekaert,
  Frasers, Danieli — contacted by form/hand), TBR replied with a stale date. Directors to decide how to handle.
- **11 Nov 2026 (late night)** — Vehicles: ETO-style "Available on" per vehicle (Frontend & backend / Backend
  only / Off; stored in vehicle_meta). Estate = Backend only (admin form + price strip, never customers). Favicon:
  /favicon.ico confirmed showing the circle-C; Google results still show the old icon (refresh takes up to ~3
  weeks from 4 Nov). Dates for comparison: sitemap ~30–31 Oct, indexing 31 Oct–4 Nov, Ads paused 4 Nov.
  Offered: noindex on staging (staging/widget is in Google) and a weekly bookings-by-source report.
- **12 Nov 2026** — Outreach: directors said "schedule the emails to send from 9am". Migration
  2026_11_12_000001 holds Keepmoat (email@keepmoat.co.uk unconfirmed) and queues today's batch from 09:00, 5 min
  apart, skipping any domain with no mail server (all 10 checked had MX). Video: POV reel style script added;
  directors disliked the red/yellow banners — choosing between TikTok Classic / viral captions / background box.
  Next: "How did you hear about us?" + weekly bookings-by-source report (directors said yes).
- **12 Nov 2026 (08:00)** — Directors: "too many chauffeuring companies, I want more businesses". Batch now
  businesses first, max 1 NEW partner email/day (`outreach.batch.max_new_partners`; partners = segment words in
  `Prospect::PARTNER_WORDS`); follow-ups to partners still go. Migration 2026_11_12_000002 re-queues today's batch
  that way (only if nothing sent). Also live: "How did you hear about us?" (website + admin forms, meta.heard_about)
  and Reports → Bookings by source (weekly, marker at Ads paused 4 Nov).
- **12 Nov 2026 (pm)** — Square webhook: /webhooks/square 500'd on every verified non-tip/non-fare event
  (called coverReferenceFromWebhook on the tip service) — fixed; it also accepts the "CET Tips" Square app's own
  signing key (Settings → Square card payments → "CET Tips" key). Square warned it stops CET Tips deliveries 18 Nov.
  Tips now follow the company: PVT LTD → Stripe (TIP- ref, webhook + reconcile log it), Ltd → Square. ITP Aero held
  (mailbox rejected us). Rebecca Fielding (Grad Consult, past customer) — personal email drafted, awaiting directors.
- **13 Nov 2026** — Social: bookings-first plan `docs/growth/social/plan-2026-11-13-bookings.md` (past-customer
  Christmas message, reviews, GBP weekly, outreach, hotels/venues; then 3 Reels/week). Video tool: POV/photo reels,
  TikTok-native text styles (A classic, B viral, C box, D mix — D used), music-free export (trending sound added
  in-app), photo reels keep original colours, new end card (real CENTRAL wordmark). Three Reels ready: prep, fleet,
  wedding (media in gitignored docs/growth/data). Square CET Tips webhook test passed 200 after deploy + key.
- **20 Nov 2026 (late, 2)** — Far-from-home jobs = quote REQUEST on the website (directors): when the drag is 40+
  miles (only happens when BOTH ends are well outside our area, e.g. Kidderminster → MAN), the website shows
  "On request", takes all details, no payment; the office gets a "quote request" alert with the guide price
  (meta office_quote_guide). Admin forms still show the full price. QuoteService 'office_quote' flag,
  cet.office_quote_drag_miles (40). Applies to /widget/book and /book.
- **23 Nov 2026** — Social media redesign #3 "Concierge" (directors: white/gold-word look "looks very AI"): genx.py,
  Schibsted Grotesk, photo-led, sentence case, no coloured words or caps labels, black logo, one gold square by
  "Book online". All 93 images + 6 slideshow reels redone. Copy: NO phone numbers (AI phone line coming), NO PO —
  "VAT-registered business accounts"; every caption now ends "Book online…" (migration 2026_11_23_000001).
  Door-only Story 2 replaced with a full car photo. A missed half-plate on p05r/5 blurred. Adobe + Canva connectors
  suggested (directors must connect on claude.ai; no CapCut connector exists). New batch from unused photos: in progress.
  Then directors: "keep the colours" — genx.py now has gold emphasis words, a gold rule under headlines and a full-width
  black strip "Book online at centralexecutivetransfers.co.uk" (site in gold); cleaner font + layout kept.
- **22 Nov 2026 (3)** — Social media quality redo (directors: videos/images low quality, logo + contact design
  poor). All 87 cards + 6 stories rebuilt with HTML templates at 1440px, JPEG q92 4:4:4 (were 1080px, 55–90 KB):
  CENTRAL wordmark + gold "EXECUTIVE TRANSFERS" lockup, gold website pill + WhatsApp/phone icons, photo textures
  on text cards. Readable plates found and blurred on 7 photos (wedding, Christmas markets, two GBP photos).
  Reels re-exported (prep 2.7→13 Mbps from master; fleet/wedding/courtyard re-rendered from source; 6 slideshow
  reels rebuilt from the new cards). Encode settings fixed in .claude/skills/video-edit/scripts/cet_encode.py;
  renderer saved in .claude/skills/video-edit/cards/. Then the directors chose the WHITE premium theme (genw.py:
  black logo, white canvas, gold accents, black contact strip) — all 93 images + 6 slideshow reels redone in it.
  Fleet + wedding footage reels: every plate now blurred (tracked through the zooms).
- **22 Nov 2026 (2)** — Driver job offer: the note now shows with any phone number blanked "(number via the
  office)" instead of hiding the whole note (CET-535316 showed "a note is on file" for "Meet & greet required").
- **22 Nov 2026** — Driver "Record the cash you collected": pressing Record again now CORRECTS the driver's
  figure instead of adding another line (3 taps on a £95 job showed £285). Button reads "Update" once recorded.
  Migration 2026_11_22_000001 collapses existing duplicate driver cash lines (same booking + same amount).
- **21 Nov 2026 (6)** — Edit booking now saves meta['flight_landing_at'] (booking page "Lands (customer)"); a
  re-booked flight kept showing the old 16:40 while pickup moved to 21:55 (CET-4DA06B). Re-save that booking once.
- **21 Nov 2026 (5)** — Social: every not-yet-posted caption rewritten (45 titles: Nov plan, Courtyard, December)
  to a short hook + 1–2 plain sentences + a comment question, humanizer style (directors' TikTok tip, @wchan28).
  New Holiday Inn Manchester Airport set (resources/social-media/hotel, warm grade, 4:5): carousel Sun 22 Nov
  IG/FB/TikTok, LinkedIn Wed 25 Nov, GBP Thu 26 Nov. Migration 2026_11_21_000002 (posted posts untouched).
  OPEN: directors still haven't posted; scheduling advice given (Meta Business Suite, TikTok Studio, LinkedIn).
- **21 Nov 2026 (4)** — CET-B3411F refund reason reworded to "Vehicle changed to Executive" (migration
  2026_11_21_000001; Square keeps its original text).
- **21 Nov 2026 (3)** — Confirmation email shows refunds (directors, CET-B3411F £72 back after V-Class →
  Executive): under "Payment received £210 by card" it adds "↩ Refunded: £72.00 to your card · date · reason ·
  3–5 working days", from meta['refunds'] on any leg of the trip.
- **21 Nov 2026 (2)** — New/Edit booking form greyed Executive as "Too small" for 3 pax + 0 suitcases + 3 cabin
  bags (CET-34BE8F): the form's JS still checked cabin bags against the cabin-bag count alone. Now uses the same
  rule as VehicleType::fitsLuggage (suitcase = 1.5 cabin bags; spare suitcase room holds cabin bags) for the card
  grey-out and the save warning.
- **21 Nov 2026** — PVT emails were ALL going out from the Ltd (Microsoft 365) mailbox even though Settings showed
  "via Resend": Laravel's Mail::to()->send() overwrites a mailable's ->mailer() with the default before sending,
  so the PVT pick in the 5 booking mailables was ignored (the Settings test used Mail::mailer() directly, so it
  passed). New trait App\Mail\Concerns\PinsMailer makes send() honour the pinned PVT mailer (falls back to the
  main mailer + log warning only if the PVT send throws). PvtEmailActuallyUsesPvtMailerTest sends for real.
  Google delegation (gmail.send) for the PVT Workspace was already in place; Resend key saved and in use.
- **20 Nov 2026 (night, 3)** — CET-4DA06B (return leg repriced £130 → £165 after the trip was paid on the
  outbound) showed "Refund difference £95" while £35 was OWED: overpaidAmount counted the one card payment twice
  (outbound record + return ledger seed, same payment id). Now deduped by payment id, and the refund box never
  shows while a balance is due; it's folded behind a small "↩ Refund £X…" button. Balance links after a part
  payment now say "Booking update … New total / already paid / Balance" (WhatsApp/SMS + email subject).
- **20 Nov 2026 (night, 2)** — Deep Barnsley now S71, S72 (Cudworth, Grimethorpe), S75 (Darton, Mapplewell,
  Dodworth) — directors. Barnsley keeps S70, S73, S74. Migration 2026_11_20_000004 (zone postcodes only). PDF updated.
- **20 Nov 2026 (night)** — Deep Doncaster (directors: Darren's DN7 too far for the town fare): DN6, DN7, DN8,
  DN9, DN12 = every Doncaster fare + £10, all vehicles (derived rules in QuoteService; migration 2026_11_20_000003
  copies the live Doncaster rows +£10). Doncaster keeps DN1–DN5, DN10, DN11. PDF updated. OPEN: which postcodes
  join Deep Barnsley (now S71 only; suggested S72, S75, maybe S36).
- **20 Nov 2026 (late)** — Drag (out-of-area dead mileage) now in BANDS (directors chose "each stretch at its own
  rate"): 0–15 mi free, 15–30 mi £1/mi, 30+ mi £2/mi, rounded to £5. FreeRoamPricer::deadMileageCharge; new
  settings deadmile_band_miles (30) + deadmile_rate2 (2.00) on Settings → Free-roam rates. 40 mi = £35 (was £40);
  Kidderminster 113.9 mi = £185 (was £115) → Kidderminster→MAN £400; Doncaster→LHR drag £5 → £355. Near-end and
  no-drag-from-home rules unchanged. Pricing tests + CLAUDE.md updated.
- **20 Nov 2026 (late)** — Fares (directors): Liverpool John Lennon raised — Executive Sheffield/Rotherham/Barnsley
  £170, S20 £175, new **Deep Rotherham** zone (S62–S66, out of Rotherham) £175, new **Deep Barnsley** zone (S71, as
  in ETO) £175; Minibus/XL/V-Class up by the same £ per zone; Chesterfield +£20 (Exec £185). **Doncaster DN1–DN12
  back on fixed fares** (was mileage since 11 Nov). Migration 2026_11_20_000002 writes only those zones + Liverpool
  rows (keeps deposits). Fixed-fares PDF in docs/pricing/. OPEN: confirm Deep Barnsley = S71 only, and the
  Chesterfield/bigger-vehicle Liverpool raises.
- **20 Nov 2026 (eve)** — Edit booking rebuilt (directors: "exactly the same" as New booking): BookingController@edit
  renders bookings.create in edit mode, filled from the booking via session old-input (bookingFormValues) — same
  layout, live price cards per vehicle, "Use £X" re-quote; saves through update (PUT), nothing new created, no
  customer email, calendar untouched. Return option hidden (each leg edited alone); waiting-time block added;
  consent/email/preview hidden. Update now takes postcodes, flight landing time (airport pickup: landing = pickup,
  UK time), passenger vs booker (lead_name/booked_by kept separate), VAT company details (VAT can't be switched off
  once paid). cet-forms.js auto-quote never overwrites a price already on the form (sw v38). Old edit.blade removed.
- **20 Nov 2026 (pm)** — Refund difference (JELD-WEN CET-B3411F downgraded V-Class → Executive after paying £210):
  the paid figure was capped at the new price, hiding the £72 overpaid. Now Booking::overpaidAmount() shows it and a
  "💷 Refund difference" box on the booking sends it back to the card via Square (/v2/refunds) or Stripe (/v1/refunds),
  office-confirmed, idempotent — or records a refund done by hand. Refunds live in meta['refunds'] and reduce the paid
  figure. Edit now recomputes AUTO driver pay when price/vehicle changes (was only "Set price"); one-off migration
  2026_11_20_000001 fixes B3411F's £157.50. Refund for B3411F itself still to be done by the office.
- **20 Nov 2026** — Booking page luggage: a suitcase now counts as 1.5 carry-ons, so spare suitcase room takes
  carry-ons (VehicleType::fitsLuggage / luggageSpace; same rule in the widget JS). E-Class (2+2): 0 cases + up to
  5 carry-ons, 1 case + 3, 2 + 2. Was: any 3rd carry-on greyed the E-Class out. Directors' call: 5 carry-ons max.
- **19 Nov 2026 (late)** — Directors chose photo filter **B · Warm premium** (removes the teal cast, warmer light,
  deeper blacks, soft vignette). Re-made every photo post, story, carousel and photo-slideshow Reel in
  resources/social-media with it (text cards and filmed Reels unchanged). Keep using B for new photos.
- **19 Nov 2026 (eve)** — Social: (1) December plan 2–15 Dec loaded on deploy (migration 2026_11_19_000003,
  SocialDecemberPlan): 31 posts, all Ready with files (resources/social-media/d01–d15): 4 new photo-slideshow Reels
  (Christmas airport runs, night out, winter weddings, which car), 2 carousels (party night, NYE ride home),
  2 stories x WhatsApp/IG/FB, LinkedIn cards, GBP photos. (2) Meta connection (read-only): MetaInsightsService +
  `cet:social-sync` nightly 03:20 UK — FB/IG followers into growth log, last-60-day post numbers, matches planned
  posts (marks Posted + link), adds posts made in-app. Connect card on Social → Overview (super-admin; Page ID +
  Page token in Settings, token never shown). Setup steps: docs/growth/social/meta-connect.md. Not connected yet.
- **19 Nov 2026 (pm)** — Social: EVERY planned post now carries its finished photos/video in the Command Centre
  (post page: gallery + ⬇ Download per file; planner shows thumbnails) and is marked Ready. Files ship in
  `resources/social-media/` (25 MB, committed deliberately: finished exports only, real CET photos + CET text
  graphics, plates blurred, no customers; never raw footage). Office can upload their own files per post
  (stored storage/app/private/social-uploads, admin-only route social.media). New platform "WhatsApp Status";
  6 stories x WhatsApp/IG/FB planned 20–25 Nov. Migrations 2026_11_19_000001 (media column) + 000002
  (SocialMediaLibrary::apply). Sheffield-evening post now a real photo (dropped "Illustrative image").
- **19 Nov 2026** — Postcodes + airport fence. (1) Web bookings: a pickup/drop-off with no postcode (Google's
  autocomplete text omits it, e.g. "19 High View, Sheffield, UK", CET-6CFDDC) now gets it from Google on save
  (after pricing, so the price never changes; airports skipped) — GeocodingService::postcode (cached 30 days,
  5-min back-off when Google fails). (2) Driver screens show Booking::driverAddress(): display address + postcode
  when missing (display only — booking/calendar untouched), so existing jobs get it too. (3) Driver couldn't
  Complete at Heathrow T5: airport ends now use a 2.5-mile fence (cet.airport_radius_metres 4023) instead of 1.5 mi;
  mid-route still blocked. Booking::geofenceRadius().
- **18 Nov 2026 (late)** — Courtyard by Marriott Sheffield night photos → photo Reel + 4-photo carousel, plates
  blurred (docs/growth/data/video/2026-11-18-courtyard, not in git). Planned as Ready: Reel Mon 23 Nov 19:00
  (TikTok/IG/FB), carousel Tue 24 Nov 19:30 (IG/FB) — migration 2026_11_18_000005. No hotel partnership implied.
- **18 Nov 2026 (eve)** — Social: the full prepared plan (plan-2026-11-10.json, 31 posts never posted) loads into the
  Command Centre on deploy (migration 2026_11_18_000004), moved to start Thu 19 Nov (same times), + wedding Reel
  (Sat 28 Nov) + 20 ideas incl. 7 "answer a common complaint" Reels. Starter button now loads this set. New
  Planner tool "Learn from a post that did well": paste a viral post, Claude breaks down hook/format/topic and
  writes a CET version to the ideas bank (no scraping/logins). Directors' 2nd TikTok (Agent Reach scraper):
  NOT installed: logs into LinkedIn/IG with account cookies, against their rules, could get CET accounts banned.
- **18 Nov 2026 (pm)** — Social Media Command Centre (/social, sidebar Marketing → 📱 Social media), modelled on the
  directors' TikTok reference: Overview (followers per platform from the shared growth log, views by week, posting
  consistency gauge vs weekly goal (default 10), best day, top 5, coming up, notes), Planner (week grid + ideas bank +
  "Suggest 6 ideas" via Claude), Posts (search/filter/sort, vs-average), per-platform tabs (what's working), post page
  (copy caption, ✓ Posted, numbers, Audit vs platform average). One-tap 2-week starter plan from the 3 ready Reels.
  Nothing posts anywhere: numbers typed from each app's insights (free, no APIs). New table social_posts (migration).
- **18 Nov 2026** — Outreach on AUTOPILOT (directors: "I don't have to always say"): cet:outreach-auto-queue runs
  weekdays 09:00–11:00 UK every 10 min, queues the day's batch 5 min apart (same rules: limit, businesses first,
  DNC/no-MX skipped), once per day. Off switch: Setting outreach_auto_send=0. Today's batch queued from 13:20.
  Still check the inbox for bounces/replies.
- **17 Nov 2026 (eve)** — Set-off nudge: with an office-set lead time it fires at lead time + 15 min
  (StatusWatchdog::setOffNudgeAt), unless live flight data shows an earlier landing (then the flight-based time).
  No lead time = smart estimate as before. Getting-ready prompt still at the lead time; urgent at pickup−10.
- **17 Nov 2026 (pm)** — SEO check (docs/growth/seo/seo-progress-2026-11-17.md): pages ~2 weeks old, not ranking yet
  for money terms (normal); next: GBP, reviews, Search Console check, free listings, gap pages. New read-only
  reports/claude/sources (counts only: weekly bookings, channel, new vs returning, heard-about, utm).
- **17 Nov 2026 (am)** — Missed alert: Richard Mauer's paid web booking (09:55) pushed to nobody — both directors were
  on live jobs and admins on a job got NO push. Directors' rule now: alerts push as NORMAL (sound) even mid-job / app
  open; only a manual "hold my alerts" stops them. On a job the dashboard ALARM/chime stays muted
  (no emergency sounds with a passenger) — feed mute_sound = busyForAlerts. Gmail: user's app had inbox sync off.
- **17 Nov 2026** — Outreach batch queued from 09:00, 5 min apart (migration 2026_11_17_000001): Forgemasters, CMAC,
  Flint Bishop final follow-ups; Beatson Clark, Swann-Morton, Leviat, Genuit/Polypipe, BHP, Sheffield Hallam, Passenger Plus.
- **16 Nov 2026 (eve)** — SIXT ride (Fabiola Fofana, Country Manager UKI/IE) replied to our 11 Nov partner email asking
  if we're VAT registered; reply sent via outreach mailer, threaded (migration 2026_11_16_000003): Ltd, VAT GB527220417,
  company 15749931, SCC operator licence (no number, directors' choice). OutreachMail supports In-Reply-To.
- **16 Nov 2026 (13:30)** — New booking: "Passenger name — if booking for someone else". Customer = booker (email/
  phone/payment, e.g. Nicola Wright of Forged Solutions); passenger (e.g. Erik Toth) goes on the job via meta lead_name
  + booked_by. A typed name differing from the matched customer is kept as the passenger, never swapped back.
- **16 Nov 2026 (13:10)** — New booking: choosing a business account with VAT invoice ticked fills Company name, VAT
  number and billing address from the account (only empty/auto-filled boxes; typing is never overwritten).
- **16 Nov 2026 (pm)** — Search: top box searches EVERYTHING as you type (Admin\QuickSearchController, route
  quick-search): bookings (ref/ETO ref/customer/lead/phone any format/email/addresses/flight/driver), customers,
  drivers, vehicles, business accounts, outreach. Bookings page has a Driver dropdown (all their jobs, past+future).
- **16 Nov 2026 (am)** — Outreach batch queued 5 min apart (migration 2026_11_16_000002): Castle Square CF, IFA,
  Marcegaglia follow-ups; Chesterfield Cylinders (enquiries@csc-holdings.com), Metalysis, Iceotope, TWI Yorkshire,
  Technicut, Abbey Forged Products, Parkers Chauffeurs. All domains have mail servers.
- **16 Nov 2026** — ETO import mapped "Incomplete" (unpaid abandoned checkout) to No Show — Justin Hall's unpaid
  ASBTVGa (CET-A53016) sat beside his paid Y8CZVWa (CET-975569) on 20 Nov. Importer now skips Incomplete; migration
  2026_11_16_000001 cancels unpaid No Shows nobody marked by hand. Check Google Calendar for a duplicate event by hand.
- **15 Nov 2026 (night)** — Confirmation "Payment received" heading showed one leg's share (£138) when sent from the
  return leg; now the whole trip payment (£264) from either leg. Customers get ONE confirmation per trip.
- **15 Nov 2026 (late)** — Names: PersonName::short — a title keeps the surname ("Mr Smith", never "Mr") in pay
  statements/driver labels and all customer greetings. Moved flights: outbound flagged meta flight_cleared so it
  stops falling back to the stale calendar block (migration 2026_11_15_000002). Remove the flight from Keith's
  outbound calendar event by hand.
- **15 Nov 2026 (eve)** — Web returns: the arrival flight + landing time now go on the leg that collects from the
  airport (were on the outbound drop-off — CET-F3979B had none; migration 2026_11_15_000001 moves upcoming ones).
  Form: "🛬 Arrival flight" (required) + optional "🛫 Departure flight" (on the drop-off leg), in journey order.
  Flight monitor only acts on pickups AT an airport (a delayed departure flight could have pushed a home pickup
  back). Admin page labels Flight (arriving/departing) + "Lands (customer)". Calendar not edited — add flight by hand.
- **15 Nov 2026 (pm)** — Confirmation email shows "Company: <name>" under the customer on VAT-invoice bookings
  (from vat_details on any leg), matching the invoice's Bill to.
- **15 Nov 2026** — Keith Boldock (BENDITNOW LTD, CET-F3979A/B) paid £264 incl. VAT but the invoice read "£220 paid,
  £44 VAT due" (InvoicePdf only counted net). Fixed: invoices honour the real online amount; return-leg invoice bills
  the company (vat_details from any leg); onFarePaid is locked per booking so twin webhooks can't double-send paid
  emails (he got two). Office to resend a corrected confirmation. Outreach: Chesterfield Cylinders → enquiries@csc-
  holdings.com (resend first email); MJ Gleeson + Parker Bestobell on hold (no working address).
- **13 Nov 2026 (17:00)** — Directors: Abdi/Maj Manchester Airport jobs (exec, either direction) now pay a flat £95
  driver pay (setting director_man_pay; Booking::isDirectorManchesterJob). Auto pay follows on allocation; hand-typed
  prices untouched. Migration 2026_11_13_000005 sets this week's (9–15 Nov) director MAN jobs to £95.
- **13 Nov 2026 (14:00)** — Outreach: today's batch (AMRC, NCM UK, Pricecheck follow-ups; MJ Gleeson, Loadhog, OSL,
  Jefferson Sheard, CTI, Chesterfield Special Cylinders, Little's Chauffeur Drive) queued by migration 2026_11_13_000003,
  5 min apart from deploy, approved by directors in chat. IFA + Marcegaglia follow-ups roll to Monday.
- **13 Nov 2026 (night)** — Read-only booking lookup for Claude: GET reports/claude/booking?ref=CET-XXXXXX (same
  Claude-access key): status, payment, customer name, masked email, online account, email history sent/failed.
  No phones/addresses; exact ref only.
- **13 Nov 2026 (eve)** — Admin-only customer chips (customer + booking page): online account, customer since, trips,
  business account, email/phone on file, VIP (marketing chip dropped — never asked on the form). Email history shows
  Sent/Failed under each type + "Emails (x sent, y failed)". After-response emails now run once (AfterResponse
  helper) — the old dispatch()->afterResponse() piled up in tests. Jessica's paid confirmation was delivered 11:55.
- **13 Nov 2026 (late)** — "Email didn't send" alerts flooded the dashboard (5-min paid-email retry during the
  outage). Now ONE alert per failed email (MailFailure dedupe, 24h after ticked); migration 2026_11_13_000002
  ticks off the existing repeats (keeps newest). Retries continue silently until mail works.
- **13 Nov 2026 (pm)** — Microsoft outage: a web customer (Aegis Energy) clicked "Book & pay" repeatedly while the
  page hung on the office email and got 6 return trips; only one paid (£120, CET-D95DCA/B). Fix: one-off form token
  + button locks after first click; exact repeat within 20 min returns the same booking; office AND customer emails
  now send after the page loads (SMTP timeout 10s); alert failures can't block the payment page; failed emails show
  on the alerts feed. New **⬇ Download PDF** of the customer confirmation next to Preview (admin only) for WhatsApp.
  Humanizer skill added. Directors: delete them. Migration 2026_11_13_000001 quietly deletes (to Trash) the 5 unpaid duplicate
  trips (EE0C1, 88CD4, 63C34, 95EB6, 9FBDC A/B) — same customer, web, pending, unpaid only; no email, calendar untouched.
- **2–3 Nov 2026** — Pricing drag/zone fix (Kidderminster), VAT/payment fixes, house email
  style (SCS/Rolls-Royce/DocFest), 256 drafts rewritten, contacts. Detail below.

## Working rules the directors set (don't relearn these the hard way)
- Explain a change, wait for "deploy", then push. Never push unapproved work.
- Never touch `public_html` (the live website). Give them files/steps to do by hand.
- Nothing auto-sends to customers. Imported ETO customers are never emailed unless confirmed.
- Customer PII stays in `docs/growth/data/` (gitignored) — never committed.
- UK time; never auto-edit Google Calendar; never put model ids in commits.
- Emails: follow `docs/growth/sales/kit/house-email-style.md` (approved tone).
- The office is the boss: anything they change on the Command Centre (names, prices,
  contacts) must stick. Never let a sync/re-import/self-heal overwrite it.
- Be efficient with usage; give short plain answers; say what's deployed vs not.
- Social posts (directors, 5 Nov 2026): no prices or surcharges; say we work through the
  festive period; never say directors drive. Say licensed drivers / professional chauffeurs.

## Built in Oct/Nov 2026 (all tested; see git log for detail)
**Bookings & money**
- Web widget: ETO-style "Taking you to secure payment" hand-off; meet & greet only on
  airport pickups (airport hotels/FBOs charged, no "name board" wording); airport pickup
  time = flight landing time.
- Payments: extras (e.g. soiling) shown correctly; imported customers can't be emailed
  without "send anyway".
- Invoices: "Name on invoice (Bill to)" override on the booking page; renaming a customer
  carries to their upcoming bookings; View PDF always opens a fresh copy (?v=).
- Two companies: VAT → Central Executive Transfers Ltd (Square, Tide); non-VAT → PVT LTD
  (Stripe, own Tide; first Stripe payouts ~20 Oct). Payroll shows "Paid into Ltd/PVT" per
  job and "Pay from Ltd / PVT: £x" per driver (`Booking::moneyAccount()`,
  `CET_PVT_LIVE_FROM` default 2026-10-25 — may need to be earlier).
- PVT email: non-VAT emails send from admin@centralexecutivetransferspvt.co.uk and office
  copies land there once "Send PVT emails…" is on; a passing PVT test switches it on;
  Settings shows a live status line.
- Dashboard "Collected today" is ex-VAT.

**Drivers & ops**
- My jobs keeps last night's unfinished job after midnight.
- Lead time/alarm ignores GPS older than 30 min.
- Queued reminders follow the booking's current pickup (moved bookings re-time).
- Blocked actions (e.g. driver with an expired document) now show a red banner.
- Bookings list: blank "To" = onwards; "Dates by: Pickup / Booked (came in)"; export has
  "Booked on" and "Source".

**Marketing**
- Google Ads: Manual CPC, ad-group bids, keyword clean-up uploaded; "CET web booking"
  conversion (ID 16892093599) live via GTM container GTM-WHH77L45 (version 7). Budget
  £30/day (limited by budget, ~41% impression share). Decision: leave changes to settle
  ~7–10 days, then review (search lost IS budget vs rank).
- SEO: sitemap.xml (32 pages) uploaded to the live site by the directors; Search Console
  sitemap submitted; indexing batch 1 requested (homepage + 9 money pages); batch 2 next.
- Favicon: circle "C" (`favicon.ico` in public_html/public, uploaded by the directors).
- Outreach: 256 prospects (docs/growth/sales/*.csv); follow-ups in `config/outreach.php`
  (first emails: see the 2–3 Nov section below).
- Skills/agents added from GitHub (`.claude/THIRD_PARTY.md`): marketing (social, video,
  copywriting, cold-email, copy-editing, ad-creative, referrals, seo-audit, schema…),
  UI design (frontend-design, ui-designer, accessibility…), `video-edit` (ffmpeg reels,
  CET-gold captions; auto-captions need huggingface.co allowed in the environment).

## Built 2–3 Nov 2026 (all deployed to staging, suite 2,038 green)
**Pricing (Kidderminster misquote fix)** — see the "drag" bullet in CLAUDE.md.
- Fixed airport fares only inside the home catchment. Sheffield = S1–S99 postcodes,
  Doncaster = DN1–DN12 only; unknown postcode = no zone; >35 mi from base = never a
  local fixed fare. Out of area = distance price + drag (£1 EVERY mile once past 15 mi,
  rounded to £5), measured to the FAR end so A→B and B→A cost the same.
  Kidderminster↔MAN = £330 both ways (+£10 meet & greet on the airport pickup).
- Google can't measure the distance → "office to confirm" (no price), never a guess.
- Holiday rates (no night rates): Halloween +60%, 24 Dec +25%, 25 Dec +50%, 26 Dec
  +50%, NYE +25% before 18:00 / +50% after, NYD +80% before 06:00 / +50% after; on the
  standard fare, every vehicle, each return leg by its own date (`config/cet.php`).
- Customer website price = admin price (TripPricer); guarded by
  CustomerAdminPriceParityTest + PricingAccuracySweepTest.
**Payments & confirmations**
- Prices are stored EX-VAT; VAT added on top for VAT invoices. Web VAT bookings were
  charged VAT twice before the fix: run `php artisan cet:web-vat-audit` (lists them;
  `--apply` fixes unpaid ones; paid ones need a refund of the extra).
- Card payments no longer tick "VAT received" (it double-counted VAT after a re-price).
  A price change clears an old VAT tick.
- Mark paid emails the OFFICE only. Customer copy only via "✉ Send confirmation to
  customer" (+ Preview) in Payment history. The 5-min reconcile sweep also never emails
  the customer for an office-recorded payment.
- One confirmation per return trip; a return paid in one go gets ONE "Paid in full" receipt.
- Account customers' web returns: both legs billed to the account (old ones repaired).
- Booking name edits stick (`meta['name_override']`).
- CET-007A2C (Kidderminster): re-priced £180 + VAT = £216, paid £151.20, £64.80 due.
**Outreach**
- House style now = the directors' ChatGPT-style SCS, Rolls-Royce and DocFest emails
  (all three in house-email-style.md). No contact name → "Dear [Company] Team,".
  Medical/care/school/council emails mention enhanced DBS-checked chauffeurs; wedding
  venues mention the Rolls-Royce Ghost. All 256 unsent drafts rewritten.
- Contacts: 83/256 have a published email (`docs/growth/sales/contacts.csv`). Rule:
  only addresses actually published, with a source URL — NEVER pattern-guessed.
  ChatGPT's DocFest contacts (joanna.hunter@, production@) could not be found anywhere;
  their partnerships director is actually Paul Steele (no email published).
- Prospects can carry a CC (mailto opens with it). `ContactUpgrader` +
  `docs/growth/sales/contacts-upgrade.csv` swaps a general inbox for a better published
  route on never-emailed prospects (file not written yet: this environment blocked
  company websites — needs network access widened to research properly).
- AESSEAL plc replied "not interested" → do not contact. Press "Do not contact" on a
  prospect for any future opt-out.
**Social media**
- Buffer isn't free → use the platforms' own free schedulers: Meta Business Suite
  (Instagram + Facebook), LinkedIn and TikTok built-in scheduling; Google Business
  Profile posted by hand. Postiz (open source) needs its own server — not worth it yet.
- Growth plan agreed in chat (to write into `docs/growth/social/` when asked): short
  vertical video 4–5×/week cross-posted to Reels/TikTok/Shorts/Facebook; weekly 30-min
  filming → `/video-edit`; 15 min/day replies + commenting on local accounts; Collab
  posts with venues/hotels from the outreach list; reviews + customer reshares (with
  permission); seasonal calendar (Christmas parties, NYE, prom, weddings, Arena, match
  days, DocFest, snooker); directors reshare LinkedIn posts; optional £20–30 boosts later.
  90-day targets: ~1,000 local followers, one 10k-view video, 5 bookings/month from social.

## Still open
- DKIM is NOT set up for centralexecutivetransfers.co.uk (Microsoft 365; SPF + DMARC p=none are fine).
  Directors to turn it on (Defender → Email authentication → DKIM, add 2 CNAMEs at the DNS host) before
  raising outreach volume. Offered: 10 new + follow-ups capped at 20/day (not built; batch is 10 total).
- Accounts push (free): send the house-style outreach 10–15/day (83 with published
  emails first), partner operators first; ask existing account clients for referrals.
- Driver rotation: MAN jobs went to Majid four times running — check the rotation page.
- Decide: "no contract / no minimum spend" for accounts; client names (JELD-WEN, LB Foster,
  Forged Solutions) only with permission; trade rates for partners.
- Festive surcharges (Halloween now past): add a "pickup / landing time" line; Time
  surcharges page must match the published table for Christmas/NYE/NYD.
- Rotate the Google Maps key.
- Office still gets a second internal "Payment received" email for a return paid in one
  go (customer unaffected) — directors to decide if it should go.
- Better outreach contacts: widen this environment's network access, then rerun the
  contact research into contacts-upgrade.csv (published addresses only).
- Social: set up the free schedulers, film the shot list (growth plan doc now written).
- Known small gaps: admin "Customer pays (incl. VAT)" can be 1p off on VAT returns; the
  mini quick-price widget has no pickup time so shows no holiday rate.
