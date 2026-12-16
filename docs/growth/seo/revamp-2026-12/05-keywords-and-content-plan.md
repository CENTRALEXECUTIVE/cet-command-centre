# Keywords and content plan, December 2026

Prepared 6 Dec 2026. Read-only analysis. Nothing on the live site or in `public_html` was touched.

## How this was built, and its limits

- Inputs: Search Console export 1 Nov to 4 Dec 2026 (`data/Queries.csv`, 551 rows; `data/Pages.csv`) and the 32 URLs in `data/sitemap-urls.txt`.
- Web research: 8 searches (budget was about 40; the results repeated quickly, so I stopped). Search results come from WebSearch, which does not show live Google "People also ask" boxes. The question list in section 2 is therefore a **question-mining fallback** (typical customer questions plus what operators answer on their own pages), not live PAA data. Each question is labelled `inferred_question` or `competitor_faq`.
- No search volumes or numeric difficulty scores are available to us, so none are invented. "Impressions" below are Search Console impressions for our site only. Difficulty is a qualitative judgement from who ranks.
- Competitor and price claims below come from marketing pages and have not been verified. Treat them as a guide, not as fact.
- The export is small (about 35 clicks across the month), so positions on queries with 2 to 20 impressions are noisy. Prioritise by pattern, not by single rows.

## 0. Findings that change the plan (check these first)

1. **Staging is being seen by Google.** `staging.centralexecutivetransfers.co.uk/`, `/widget/book` and `/my-account` have impressions, and the query "command center client portal" (12 impressions, position 14) is a staging leak. Staging should return noindex or sit behind a login. This is a Command Centre change, not a public-site change: needs a director decision (CLAUDE.md says to ask before anything near the live site; staging is the safe place to fix it).
2. **Home page is split across two hostnames.** `centralexecutivetransfers.co.uk/` has 3,128 impressions at position 18.5; `www.` has 1,540 at position 4.8. Pick one canonical host and 301 the other. This consolidates about 4,700 impressions on one URL. This is a live-site change, so it needs explicit confirmation before anyone acts.
3. **Money pages are not the ones ranking.** Almost every generic query ("airport transfers sheffield", "chauffeur service sheffield", "executive airport transfers") has 100 to 400 impressions but 0 to 1 clicks. The home page is the page doing the work. `airport-transfers-sheffield` shows position 55 as a page while the query "airport transfers sheffield" averages position 30, so Google is probably showing the home page or another URL for it. That is a cannibalisation signal.
4. **Brand is healthy.** "central executive transfers" gets 19 clicks at position 1.2. Everything else is the opportunity.
5. **Doncaster Sheffield Airport is closed to passengers** (closed late 2022). Queries such as "doncaster airport taxi", "van hire doncaster airport" and "airport transfer sheffield to doncaster airport" are mostly stale intent. Do not build for them. Use them as an FAQ ("Is there an airport in Sheffield?") that points to Manchester, East Midlands, Leeds Bradford.
6. **Intent mismatch to ignore:** "executive travel agencies/agents", "executive travel coordinator", "corporate travel solutions south east", "central travel", "conrad travel sheffield", "kings travel sheffield", "silverline executive travels", "met executive travel", "ech supercars", "airport", "shuttle", "transport". These are travel-agent, competitor-brand or too-broad queries. Not worth content.

## 1. Keyword opportunity table (30 queries)

Selection: local intent or clear buyer intent, ranked by a mix of impressions and how close we are to page one. "Pos" is average position from the CSV. "Imp" is impressions. Dashes mean the query is not in the CSV or has no clean matching page.

Difficulty key: **Low** = mostly small local firms or directories; **Med** = local chauffeur firms plus some aggregators; **High** = Holiday Extras, Sixt, Uber, mytransfers, Addison Lee and similar dominate.

| # | Query | Imp | Pos | Clicks | Page now ranking (best guess) | Page that should rank | Difficulty and who ranks | Action |
|---|---|---|---|---|---|---|---|---|
| 1 | chauffeur service sheffield | 203 | 7.5 | 0 | Home | `/executive-chauffeur-sheffield` | Med: local firms (Sentura, Silverline), Sixt, Swvl | Rewrite title and meta for click; at pos 7.5 with 0 clicks this is a snippet problem |
| 2 | chauffeur service near me | 160 | 6.2 | 4 | Home | Home | Med: map and local pack results | Make sure Google Business Profile matches the site wording |
| 3 | airport transfers sheffield | 424 | 30.0 | 1 | Home | `/airport-transfers-sheffield` | High: Holiday Extras, Sixt, Sentura, Yell | Hub page; make it clearly the target and link to it from home (see 5) |
| 4 | airport taxi sheffield / sheffield airport taxi | 179 / 47 | 14.1 / 13.7 | 0 | Home | `/airport-transfers-sheffield` | High: aggregators plus Sentura | Add "airport taxi" wording in H1 and first paragraph |
| 5 | sheffield chauffeur service | 132 | 14.1 | 0 | Home | `/executive-chauffeur-sheffield` | Med | Same page as #1; avoid a second page for it |
| 6 | executive airport transfers | 281 | 20.8 | 1 | Home | `/airport-transfers-sheffield` (or home) | High: national chauffeur brands | Not strictly local; only chase via the Sheffield hub |
| 7 | executive car hire sheffield | 106 | 15.7 | 1 | Home | `/executive-chauffeur-sheffield` | Med: Sixt, Silverline, local hire firms | Add "executive car hire with driver" section; clarify we are chauffeur-driven only |
| 8 | airport transfers sheffield to manchester / sheffield to manchester airport (taxi) | 44 / 25 / 17 | 26 / 33 / 42 | 0 | `/sheffield-to-manchester-airport-transfers` | Same page | High: Holiday Extras, Uber, mytransfers, Sentura, MCR Exec | Add price, journey time and FAQ (see gap 1) |
| 9 | airport transfer sheffield to east midlands airport (and "sheffield to east midlands airport", "sheffield to ema") | 24 / 45 / 2 | 22 / 18 / 30 | 0 | `/sheffield-to-east-midlands-airport-transfers` (page has 133 imp, pos 15, 2 clicks) | Same page | Med | Best near-term route page; add price and FAQ |
| 10 | sheffield to heathrow airport / sheffield to heathrow / sheffield to heathrow taxi / london heathrow | 13 / 6 / 4 / 6 | 40 to 53 | 0 | `/sheffield-to-heathrow-airport-transfers` (134 imp, 4 clicks, pos 29) | Same page | Med: London-based fixed-fare firms, Sentura. Our page already converts best of the route pages | Add price band (V-Class and executive from the fixed fares) and journey time |
| 11 | sheffield to luton (airport) | 12 / 5 | 17 / 37 | 2 | `/sheffield-to-luton-airport-transfers` (70 imp, 2 clicks, pos 18.6) | Same page | Low to Med | Strong click rate; protect and add FAQ |
| 12 | sheffield to birmingham airport | 24 / 4 | 15.5 / 13.5 | 0 | `/sheffield-to-birmingham-airport-transfers` (109 imp, pos 16.5) | Same page | Med | Add price and time; near page 2 top |
| 13 | sheffield to gatwick | 3 | 27 | 0 | `/sheffield-to-gatwick-airport-transfers` | Same page | Med | Light touch |
| 14 | sheffield to stansted airport | 4 | 23 | 0 | `/sheffield-to-stansted-airport-transfers` | Same page | Med | Light touch |
| 15 | airport transfer sheffield to leeds bradford airport | 4 | 7.8 | 0 | `/sheffield-to-leeds-bradford-airport-transfers` (pos 8.7) | Same page | Low to Med | Near page one; small push gets it ranking |
| 16 | airport transfers rotherham / in rotherham / airport taxis rotherham / airport runs rotherham | 46 / 29 / 10 / 17 | 14 / 13 / 19 / 20 | 1 | `/rotherham-airport-transfers` (355 imp, 5 clicks, best local page) | Same page | Low: local operators | Our best local model; copy its structure to Barnsley, Doncaster, Chesterfield |
| 17 | airport transfers in chesterfield / airport taxis in chesterfield | 26 / 3 | 14 / 20 | 0 | `/chesterfield-airport-transfers` (214 imp, pos 33) | Same page | Low | Page position is far worse than query position: check it has unique content |
| 18 | chesterfield chauffeur service | 29 | 17.8 | 0 | Home or Chesterfield page | `/chesterfield-airport-transfers` plus a short chauffeur section | Low | Add chauffeur wording to the Chesterfield page |
| 19 | doncaster chauffeur service / chauffeur services doncaster / executive chauffeur hire doncaster / executive chauffeurs doncaster | 38 / 34 / 43 / 39 | 12 / 19 / 31 / 26 | 0 | `/doncaster-airport-transfers` (447 imp, pos 31) | Same page, reframed as "Doncaster chauffeur and airport transfers" | Low to Med: Sentura has several Doncaster pages | Biggest unserved local cluster: about 190 impressions across four phrases. Retitle the page |
| 20 | airport transfers in doncaster / doncaster airport taxi / chauffeur hire doncaster | 48 / 36 / 29 | 48 / 43 / 31 | 0 | Doncaster page | Same page | Med | Same page as #19; one URL for all Doncaster |
| 21 | executive chauffeur hire barnsley / executive chauffeurs barnsley / chauffeur hire barnsley | 22 / 14 / 7 | 25 to 32 | 0 | `/barnsley-airport-transfers` (84 imp, pos 32) | Same page, reframed as chauffeur and airport | Low | Same treatment as Doncaster |
| 22 | corporate travel sheffield / business travel sheffield | 44 / 35 | 4.9 / 7.1 | 0 | `/corporate-travel-sheffield` (335 imp, pos 19.7) | Same page | Med: travel agents mix in with chauffeurs | Top-10 already; fix title/meta for click, add account sign-up call to action |
| 23 | executive taxis in sheffield / luxury taxis in sheffield / executive taxi service | 11 / 10 / 17 | 8.6 / 4.1 / 22 | 0 | Home | `/executive-chauffeur-sheffield` | Low | Mention "executive taxi" in copy once, naturally |
| 24 | minibus airport transfer sheffield / airport minibus hire sheffield / minibus hire sheffield with driver | 2 / 31 / 11 | 10 / 37 / 18 | 1 | `/minibus-hire-sheffield` (119 imp, pos 28) | Same page | High: Sixt, Veezu, thecoachcompany, addtoevent, many local minibus firms | Lead with "minibus with driver", not self-drive; mention airport runs |
| 25 | v class hire / v class rental / hire v class / mercedes hire sheffield | 45 / 1 / 24 / 26 | 25 / 2 / 45 / 10 | 1 | `/mercedes-vclass-hire-sheffield` (136 imp, pos 25) | Same page | Med | Say "V-Class with chauffeur" clearly; self-drive terms attract the wrong clicks |
| 26 | prom car hire sheffield / prom chauffeur / wedding chauffeur services | 54 / 9 / 2 | 28 / 11 / 29 | 0 | `/prom-wedding-chauffeur-sheffield` (185 imp, pos 27) | Same page, or split prom and wedding later | Med: Bark and local wedding-car firms | Seasonal; refresh before spring bookings open |
| 27 | long distance taxis near me / long distance chauffeur / long distance taxi service | 1 / 3 / 2 | 16 / 12 / 1 | 1 | `/long-distance-chauffeur-sheffield` (438 imp, pos 33, 2 clicks) | Same page | Med | High impressions, low position: this page attracts demand for non-airport trips. Feeds gap 3 |
| 28 | vip transfers / luxury vip transportation / vip transportation | 3 / 2 / 7 | 42 / 1 / 30 | 1 | `/vip-chauffeur-sheffield` (250 imp, pos 33) | Same page | Med | Broad terms; do not chase aggressively |
| 29 | executive transfer quote / executive transfer / executive transfers | 99 / 45 / 63 | 32 / 31 / 26 | 0 | Home | Home plus `/booking` | High: national terms | Quote-intent: add a clear "get a quote" button on service pages |
| 30 | corporate airport transfers / corporate transport / corporate transfers | 28 / 31 / 34 | 28 / 32 / 44 | 0 | `/corporate-travel-sheffield` | `/corporate-chauffeur-sheffield` for chauffeur wording; `/open-account` for sign-up | Med | Needs a clearer business-accounts page (gap 2) |

AI-style long questions already appearing at position 1 to 2 with 2 to 5 impressions ("who offers reliable chauffeur-driven cars for airport transfers?", "can i arrange reliable corporate car services for visiting executives?") show we are being picked up for answer-style queries. Add direct-answer FAQ blocks to support this.

### Cannibalisation watch

- Home vs `/airport-transfers-sheffield` vs `/airport-transfer-company-sheffield` all target "airport transfer(s) sheffield". Three pages for one intent. Keep `/airport-transfers-sheffield` as the hub; make `/airport-transfer-company-sheffield` a distinct "why choose us / company" page (licence, fleet, vetting) or merge it with a 301. Needs a director decision.
- `/executive-chauffeur-sheffield`, `/corporate-chauffeur-sheffield`, `/vip-chauffeur-sheffield` overlap. Give each one clear job: executive (the main "chauffeur service sheffield" page), corporate (business accounts and invoicing), VIP (high-profile, discreet, Rolls-Royce).

## 2. Questions customers search (mapped to pages as FAQs)

Source type: `inferred_question` unless stated. `competitor_faq` means competitors answer it on their pages. All answers must match what the directors actually do (check against terms and the Command Centre before publishing).

| Question | Funnel | Answer to give (check first) | Put on page(s) | Source |
|---|---|---|---|---|
| How much is a taxi from Sheffield to Manchester Airport? | Decision | Give our fixed fares by vehicle. Market range seen: about £60 to £95 for a private car; aggregator "from" prices are lower but are shared or basic | Manchester route page | competitor_faq (Holiday Extras, Uber, Transfeero, University of Sheffield guide) |
| How much is a taxi from Sheffield to Heathrow? | Decision | Our fixed fares; market saloon quotes seen from about £145 to £210, executive higher | Heathrow route page | competitor_faq |
| How long does it take from Sheffield to Manchester Airport / Heathrow / East Midlands? | Consideration | Typical times and that we allow for traffic. Manchester about 1h 10 to 1h 35 | Each route page | competitor_faq |
| Is there an airport in Sheffield? What is the closest airport? | Awareness | No passenger airport; Doncaster Sheffield closed to passengers; nearest are East Midlands, Manchester, Leeds Bradford | Airport hub, Doncaster page | CSV ("is there an airport in sheffield", "sheffield closest airport", "old sheffield airport") |
| What is meet and greet and is it included? | Consideration | State exactly what we do and the £10 airport-pickup meet and greet charge if that is current | Airport hub, every route page | competitor_faq |
| How long will the driver wait if my flight is delayed? | Consideration | State our free waiting time and charge after it. Market: 30 to 60 minutes free is common | Airport hub, T&Cs link | competitor_faq (Addison Lee, Wheely, Blacklane) |
| Do you track my flight? | Consideration | Yes if that is accurate; say how | Airport hub | competitor_faq |
| Where will my driver meet me at the airport? | Consideration | Arrivals meeting point per airport | Each route page | inferred_question |
| Do you provide child seats / booster seats? | Consideration | Say what is free, what must be requested, and how far ahead | Airport hub, V-Class, weddings | inferred_question |
| How much luggage fits in the car / V-Class / minibus? | Consideration | Case counts per vehicle | V-Class, minibus, airport hub | inferred_question |
| Can I book a return journey, and do I pay once? | Decision | Explain return booking and payment | Route pages, booking | inferred_question |
| What is the difference between a chauffeur and a taxi? | Awareness | Pre-booked, fixed fare, licensed, vetted, executive vehicle | Executive chauffeur page | inferred_question |
| Can my company open an account and get a monthly invoice? | Decision | Yes: how to apply, invoicing terms | Corporate pages, `/open-account` | competitor_faq (Sentura) |
| Can I get a VAT invoice? | Decision | Yes; say what details we need at booking (VAT invoices come from the VAT-registered company) | Corporate pages, booking help | inferred_question |
| What payment methods do you accept? Do I pay a deposit? | Decision | Card, cash, account; deposit rules | Booking, route pages | inferred_question |
| Can I cancel or change a booking? | Decision | Link to the cancellation policy and summarise | Every service page footer FAQ | inferred_question |
| Do you cover Rotherham, Barnsley, Doncaster, Chesterfield pickups at the same price? | Consideration | Local fixed zones and how out-of-area pricing works, in plain words | Town pages, hub | inferred_question |
| How early should I book? Do you do last-minute / overnight / early-morning runs? | Consideration | Notice period; 24/7 if true | Airport hub | competitor_faq ("safe overnight travel" appears in the CSV) |
| Do you do long-distance and one-way journeys, and what do they cost? | Decision | Mileage guide wording; quote request for very long runs | Long-distance page | CSV intent |
| What size group fits a minibus or V-Class? | Consideration | 8-seater minibus and V-Class capacities | Minibus, V-Class | CSV ("8 seater minibus hire sheffield", "7 seater taxi sheffield", "6 seater executive car hire") |
| Do you provide a driver with the minibus? | Consideration | Yes, always chauffeur-driven (self-drive results dominate this search) | Minibus page | competitor_faq |
| Can I track my driver? | Consideration | Yes via tracking link, driver first name only | Airport hub, booking confirmation | Command Centre feature |
| Are your drivers licensed and vetted? Who is the operator? | Trust | Operator licence OP037, company number, vetting | Company page, home | inferred_question |

Schema: add `FAQPage` markup only where the answers are visible on the page, and keep each page to its own relevant 4 to 6 questions.

## 3. Competitor snapshot

Selection method: organic results across five category and route searches (executive airport transfers Sheffield, Sheffield to Manchester Airport price, Doncaster chauffeur, Sheffield minibus with driver, corporate/hotel transfers). Local firms are the ones to benchmark; aggregators are the ones to out-position with local trust, not beat on price.

| Competitor | Type | Page types they have that we lack or have only thinly |
|---|---|---|
| Sentura Chauffeurs (Derbyshire, senturachauffeurs.co.uk) | Closest local rival, ranks everywhere | Dedicated pages for each direction (e.g. "Heathrow Airport to Sheffield chauffeur", "Manchester Airport to Doncaster chauffeur"), per-town "executive travel" and "airport taxi" pages, Doncaster Racecourse and sporting-event pages, location directory hub, booking-request page, explicit corporate-account/invoicing messaging |
| Silverline Executive Travels (Sheffield, via Bark) | Local, family-run | Third-party directory and review presence (Bark, Yell, FreeIndex); also appears as a brand query in our data |
| MCR Exec (Manchester) | Manchester-side | "Manchester Airport to Sheffield" arrival-direction page |
| Swvl Lux, Sixt chauffeur | Brand/aggregator | Sheffield city pages with fixed rates and hourly hire; Sixt has airport, chauffeur and minibus pages for Sheffield |
| Holiday Extras, Uber route pages, mytransfers, Transfeero, airportstaxitransfers, City Airport Taxis | Aggregators | Route pages with visible prices, journey time and reviews for every Sheffield airport pair, in both directions |
| Heathrowgatwickcars, getlondontransfer, greatbritaincars | London fixed-fare firms | Terminal-by-terminal pages and Meadowhall-to-Heathrow pages |
| Minibus: thecoachcompany, Veezu, addtoevent, Travel Direct | Group travel | Pages specific to airport runs and events for groups |

What they have that we do not (in order of usefulness to us):
1. **Visible prices and journey times** on route pages. Our pages should show at least a "from" price.
2. **Arrival-direction pages** ("Manchester Airport to Sheffield"). We only have departure-style slugs. Customers returning from holiday search the other way.
3. **Per-town chauffeur pages** (we have airport-only town pages).
4. **Corporate-account explainer** with how invoicing works, beyond `/open-account`.
5. **Event and venue pages** (racecourse, stadium, university graduations, hotels).
6. **Third-party profiles** (Google Business Profile, Bark, Yell, FreeIndex, Trustpilot) driving trust and local-pack results.

## 4. Content gap matrix (maximum 10, ranked by likely bookings)

Ranking logic: demand evidence in our CSV, route value (long runs pay most), and how close our existing pages already are. We have no volume data, so "likely bookings" is judgement.

| Rank | Page to add | Target keyword | Why | Priority | Effort |
|---|---|---|---|---|---|
| 1 | Sheffield to Manchester Airport taxi price (can be a section plus a new page `/sheffield-to-manchester-airport-taxi-price`, or expanded existing page; prefer expanding to avoid cannibalisation) | sheffield to manchester airport taxi price | About 90 impressions across five variants, all at position 26 to 50, and price is the first thing this searcher wants | High | Low |
| 2 | Business accounts page (monthly invoicing, VAT invoices, account manager contact) | corporate chauffeur account sheffield; business airport transfers sheffield | Corporate accounts are the directors' stated growth route (JELD-WEN, LB Foster, Forged Solutions are existing clients). About 200 impressions on corporate phrases. Separates from `/open-account` (form) | High | Low to Med |
| 3 | Sheffield to London chauffeur (not just airports) | sheffield to london chauffeur; sheffield to london taxi | Highest-value ordinary fare (all London is a fixed fare). `/long-distance-chauffeur-sheffield` has 438 impressions but ranks 33: a dedicated London page captures the biggest single destination | High | Med |
| 4 | Arrival-direction pages: Manchester Airport to Sheffield, Heathrow to Sheffield, East Midlands to Sheffield | manchester airport to sheffield taxi/chauffeur | Competitors rank here; returning holidaymakers book this way; same route and price data as existing pages, so quick to build | High | Med (3 pages) |
| 5 | Doncaster chauffeur service (retitle and rebuild existing Doncaster page; add "Doncaster to Manchester Airport") | doncaster chauffeur service; doncaster to manchester airport | About 190 impressions on four chauffeur phrases plus "airport transfers doncaster to manchester" (14). Sentura is the only strong local rival. Doncaster is a fixed-fare zone for us | High | Low |
| 6 | Sheffield hotel and venue transfers (hotel guests, e.g. city-centre and Meadowhall hotels; one page listing the hotels, with one section per hotel) | sheffield hotel airport transfers | B2B route to concierge and hotel partnerships (CLAUDE.md: "winning corporate and partner accounts"). Build the page as a partner pitch as well as a search page | Med | Med |
| 7 | Sheffield station and Meadowhall transfers | sheffield station taxi to airport; meadowhall to heathrow | Competitors rank for "Meadowhall to Heathrow". Train-and-taxi users and station pickups are a niche but low-effort | Med | Low |
| 8 | Barnsley and Chesterfield chauffeur sections (extend existing pages, not new pages) | chauffeur hire barnsley; chesterfield chauffeur service | About 50 and 30 impressions at positions 17 to 32. Copy the Rotherham page structure, which is our best local performer | Med | Low |
| 9 | Cruise port transfers (Southampton, Liverpool, Hull, Newcastle/Tyne, Dover) | sheffield to southampton cruise port taxi | Search showed no local Sheffield operator targeting it; it is a long, high-value fare. No demand in our data yet, so test with one page and watch Search Console | Med | Med |
| 10 | Events and venues: Doncaster Racecourse, Sheffield Arena, universities and graduations, Chatsworth, matchday | doncaster racecourse chauffeur; sheffield arena transfers | Sentura has racecourse and sporting-event pages; existing `/event-chauffeur-sheffield` has only 22 impressions, so it is under-built | Low to Med | Med |

Not recommended: Newcastle and other far-flung airport pages beyond what exists; "Doncaster Sheffield Airport" pages (airport closed); anything chasing travel-agent queries.

Practical note on the existing `/sheffield-to-newcastle-airport-transfers` page: it was not in the brief's airport list. It has 18 impressions. Keep it, do not expand it.

## 5. Hub-and-spoke internal linking plan

Principle: one hub per intent, spokes link up to the hub and across to siblings, every spoke gets at least three inbound links, and nothing is an orphan. Anchor text is descriptive and varied, not exact-match every time.

### Hubs

| Hub | URL | Spokes |
|---|---|---|
| Airport transfers | `/airport-transfers-sheffield` | 10 route pages and 4 town pages (below) |
| Chauffeur and corporate | `/executive-chauffeur-sheffield` | corporate-chauffeur, corporate-travel, vip, event, long-distance, V-Class, minibus, prom-wedding |
| Business accounts | `/corporate-travel-sheffield` (and the new business accounts page, gap 2) | `/open-account`, `/corporate-chauffeur-sheffield`, `/booking` |

### Links to add

| From | To | Suggested anchor text |
|---|---|---|
| Home | `/airport-transfers-sheffield` | airport transfers from Sheffield |
| Home | `/executive-chauffeur-sheffield` | executive chauffeur service in Sheffield |
| Home | `/corporate-travel-sheffield` | corporate travel and business accounts |
| Home | `/long-distance-chauffeur-sheffield` | long-distance chauffeur journeys |
| Home | `/prom-wedding-chauffeur-sheffield` | prom and wedding chauffeurs |
| `/airport-transfers-sheffield` | every route page (Manchester, East Midlands, Heathrow, Gatwick, Stansted, Luton, Birmingham, Leeds Bradford, Liverpool, Newcastle) | Sheffield to [Airport] transfers |
| `/airport-transfers-sheffield` | town pages (Rotherham, Barnsley, Doncaster, Chesterfield) | airport transfers from [Town] |
| `/airport-transfers-sheffield` | `/mercedes-vclass-hire-sheffield`, `/minibus-hire-sheffield` | V-Class for families and small groups; minibus for larger groups |
| `/airport-transfers-sheffield` | `/corporate-travel-sheffield`, `/open-account` | business airport transfers; open a business account |
| Each route page | `/airport-transfers-sheffield` | all Sheffield airport transfers |
| Each route page | 2 sibling routes (Manchester and East Midlands and Leeds Bradford together; Heathrow, Gatwick, Stansted, Luton together; Birmingham and Liverpool together) | Sheffield to [Sibling Airport] |
| Each route page | `/mercedes-vclass-hire-sheffield` | V-Class for groups and luggage |
| Each route page | `/booking` | book this transfer |
| Each town page | `/airport-transfers-sheffield` | airport transfers across South Yorkshire |
| Each town page | its two most-used routes (Manchester, East Midlands, plus Heathrow for Doncaster/Chesterfield) | [Town] to [Airport] |
| Each town page | other three town pages (footer "areas we cover" block) | airport transfers in [Town] |
| `/airport-transfer-company-sheffield` | `/airport-transfers-sheffield` | our airport transfer routes |
| `/executive-chauffeur-sheffield` | `/corporate-chauffeur-sheffield` | corporate chauffeur service |
| `/executive-chauffeur-sheffield` | `/vip-chauffeur-sheffield` | VIP chauffeur service |
| `/executive-chauffeur-sheffield` | `/event-chauffeur-sheffield` | event chauffeur service |
| `/executive-chauffeur-sheffield` | `/long-distance-chauffeur-sheffield` | long-distance chauffeur |
| `/executive-chauffeur-sheffield` | `/mercedes-vclass-hire-sheffield` | Mercedes V-Class with chauffeur |
| `/corporate-chauffeur-sheffield` | `/corporate-travel-sheffield` | corporate travel in Sheffield |
| `/corporate-chauffeur-sheffield` | `/open-account` | open a business account |
| `/corporate-travel-sheffield` | `/corporate-chauffeur-sheffield`, `/open-account`, `/airport-transfers-sheffield` | corporate chauffeur service; open an account; business airport transfers |
| `/vip-chauffeur-sheffield` | `/executive-chauffeur-sheffield`, `/event-chauffeur-sheffield` | executive chauffeur; event transport |
| `/event-chauffeur-sheffield` | `/prom-wedding-chauffeur-sheffield`, `/minibus-hire-sheffield`, `/mercedes-vclass-hire-sheffield` | prom and wedding cars; minibus hire with driver; V-Class |
| `/prom-wedding-chauffeur-sheffield` | `/mercedes-vclass-hire-sheffield`, `/minibus-hire-sheffield`, `/gallery` | V-Class hire; minibus hire; see our vehicles |
| `/minibus-hire-sheffield` | `/airport-transfers-sheffield`, `/event-chauffeur-sheffield`, `/mercedes-vclass-hire-sheffield` | minibus airport runs; event minibus; smaller group V-Class |
| `/mercedes-vclass-hire-sheffield` | `/minibus-hire-sheffield`, `/airport-transfers-sheffield`, `/gallery` | larger group minibus; airport transfers in a V-Class; fleet gallery |
| `/long-distance-chauffeur-sheffield` | new Sheffield to London page, `/airport-transfers-sheffield` | Sheffield to London chauffeur; airport transfers |
| `/gallery` | `/mercedes-vclass-hire-sheffield`, `/executive-chauffeur-sheffield` | V-Class; executive saloon |
| `/open-account` | `/corporate-travel-sheffield`, `/booking` | how business accounts work; book a journey |
| Site-wide footer | the three hubs plus `/booking`, `/cancellation-policy`, `/terms-and-conditions`, `/privacy-policy` | as named |

Where new pages from section 4 slot in:
- Manchester price content: stays on `/sheffield-to-manchester-airport-transfers` (linked from the hub and all siblings).
- Arrival-direction pages: linked from their matching route page ("returning from the airport? Manchester Airport to Sheffield") and the hub.
- Business accounts page: linked from home, all corporate pages, footer.
- London page: linked from long-distance, Heathrow, Luton, Stansted, Gatwick, hub.
- Hotel and station pages: linked from the hub and corporate pages; also pitched directly to hotel concierge teams.

Check list when done: no spoke with fewer than three inbound links; `/booking` reachable from every service page; the staging hostname and `www` host do not appear in any link.

## 6. Suggested order of work

1. Decide host canonicalisation and block staging from Google (decisions needed from the directors; low effort, high certainty).
2. Retitle and rewrite meta descriptions on pages with position under 10 and no clicks (executive chauffeur, corporate travel, Leeds Bradford).
3. Add prices, journey times and FAQs to the Manchester, East Midlands, Heathrow, Luton and Birmingham pages.
4. Rebuild the Doncaster and Barnsley pages around "chauffeur and airport".
5. Build the business accounts page and the Sheffield to London page.
6. Add the internal links in section 5.
7. Re-pull Search Console in early February 2027 and compare against this export (1 Nov to 4 Dec 2026).

## Sources consulted (web, unverified marketing pages)

- Holiday Extras Sheffield airport taxi pages: https://www.holidayextras.com/sheffield-airport-taxi.html
- Uber route page: https://www.uber.com/global/en/r/routes/sheffield-eng-gb-to-man/
- University of Sheffield travel guide: https://shef.ac.uk/new-students/travelling-airport
- Sentura Chauffeurs: https://senturachauffeurs.co.uk/locations/
- Sixt Sheffield chauffeur: https://www.sixt.co.uk/ride/chauffeur-service/sheffield
- MCR Exec: https://mcrexec.com/?p=23096
- Waiting-time policies: https://www.addisonlee.com/airport-transfers/ and https://partner-help.blacklane.com/en/articles/9669459-airport-pickup-guide
- Minibus providers: https://thecoachcompany.co.uk/coach-hire-in-sheffield-the-uk and https://www.veezu.co.uk/sheffield
