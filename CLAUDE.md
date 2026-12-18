# CET Command Centre — project guide for Claude

This file is read automatically by Claude Code. It carries the context and the
rules any Claude account needs to continue this project safely. **Read it before
making changes.** Keep it up to date.

## SHARED MEMORY: more than one Claude account works on this project

**`docs/HANDOVER.md` is the shared memory.** At the start of every session, fetch
and pull this branch, then read its **Session log**. With every deploy, add a
dated line to that log (what changed, what the directors decided, what's open)
and commit it with the work. Decisions made only in chat go in too. Fetch right
before pushing so two sessions never overwrite each other.

**Current direction (4 Nov 2026):** Google Ads STOPPED (cost). No paid spend.
Growth = free social media + winning corporate and partner accounts.

## STATUS: THE LIVE WEBSITE IS SORTED. DO NOT TOUCH IT.

The live site at **centralexecutivetransfers.co.uk** is fully restored and working.
Homepage, hero section, fleet images, navigation menu, all 25 SEO pages and the legal
pages are live and correct. It was fixed manually and it is **done**.

Do not attempt to help with it, verify it, repair it, improve it, or "check" it.
It needs nothing from you.

## CRITICAL: PRODUCTION IS PERMANENTLY OFF LIMITS

**NEVER read from, write to, modify, move, delete, or overwrite anything under:**

```
/home/u2beq0g0k7mj/public_html
```

That directory is the live public website. It is business-critical: it is the company's
main source of customer bookings and its SEO rankings took months to build.

This includes, without exception:
- `public_html/routes/` — especially `web.php`
- `public_html/resources/views/` — especially `layouts/`, `livewire/`, `frontend/`
- `public_html/public/` — images, sitemap.xml, robots.txt
- `public_html/app/`
- `public_html/.env`
- Anything else anywhere beneath `public_html`

If a task appears to require touching `public_html`: **STOP and ask first.**
Do not proceed. Do not "helpfully" repair, restore, or patch anything in that directory.
Explain what you think needs doing and wait for explicit written confirmation.

### Why this rule exists

On 11 July 2026, work on this project overwrote
`public_html/resources/views/layouts/app.blade.php` and rewrote
`public_html/routes/web.php`. This took the live website down, broke the homepage, and
orphaned 28 named routes that the site's header depended on. Recovery took five hours.
There were no server backups. This must never happen again.

### Where the Command Centre actually runs

- The Command Centre is served from **`/home/u2beq0g0k7mj/cet-staging`** (a git
  checkout of this repo) at **staging.centralexecutivetransfers.co.uk**, with its
  own database (`cetstaging`). Deploys go THERE and nowhere else:
  `cd ~/cet-staging && git fetch origin <branch> && git reset --hard origin/<branch>
  && php artisan migrate --force && php artisan optimize:clear`.
- Test bookings, Twilio sessions and driver assignments run against **staging only**.
- Never create test data, test bookings, or Twilio sessions on the live site.
- Never add Twilio credentials or any live API keys to a staging `.env`, and never
  move live credentials between environments.
- If a change is destructive (overwrite, delete, move, or rewrite of a routes or
  config file), state clearly what you are about to do and get confirmation first.
  Prefer creating new files over modifying existing ones.
- If something breaks: do not silently self-repair by rewriting routes, layouts or
  config files. Report what broke and what you were doing, then wait for instructions.

## What this is

**CET Command Centre** — the in-house booking, dispatch and admin system for
**Central Executive Transfers Ltd**, a Sheffield executive-chauffeur firm
(Company No. 15749931, Operator Licence OP037). It is replacing **EasyTaxiOffice
(ETO)**. Run by Abdi and Maj (the two directors/admins).

- **Stack:** Laravel 11 (`^11.31`), PHP 8.2, Blade views, Eloquent.
- **Database:** MySQL in production, SQLite in tests.
- **Frontend:** server-rendered Blade + plain CSS (`public/css/app.css`). No JS build step.
- **Brand:** Gold `#FBBA2A`, black, white. Inter font. Keep it clean and premium.
- **AI model:** `claude-opus-4-8` via `App\Services\AnthropicService`.
- **Cost rule:** everything free where possible — only Google Maps and Anthropic cost money.

## How to work here

- **Branch:** develop on `claude/cet-command-centre-guide-r1azew` — this is the
  branch staging auto-deploys (`CET_DEPLOY_BRANCH` in `AutoDeploy.php`), so **a push
  IS a deploy**. The directors' rule: say what a change is, wait for them to say
  "deploy", then push. Commit with clear messages (`git push -u origin <branch>`).
  Never push elsewhere without permission. Only open a PR if explicitly asked.
  (The older `claude/cet-command-centre-phase-1-e0jtio` branch is history.)
- **Unfinished work that isn't approved to deploy yet goes on `backup/work-in-progress`** (staging
  never deploys it), never only on local disk: on 9 Dec 2026 a container swap wiped the unpushed
  website-update commits. Push WIP there at least at the end of every working stretch.
- **Tests:** `php artisan test`. Every feature gets a PHPUnit feature test
  (`RefreshDatabase`). Keep the suite green before committing.
- **Deploy — to `~/cet-staging` ONLY** (see the production-off-limits rule above;
  `public_html` is the live website, a different app, and is never touched):
  `cd ~/cet-staging && git fetch origin <branch> && git reset --hard
  origin/<branch> && php artisan migrate --force && php artisan optimize:clear`.
  **The operator sometimes skips `migrate`** — if a change needs a migration,
  TELL THEM explicitly, and prefer solutions that don't add migrations when
  reasonable.
- Migrations that would pollute test runs are guarded with
  `if (app()->environment('testing')) return;`. `phpunit.xml` pins
  `APP_TIMEZONE=UTC` for deterministic time tests.
- **Stale-code / OPcache (the "sometimes right, sometimes wrong" bug):** the
  #1 cause of "I fixed it but the driver still sees the old value" is NOT the
  code — it's LiteSpeed/lsphp workers serving OLD compiled bytecode from
  OPcache after a `git reset --hard` deploy. Because each worker has its own
  cache, some requests run new code and some run old, so the same link flips
  between correct and wrong. This is handled durably by **`public/.user.ini`**
  (`opcache.validate_timestamps=1`, `revalidate_freq=0`) so every worker
  re-checks files each request; `php artisan cet:opcache-clear` also hammers the
  reset endpoint across the whole pool. If a fix "isn't showing," suspect the
  deploy/OPcache BEFORE touching the logic — verify the code with `php artisan
  tinker` first. `bin/deploy.sh` / `bin/auto-deploy.sh` restart PHP too.

## Non-negotiable rules (safety)

1. **Never edit or delete a Google Calendar event automatically.** Bookings can
   be edited/cancelled in the app, but that must NOT touch the calendar. If a
   calendar event needs removing, the operator does it by hand. Only ever act on
   a calendar event when the user names it explicitly and reconfirms.
2. **Nothing auto-sends to customers.** All customer WhatsApp messages are
   manual via `wa.me` deep links the operator taps. No paid messaging API.
   `WhatsAppService::send()` only RECORDS a message (status `manual`): it never
   delivers it or marks it sent. Only the office's Resend button calls `deliver()`.
   **Exception (directors, 27 Nov 2026):** a website QUOTE REQUEST (no price yet,
   e.g. Rolls-Royce) always emails the customer a "Quote request received" copy —
   the vehicle they chose + full journey details, clearly not a confirmed booking.
3. **Timezone is UK / `Europe/London` (BST in summer).** ETO's journey times are
   **already UK local** — the same clock shown on the ETO booking screen, the
   confirmation email, and the calendar. Parse them in the app timezone
   (`createFromFormat($fmt,$val,config('app.timezone'))`) — do **NOT** treat them
   as UTC and add a BST hour. (An earlier UTC→London conversion in the CSV import
   and ETO audit silently pushed summer pickups an hour late and made the audit
   raise phantom "pickup time differs" flags; the email path was always correct.)
   Getting this wrong nearly sent a customer the wrong pickup time — treat time
   handling as high-risk.
4. **Office WhatsApp Business number: `+447405172435`.** Drivers' "message the
   office" button and driver-detail messages use it.
5. **Secrets:** the Google Maps key was shared in chat once — it must be
   regenerated after go-live. Never commit API keys.
6. **Model identity:** never put the model id `claude-opus-4-8` in commits, PR
   text, code comments, or anything pushed to the repo. Chat only.

## Roles & users

`App\Enums\UserRole`: `admin` (Abdi & Maj — full control), `driver`,
`corporate_client` (JELD-WEN, LB Foster, Forged Solutions).

- **Super admin** = `users.is_super_admin` boolean + role `admin`. Only a super
  admin can create/edit admin accounts or grant super-admin. See
  `User::isSuperAdmin()`.
- **User management** lives at **`/users`** (`Admin\UserController`), linked in
  the sidebar under **Fleet & admin → Users**. Create drivers, corporate
  clients, and (super-admin only) other admins there.

## Booking / calendar format (CET rules)

Calendar events are built by `App\Services\CalendarEventBuilder`. Key rules:

- **Title:** `*[emoji ]Name WHERE (TAG)*` — bold asterisks, `WHERE` is the
  airport code / destination word. **`TAG` = the driver once allocated** (callsign
  ABDI/MAJ or named driver); **until a driver is allocated it shows the VEHICLE
  TYPE needed** (e.g. V CLASS, EXECUTIVE) so dispatch knows what car to put on —
  not a bare "COVER". It becomes the driver's name the moment one is allocated.
  (Updated Oct 2026 — this replaces the earlier "TAG is always a person, never a
  vehicle type" rule, at the operator's request.)
- **Emojis:** 💰 cash outstanding, 👀 card/Square/Stripe balance (outbound/one-way
  only), 🚼 child/booster/infant seat, none = fully paid.
- **Location field = the pickup address.** **Start** = pickup time, **end** =
  +1h, timezone `Europe/London`.
- **Description** = the "📑 Booking Confirmation" block (Date, Customer, Contact,
  Passengers, Luggage, Flight, Meet & Greet, Pickup, Drop-off, Vehicle, Payment,
  Ref, Notes). Notes carry "Booked by X" (the booker), the greeting/lead is the
  LEAD PASSENGER not the booker.

## ETO import & audit

- **Imports** (`/imports`, `Admin\ImportController`): upload the ETO bookings
  CSV or a Google Ads report. Keyed by reference — no duplicates, calendar
  untouched. Files are read from the temp upload and never stored (customer PII).
- **ETO audit** (`/audit`, `Admin\AuditController` +
  `Services\Import\EtoAuditService`), sidebar **Fleet & admin → ETO audit**:
  upload the ETO CSV and it reconciles every booking one reference at a time —
  exists in the system, on the calendar, synced, title in CET format, **pickup
  location hasn't dropped off the event**, details block present, pickup
  date+time match ETO and the calendar, addresses present, fare stored. Problems
  are written to `booking.meta['audit_issues']` and show a ⚠ marker on the
  booking page and in the bookings list. Read-only against the calendar.
- Real ETO CSV columns the code relies on: `Journey date`, `Reference number`,
  `Lead passenger name`, `Passenger name`, `Status`, `Total`, `Pickup`,
  `Dropoff`, `Payments`, `Vehicle type`, `Source`. Semicolon **or** comma
  delimited. "Request quote" rows are skipped.
- The audit page also has a **search** (`?q=`) to reconfirm a single booking by
  reference or customer name without a CSV, and lists results **newest-first**.

## New booking from a message (paste → preview → confirm)

- **`/intake`** (`Admin\BookingIntakeController` + `Services\BookingIntakeService`),
  sidebar **Sales → Paste a booking** (also linked on the ETO audit page). The
  operator pastes a booking message; the AI extracts the fields and a **non-saved
  preview** of the exact CET title + details block is shown. NOTHING is created
  and NOTHING touches the calendar until the operator reviews and confirms.
- On confirm: creates customer + booking, allocates a rotation driver for
  executive saloons, builds the calendar event, and pushes to Google **only when
  the integration is live** (else left pending — never silently dropped). Pickup
  time is UK-local so it doesn't shift. `CalendarEventBuilder::preview()` renders
  the format without saving.

## Driver rotation

- **`/rotation`** (`Admin\RotationController`), sidebar **Fleet & admin → Driver
  rotation** — read-only. Shows the order (Abdi → Maj), who's up next per airport
  × executive vehicle type (from `RotationState`), and the `RotationLog` history.
  The engine is `Services\RotationService` (allocate advances the pointer; return
  legs keep the same driver; substitutes don't advance). Nothing on the page
  changes the rotation.

## Other built areas (quick map)

- **Dispatch board** `/despatch`, **Live map** `/fleet`, **Review** `/review`
  (Completed vs Reserved revenue, hidden data-check, Google Ads analysis).
- **Driver app** `/driver/*`: my jobs, job screen with live tracking indicator,
  "message the office" button, FR24 flight deep links. Cancel/no-show are
  admin-only.
- **Drivers directory** `/cover-drivers`. Directory drivers merge into existing
  admin/director accounts — no duplicate driver logins
  (`DriverRosterService`). Driver numbers carry `+44`.
- **Messaging:** `Services\Messaging\BookingNotifier` builds the exact office
  reminder wording (`*Booking Reminder*` / `Hi {lead first name},` / `*Driver
  details*` bullets / `*Central Executive Transfers*`), sent manually, 08:00–23:00
  window, rendered at send time.

## PWA / app experience

- Installable app: `public/manifest.webmanifest`, `public/sw.js`,
  `public/offline.html`, icons in `public/icons/` (regenerate with GD if the
  brand changes). Head tags + SW registration live in `partials/pwa.blade.php`
  (included by the app layout and the login page). Laravel routes serve the
  three files too so tests/odd servers work; bump `CACHE_VERSION` in `sw.js`
  when precached assets change.
- **Privacy rule in the service worker: only static assets are cached — never
  HTML/pages/booking data.** Offline navigation falls back to `offline.html`.
- **Driver push notifications (Web Push, free):** `App\Services\Push\WebPushService`
  (uses `minishlink/web-push` — run `composer install` after pulling). VAPID keys
  live in `.env` (`VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`, generated once with
  `php artisan cet:make-vapid`); no-op until they're set. Drivers opt in from
  **My jobs** (`public/js/cet-push.js` → `push_subscriptions` table). Allocating a
  job pushes "New job — …" to the driver (`BookingStatusService`). `sw.js` has the
  `push`/`notificationclick` handlers. iOS needs the app installed to the Home
  Screen (16.4+); Android works either way. Push goes to DRIVERS (internal) — the
  "nothing auto-sends to customers" rule is unaffected.
- **Customer tracking** `/track/{token}`: public, throttled, token is the
  secret. Shows driver FIRST name only (`Booking::driverPublicName()`), status
  message (`trackingMessage()`), live map only while en_route/arrived/collected.
  Terminal status caps the link expiry to +2h (`BookingStatusService`).
- **Driver GPS**: tracking starts on the **Set off** tap (En Route) and stops on
  Complete — the server rejects pings outside en_route/arrived/collected
  (`Booking::scopeTracked`). Driver has a visible start/stop sharing toggle on
  the job screen; pruned after 90 days (`cet:prune-gps`). Fleet map flags stale
  GPS (> 2× ping interval) in red/faded, with heading-arrow markers.

## Number masking (Twilio Proxy)

- **Drivers NEVER see a customer's real number** — the driver job screen shows
  only the masked line from the open `ProxySession` (`Booking::
  driverContactNumber()`), or "via the office" when masking is off. Customers
  get the masked line in driver-details messages (`customerMaskedNumber()`).
  Admins keep full visibility everywhere else.
- `Telephony\TwilioProxyService` (raw HTTP, **no SDK — deliberate**, so deploys
  need no composer step): opens a session on **Allocated** (the masked number is
  on the driver's sheet **from allocation**), closes on
  complete/cancel/no-show/decline/un-tie, swaps on reassign; expiry = drop-off +
  a per-booking grace (default 4h; `maskingGraceHours()`). `cet:close-proxy-sessions`
  runs **every minute** (closes expired + heals any missed open). Twilio `DateExpiry`
  backs the close up. Silent no-op until `TWILIO_PROXY_SERVICE_SID` is set.
- **Per-booking masking window** (`Booking::maskingLeadMinutes()` default 90,
  `maskingGraceHours()` default 4, editable on the booking page →
  `bookings.masking-timing`, applied to both legs): governs when calls/texts
  CONNECT. On the **legacy switchboard bridge** (`MaskingService`, the fallback),
  `resolve()` only bridges inside `[pickup − lead … drop-off + grace]`; a call/
  text OUTSIDE it plays a tailored CET message (`officeMessage()`: too_early /
  closed) instead of connecting. (Twilio Proxy sessions connect whenever open —
  gating early Proxy calls at the Twilio layer would need a Proxy intercept
  callback, not yet wired.)
- Audit: `proxy_events` (opens/closes/webhook callbacks at
  `/webhooks/twilio-proxy`, secret-guarded; message BODIES are stripped —
  metadata only). Purged on the 90-day GPS schedule. WhatsApp masking is out
  of scope. The legacy single-number bridge (`MaskingService`, `/webhooks/voice`)
  still works as a fallback.
- **Read-only masked-line transcript** (`Telephony\TwilioMessageLog`, booking page
  → 💬 *Messages on the masked line*, route `bookings.messages`): pulls the SMS on
  a booking's masked line LIVE from Twilio's Messaging API for dispute/safeguarding
  review. **Super-admins (the two directors) only** — it exposes private driver↔
  customer message content, which `proxy_events` deliberately does NOT store, so
  nothing is persisted here either; it's a live read, lazy-loaded when the fold is
  opened. A text TO the driver's masked line is labelled from the driver, TO the
  customer's line from the customer — so no real phone number is ever shown. Silent
  no-op (empty) when Twilio isn't configured. Tell customers/drivers the masked
  line may be reviewed (privacy-notice point); do not re-enable body storage in the
  webhook without that.
- **WhatsApp masking — DEFERRED (decided Sep 2026), do not build.** Calls and
  texts (SMS) are already masked both ways via Twilio Proxy + the switchboard, so
  customers can already reach the driver with no real numbers exposed — WhatsApp
  would only add a third channel for the same job. It also breaks the "free
  where possible" rule (per-conversation WhatsApp fees) and is the flakiest
  option (Twilio Proxy can't carry WhatsApp at all; the 24-hour session window
  needs approved templates; a driver with two concurrent jobs can't be
  disambiguated on one shared number). A spec was reviewed and parked. To avoid
  dead-end messages, the inbound WhatsApp sender is disconnected on Twilio so a
  customer's WhatsApp can't vanish unanswered — hand customers the call/text
  masked line only. Revisit only with real post-go-live demand.

## Card payments — two entities, two providers

- **Billing entity follows VAT** (`Booking::billingEntity()`): a customer who
  asked for a **VAT invoice** → **Central Executive Transfers Ltd** (VAT reg),
  paid by **Square**; **everyone else (no VAT)** → the sister company **Central
  Executive Transfers PVT LTD**, paid by **Stripe**. The entity is stamped at
  creation (`meta['billing_entity']`) so it never changes under a booking; it
  only resolves to `chauffeurs` when that provider is configured, else falls back
  to `transfers`.
- **Providers (raw HTTP, no SDK — deploys need no composer step):**
  `SquareBookingPaymentService` (VAT/transfers) and `StripePaymentService`
  (no-VAT/PVT LTD, Stripe Checkout). The per-booking card link
  (`BookingTransactionController::createLink`) picks the provider by entity.
  Silent no-op until each provider's keys are set in **Settings → payments** (DB
  wins over `.env`).
- **Webhooks:** `/webhooks/square`, `/webhooks/square-chauffeurs` (legacy Square
  sister) and `/webhooks/stripe` (event `checkout.session.completed`, HMAC-verified
  with the Stripe signing secret over the raw body). All mark the fare paid and
  confirm the booking.
- **Invoices are entity-aware** (`InvoiceProfile::companyFor($vat)`): a VAT
  invoice is issued by Ltd (VAT number shown); a non-VAT customer invoice by **PVT
  LTD** (no VAT number). Cover invoices to operators stay on the main company/Square.
- Cover-invoice payment links use the **main Square** account (`COVER-` reference).

## Status watchdog & alerts (ops room)

- **`cet:status-watchdog`** runs every minute: driver push nudges (set off at
  drive-time+10min before pickup clamped 20–60 min — flat 30 without GPS;
  urgent at pickup−10; geofence-detected arrived/POB/complete, ≥2 consecutive
  pings, skipped when GPS stale >3 min; clock-based complete fallback). Max 2
  sends per type per job (`job_nudges` table). Covers allocated AND accepted.
- **Admin escalations** (same run, `Watchdog\AdminAlerts`): unallocated ≤2h
  before pickup (critical, every 30 min until allocated), driver unacted 5 min
  after the 2nd nudge (critical, once), a job left open (en route / arrived /
  on board) long after it should have finished with no GPS for 30 min →
  "Job still open" (warning, once; such a stuck job never counts as the driver
  being busy, so it can't silence the next job's alerts). There is NO separate
  "GPS lost mid-job" alert (it was removed). A driver declining a job alerts the
  office (critical within 6h). No-show/cancel and calendar imports push immediately. Per-admin prefs
  in `users.notification_preferences` (super-admin page **Settings →
  Notifications**), incl. a critical-only master switch + optional chime.
- **Progress pings** (info, fired from `BookingStatusService`, each once): the
  office is notified as the driver moves through **set off / arrived / passenger
  on board / completed** (`driver_set_off` / `driver_arrived` / `driver_on_board`
  / `driver_complete` in `ALERT_TYPES`, all default-on, muted by critical-only).
  The **complete-fallback** nudge (asks the driver to update if a job's left
  open) uses an accurate pickup→drop-off duration — `estimatedDurationMinutes`
  geocodes both ends once then uses the free straight-line estimate (90 min only
  when it truly can't geocode), so long runs don't nag early.
- **Alerts feed**: `watchdog_events` (30-day retention, pruned by
  `cet:prune-gps`) → dashboard control-tower panel (30s poll, acknowledge
  flow) + unack-critical badge in the topbar (crash-safe pre-migration).
- Pickup/drop-off coords are geocoded lazily into `booking.meta['geo']` by the
  watchdog (CLI-side); geofence rules skip gracefully without them.
- **Ops-room theme**: navy glass shell driven by CSS variables in `:root`
  (`--bg`, `--panel`, `--accent`, `--glow`, `--blur`); dashboard radar (dark
  map backdrop + glass KPIs + next-4h countdown rail), glowing dispatch
  columns + live ping-age chips, dark fleet map with heading arrows.
  `prefers-reduced-motion` and no-backdrop-filter fallbacks throughout.

## Money & ops rules locked in (Sep 2026) — DO NOT REGRESS

Hard-won from live incidents. Each has a regression test; keep them green.

- **Cash the driver collects = the BALANCE owed, never the gross fare.** Deposits
  already paid (e.g. "Deposit £15 (Square) Paid, Balance £135 (Cash)") are
  excluded — collect £135, not £150. `Booking::parseCashBalance()` is the single
  parser; `ownCashDueToDriver()` applies the suppression rules then falls back to
  it. A £150 fare with a £15 deposit must never bill £150.
- **Paired airport return:** the outbound collects its OWN balance PLUS the
  matching return's **cash balance** (`pairedReturnFare()` → `parseCashBalance`),
  so George = £125 + £135 = **£260**, never £275/£290. ETO A/B refs pair the legs.
- **Airport ARRIVAL (pickup) on cash = prepaid** → collect nothing. **Return leg:**
  the DRIVER only ever sees **"Paid — collect nothing"** (card or cash); the
  "already collected on the outbound" note is OFFICE-ONLY
  (`returnLegCollectedOnOutbound()`). Never tell a card-job driver "cash collected".
- **Pairing must never turn a CARD/account job into cash** (the outbound-of-a-return
  wrapper only adds the return when this leg genuinely collects cash).
- **Driver pay default = 90% of the fare** (company keeps 10%; `driver_pay_percent`
  setting, default 90). Pre-filled so the office just Confirms; **never overwrites a
  price already on the job** — minibus/V Class cover jobs carry their offered price.
- **Per-stop waiting:** every via stop bills from arrival until the driver continues
  (`stopsWaitingBillableMinutes`, `waiting_stop_grace_minutes` default 0), each
  counted separately, summed into `waitingChargeableMinutes`. An open (forgotten)
  stop is capped; a finished stop keeps its real wait.
- **Number masking uses the office-set contact** (`customerContactNumber()` — the
  notes-number override wins over the raw `customer->phone`), in BOTH the switchboard
  bridge and Twilio Proxy. A number set from the notes must be able to ring the driver.
- **At-risk emergency call:** `call_scope=super_admins` (BOTH directors — their
  driver accounts are `abdi@`/`maj@`, NOT `admin@`). Per-driver routing via
  `checkpoint.office_call_drivers` (`Booking::emergencyCallTarget()`): the owner's
  jobs ring the business line (forwards to on-call), other directors ring direct.
- **Out-of-area pricing ("drag") — Nov 2026 misquote.** Local fixed airport fares are
  ONLY for the home catchment; they skip the drag. A far pickup must be distance-priced
  + drag: measured from base to whichever END of the journey is furthest (same price both
  ways — directors, Nov 2026), EXCEPT that an airport/destination we already cover (Heathrow, MAN,
  London…) never carries the drag: only the run to the OTHER end counts (directors, 7 Dec 2026:
  Langar Hall → Heathrow was £570 dragging to Heathrow and back); inside the free radius (15 mi) no drag; beyond it drag is charged **in bands** (directors,
  20 Nov 2026): miles 15–30 at £1, every mile after 30 at £2, rounded to £5 (40 mi = £35).
  Kidderminster→MAN and MAN→Kidderminster both = £215 + £185 = £400 (+£10 meet & greet on
  the airport pickup). Manual "Mark paid" emails the
  OFFICE only; the customer copy goes via 'Send confirmation to customer' (never auto).
  Zone rules: an unknown postcode gets NO zone (never the old "Sheffield" default);
  Doncaster = **DN1–DN12 only** (Grimsby/Scunthorpe/Goole are out of area); and a
  distance backstop (`QuoteService::localEndIsOutOfArea`, `cet.fixed_zone_max_miles`
  = 35) refuses any local fixed fare to an address >35 mi from base. Guarded by
  `PricingAccuracySweepTest` — keep it green. **Drag of 40+ mi (both ends far from home) → the website
  takes a quote REQUEST, no payment; the office prices it (20 Nov 2026, `cet.office_quote_drag_miles`).** **No drag from home (11 Nov 2026):** a journey that
  starts or ends inside the free radius is mileage-priced only (Sheffield → London V-Class was £685
  with drag, now ~£520); drag applies only when BOTH ends are away (Kidderminster → MAN keeps it).
  **London fixed fares (final, 11 Nov 2026):** ALL of London = the ETO Central London fare + £20 built in, never itemised (V-Class £470 / exec £320 from Sheffield) (E, EC, N,
  NW, SE, SW, W, WC, BR, CR, EN, HA, IG, SM, UB always; TW/KT/DA/RM only when the address says London.
  Airports (TW6 Heathrow etc.) match their own fares first.
  **Fixed fares = home catchment + Doncaster (11 Nov, Doncaster re-activated 20 Nov 2026):** Sheffield (incl. S20),
  Rotherham, **Deep Rotherham (S62–S66)**, Barnsley, **Deep Barnsley (S71, S72, S75)**, Chesterfield (on Sheffield's fares) and
  **Doncaster DN1–DN5, DN10, DN11** (its own fixed fares) and **Deep Doncaster DN6–DN9, DN12** (Hatfield,
  Thorne, Askern, Conisbrough: every Doncaster fare + £10, derived in `QuoteService::rules()`). The deep zones only differ where they carry their own fare (Liverpool
  Airport, 20 Nov: Exec Sheffield/Rotherham/Barnsley £170, S20/Deep Rotherham/Deep Barnsley £175); every other route
  falls back to the base town's fare. Worksop, Mansfield, Matlock/Bakewell = the mileage guide
  (per-vehicle rates in FreeRoamPricer) + drag only when both ends are away. An address with no postcode
  and no home-town name only gets the Sheffield fare if Google measures it inside the free radius.
  Airport postcodes match the district exactly (PA3 Glasgow ≠ PA34 Oban).
  **Near-end drag (11 Nov 2026):** radius stays 15 mi. When the NEARER end is just outside it (≤ 35 mi,
  `cet.fixed_zone_max_miles`), drag = only those extra miles, in bands (Doncaster → Heathrow £350 + £5 = £355, not
  £515). Only when both ends are beyond 35 mi does the full furthest-end drag apply (Kidderminster → MAN £400).
  **S25/S26 (Dinnington, Anston, Kiveton, Aston) → Manchester Airport only** (11 Nov 2026): Executive £125
  (+£20), Minibus £165, XL £180, V-Class £190 (+£25); other routes unchanged (`QuoteService::localUplift`).
- **Paste-a-booking (`/intake`)** captures the **price** (£ figure), accessibility/
  "Additional" notes, and multi-type bag lists — none silently dropped.

## Resilience (never let a hosting blip take the office down)

- **Website booking rules (directors, 27 Nov 2026 — JELD-WEN failed to book twice):**
  a LOST booking is far worse than a duplicate. The website NEVER blocks a "repeat press":
  every press saves; a likely double click is labelled `meta['possible_duplicate_of']`.
  **A phone number never blocks a booking** (directors, 27 Nov 2026): a number that looks
  wrong is saved and flagged in `meta['passed_through']`; EVERY other check (flight details,
  VAT details, cash on a return, full name) stays as it was. **Short notice is never refused
  (directors, 18 Dec 2026):** inside the 8-hour window the booking is SAVED as a request
  (`meta['short_notice']`, no card link), the office gets a critical "⏱ SHORT NOTICE — call them
  now" alert and the customer is told we'll contact them; only a time already passed is sent back
  (both the website widget `/widget/book` and the standalone `/book` page). **An email is ALWAYS required on a
  website booking** (directors, 2 Dec 2026): it's how confirmations, prices and pay links reach
  the customer (a phone-only booking, CET-34EEF9, couldn't be sent anything). **The anti-spam trap box NEVER discards a booking** (4 Dec 2026: it was named
  "company", browsers autofilled it with JELD-WEN and real bookings vanished behind a fake
  "request received"). It's now `cet_hp_note`, and a filled trap only flags the booking
  (`meta['possible_spam']`). A press that saves
  nothing or crashes → critical alert + office email (`UnsavedBookingBackup`). A test
  customer books through the real form every 15 min and after each deploy, fully rolled
  back (`cet:booking-health-check`). Nothing a customer does goes unrecorded: browser-side
  blocks and forms left without booking reach the booking log via `widget.beacon`
  (abandoned → office alert after 15 min, `cet:abandoned-bookings`); a "page expired" (419)
  press is captured in `bootstrap/app.php`. Do not weaken any of these.

- **The app must never crash when Google/DNS is unreachable.** Calendar reads are
  best-effort — `eventsBetween()`/`searchEvents()` catch network errors and return
  what they have. On 21 Sep 2026 a GoDaddy server-DNS outage (couldn't resolve any
  host) 500'd the site; the fix is graceful degradation, not depending on Google.
- **Calendar staleness alarm:** `cet:calendar-refresh` stamps `calendar_last_sync_ok`
  on every successful read; `CalendarHealth` flags the mirror stale after 20 min and
  the admin layout shows a banner — so out-of-date money is never shown as current.
- **Backups:** automatic DB backups + the calendar is the source of truth (mirrored
  into the DB, so the web never needs to reach Google live). Nothing lives only in chat.
- **Deploy:** `cet:auto-deploy` pulls this branch every 2 min (migrate + optimize:clear
  + opcache reset). The whole watchdog/nudge/call layer needs the `schedule:run` cron
  to actually be running — verify it if alerts/calls go silent.

## Claude working with the office (2 Dec 2026)

Bearer-key API (Settings → Claude access, same key as the reports), `ClaudeOfficeController`:
READ `GET reports/claude/booking-log?q=`, `customers?q=` (bookings + credit), `bookings?date=|q=`.
WRITE only when a super admin switches on **"Claude can make bookings"** (made as that director):
`POST reports/claude/bookings` (the office New booking form, same `StoreBookingRequest` checks) and
`POST reports/claude/bookings/{ref}/use-credit`. Writes never email/text/WhatsApp a customer and
every write raises a `claude_action` alert to the directors. Only book when the director says so.

## Never say the directors drive (10 Dec 2026)

In ALL public copy (website, social, outreach, sales kit, replies): never say "the directors drive",
"owner-run" or anything that makes the firm sound small. We present as a busy firm with plenty of drivers.

## Outreach / business emails — the directors' house style (Nov 2026)

**Every prospecting or business email follows
`docs/growth/sales/kit/house-email-style.md`** (updated 3 Nov 2026 to the
directors' chosen SCS, Rolls-Royce and Sheffield DocFest emails). In short: "Dear [Name]," / "Dear
[Company] Team,", open "I'm reaching out from Central Executive Transfers, a
Sheffield-based ...", then ONE factual line linking us to them (their site/
location or expansion, framed as how we can support them), a short benefit
bullet list, one extra-service line, one polite closing question, "Kind regards,"
+ the mail app's own signature (Matthew Green, Central Executive Transfers, phone,
web, logo; drafts end at "Kind regards,"). Never sign with Abdi's or Maj's
name, no flattery or commentary on their news, and do NOT mention "unbranded" or
driver links to partner operators (they expect it).

## Handover to another Claude account

Everything is in Git — nothing lives only in a chat. To continue elsewhere:
point Claude Code at the same repo (`centralexecutive/cet-command-centre`) and
the same branch, and it inherits this file. Brief it: "CET Command Centre,
Laravel 11, continue on branch `claude/cet-command-centre-guide-r1azew`."
Read `docs/HANDOVER.md` for what was built most recently and what's still open.
