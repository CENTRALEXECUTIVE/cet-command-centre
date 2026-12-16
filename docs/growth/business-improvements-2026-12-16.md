# Central Executive Transfers: most valuable next improvements

Prepared 16 Dec 2026 for Abdi and Maj. Read-only review of the repo (branch
`claude/cet-command-centre-guide-r1azew`), `docs/HANDOVER.md` (session log to 16 Dec and
"Still open"), `docs/growth/` (business review, speed-to-lead spec, email/payment audit,
rate card, account terms, partner offer, pipeline), `docs/pa/todo.md`, plus today's
operations context. Nothing in the repo was changed and nothing was sent.

Every proposal keeps to the rules: nothing auto-sends to customers (the office sends by
hand), no new paid services (only Google Maps and Anthropic cost money), calendar never
auto-edited, live website (`public_html`) untouched.

**The money picture this is ranked against** (`docs/growth/BUSINESS-REVIEW-2026-11.md`):
average trip about £174 ex-VAT; the company keeps 10% (about £17 a trip); overheads need
15 to 26 trips a month; the winter forecast without ads is 20 to 33 trips a month; 69% of
bookings come from repeat customers; Manchester is about 40% of trips. So the biggest
levers are: (a) never losing an enquiry that's already arrived, (b) more work from
companies who already trust you, and (c) the company keeping more of each pound. A
5% price rise is worth about 87p a trip to the company. A £30 fee the company keeps is
worth the same as about two extra trips.

Key: **Effort** S = a day or less, M = a few days, L = a week or more.
**Needs**: Code / Policy (directors decide) / Director action (clicks, calls, emails).

---

## 1. Top 10, ranked by money or time saved against effort

### 1. Get a push and a chime for every email enquiry and web quote request (speed-to-lead, phase 0)
- **What we saw:** Email enquiries create an `EmailEnquiry` and **notify nobody**:
  `app/Services/Inbox/EnquiryInboxService.php` has no alert call, and the only signal is
  the red "new enquiries" count in the menu (`App\Support\AdminNav`). The inbox is only
  checked **every 10 minutes** (`routes/console.php`: `cet:ingest-enquiries
  ->everyTenMinutes()`). The phase 1 speed-to-lead spec
  (`docs/growth/product/speed-to-lead-phase1-spec.md`, 28 Oct) was never built: there's
  no `leads` table, no `new_lead` alert and no response-time tracking. Today's corporate
  client (Accent Wire's Commercial Director) asked for quotes **by email**, and both
  directors are often driving.
- **Change:** Ship the spec's "Smallest first step". Add the seen-message store so the AI
  isn't re-run on old mail, poll every 2 minutes, and fire a `new_lead` push at critical
  severity (chime, not siren) for each new email enquiry and each web quote request.
  The push shows name, journey, date and price, and it respects
  `User::busyForAlerts()` so nobody gets a loud alert with a passenger on board. Then
  phase 1a: a leads list with one-tap WhatsApp, email and call reply buttons that record
  the response time. Every reply is still sent by hand.
- **Expected impact:** Corporate and private enquiries answered in minutes, not when
  someone next opens the menu. Converting **one extra enquiry a week** at £174 is about
  **£750 a month** of fares (about £75 to the company, plus the driving pay if a director
  drives it). Corporate enquirers who get a fast answer are also the ones who open
  accounts.
- **Effort:** S for phase 0 (no migration, no customer-facing change). M for phase 1a
  (one new `leads` table: tell the operator to run `migrate`).
- **Needs:** Code.

### 2. Turn on DKIM for centralexecutivetransfers.co.uk, so confirmations and pay links stop landing in junk
- **What we saw:** This has been on "Still open" since 27 Nov and again on 9 Dec: "Ltd
  domain centralexecutivetransfers.co.uk has NO DKIM (M365)… DMARC p=none". Every VAT
  customer's confirmation, pay link, invoice and the outreach batch go from admin@. A pay
  link sitting in junk is one reason holds stay at "Incomplete booking (awaiting
  payment)".
- **Change:** In Microsoft Defender, go to Email authentication → DKIM, then add the two
  CNAME records at GoDaddy and switch it on. After two weeks clean, move DMARC from
  `p=none` to `p=quarantine`. The steps were already sent to the directors on 9 Dec.
- **Expected impact:** More pay links get seen and paid, so fewer abandoned holds and
  fewer chase calls. It also protects the domain before outreach volume goes up. Costs
  nothing.
- **Effort:** S, about 30 minutes plus DNS propagation.
- **Needs:** Director action.

### 3. Say yes to Accent Wire's Manchester visitors: an account "visitor arrivals" offer, plus a non-executive option for account clients only
- **What we saw:** The corporate client asked: "Do you do non-executive travel also? We
  have visitors flying in to Manchester most months and currently use Uber, but this is
  hit and miss for the return." The fleet has no non-executive class
  (`database/seeders/VehicleTypeSeeder.php`: Executive, Estate, V-Class, minibuses,
  Rolls-Royce). The app has supported an office-only vehicle type since 14 Dec (S Class:
  never on the website or widget, priced by hand, outside the rotation). Uber's weak spot
  is the **return**, and that is exactly what CET already does well: flight tracking, 60
  minutes' free airport waiting (since 7 Dec), meet and greet, masked calls, and one
  monthly VAT invoice with a PO number on each journey.
- **Change:**
  1. **This week, by hand:** reply offering a "visitor arrivals" arrangement. Book every
     visitor's MAN arrival and return as one trip on their account, with flight tracking,
     a named meet and greet, a PO on each journey and one invoice a month. Quote the
     Executive fare first (Sheffield ↔ MAN £105 ex-VAT each way). Make sure they have an
     approved business account.
  2. **Policy:** decide whether to offer a cheaper **"Business Standard"** saloon to
     account clients only. It would never appear on the website, so the executive brand
     stays clean. It would be priced [CONFIRM: for example £10 to £15 below Executive],
     driven by vetted, licensed partner drivers, with a minimum company share (see item 6).
  3. **Code, small:** add it as a second office-only vehicle type, reusing the S Class
     pattern (`VehicleType::ensureSClass()`). This needs one migration, so tell the
     operator to run `php artisan migrate`.
- **Expected impact:** Two visitors a month, each a MAN return, is about 4 legs, or
  roughly **£400 to £450 a month** from one client. The same offer ("we look after your
  visitors") can go to JELD-WEN, LB Foster, Forged Solutions and every new account, and
  each one is regular, invoiced, low-marketing work that fills quiet winter hours.
- **Effort:** S (the reply and the account). S to M for the vehicle type, once priced.
- **Needs:** Director action now, then Policy (price, who drives, brand), then small Code.
- **Risk:** Only offer the cheaper class if there are reliable partner drivers for it. A
  missed return for a new corporate client costs more than the job is worth.

### 4. Apply the August 2026 terms consistently: a fee calculator on the cancel and edit screens, and a record of every fee waived
- **What we saw:** The terms (August 2026) set amendment and cancellation fees (the
  within-24h, 12h and 4h rules), flight-delay notice cut-offs, waiting time and no-shows.
  The app only has a cancellation fee **typed by hand**
  (`BookingController::setCancellationCharge`: fee, driver pay, refund). There is **no
  amendment fee anywhere** in the code, and nothing records a waived fee. Today a late
  amendment was waived as goodwill, which leaves no trace and no way to tell the client
  "waived this time". Meanwhile the company keeps about £17 a trip.
  Waiting charges are already done properly (`config/cet.php`: £20/h executive, £30/h
  larger vehicles, 60 minutes free at the airport, 15 at an address). This is the same
  idea applied to changes and cancellations.
- **Change:**
  - On **Cancel**, and on **Edit** when the time, date, address or vehicle changes, show
    "Under the T&Cs: £X (changed 9h before pickup → [rule])". The office then picks
    **Charge** (adds a pending line to the booking's ledger, and the office sends the pay
    link by hand) or **Waive as goodwill** (saved in meta with the amount and who waived
    it). The office always decides; the system never charges or emails anyone by itself.
  - A monthly "goodwill given" figure on the Review page.
  - For **account** clients: an optional line on the next invoice, "Late amendment fee
    £X, waived", so the client sees the goodwill.
- **Policy first:** the exact amounts per window [CONFIRM from the August 2026 T&Cs];
  whether accounts get one free late change a month; and who keeps the fee (suggestion:
  the company keeps amendment fees because they're admin cost; a cancellation fee is paid
  to the driver only if their job was lost).
- **Expected impact:** Two or three late changes or cancellations a month at £30 to £100
  is **£60 to £300 a month, mostly kept by the company**. That's the same as several extra
  trips' worth of company margin. Clients also see that the rules exist even when the fee
  is waived.
- **Effort:** M (no migration needed: meta plus existing ledger lines).
- **Needs:** Policy, then Code.

### 5. Group duplicate website holds, and quiet the unpaid copies once one is paid
- **What we saw:** One customer made **three £320 bookings for the same trip** and paid on
  the third. The widget's `possibleDuplicate()` (`BookingWidgetController.php`, around
  line 1197) only labels a repeat made **within 30 minutes with exactly the same pickup
  minute**, so a retry with a different time, or an hour later, is a brand-new booking.
  Each unpaid hold gets its own "Incomplete booking (awaiting payment)" office email and
  its own reminders (`StatusWatchdog::awaitingPaymentPass`: +1h, 9am daily, 24h, 3h
  critical). So the office is reminded about holds for a trip that's already paid, and
  could end up chasing a customer who has paid.
- **Change (keeps the rule that a lost booking is worse than a duplicate, and never
  auto-cancels):**
  - Match holds by the **same email or phone, the same pickup date (±1 day) and a similar
    route**, made within 72 hours.
  - When one is paid, label the others "Superseded by CET-X (paid)". Fold them out of the
    Awaiting payment box and stop their reminders.
  - Add a one-tap **"Close duplicates (no customer email)"** button for the office.
  - On a new hold, the office email says "3rd attempt by this customer: see CET-A, CET-B".
- **Expected impact:** Fewer false reminders and less inbox noise each week. Cleaner
  forward-book and "awaiting payment" figures (these feed the Monday numbers). No risk of
  sending a second driver or chasing someone who has paid. Repeated attempts also show
  which customers struggled to pay, and those are worth a call.
- **Effort:** S to M (meta only, no migration).
- **Needs:** Code (directors confirm that "fold and silence, never cancel" is right).

### 6. Make the margin decisions still open since 6 Nov, and finish the account rate card and terms to match the T&Cs
- **What we saw:** The business review (section 6) proposed (c) a 15% company share on
  external-driver jobs from 1 Dec and (d) a company-kept booking fee. The handover doesn't
  record either decision. `corporate-rate-card-DRAFT.md` and `account-terms-DRAFT.md`
  are still full of `[CONFIRM]`. The rate card still lists cancellation as `[CONFIRM]`,
  even though the August 2026 T&Cs now define it. It says 15 minutes' free airport
  waiting, but the system gives 60. It lists Christmas Day at +75%, but `config/cet.php`
  says +50% (corrected). Partner trade rates (`partner-offer.md`) are also all
  `[CONFIRM]`, and partners need a price the day they reply.
- **Change:** One 45-minute directors' session to decide: the company share on external
  jobs (15%?); a £5 company-kept booking fee on new private web bookings (yes or no);
  trade rates (Option 1, x% off the matrix, is the quickest); and account extras (the
  suggested "included extras, not money off" option C). Then Claude updates the two
  drafts so they match the T&Cs and the system, ready for a solicitor's read.
- **Expected impact:** The business review estimates +£52 to £104 a month in winter (and
  £400 to £790 a month at summer volumes) from (c), and about £150 a month from (d). A
  finished rate card and terms let you answer Accent Wire, TBR, UK Fusion Energy and
  partners the same day.
- **Effort:** S (a decision), then S (document edits).
- **Needs:** Policy, then Director action (notice to external drivers, new bookings only).

### 7. Make more of the accounts you already have: referrals, visitors, and past business customers (sent by hand)
- **What we saw:** 69% of bookings are repeat. The Business leads page
  (`/business-leads`) lists past customers on company email domains who have no account.
  The referral ask (`docs/growth/sales/referral-ask-account-clients.md`) and the winter
  win-back were in the 9 to 22 Nov action list, but the handover doesn't say they were
  sent. Cold outreach is replying at about 6% (166 emailed, 10 replies, 5 Dec).
- **Change:**
  - This week, a personal note to each account contact (JELD-WEN, LB Foster, Forged
    Solutions, and Accent Wire after item 3): "Who else in your business brings in
    visitors or flies out regularly?" Include the item 3 visitor offer.
  - A personal "open an account" email to the top 10 domains on Business leads.
  - A New Year note to past private customers (soft opt-in, one at a time, by hand).
- **Expected impact:** The business review estimated 3 to 6 extra trips from win-back and
  referrals (£520 to £1,040). Every account that books weekly is 5 to 15 jobs a month.
- **Effort:** S (an hour a day for a week).
- **Needs:** Director action. Claude can draft each note in the house style.

### 8. Check that the destination makes sense on website quotes: warn, flag, never block
- **What we saw:** A quote request arrived with **the drop-off the same as the pickup and a
  £0 fare** (destination missing). There is no "pickup equals drop-off" check anywhere in
  `app/`. Since 27 Nov a quote request always emails the customer a "Quote request
  received" copy, so this customer got a receipt for a journey that goes nowhere, and
  the office has to work out the real destination.
- **Change:**
  - **Widget (client-side only):** if the pickup and drop-off match, or the route is
    under about 0.5 miles, show a soft prompt: "Is this really your drop-off? Please add
    your destination." The customer can still continue, which keeps the rule that a
    booking is never blocked.
  - **Server:** a `destination_missing` flag in `meta['passed_through']`. The office
    alert and email then say "DESTINATION MISSING: ask before pricing".
  - Never show a £0 total. Show "Price to confirm".
- **Expected impact:** Fewer broken quotes, and the office knows straight away which call
  to make. One rescued quote a month is about £100 to £300.
- **Effort:** S.
- **Needs:** Code.

### 9. Finish Sophie (the AI phone agent) as an overflow line for when both directors are driving, on Twilio voice first
- **What we saw:** It's built and listed as "NEXT JOB" in the handover. It can quote,
  take booking requests, look up "my booking", find my driver, and take change requests,
  and the office confirms everything. The phone is a main booking route, and the
  business facts promise the phone is answered 24/7, while both directors drive the
  executive work. Test Sophie showed "trouble on the line" on 5 Dec, and the cause was
  never confirmed. The human-sounding voice uses **ElevenLabs, which would be a new paid
  service** and breaks the "only Maps and Anthropic" rule unless you agree to pay for it.
- **Change:**
  1. Fix the Test Sophie error first (the page shows the reason).
  2. Run the v1 Twilio voice on the spare number 07700 159929. Twilio is already being
     paid for masking, so this adds no new vendor.
  3. Route only **unanswered or busy** calls from the office line to Sophie, and let
     directors answer first.
  4. Decide on ElevenLabs separately, as a cost decision.
  Callers get no texts; every request reaches the office as a critical alert and email.
- **Expected impact:** Calls missed while driving become booking requests with every
  detail, not lost callers. At one rescued booking a week, about £750 a month in fares.
- **Effort:** S to M (mostly director clicks and test calls).
- **Needs:** Director action. Policy if ElevenLabs is wanted.
- **Risk:** A poor AI call damages the brand. Run it only as overflow, and only after the
  directors have tested quote, booking and "where's my driver" end to end.

### 10. Close the security and running-cost gaps that could cost money or customer trust
- **What we saw:**
  - On 26 Nov, staging was showing **full error traces publicly (`APP_DEBUG`)**. Staging
    *is* the live Command Centre and the website booking iframe, so customer data could
    show up in an error page. The handover doesn't record this as fixed.
  - The **Google Maps key** was shared in chat and still isn't rotated ("Still open";
    CLAUDE.md rule 5). Maps is one of the two paid services, so a leaked key is a bill.
  - The handover lists **no off-site backups, no 2FA and no settings audit trail** as
    gaps (24 Nov).
  - The staging TLS certificate expired on 11 Dec and took down the booking iframe until
    it was renewed (the acme cron is now installed).
- **Change:**
  - Set `APP_DEBUG=false` in the staging `.env`, then run `php artisan optimize:clear`.
  - Regenerate the Maps key, restricted to the two domains (HTTP referrer) and the server
    (IP).
  - Turn on cPanel's free backups with an off-site copy.
  - Add a dated reminder for the 9 Feb 2027 certificate renewal check.
  - Later (M, code): 2FA for admins.
- **Expected impact:** Mostly avoided loss: a Maps bill, a data exposure, or a booking
  outage. Each of these would cost more than a month's company margin.
- **Effort:** S for the first three. M for 2FA.
- **Needs:** Director action, then Code for 2FA.

---

## 2. Quick wins doable this week (each under a day)

1. **Reply to Accent Wire** with the visitor-arrivals offer (item 3, step 1) and confirm
   their business account is approved, so their invoices carry a PO per journey. Note
   in the booking that today's late-amendment fee was waived "as goodwill, this time",
   so there's a record.
2. **Turn on DKIM** (item 2).
3. **Before 24 Dec, check the festive prices** the website will charge: Settings → Time
   pricing should read 24 Dec +25%, 25 Dec +50%, 26 Dec +50%, NYE +25% / +50% after
   18:00, NYD +80% before 06:00 / +50% after (matching `config/cet.php`). Fix the rate
   card draft, which still says Christmas Day +75%. Remember the mini quick-price widget
   shows no holiday rate (still a known gap), so quote festive journeys from the full
   form.
4. **Set `APP_DEBUG=false`** on staging and **rotate the Google Maps key** (item 10).
5. **Stop the duplicate Square emails at the source.** In the Square Dashboard, turn off
   one of the two payment notifications (the plain Square one or the Square Online
   Checkout one) for the office inbox, or add an Outlook rule that files one of them.
   Use the Command Centre's single "Payment received" alert (sent once per payment id,
   since 25 and 27 Nov) and the booking's Payment history as the record.
6. **Fix the partner offer before it goes to anyone:** `docs/growth/sales/partner-offer.md`
   still says **"Owner-run · You deal directly with a director"**, which breaks the
   directors' 10 Dec rule (never sound small). Replace it with "A named contact who
   answers".
7. **Office cheat card for the T&Cs:** one printed or pinned table with the amendment and
   cancellation windows (24h / 12h / 4h), the flight-delay notice cut-offs, and waiting
   (60 min airport, 15 min address, £20/h executive, £30/h larger). Charge or waive the
   same way every time, and write down each waiver, until item 4 is built.
8. **Ship speed-to-lead phase 0** (item 1): it's a one-day, no-migration change.
9. **Send the referral note** to the account contacts (item 7) and five Business-leads
   "open an account" emails, by hand.
10. **Monday numbers** (business review 7.2): free cash, trips booked, forward book,
    owed to and by us, pipeline. Add the VAT set-aside: the VAT report now shows "VAT to
    pay = 1/6 of money into the Ltd", so move that amount into a Tide Budget. Ask the
    accountant for the next VAT due date (open since 6 Nov).

---

## 3. Things to stop doing

1. **Stop waiving fees without writing it down.** Every waiver is money the company
   gives away out of a £17-a-trip margin. Record it on the booking and tell the client
   it was waived "this time". Until item 4 is built, put it in the office note.
2. **Stop treating Square's emails as the record of payment.** They arrive twice for one
   payment, which invites double-marking or wrong refund questions. Use the booking's
   Payment history and the single Command Centre alert.
3. **Stop chasing every "Incomplete booking (awaiting payment)" hold as if it were a
   separate customer.** Check the same email or phone for a paid twin first (item 5 does
   this automatically). Don't cancel holds by hand in bulk, either; the rule is that a
   lost booking is worse than a duplicate.
4. **Stop fixing single bookings through migrations.** Many recent fixes were one-off
   data migrations for one booking (for example CET-2B85BB, CET-6B1E8D, CET-E193A5,
   CET-1C1C26). The operator often skips `migrate`, so these silently don't apply, and
   they clutter the history. Use the app's Edit, Payment history and account screens, or
   a guarded artisan command run once. Keep migrations for schema changes.
5. **Pause cosmetic rounds while the money items are open.** Since 24 Nov the session log
   has many rounds of website polish, layout, menu and business-card fonts. These are
   fine, but items 1 to 6 earn or save more. Keep a "money first" rule: no new polish
   round until speed-to-lead phase 0, the fee calculator and the duplicate-hold grouping
   have shipped.
6. **Stop raising outreach volume before DKIM is on.** Sending more from an
   unauthenticated admin@ also risks the deliverability of customer confirmations,
   because they share the same domain.
7. **Don't take on new paid tools by default.** That means ElevenLabs, a paid WhatsApp
   API, Buffer or paid boosts. Each one breaks the "only Maps and Anthropic" rule unless
   the directors decide to pay for it. Free routes already exist for each (Twilio voice
   on existing spend, wa.me links, native schedulers).
8. **Park the dispatch-SaaS idea.** The assessment's own gate is 90 days of CET running
   without a system-caused incident. December alone had the 11 Dec site outage and the
   expired certificate. CET first.

---

### Evidence index (repo paths)
- `docs/HANDOVER.md`: Session log (16 Dec back to 4 Nov), "Still open", the 11 Dec incident, Sophie NEXT JOB
- `docs/growth/BUSINESS-REVIEW-2026-11.md`: unit economics, options (c)–(f), Monday numbers
- `docs/growth/product/speed-to-lead-phase1-spec.md`: unbuilt lead alerting spec and its smallest first step
- `docs/growth/product/2026-10-29-email-payment-audit.md`: payment and email failure modes
- `docs/growth/product/dispatch-saas-assessment.md`: the SaaS go/no-go gate
- `docs/growth/sales/kit/corporate-rate-card-DRAFT.md`, `account-terms-DRAFT.md`, `docs/growth/sales/partner-offer.md`: open `[CONFIRM]`s and out-of-date lines
- `app/Services/Inbox/EnquiryInboxService.php` (no alert), `routes/console.php` (10-minute enquiry poll)
- `app/Http/Controllers/Widget/BookingWidgetController.php` `possibleDuplicate()` / `sameJourney()` (30 min, exact minute)
- `app/Services/Watchdog/StatusWatchdog.php` `awaitingPaymentPass()` (reminders per hold)
- `app/Http/Controllers/BookingController.php` `setCancellationCharge()` (fee typed by hand; no amendment fee)
- `config/cet.php` (waiting charges, festive factors), `database/seeders/VehicleTypeSeeder.php` (no non-executive class)
