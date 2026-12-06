# 03 - Search intent and content (SXO audit)

Date: 6 Dec 2026. Data: Search Console 1 Nov to 4 Dec 2026 (`data/Queries.csv`, `data/Pages.csv`). SERP checks: 7 Google searches and 3 competitor page fetches on 6 Dec 2026.
SXO Gap Score is separate from any SEO health score.

## 0. Limits (read first)

- **Our own live pages were NOT fetched.** `CLAUDE.md` forbids checking the live site, so our side of the comparison uses Search Console numbers, the repo's own notes (`docs/growth/ads/competitors.md`, the Manchester draft) and the brief you gave. Where I say "our page probably...", it is an inference. Before publishing, someone should view each live page and confirm what is actually on it.
- WebSearch cannot show live Google boxes (AI Overview, People Also Ask, map pack). SERP features below are inferred from result types. Question ideas come from the "question-mining fallback" (live Google PAA box hidden in WebSearch), not from Google's own PAA box.
- Search Console gives page and query totals but not query-by-page, so cannibalisation is inferred, not proven. Check in GSC: Performance > query > Pages tab.
- Competitor prices are self-reported and vary by date and group size. Sixt blocked fetching (403), so its page is judged from search snippets only.
- Fares: you gave Manchester Executive £105. `competitors.md` and the Manchester draft say £100 ("CONFIRM"). **Confirm £105 against the booking engine before publishing.** No browser sandbox warning was raised (no rendering done).

## 1. What Google rewards, and why we lose

### SERP features and question signals

| Feature | Seen for "airport transfers sheffield" and related | Note |
|---|---|---|
| AI Overview | Cannot verify | Likely for route queries (Sheffield to Manchester Airport), which carry train, coach and taxi comparisons |
| Featured snippet / PAA | Cannot verify live | Fallback questions below |
| Local pack | Likely for "airport taxi sheffield" and "chauffeur company in sheffield" (we are pos 10.6 there) | Needs Google Business Profile work (`/seo local`) |
| Video/images | None seen | |
| Forums | None seen | |
| Directories | Many (FreeIndex, Yell, Add to Event, Poptop, Bark) | Weak pages, but they fill positions 6 to 10 |

Question-mining fallback (live Google PAA box hidden in WebSearch), taken from the competing pages and the route SERP: How much is a taxi from Sheffield to Manchester Airport? How long does it take? What if my flight is delayed? Is there a Sheffield airport (Doncaster Sheffield closed)? Is a taxi cheaper than the train for 3 or 4 people? Which terminal? Do you track flights? Can I get a VAT invoice?

### Top results by query

| Query | Who ranks (page type) | What they show |
|---|---|---|
| airport transfers sheffield (we are pos 30; page pos 55) | Holiday Extras (booking-engine landing page), Sixt Ride (booking engine), Booking.com private transfer product pages, Transfeero, Suntransfers, FreeIndex, Yell | Postcode and date search box at the top, a price table (Holiday Extras: Manchester Airport car £19.75 pp, executive car £15.25 pp, minibus £31.69; elsewhere £55.61 for a 4-person taxi), free cancellation, delay handling, about 900 to 1,000 words |
| chauffeur service sheffield (we are pos 7.5) | Sixt Ride, Sentura Chauffeurs, Swvl Lux, iChauffeur, Add to Event, Poptop (service pages and directories) | Fleet (Mercedes), hourly or one-way, fixed rates, "no surge", quote forms |
| executive chauffeur sheffield (page pos 55) | Sentura, Sixt, Swvl Lux, Silverline Executive Travels, MCR EXEC, iChauffeur | Fleet and use cases (airport, corporate, VIP, events), phone number, book buttons |
| airport transfer company sheffield (page pos 53) | Holiday Extras, Sixt, FreeIndex, City Airport Taxis, Kings Travel, Veezu, Compass | Same set as the airport query. Google treats the two queries as one intent |
| sheffield to manchester airport (page pos 34) | manchesterairport.co.uk, Sheffield university travel pages, Suntransfers, Transfeero, Daytrip, FlixBus, Omio, Northern Rail, Uber | A mixed "how do I get there" intent. Train from about £9.90, taxi about £55 to £67. Our page competes with transport guides, not just taxi firms |
| corporate chauffeur sheffield (page pos 43) | Sixt, Sentura, iChauffeur, Swvl Lux, Quantum Chauffeur (4.9 on reviews.io, 30 reviews) | Business use cases, accounts, reviews on a third-party site |

Sentura Sheffield to Manchester page (closest comparable): about 1,000 words, **no prices at all**, four FAQs, three unnamed testimonials, named Sheffield suburbs (Dore, Totley, Fulwood, Ecclesall, Hillsborough, Stocksbridge), named routes (Snake Pass, Woodhead, M1/M62), a council operator licence number. So a firm with no prices still beats us on local depth. Holiday Extras wins on visible price and a search box.

### Why our page loses (plain version)

1. **Page-type mismatch on the head term.** "airport transfers sheffield" is dominated by booking engines that give a price in two clicks. A brochure-style page with no price table and no quote box is the wrong type. Severity: HIGH.
2. **No visible prices.** Every winner shows a number or a search box. Our competitor notes show we price in the booking engine only. Fix: a fixed-fare table on the page.
3. **Two pages for one intent.** `/airport-transfers-sheffield` and `/airport-transfer-company-sheffield` target the same SERP. Both sit at pos 53 to 55. Google is unlikely to rank two near-identical pages for one intent, and neither builds authority.
4. **Weak local and trust proof** compared with Sentura (named areas, routes, licence). We have a real asset they lack: OP037, meet and greet, flight tracking, and fixed fares. They need to be on the page as plain facts, not buried.
5. **Doncaster Sheffield Airport has closed**, so part of the "Sheffield airport" demand is confused. Say plainly which airports we do serve (Manchester, East Midlands, Leeds Bradford, Heathrow and others) and that the nearest big airport is Manchester.
6. **Zero clicks even at pos 7.5** ("chauffeur service sheffield"): at that position the listing is probably the homepage or a different page, with a generic title. Check which URL ranks. Rewrite title and description to include "fixed prices" and "licensed operator OP037".
7. **Authority is low.** Pos 55 is a page-two-to-five problem, not a snippet problem. Content, de-duplication and internal links come first; links and reviews after.

### SXO Gap Score (airport page, estimated, not a measured score)

Page type 6/15, content depth 7/15, UX 6/15, schema 7/15 (the Manchester draft shows FAQ and TaxiService schema; confirm on the live page), media 5/15, authority 5/15, freshness 6/10 = **42/100**. Evidence is inferred, see limits.

## 2. Cannibalisation and the 301 plan

Pairs and recommendation:

| Group | Pages (GSC impressions, pos) | Verdict |
|---|---|---|
| Airport head term | `/airport-transfers-sheffield` (465, 55) and `/airport-transfer-company-sheffield` (219, 53) | **Merge.** Keep the first, 301 the second |
| Chauffeur services | `/executive-chauffeur-sheffield` (174, 55), `/vip-chauffeur-sheffield` (250, 32.6, 2 clicks), `/corporate-chauffeur-sheffield` (189, 43) | **Merge to two pages.** Executive absorbs VIP. Corporate chauffeur folds into corporate travel |
| Corporate | `/corporate-chauffeur-sheffield` and `/corporate-travel-sheffield` (335, 19.7) | The travel page already ranks better. Make it the single business page |

Why: all three chauffeur pages describe the same car, driver and promise with only the label changed. "VIP" and "executive" are the same buyer. The VIP page is the best of the three (pos 32.6, 2 clicks), so move its useful copy into the executive page before redirecting.

**Exact 301s** (apply on the live site only with directors' approval, since it is outside this repo; also remove the old URLs from the sitemap and update internal links and the Google Ads final URLs if any remain):

```
/airport-transfer-company-sheffield   ->  /airport-transfers-sheffield
/vip-chauffeur-sheffield              ->  /executive-chauffeur-sheffield
/corporate-chauffeur-sheffield        ->  /corporate-travel-sheffield
```

Keep (do not redirect): the airport route pages (`/sheffield-to-manchester-airport-transfers` etc.), town pages (Rotherham, Doncaster, Barnsley, Chesterfield), `/event-chauffeur-sheffield`, `/long-distance-chauffeur-sheffield`, `/mercedes-vclass-hire-sheffield`, `/minibus-hire-sheffield`, `/prom-wedding-chauffeur-sheffield`, `/open-account`.

After the merge, retarget: `/executive-chauffeur-sheffield` owns "chauffeur service sheffield", "sheffield chauffeur service", "executive chauffeur sheffield". `/corporate-travel-sheffield` owns "corporate chauffeur", "corporate airport transfers", "business account". Note "corporate travel sheffield" is only 44 impressions at pos 4.9 and many searchers there want travel-management agencies, so do not expect big volume; the business page should say "chauffeur-driven business travel and monthly VAT-invoiced accounts" up front.

Redirect risk: the checklist says `/airport-transfer-company-sheffield` once needed its route added, so confirm the redirect is a single hop 301 (no chain) and test all three after deploy. Redirects only lose value if the target is a weaker page; here the targets are the stronger ones.

## 3. Content brief: /airport-transfers-sheffield

- **Primary keyword:** airport transfers sheffield. **Also:** sheffield airport transfer(s), airport taxi sheffield, airport taxis from sheffield, airport transfer company sheffield, luxury airport transfers sheffield, executive airport transfers.
- **Intent:** transactional, price-led. The searcher wants a fare, a vehicle and a button.
- **Page type:** local service plus fixed-fare price table plus quote CTA (not a blog, not a directory).
- **Title (59):** Airport Transfers Sheffield | Fixed Fares, Licensed Operator
- **Meta (about 150):** Fixed-fare airport transfers from Sheffield. Executive cars, meet and greet, flight tracking. Licensed operator OP037. Get an instant price online.
- **H1:** Airport Transfers from Sheffield
- **Length:** 900 to 1,200 words, answer-first (fare table within the first screen).
- **Above the fold:** H1, one-line promise, "Get an instant price" button, phone number, three trust ticks.
- **Must include:** fare table, "which airport" guidance (Doncaster Sheffield closed), how it works, trust block, 8 FAQs, towns covered, links to route pages, single CTA repeated.
- **Schema:** TaxiService (or LocalBusiness), FAQPage (8 questions below), BreadcrumbList. Only mark up what is visible on the page.
- **Internal links in:** from the homepage, every town and route page, and the 301 targets. **Out:** to each route page and `/booking`, `/open-account`.
- **Do not claim:** reviews, ratings, awards, years in business, number of customers (none are in our facts). Add a real review block only when real reviews exist (Google Business Profile).
- **Done when:** price table live, redirect from the company page in place, page resubmitted in GSC. Re-check in 4 to 6 weeks.

## 4. Rewritten page (copy and paste)

Notes for the developer: copy only; use the site's existing layout classes. Items marked CONFIRM must be settled before going live. Fares (directors, 6 Dec 2026): Sheffield → Manchester Airport, Executive £105 (the fare depends on the pickup area: £105 is from Sheffield; there is no £100 fare any more); London area Executive £320. Other airports say "instant quote" because no confirmed fare was given.

```
TITLE: Airport Transfers Sheffield | Fixed Fares, Licensed Operator
META: Fixed-fare airport transfers from Sheffield. Executive cars, meet and greet, flight tracking. Licensed operator OP037. Get an instant price online.

H1: Airport Transfers from Sheffield

Private executive airport transfers from Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield. You see the price before you book, and it does not change on the day.

[Button: Get an instant price]   [Phone: 0114 399 8242]   [WhatsApp: +44 7405 172435]

- Licensed private hire operator, Operator Licence OP037
- Fixed fares, quoted up front
- Meet and greet and flight tracking on airport pickups

H2: Fixed fares from Sheffield

These are one-way fares for an executive saloon (up to 4 passengers) from Sheffield. Your exact price depends on your pickup address, the vehicle and the time, so the booking page gives the final figure.

| Airport | Fixed fare, executive saloon |
| Manchester Airport | From £105 |
| London (central London area) | From £320 |
| Heathrow, Gatwick, Stansted, Luton | Get an instant quote |
| East Midlands Airport | Get an instant quote |
| Leeds Bradford Airport | Get an instant quote |
| Birmingham, Liverpool, Newcastle | Get an instant quote |

A V-Class (up to 7 passengers) or a minibus costs more. Choose the vehicle on the booking page to see the price. For a return journey, book both legs together or separately.
[Button: Get an instant price]

H2: Which airport should you use from Sheffield?

Doncaster Sheffield Airport (formerly Robin Hood) is currently closed to passengers (plans are in place to reopen it), so for now Sheffield travellers fly from other airports. Most people use Manchester Airport, around 45 miles away and about 1 hour 15 minutes by road in normal traffic. East Midlands Airport and Leeds Bradford Airport are closer for some routes, and Heathrow, Gatwick, Stansted, Luton and Birmingham are all regular bookings. Peak traffic, weather or a closed Snake Pass can add time, so we plan extra for early flights. We cover all of them.

H2: What is included in every transfer

- Fixed price, agreed before you travel
- Meet and greet in arrivals, with a name sign and help with luggage
- Flight tracking, so your driver adjusts to the real landing time
- 1 hour's free waiting at the airport after your flight lands
- Driver details and a live tracking link before pickup
- Private calls and texts with your driver, without sharing your real phone number
- Pay by card or payment link; VAT invoices for business customers

H2: Our cars

Executive saloons (Mercedes E-Class style) for up to 4 passengers, Mercedes V-Class for up to 7, and minibuses for larger groups. Larger vehicles may be provided by our vetted partner drivers. Tell us your passenger and luggage numbers when you book and we will match the car.

H2: How to book

1. Enter your pickup address, airport, date and time on the booking page.
2. See your fixed price and choose your vehicle.
3. Add your flight number and pay by card or payment link.
4. Receive your driver's details and a tracking link before pickup.

Prefer to talk? Call 0114 399 8242 or message us on WhatsApp. For airport pickups, give us your flight number and we do the rest.
[Button: Book your airport transfer]

H2: Business travel and monthly accounts

Booking for a company? We offer monthly VAT-invoiced accounts, so you get one invoice instead of many receipts. See business accounts at /open-account, or read about our corporate travel service at /corporate-travel-sheffield.

H2: Areas we collect from

Sheffield (all postcodes), Rotherham, Barnsley, Doncaster, Chesterfield and North Derbyshire. Local pages: Rotherham airport transfers, Barnsley airport transfers, Doncaster airport transfers, Chesterfield airport transfers.

H2: Popular routes

Sheffield to Manchester Airport | Sheffield to East Midlands Airport | Sheffield to Heathrow | Sheffield to Gatwick | Sheffield to Stansted | Sheffield to Luton | Sheffield to Birmingham Airport | Sheffield to Leeds Bradford Airport
(each links to its route page)

H2: Why book with Central Executive Transfers

We are a Sheffield-based private hire operator, licensed under Operator Licence OP037, company number 15749931 (Central Executive Transfers Ltd). We quote a fixed price, track your flight, and keep you informed with driver details and live tracking. If your plans change, tell us as early as you can and we will explain your options, as set out in our cancellation policy.

H2: Airport transfer questions

Q1. How much is an airport transfer from Sheffield?
A. It depends on the airport, the vehicle and your pickup address. As a guide, an executive saloon to Manchester Airport is from £105, and to central London from £320, each one way. For any other airport, use the booking page for an instant quote. The price you see is the price you pay.

Q2. How long does it take to get from Sheffield to Manchester Airport?
A. About 1 hour 15 minutes in normal traffic. Rush hour, weather or a closed Snake Pass can add time, so we leave extra for early flights.

Q3. Is there still an airport in Sheffield?
A. Not at the moment. Doncaster Sheffield Airport (formerly Robin Hood Airport) is closed to passengers for now, with plans to reopen. Most Sheffield travellers use Manchester, East Midlands or Leeds Bradford, and we collect for all of them and for the London airports.

Q4. What happens if my flight is delayed?
A. We track your flight on airport pickups, so your driver adjusts to the actual landing time and meets you in arrivals. Waiting is free for the first hour after you land; after that it's charged at a fair hourly rate.

Q5. Do you offer meet and greet?
A. Yes. Your driver waits in arrivals with a name sign and helps with your luggage to the car.

Q6. Can I pay by card, and can I get a VAT invoice?
A. Yes to both. Pay by card or a secure payment link. Business customers can have a VAT invoice and a monthly account.

Q7. Are you a licensed operator?
A. Yes. Central Executive Transfers is a licensed private hire operator, Operator Licence OP037.

Q8. Can you collect me from the airport and bring me home?
A. Yes. Book the return with your outward journey or separately. Your driver meets you in arrivals and takes you to your door.

H2: Book your airport transfer from Sheffield

Get your fixed price in under a minute, or call us on 0114 399 8242.
[Button: Get an instant price]   [Phone: 0114 399 8242]   [WhatsApp]

Central Executive Transfers, Sheffield, South Yorkshire. admin@centralexecutivetransfers.co.uk
```

Word count of the body above is roughly 1,000. Pre-launch checklist: confirm £105 and £320, confirm the free-waiting minutes, confirm the "up to 7" and "up to 4" capacities, confirm the 1h15 figure on a live map run from S1 (the Manchester draft carries the same CONFIRM), confirm that `/booking` accepts a pre-filled airport.

## 5. Short briefs: the other four weak pages

### /executive-chauffeur-sheffield (pos 55, 174 impressions)
1. Make it the single chauffeur hub: absorb `/vip-chauffeur-sheffield` and retarget to "chauffeur service sheffield". Add 301 from VIP.
2. Title with the query: "Chauffeur Service Sheffield | Executive Cars, Fixed Prices" (also fixes the zero-click listing at pos 7.5).
3. Show what Sentura and Sixt show: fleet (E-Class, V-Class, S-Class if available), use cases (airport, business, events, long distance), and pricing logic. Add a "from" fare table: Sheffield to Manchester Airport from £105, London from £320, and hourly hire only if the directors approve a rate (competitors price hourly at £45 to £80, a known gap).
4. Add OP037, flight tracking, meet and greet, and a booking button above the fold. Link to the long-distance, event and V-Class pages.

### /corporate-chauffeur-sheffield (pos 43, 189 impressions)
1. 301 to `/corporate-travel-sheffield` (which already ranks at 19.7) and move any useful copy there.
2. On the target page lead with "monthly VAT-invoiced business accounts", one invoice a month, driver details and tracking per booking, flight tracking for staff and clients.
3. Add a short "open an account" form link to `/open-account`, and a named-contact line. Do not claim named clients unless the client has agreed; the three corporate accounts in the system are not for publication without permission.
4. Add a real reviews block only once genuine reviews exist; Quantum Chauffeur shows 30 reviews on reviews.io, so third-party review proof matters for this query.

### /airport-transfer-company-sheffield (pos 53, 219 impressions)
1. 301 to `/airport-transfers-sheffield`. Do not rewrite it.
2. Move any unique facts into the new page; use "airport transfer company" once in the new page's text (done in the "Why book" block).
3. Remove from sitemap and fix internal links and Google Ads final URLs; then use the GSC URL inspection to request indexing of the target.

### /sheffield-to-manchester-airport-transfers (pos 34, 216 impressions)
1. Query set is a "how do I get there" mix (train, coach, taxi). Open with a direct answer: distance, time, and the fixed fare "from £105", then a small taxi-versus-train comparison for 3 to 4 people (taxi about £55 to £67 as a market guide on aggregators versus our fixed executive fare; be honest that the train from about £9.90 is cheaper per person for one traveller).
2. Publish the improved Manchester draft in `docs/growth/seo/drafts/manchester-content-ideas.blade.php.txt` after resolving its CONFIRM markers (price £100 vs £105, drop-off fees, waiting policy). Add named Sheffield pickup areas and the Snake Pass and M1/M62 route note, as Sentura does.
3. Add terminal guidance for T1, T2, T3, the 8 FAQs from the draft, and FAQ plus TaxiService schema. Link from the new airport page.

## 6. Order of work

1. Confirm fares and the free-waiting wording (directors).
2. Publish the rewritten airport page; then add the 301 from the company page.
3. Merge VIP into executive, corporate chauffeur into corporate travel (301s).
4. Retitle the executive page for "chauffeur service sheffield".
5. Publish the Manchester route page update.
6. Google Business Profile: categories, services and genuine reviews (`/seo local`).
7. Re-measure in GSC after 4 to 6 weeks (do not judge earlier; pos 55 pages need time to be recrawled).

Cross-skill suggestions: `/seo local` for the map pack and chauffeur-company queries; `/seo schema` for TaxiService, FAQPage and BreadcrumbList; `/seo content` for E-E-A-T (real reviews, named people, licence evidence); `/seo page` for a page-level audit once the live pages have been read.

Sources used: Google results for the six queries and the competitor pages at holidayextras.com/sheffield-airport-transfers.html and senturachauffeurs.co.uk/sheffield-to-manchester-airport-chauffeur/ (fetched 6 Dec 2026); competitor notes in `docs/growth/ads/competitors.md`.

Generate a PDF report? Use /seo google report
