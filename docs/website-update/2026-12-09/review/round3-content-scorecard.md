# Round 3: page-by-page SEO content scorecard (29 pages in updated/)

Read: BRIEF.md and BRIEF-ROUND3.md (hard rules applied), every updated/*.html (visible text), Queries.csv and Pages.csv, round 1/2 reviews. No page was edited.

## How to read this (and what the search work could and could not do)

- **Query data limits.** Queries.csv has no query-to-page mapping. Targets below are matched by intent and by Pages.csv (impressions and average position). Totals are 28-day Search Console exports, so numbers are small; the pattern matters more than any one row.
- **Web search limits.** The search tool is US-based, so these are not exact UK result pages. "Top results" means what came back for the query (mostly Sentura Chauffeurs, Sixt, Holiday Extras, Transfeero, Uber route pages, airport sites, directories) plus the pages I opened. Treat the gap lists as "what competitors visibly cover", not as a ranking study.
- **Scores** are 1-10: Intent match (I) / Uniqueness vs our other pages (U) / Depth and usefulness (D) / Internal links (L) / Trust signals (T). Total is out of 50.
- **Short copy rule.** Every ADD below is a heading plus facts, a table row set, or a one-line FAQ answer. Nothing needs a paragraph. Where a fact is outside BRIEF/ROUND3 it is marked **CONFIRM** (director decision) and listed again in section 6.
- **Fact sources used for "about" figures** (public pages, not our own data): Manchester Airport says 45.5 miles to Sheffield centre, car about 1 h 40, direct train about 1 h 15 (manchesterairport.co.uk/getting-to-and-from/sheffield). East Midlands Airport says 54 miles (eastmidlandsairport.com/getting-to-and-from/sheffield). Sheffield to Heathrow about 168 miles, about 3 h (londonairport-taxi.com Sheffield page). Sheffield to Newcastle about 130 to 135 road miles, about 2 h 20 to 2 h 45 (Rome2rio, FlixBus; city figure used as proxy). Sheffield to Cardiff about 180 to 195 miles, about 3.5 to 4 h (Rome2rio, routecalculator.co.uk). Terminals: Heathrow T2, T3, T4, T5; Gatwick North and South; Stansted one terminal building (airport guides, Heathrow/Gatwick sites). Doncaster Sheffield Airport: closed to passengers since late 2022, reopening not before the next few years (Doncaster Council statements page, aviationweek.com); keep the brief wording "closed to passengers for now, reopening planned in a few years". I could not verify distances for Leeds Bradford, Birmingham, Liverpool, Luton, Gatwick or Stansted, so no new distances are proposed for them (drive times already on the pages are kept).

---

## 1. Summary (highest impact first)

Impact = Search Console impressions for the page, plus its query cluster, weighted by how far the page is from a good position.

| # | Page | Imps / avg pos | I | U | D | L | T | /50 | Biggest gap |
|---|------|----------------|---|---|---|---|---|-----|-------------|
| 1 | index | 3,128 (non-www, pos 18) + 1,540 (www, pos 4.8) | 7 | 6 | 5 | 5 | 7 | 30 | No fares, no FAQ, no town links, no "chauffeur service" wording |
| 2 | airport-transfers-sheffield | 465 / 55 (plus about 2,000 "airport transfers/taxi sheffield" query imps) | 7 | 6 | 6 | 6 | 7 | 32 | No drive times, 1 vehicle price, no "how it works" |
| 3 | doncaster-airport-transfers | 447 / 31 (407 query imps) | 7 | 6 | 5 | 4 | 6 | 28 | Title says chauffeur service, body has none; no fares or times |
| 4 | long-distance-chauffeur-sheffield | 438 / 33 | 6 | 6 | 5 | 3 | 5 | 25 | No price anywhere; Cardiff time looks short |
| 5 | rotherham-airport-transfers | 355 / 14 | 8 | 7 | 5 | 5 | 6 | 31 | No fares or times; two FAQs repeat the area list |
| 6 | corporate-travel-sheffield | 335 / 20 | 7 | 4 | 5 | 4 | 5 | 25 | Repeats open-account and home; generic copy |
| 7 | executive-chauffeur-sheffield | 174 / 55 (+250 imps from retired VIP page) | 6 | 5 | 5 | 3 | 6 | 25 | Three paragraphs; "chauffeur service sheffield" has 203 imps |
| 8 | chesterfield-airport-transfers | 214 / 33 | 7 | 7 | 5 | 5 | 6 | 30 | No fares or times; minibus FAQ off topic |
| 9 | booking | 208 / 37 | 8 | 8 | 4 | 3 | 6 | 29 | Almost no crawlable text; extras not shown |
| 10 | sheffield-to-manchester | 216 / 34 (+153 query imps) | 7 | 5 | 6 | 5 | 6 | 29 | No at-a-glance facts; "areas" said 3 times |
| 11 | prom-wedding-chauffeur | 185 / 27 | 6 | 6 | 5 | 3 | 5 | 25 | No vehicle-by-occasion table; banned words |
| 12 | sheffield-to-heathrow | 134 / 29 | 7 | 5 | 6 | 5 | 6 | 29 | No at-a-glance; terminals list but no guidance |
| 13 | sheffield-to-east-midlands | 133 / 15 | 7 | 5 | 6 | 5 | 6 | 29 | Near-copy of other route pages |
| 14 | mercedes-vclass-hire | 136 / 25 (+75 query imps) | 6 | 6 | 5 | 4 | 5 | 26 | Self-drive vs chauffeur intent not settled; hype words |
| 15 | gallery | 167 / 40 | 5 | 6 | 2 | 3 | 4 | 20 | No crawlable text at all |
| 16 | minibus-hire-sheffield | 119 / 28 (+97 query imps) | 6 | 6 | 5 | 4 | 5 | 26 | No fares; no group-size guidance |
| 17 | sheffield-to-birmingham | 109 / 17 | 7 | 5 | 5 | 5 | 6 | 28 | Two different drive times on one page |
| 18 | barnsley-airport-transfers | 84 / 32 (79 query imps) | 7 | 7 | 5 | 5 | 6 | 30 | "Executive chauffeur hire barnsley" not served |
| 19 | open-account | 75 / 16 | 7 | 7 | 6 | 5 | 6 | 31 | No terms, no "who it suits" |
| 20 | sheffield-to-luton | 70 / 19 | 7 | 5 | 6 | 5 | 6 | 28 | Unsupported "budget airline" line |
| 21 | sheffield-to-gatwick | 54 / 30 | 7 | 5 | 6 | 5 | 6 | 29 | Terminal guidance thin |
| 22 | sheffield-to-stansted | 44 / 34 | 7 | 5 | 6 | 5 | 6 | 28 | Route wording unclear |
| 23 | event-chauffeur-sheffield | 22 / 30 | 5 | 6 | 6 | 4 | 4 | 25 | 990 words; unverifiable venue claims |
| 24 | sheffield-to-leeds-bradford | 21 / 8.7 | 7 | 5 | 6 | 5 | 6 | 29 | Best position of any route; road names look off |
| 25 | sheffield-to-newcastle | 18 / 39 | 6 | 5 | 5 | 5 | 6 | 27 | Thin distance and facts |
| 26 | sheffield-to-liverpool | 0 listed | 6 | 5 | 6 | 5 | 6 | 28 | Not in Search Console data at all |
| 27 | cancellation-policy | 13 / 7.6 | 7 | 9 | 7 | 3 | 7 | 33 | No anchors; not linked from route pages |
| 28 | privacy-policy | 10 / 5.9 | 6 | 9 | 6 | 2 | 7 | 30 | No contents list |
| 29 | terms-and-conditions | 4 / 3 | 6 | 9 | 6 | 2 | 7 | 30 | 3,690 words, no contents list |

**Pattern across the site.** The weakest scores are Uniqueness on the 10 route pages and 4 town pages (they are about 85 percent the same text) and Internal links everywhere: body copy has almost no links to sibling pages, relying on header and footer. Trust is mostly fine; the missing trust items are one-line (see 4).

---

## 2. Route page template (applies to the 10 route pages; per-page items follow in section 3)

The ten route pages share a skeleton: route-detail paragraphs, an "Areas We Cover" block, "Why choose", fleet, and 7 FAQs of which 4 are identical on every page. Round 3 fix is one shared change set, then 1 to 3 route-specific lines each.

**RT-1. Replace the "route detail" paragraphs with an "At a glance" table** (6 rows, no prose):

| Row | Content |
|-----|---------|
| Distance | about X miles (only where sourced, see above) |
| Drive time | about (the existing range; one range only) |
| Terminals | per airport (below) |
| Fare from Sheffield | Executive £x, V-Class £x, 8-seat minibus £x (existing page prices) **CONFIRM** vehicle prices are not in the brief fact list |
| Free waiting | 1 hour after landing, then £20/hr Executive, £30/hr larger vehicles |
| Airport collection | prices are to the airport; collections add £10 meet and greet |

Keep one sentence under the table with the actual route (M1 plus the one road that matters). Delete "Our chauffeurs plan every ... with live traffic monitoring" (repeated, unverifiable).

**RT-2. Add "Other airports from Sheffield" link row** under the FAQ (9 links, one line). Today route pages link only to the 4 towns in body copy.

**RT-3. Remove the same fact being said three times.** "We cover Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield" appears in the route-detail paragraph, the "Areas We Cover" section (2 paragraphs) and the FAQ "Do you cover pickups outside Sheffield city centre?". Keep one line: "Pickups from Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield and the towns around them." with the 4 town links. Delete the other two and the FAQ.

**RT-4. Swap the 4 boilerplate FAQs** ("Can I book an early morning transfer", "What vehicles are available", "Does my chauffeur meet me at arrivals", "Do you cover pickups outside...") for these, which are route-neutral but answer real questions competitors answer:
- What if my flight is delayed or cancelled? "We track your flight when you give the flight number. You get 1 hour of free waiting after landing. If the airline delays or cancels, tell us before the notice time in our cancellation policy." (link /cancellation-policy) **CONFIRM** restating the policy.
- Do you charge for waiting? "1 hour free after landing. After that £20 an hour (Executive) or £30 an hour (larger vehicles)."
- Can I add a child seat or get a VAT invoice? "Child seats are £10 each. VAT invoices are available (20% VAT added)."
Keep one short "vehicles" mention only in the table (RT-1). 24/7 is already in the hero line.

**RT-5. Per-airport notice line (unique to each page, from our own cancellation policy):** Manchester, East Midlands, Leeds Bradford: at least 90 minutes before pick-up. Birmingham: at least 2 hours. Heathrow, Gatwick, Stansted, Luton: at least 3 hours 30 minutes. Liverpool and Newcastle fall under "any other airport" (drive time plus 30 minutes, rounded up to 30, minimum 90). **CONFIRM** with directors that showing these on route pages is wanted; it is genuinely useful and different on every page.

**RT-6. Add an anchor `id="airport-pickups"` on the cancellation page** and link to it from RT-4 (route pages currently have no contextual link to the policy).

**RT-7. Vary the H1/subline.** All 10 H1s end "Fixed Price, Every Time". Keep "From £X fixed to the airport" (already in the strapline) and drop "Fixed Price, Every Time" from the H1 text on 9 of 10 pages. Low priority, but it is a visible near-duplicate.

Top-3 coverage for route queries (sheffield to X airport taxi/transfer): Holiday Extras and Transfeero (per-person price, journey time, "from"); Uber route pages (average price and duration); chauffeur firms such as Sentura (route options, terminals, pickup-area list, free waiting, comparison table versus taxi/app, related routes, 4 FAQs); airport "getting to" pages (distance, train time, coach). We cover none of: distance, terminals as a fact row, pickup-area list, comparison with train, related routes.

---

## 3. Page by page

### 1. index.html (30/50)
- **Target:** "central executive transfers" (33 imps, pos 1.2, brand) plus "chauffeur service near me" (160, pos 6.2) and "chauffeur service sheffield" (203, pos 7.5). Pages.csv shows the home split across non-www (3,128 imps, pos 18) and www (1,540, pos 4.8).
- **Top results cover that we do not:** Sixt, Sentura and Swvl Sheffield pages show a service list, vehicle list, areas served, 4 to 9 FAQs, and fare examples. Our home has hero, 4 feature boxes, fleet, business account strip, reviews, 6 links. No FAQ, no fares, no area list in body.
- **Scores:** I 7, U 6, D 5, L 5, T 7.
- **ADD**
  - "Fares from Sheffield" strip (5 chips, link to hub): Manchester, Leeds Bradford, East Midlands from £105; Birmingham £150; Heathrow £290. Link "All airport fares".
  - "How it works" (3 lines): Get a price online; we track your flight when you give the number; your chauffeur waits in arrivals with a name board.
  - "Areas we cover" one line with the 4 town links (they are footer-only today).
  - 4 FAQs: Is there an airport in Sheffield? (Doncaster Sheffield closed to passengers for now; we take you to Manchester, Leeds Bradford, East Midlands.) How much waiting is free? (1 hour after landing.) Are your drivers checked? (Enhanced DBS and Sheffield City Council licensed.) Do you cover Rotherham, Barnsley, Doncaster and Chesterfield? (Yes.)
  - Use the phrase "chauffeur service" once in a subheading: "Chauffeur service across Sheffield and South Yorkshire".
  - Extend "Popular routes" list to include Birmingham, East Midlands, Leeds Bradford and Minibus/V-Class links.
- **CUT/MERGE:** "One firm for every journey that matters..." intro line (filler). Business-account strip: reduce to one line plus link (full text exists on open-account and corporate pages). Trim reviews from 5 to 3 (reviews already shown as 5.0 / 100+).
- **CONFIRM:** footer "Registered office: 32 Eyre Street, Sheffield S1 4QZ" on all 29 pages conflicts with "NO street address anywhere". UK company website disclosure rules usually require the registered office address, so this needs a director/accountant decision, not a silent removal.
- **Tech note (outside content):** the www and non-www home pages appear as separate rows, splitting 4,668 impressions. Needs one canonical host (301 plus canonical).

### 2. airport-transfers-sheffield.html (32/50)
- **Target:** "airport transfers sheffield" (424 imps, pos 30). Related: airport taxi sheffield 179, executive airport transfers 281, airport transfer sheffield 119, airport transfers in sheffield 93, airport taxis in/from sheffield 105. Retired airport-transfer-company-sheffield (219 imps, 301 to here) adds "airport transfer specialists".
- **Top results:** Holiday Extras and Sixt (per-person price, journey time, FAQs on cancellation, luggage, flight tracking), Sentura airport page (airport list with times, 60-minute free waiting, comparison table vs taxi/app), aggregators (Transfeero, MyTransfers).
- **Scores:** I 7, U 6, D 6, L 6, T 7.
- **ADD**
  - Turn the fare list into a table: Airport | About drive time | Executive from. Drive times reuse the route pages (Manchester 1 h 10 to 1 h 45; Leeds Bradford 1 h to 1 h 20; East Midlands 50 min to 1 h 20; Birmingham see Birmingham fix below; Liverpool 2 h to 2 h 30; Luton/Newcastle 2 h to 2 h 45; Stansted/Heathrow 2 h 30 to 3 h 30; Gatwick 3 h 30 to 4 h). Optional columns V-Class and minibus **CONFIRM**.
  - "How an airport transfer works" 4 steps: book with your flight number, we track the flight, driver waits in arrivals with a name board, 1 hour free waiting after landing.
  - 3 FAQs: What if my flight is delayed? (tracked, 1 hour free, link to policy). Can I be collected from the airport and taken home? (Yes, airport collections add £10 meet and greet.) Can I cancel? ("More than 24 hours before pick-up: no charge", link to policy) **CONFIRM** restating.
  - Keep "executive airport transfers" wording in H2 (already there; 281 imps).
- **CUT/MERGE:** "Why choose" and "Our fleet" blocks (see section 4, D1 and D4); keep fleet only here and on home.

### 3. doncaster-airport-transfers.html (28/50)
- **Target:** "airport transfers in doncaster" (48, pos 48), "executive chauffeur hire doncaster" (43), "executive chauffeurs doncaster" (39), "doncaster chauffeur service" (38, pos 11.7), "doncaster airport taxi" (36), "chauffeur services doncaster" (34), "chauffeur hire doncaster" (29). Total Doncaster queries about 407 imps.
- **Top results:** Sentura Doncaster page: 17 sections including collection-area list (Bawtry, Tickhill, Auckley, Lakeside, Rossington, Armthorpe, Balby, Bentley, Edenthorpe, Wheatley, Finningley, Cantley, Sprotbrough), airport table (distance and time to Manchester, Leeds Bradford, East Midlands, Heathrow), race-day and railway-station collections, 9 FAQs, insurance and licence line.
- **Scores:** I 7, U 6, D 5, L 4, T 6.
- **ADD**
  - H2 "Chauffeur service in Doncaster": one line (executive chauffeur for meetings, events and airports) with links to executive-chauffeur-sheffield and corporate-travel-sheffield. The title promises this; the body does not deliver it.
  - Table "From Doncaster": Airport | About time | Fare. Times (about): Manchester 1 h 20 to 1 h 45, Leeds Bradford about 1 h, East Midlands about 1 h, London about 3 to 3.5 h (source: Sentura Doncaster page; **CONFIRM** with a driver before use). **Fares from Doncaster are not in the brief: CONFIRM** or show "Fare shown instantly when you enter your postcode".
  - Extend pickup list with sourced DN areas: Tickhill and Rossington (DN11), Auckley and Finningley (DN9), Sprotbrough (DN5), Edenthorpe (DN3) **CONFIRM** coverage.
  - FAQs: Can you collect from Doncaster railway station? **CONFIRM answer**. How much is a transfer to Manchester? (needs fare, CONFIRM). Is meet and greet charged? (airport collections add £10).
  - Link to Doncaster Racecourse event travel: "Race days: see event chauffeur" (link to event page).
- **CUT/MERGE:** second FAQ ("Do you cover Bawtry and Thorne?") repeats the "Areas we cover" line; replace.

### 4. long-distance-chauffeur-sheffield.html (25/50)
- **Target:** page has 438 imps at pos 33 but the query file shows only tiny long-distance queries ("long distance taxi service" 2, "executive long distance travel" 8, "long distance chauffeur" 3). The real queries are not visible; check Search Console page-level queries before deciding the title.
- **Top results:** iChauffeur, Daytrip and getlondontransfer city-to-city pages: distance, time, price "from", vehicle, what is included (tolls, congestion charge, waiting), stops. Sheffield to London shown at about 168 miles; example price pages show "from £165" and "average £277" for taxis (not comparable, but show buyers expect a number).
- **Scores:** I 6, U 6, D 5, L 3, T 5.
- **ADD**
  - Table "Popular journeys": Destination | About miles | About time | Price. London about 168 miles, about 3 h (page says 2.5 to 3 h, that is optimistic; use "about 3 hours"); Cardiff about 180 to 195 miles, about 3.5 to 4 h (page says 3 to 3.5 h, change); Edinburgh and Glasgow: no source found, **CONFIRM** with a driver. Price column: "Quote in minutes" unless directors give "from" prices **CONFIRM**.
  - "What affects the price" 3 bullets from T&C 3.4 and 3.8: tolls, congestion/clean air zone charges and parking are extra; a deposit (minimum 10%) may be asked for long-distance journeys; waiting and planned stops are quoted at booking. **CONFIRM** restating.
  - FAQs: Do you charge for tolls and London charges? Do I pay a deposit? Can I stop on the way? (existing answer is fine).
  - Links to V-Class, minibus, corporate pages and to the Heathrow/Gatwick route pages ("airport runs to London").
- **CUT/MERGE:** delete "Long distance chauffeur travel is the most comfortable and productive way to travel across the UK. Avoid the stress of driving, the unpredictability of rail, and the discomfort of budget transport." (generic and a dig at rivals). FAQ "What vehicles are available" repeats the fleet block.
- **CONFIRM:** "Do you cover Scotland? Yes, Edinburgh, Glasgow" and "nationwide".

### 5. rotherham-airport-transfers.html (31/50)
- **Target:** "airport transfers rotherham" (46, pos 14), "airport transfers in rotherham" (29, pos 12.6), "airport runs rotherham" (17), "airport shuttle runs rotherham" (16), "rotherham chauffeur service" (14). About 177 query imps. Best-ranked town page (355 imps, pos 14).
- **Top results:** aggregators (city-airport-taxis, airportstaxitransfers, Sun Transfers) with Rotherham to Manchester/LBA/EMA pages: price, time (about 1.5 to 2 h to Manchester in one result), meet and greet included wording; local firms (Connect Cars, Veezu) list airports and executive tier.
- **Scores:** I 8, U 7, D 5, L 5, T 6.
- **ADD**
  - Table "Popular airports from Rotherham": Airport | About time | From fare. Fare: if directors confirm Rotherham uses the Sheffield fares, show Manchester, Leeds Bradford, East Midlands from £105 **CONFIRM**. Times can reuse the route pages (about).
  - FAQ "How much is an airport transfer from Rotherham to Manchester?" (answer once fare confirmed) and "Is there a charge for meet and greet?" (airport collections add £10).
  - Use "airport runs" naturally once ("Early airport runs from Rotherham: we run 24/7, pre-booked").
  - Business-account line: "Companies in Rotherham: monthly invoicing" link to open-account.
- **CUT/MERGE:** FAQs "Can you collect from Swinton or Wath?" and "Do you cover Dinnington and Maltby?" both restate the "Areas we cover" list. Replace with the two FAQs above.

### 6. corporate-travel-sheffield.html (25/50)
- **Target:** "corporate travel sheffield" (44, pos 4.9, but 0 clicks), "business travel sheffield" (35, pos 7.1), "corporate transfers" (34), "corporate transport" (31), "corporate airport transfers" (28), "corporate executive travel" (12). Retired corporate-chauffeur-sheffield (189 imps) now redirects here. Cluster about 357 imps. Position 4.9 with no clicks means the snippet is not winning: check title/meta (current meta "Corporate travel in Sheffield: airport transfers, client meetings and events with licensed chauffeurs...").
- **Top results:** Sentura (monthly corporate accounts, bespoke event packages), Swvl Lux (hourly/day bookings, business meetings), iChauffeur/Wheely/Blacklane (accounts: multiple users, spend controls, invoicing, account manager, booking on behalf of guests).
- **Scores:** I 7, U 4, D 5, L 4, T 5.
- **ADD**
  - "How a business account works" 4 bullets with link to /open-account: monthly invoice, VAT invoices (20% VAT shown), book online, by phone or on WhatsApp, one point of contact.
  - Table "What we do for business": Airport transfers (all 10 airports, fares from £105) | Client collection and drop-off | Roadshows and events | Regular scheduled runs. Each row links to a page (hub, executive, event).
  - FAQ "Can an assistant book for a visiting colleague?" **CONFIRM** answer.
  - Meta: lead with "Monthly invoicing" and "Sheffield" to lift CTR at pos 4.9.
- **CUT/MERGE:** "From daily airport runs to large-scale conference transportation, we provide a professional, reliable, and cost-effective executive travel service." (filler). FAQ "What corporate travel services do you offer?" repeats paragraph 2; "Which sectors do you serve?" repeats paragraph 3. Keep one. The business-account text overlaps open-account.html and the home strip (section 4, D8): this page sells the service; open-account does the how.

### 7. executive-chauffeur-sheffield.html (25/50)
- **Target:** "chauffeur service sheffield" (203, pos 7.5), "sheffield chauffeur service" (132, pos 14), "chauffeur service" (95, pos 4.9), "executive chauffeur" (8), "chauffeur sheffield" (12). Retired vip-chauffeur page had 250 imps at pos 33. Cluster about 1,195 "chauffeur" imps site-wide.
- **Top results:** Sixt, Sentura, Swvl, iChauffeur: what is included, occasions (airport, meetings, events, weddings), fleet, hourly or day hire, insurance, FAQ.
- **Scores:** I 6, U 5, D 5, L 3, T 6.
- **ADD**
  - "What is included" list: uniformed chauffeur, Mercedes fleet, fixed price when you book, flight tracking when you give the flight number, 1 hour free waiting after airport landings, 24/7.
  - "Chauffeur or taxi" table (4 rows: price fixed upfront / vetted drivers / vehicle / booked in advance). Keep neutral; the existing FAQ already makes this comparison.
  - "Use it for" row of links: Airport transfers, Corporate travel, Long distance, Events, Weddings and proms, V-Class, Minibus (body has no links today).
  - FAQ "Can I hire a chauffeur by the hour or for the day?" **CONFIRM answer** (competitors all answer this; we do not).
- **CUT/MERGE:** The two intro paragraphs duplicate the V-Class, minibus, prom pages' standard sentence ("Central Executive Transfers provides... across Sheffield and South Yorkshire... Rotherham, Barnsley, Doncaster and Chesterfield... fixed... 24/7"; D5). FAQ "What vehicles are available" repeats the fleet block. FAQ "Do you offer a VIP chauffeur service?" and "VIP travel": the brief bans VIP. The retired VIP page had 250 imps, so this is a trade-off for the directors **CONFIRM**; a neutral replacement is "Do you offer a discreet chauffeur for senior guests?"

### 8. chesterfield-airport-transfers.html (30/50)
- **Target:** "chesterfield chauffeur service" (29, pos 17.8), "airport transfers in chesterfield" (26, pos 14), "chauffeur service chesterfield" (21), "chesterfield airport transfer" (6, pos 12). About 108 query imps.
- **Top results:** Sentura Chesterfield (EMA, MAN, BHX with meet and greet, flight tracking), MCR Exec (Manchester Airport to Chesterfield), Bark, Sun Transfers.
- **Scores:** I 7, U 7, D 5, L 5, T 6.
- **ADD:** same table as Rotherham ("Popular airports from Chesterfield": East Midlands, Manchester, Birmingham; times about; fares **CONFIRM**). One line "Chauffeur service in Chesterfield" (executive, corporate links) since two of the top queries are chauffeur-service queries. Keep the business-account FAQ (good).
- **CUT/MERGE:** FAQ "How many passengers fit in a minibus?" (fleet block says it). Replace with "How much is a transfer to East Midlands Airport?" once confirmed.

### 9. booking.html (29/50)
- **Target:** "executive transfer quote" (99, pos 32), "airport transfer" generic. Pages.csv: 208 imps, pos 37.
- **Top results:** booking pages of aggregators show price, what is included, cancellation terms, FAQs.
- **Scores:** I 8, U 8, D 4, L 3, T 6.
- **ADD (keep to a short block under the widget):**
  - "Included in your fare": fixed price when you book; flight tracking when you give the number; 1 hour free waiting after landing; 24/7.
  - "Extras, shown before you pay" table: Meet and greet on airport collections £10; Waiting after the free hour £20/hr Executive, £30/hr larger vehicles; Child seat £10 each; VAT invoice: 20% added; Christmas, New Year and Halloween surcharge included in the quote.
  - Links: Cancellation policy, Terms, Open a business account, "Need a quote for something else? Call 0114 399 8242".
- **CUT/MERGE:** nothing; page is already lean.

### 10. sheffield-to-manchester-airport-transfers.html (29/50)
- **Target:** "sheffield to manchester airport" (25, pos 33), "airport transfers sheffield to manchester" (44, pos 26), "airport transfer sheffield to manchester airport" (32), "sheffield to manchester airport taxi" (17, pos 42). 216 page imps. Our biggest-volume route.
- **Top results:** Manchester Airport's own Sheffield page (45.5 miles, car about 1 h 40, direct train about 1 h 15, A57/A628/A6); Sentura (T2 and T3, Woodhead A628 / Snake A57 / M1+M62 routes, 60 min free waiting, taxi-vs-us comparison table, pickup areas Dore, Totley, Fulwood, Ecclesall, Ranmoor, Broomhill, Whirlow, Hillsborough, Stocksbridge); Holiday Extras and Uber (about 82 min average).
- **Scores:** I 7, U 5, D 6, L 5, T 6.
- **ADD**
  - RT-1 table: about 45 miles; about 1 h 10 to 1 h 45; Terminals 1, 2 and 3; Executive £105, V-Class £165, minibus £140.
  - Row "By train": direct, about 1 h 15 (airport site), and "Door to door with luggage, any hour" versus train timetable. Short two-row comparison, no claims about price.
  - "Sheffield pickup areas" one line (Dore, Totley, Fulwood, Ecclesall, Ranmoor, Broomhill, Whirlow, Hillsborough, Stocksbridge) **CONFIRM**.
  - RT-5 line: 90 minutes notice.
- **CUT/MERGE:** "along with Worksop and Wakefield": Wakefield is not a covered town in the brief; remove. Drop the "peak hours on the M67 between 07:30 and 09:30" specifics unless a driver confirms **CONFIRM**. Apply RT-3 (area stated 3 times).

### 11. prom-wedding-chauffeur-sheffield.html (25/50)
- **Target:** "prom car hire sheffield" (54, pos 27.6), "prom chauffeur" (9, pos 10.6), "wedding chauffeur services", "wedding car hire sheffield" (2 each). Low volume but a niche with weak local competition (directories like Poptop, Bark, AnythingForHire dominate; Poptop shows an average prom car price of about £555 per event).
- **Scores:** I 6, U 6, D 5, L 3, T 5.
- **ADD**
  - Table "Which car": Occasion | Car | Passengers. Bride and groom: Rolls-Royce Ghost or similar, 3. Couple or small party: Executive saloon, 4. Bridal party or prom group: V-Class 7 or minibus 8.
  - One line using the searched words: "Prom car hire with a chauffeur" as H2 or sub-head (data shows people search "car hire").
  - Price/deposit line: "Rolls-Royce is by enquiry. A deposit (minimum 10%) may be asked for Rolls-Royce and large group bookings" (T&C 3.8) **CONFIRM**.
  - FAQs: "How long will the chauffeur wait at the venue?" and "Can the car be decorated?" **CONFIRM answers** (current answer "Contact us" is not an answer).
  - Links: minibus, V-Class, gallery.
- **CUT/MERGE (banned words):** "immaculate Mercedes fleet", "maintained to an impeccable standard", "the most prestigious chauffeur vehicle", "truly unforgettable". Replace with facts ("Mercedes fleet", "Rolls-Royce Ghost or similar"). Also the 3-sentence paragraph 2 ("professionally presented vehicle, uniformed chauffeur, punctual arrival, smooth, memorable journey") is filler.

### 12. sheffield-to-heathrow-airport-transfers.html (29/50)
- **Target:** "sheffield to heathrow airport" (13, pos 40), "sheffield to london heathrow" (6), "sheffield to heathrow" (5), "sheffield to heathrow taxi" (4). Page: 134 imps, pos 29, 4 clicks (second best page by clicks).
- **Top results:** London Airport Taxi, airporttaxis-uk, National Express page: about 168 miles, about 3 h, pickup points (city centre, station, Meadowhall), fares "from £210" (fixed fare), coach alternative.
- **Scores:** I 7, U 5, D 6, L 5, T 6.
- **ADD:** RT-1 table (about 168 miles; about 2 h 30 to 3 h 30; Terminals 2, 3, 4 and 5; £290 / V-Class £450 / minibus £340 **CONFIRM** vehicle prices). RT-5 line (3 h 30 notice). Terminal line: "Not sure which terminal? Check your booking or airline; tell us when you book." Do not name airline-terminal pairs (they change; BA moved terminals in 2026 per Heathrow).
- **CUT/MERGE:** RT-3, RT-4.

### 13. sheffield-to-east-midlands-airport-transfers.html (29/50)
- **Target:** "sheffield to east midlands airport" (45, pos 17.9), "airport transfer sheffield to east midlands airport" (24, pos 22). Page 133 imps, pos 15.
- **Top results:** East Midlands Airport's own Sheffield page (54 miles, bus about 2 h 30), Uber (about 1.1 h, avg £75), Holiday Extras (about 1 h 5).
- **Scores:** I 7, U 5, D 6, L 5, T 6.
- **ADD:** RT-1 table (about 54 miles; about 50 min to 1 h 20; one terminal; £105 / £165 / £140). RT-5 (90 minutes). Add feeder line "Also from Chesterfield, Rotherham and Barnsley" linking those pages (Chesterfield uses EMA as top airport).
- **CUT/MERGE:** "one of the most straightforward routes from Sheffield, near-direct motorway journey with minimal complexity" (filler). Note on page says "junction 23A": EMA is commonly signed at J23A; **CONFIRM** with a driver.

### 14. mercedes-vclass-hire-sheffield.html (26/50)
- **Target:** "v class hire" (45, pos 24.7), "hire v class" (24, pos 45), "mercedes hire sheffield" (26, pos 10). Page 136 imps, pos 25. About 75 V-Class query imps.
- **Top results:** Enterprise (self-drive V-Class, 30+ age), AnythingForHire (chauffeured V-Class, listings), a Heathrow/Gatwick firm (£75 an hour). The result set mixes self-drive and chauffeur intent, so our page must say "with a chauffeur" in the first line.
- **Scores:** I 6, U 6, D 5, L 4, T 5.
- **ADD**
  - First line: "Mercedes V-Class with a chauffeur. Not self-drive." (one line).
  - Spec row: 7 passengers, 7 suitcases, 4 hand carry; child seats £10 each.
  - Mini table "Sample V-Class fares from Sheffield": Manchester £165, Birmingham £215, Heathrow £450, Gatwick £550 (from route-page FAQs) **CONFIRM**.
  - FAQ "Can I hire the V-Class by the hour or day?" **CONFIRM answer**.
  - Link row: airport hub, minibus, corporate.
- **CUT/MERGE (banned/hype):** H2 "The Ultimate Executive MPV", "definitive", "luxurious", "first-class travel experience". The second paragraph repeats the minibus page's structure (D5).

### 15. gallery.html (20/50)
- **Target:** "executive car hire sheffield" (106, pos 15.7; title already matches). Page 167 imps, pos 40.
- **Top results:** fleet pages with spec per vehicle and names.
- **Scores:** I 5, U 6, D 2, L 3, T 4.
- **Problem:** the image grid is built in the browser (alt values are template code); the crawlable text is a heading and "No images found." Search engines see no content.
- **ADD**
  - Static fleet table in HTML: Vehicle | Passengers | Suitcases | Hand carry: Executive (Mercedes E-Class or similar) 4/2/2; V-Class 7/7/4; 8-seat minibus (Vito) 8/8/3; Rolls-Royce Ghost or similar 3/2/2.
  - One line: "All vehicles come with a chauffeur (not self-drive)".
  - Real `<img>` tags with descriptive alt text and captions (e.g. "Mercedes V-Class, Sheffield").
  - Links per vehicle to V-Class, minibus, prom/wedding pages and booking.

### 16. minibus-hire-sheffield.html (26/50)
- **Target:** "airport minibus hire sheffield" (31, pos 37), "minibus hire sheffield with driver" (11, pos 18), "minibus hire with driver sheffield" (8), "8 seater minibus hire sheffield" (7, pos 9.6). Page 119 imps, pos 28. About 97 query imps.
- **Top results:** The Coach Company (8 to 24 seats, vetted driver, custom quotes, no table), AnythingForHire, directories.
- **Scores:** I 6, U 6, D 5, L 4, T 5.
- **ADD**
  - Table "Minibus fares from Sheffield (8 passengers)": Manchester, Leeds Bradford, East Midlands £140; Birmingham £190; Liverpool £210; Luton, Newcastle £295; Stansted £330; Heathrow £340; Gatwick £420 (from route pages) **CONFIRM**.
  - "Group size" line: seats 8; "For larger groups, call us" **CONFIRM** whether larger groups can be arranged.
  - FAQ "Can I hire the minibus by the hour?" **CONFIRM**.
- **CUT/MERGE:** the long paragraph 3 list of 7 uses duplicates FAQ "Is the minibus available for events". Keep the list, delete the FAQ. Remove "perfect vehicle" (filler).

### 17. sheffield-to-birmingham-airport-transfers.html (28/50)
- **Target:** "airport transfer sheffield to birmingham airport" (24, pos 15.5), "sheffield to birmingham airport" (4, pos 13.5). Page 109 imps, pos 16.5.
- **Scores:** I 7, U 5, D 5, L 5, T 6.
- **Defect:** route text says "approximately 1 hour 20 minutes to 1 hour 45 minutes"; FAQ says "between 1 hour 30 minutes and 2 hours 15 minutes". Show one range. **CONFIRM** which with a driver (I could not verify).
- **ADD:** RT-1 (one terminal; £150 / £215 / £190), RT-5 (2 hours notice). Add "Also from Chesterfield" link (Chesterfield lists Birmingham as a top airport).
- **CUT:** "Birmingham Airport is a popular choice for Sheffield passengers travelling to long-haul destinations" (unsupported).

### 18. barnsley-airport-transfers.html (30/50)
- **Target:** "executive chauffeur hire barnsley" (22, pos 25), "executive chauffeurs barnsley" (14), "airport transfers barnsley" (10, pos 77), "airport shuttle runs barnsley" (8), "chauffeur hire barnsley" (7). 84 imps, pos 32.
- **Top results:** Veezu (executive tier and chauffeur tier), MCR Exec, aggregators.
- **Scores:** I 7, U 7, D 5, L 5, T 6.
- **ADD:** same airport table as Rotherham (fares **CONFIRM**). H2 "Executive chauffeur hire in Barnsley" one line with links to executive and corporate pages (two of the top queries are chauffeur hire, not airports). Line "Barnsley to Manchester and Leeds Bradford: times about" only after confirmation.
- **CUT/MERGE:** FAQs "Do you collect from Penistone?" and "Can you pick up from Royston or Cudworth?" restate the area line. FAQ "Are your drivers licensed" repeats D1 trust block, keep one place.

### 19. open-account.html (31/50)
- **Target:** "business taxi account" (1), "airport taxi company with corporate accounts and monthly invoicing?" (1, pos 1), "corporate travel accounts" (5, pos 32). Page 75 imps, pos 16.
- **Top results:** Wheely, Blacklane, iChauffeur business pages (multiple users, reporting, spend controls, account manager, invoicing).
- **Scores:** I 7, U 7, D 6, L 5, T 6.
- **ADD:** "Who it suits" 3 bullets (assistants booking for visitors, regular airport runs, site and project travel) **CONFIRM** it matches reality; FAQ "Is there a minimum spend or payment term?" **CONFIRM**; link to corporate-travel and airport hub.
- **CUT/MERGE:** the page repeats the home strip and corporate page text ("priority booking, monthly invoicing, VAT receipts, single point of contact"). Keep the full version here only.

### 20. sheffield-to-luton-airport-transfers.html (28/50)
- **Target:** "sheffield to luton airport" (12, pos 17.4), "sheffield to london luton airport" (5, pos 18.6), "sheffield to luton" (5, pos 37). Page 70 imps, pos 19.
- **Scores:** I 7, U 5, D 6, L 5, T 6.
- **ADD:** RT-1 (one terminal; £255 / £405 / £295), RT-5 (3 h 30 notice). Name "London Luton Airport" in the subhead because people search it.
- **CUT:** "popular choice for budget airline passengers" (unsupported). Check "adjacent to junction 10": Luton is commonly signed from M1 J10 and J10A; **CONFIRM** wording with a driver.

### 21. sheffield-to-gatwick-airport-transfers.html (29/50)
- **Target:** "sheffield to gatwick" (3, pos 27). Page 54 imps, pos 30.
- **Scores:** I 7, U 5, D 6, L 5, T 6.
- **ADD:** RT-1 (North and South terminals; £350 / £550 / £420), RT-5 (3 h 30 notice). "Not sure which terminal? Check your airline or booking" (do not name airlines).
- **CUT:** "substantial travel buffers" and "live traffic monitoring" sentence (D9).
- **CONFIRM:** deposit line for very long journeys (T&C 3.8).

### 22. sheffield-to-stansted-airport-transfers.html (28/50)
- **Target:** "sheffield to stansted airport" (4, pos 23), "minibus taxi to stansted airport" (1). Page 44 imps, pos 34.
- **Scores:** I 7, U 5, D 6, L 5, T 6.
- **ADD:** RT-1 (one terminal building; £280 / £450 / £330), RT-5.
- **CUT/CONFIRM:** "M1 southbound, joining the M11" is unclear (Stansted is usually reached via the A14/A1(M) or M25 side); ask a driver, or drop road names. The sentence "Stansted is a single-terminal airport which simplifies the arrivals collection process" is fine but move to the table.

### 23. event-chauffeur-sheffield.html (25/50)
- **Target:** "events transfers" (2), "event transfers" (2), "corporate events transportation" (1), "what are the top-rated private event transportation services?" (4, pos 2.3). Page 22 imps, pos 30.
- **Top results:** Sentura event page (race-day and sporting events), directories.
- **Scores:** I 5, U 6, D 6, L 4, T 4.
- **ADD:** replace the 5 paragraph blocks with one table: Event | Vehicle | Note (Festival: minibus or V-Class; Football: executive or V-Class; Arena concert: V-Class; Racecourse; Black-tie dinner: Executive or Rolls-Royce). Keep the Sheffield-local examples that are verifiably true: Utilita Arena Sheffield, Bramall Lane, Hillsborough, Doncaster Racecourse.
- **CUT/MERGE:** 990 words is the longest content page and the directors reject long copy. Delete the second intro paragraph, the "Why Book" 4-box block (restates price and 24/7, already in the strapline), and FAQs 1 to 4 (collapse to one "Which events do you cover?" with a short list). Remove "Wimbledon to Silverstone", "Glastonbury", "Cheltenham Festival", "Royal Ascot" and "all major UK racecourses" unless directors confirm they are served **CONFIRM** (not in the allowed facts).
- **CONFIRM:** waiting charges on return event legs (the free hour is for airport landings only).

### 24. sheffield-to-leeds-bradford-airport-transfers.html (29/50)
- **Target:** "airport transfer sheffield to leeds bradford airport" (4, pos 7.8), "taxi sheffield to leeds bradford airport" (1, pos 1). Page 21 imps, pos 8.7 (best of all routes).
- **Top results:** Transfeero (about 70 km, about 1 h 06, from £169 for the reverse), airport "by taxi" page (official taxi partner), Twelve Transfers.
- **Scores:** I 7, U 5, D 6, L 5, T 6.
- **ADD:** RT-1 (one terminal; £105 / £165 / £140), RT-5 (90 minutes). Add feeder line "Also from Doncaster and Barnsley" (both town pages list it).
- **CONFIRM:** "M1 northbound, joining the M621 and A647 corridor" looks off for LBA (usually via Leeds, the ring road and A658); ask a driver or drop road names.

### 25. sheffield-to-newcastle-airport-transfers.html (27/50)
- **Target:** "taxi from sheffield to newcastle airport" no data; page 18 imps, pos 39.
- **Scores:** I 6, U 5, D 5, L 5, T 6.
- **ADD:** RT-1 (about 130 miles; about 2 h to 2 h 45, in line with road sources; one terminal; £255 / £405 / £295), RT-5 ("any other airport" rule, link to policy).
- **CUT:** "well served by the A1(M) making it a straightforward long-distance transfer" (filler).

### 26. sheffield-to-liverpool-airport-transfers.html (28/50)
- **Target:** no queries or impressions in the data (page absent from Pages.csv). It is the only one of the 10 with zero data.
- **Scores:** I 6, U 5, D 6, L 5, T 6.
- **ADD:** RT-1 (one terminal; £170 / £235 / £210), RT-5. Use the name searchers use ("Liverpool Airport") in the first sentence, and "John Lennon" in the table row.
- **CUT:** the two "Liverpool John Lennon Airport" mentions in headings are fine; trim "compact, single-terminal airport south of the city" into the table.
- **Check:** whether the page is in the sitemap and linked (zero impressions suggests it may not be indexed yet).

### 27. cancellation-policy.html (33/50)
- **Target:** "cancellation policy" brand/legal; 13 imps, pos 7.6. Clear table, headings.
- **ADD:** anchors on each H2 (`id="airport-pickups"` etc.), a one-line summary at the top ("More than 24 hours before pick-up: no charge"), and "Last updated: August 2026" is already there (keep). Links in from route pages (RT-4/RT-6) and booking.
- **CUT:** none (legal text; do not edit without a director/solicitor).
- **Note:** Section 10 of the T&Cs repeats this policy word for word, and clauses 4.4 to 4.6 repeat "Airport Pickups". Two copies can drift apart. Directors/solicitor should decide on one source of truth (policy page linked from the T&Cs).

### 28. privacy-policy.html (30/50)
- 10 imps, pos 5.9. **ADD:** contents list linking to the 12 sections; contact link to the office email. No other content changes needed.

### 29. terms-and-conditions.html (30/50)
- 4 imps, pos 3. **ADD:** contents list for the 21 sections (3,690 words) and anchors for 4 (Airport Transfers), 6 (Child Seats), 10 (Cancellations). Wording inconsistencies to check: T&C 6.2 says child seat availability "cannot always be guaranteed", while pages say "Yes, on request" (acceptable) and "£10 per seat" (price is not in the T&Cs): **CONFIRM** adding £10 to 6.1.

---

## 4. Cross-site near-duplicate blocks and how to rewrite each

| ID | Block | Where (count) | Rewrite approach |
|----|-------|---------------|------------------|
| D1 | "Why choose Central Executive Transfers": 4 cards (Council licensed / Fixed prices / 24/7 / Mercedes executive fleet "all kept spotless") | 22 of 29 pages, identical | Keep once on home and once on the hub. On route/town/service pages replace with one trust line under the hero ("Enhanced DBS-checked drivers, licensed by Sheffield City Council") that is already in the hero chips. Delete "all kept spotless" (hype). |
| D2 | "Areas We Cover for X Airport Transfers": two paragraphs, only the airport name changes ("Whether you are based in the city centre or a surrounding town, we arrange your executive airport transfer") | 10 route pages | Delete. Use RT-3: one line plus 4 town links. |
| D3 | Route FAQ boilerplate: early morning (20 pages), vehicles available (22), meet at arrivals (18), outside city centre (20) | 10 route pages plus others | RT-4: replace with delayed flight, waiting charge, child seat/VAT. Keep one "vehicles" answer only in the fleet or table. |
| D4 | "Our fleet" 4 vehicle cards | 22 pages | Keep on home, hub, V-Class, minibus, gallery. On route and town pages replace with the RT-1 fare row (Executive, V-Class, minibus). Saves about 80 words per page and removes the link to booking x4. |
| D5 | Service-page intro sentence: "Central Executive Transfers provides professional [X] across Sheffield and South Yorkshire... Rotherham, Barnsley, Doncaster and Chesterfield... All prices are fixed... Available 24 hours a day, 7 days a week." | executive, V-Class, minibus, long-distance, prom, corporate, event (7 pages) | Open each with that page's differentiator in one line (V-Class: 7 passengers, 7 suitcases; minibus: 8 passengers; prom: Rolls-Royce Ghost; long-distance: fixed price to any UK address). Move area/24-7 to the strapline once. |
| D6 | Town pages (Rotherham, Doncaster, Barnsley, Chesterfield): same skeleton ("Book airport transfers from X with... Enter your postcode... Popular airports... Also Heathrow, Gatwick, Stansted, Luton, Birmingham, Liverpool and Newcastle... 4 FAQs where 2 restate the area list") | 4 pages | Keep the genuinely local lines (postcode lists, town names). Replace generic sentence with the "Popular airports from X" table (time and fare, once confirmed). Replace the two area FAQs with price and waiting FAQs. |
| D7 | "Also Heathrow, Gatwick, Stansted, Luton, Birmingham, Liverpool and Newcastle. See all airport fares." (and Chesterfield lists Birmingham twice) | 4 town pages | Chesterfield: remove Birmingham from the "also" line (already in its top three). Link text "All airport fares from Sheffield". |
| D8 | Business account pitch: home strip, corporate page paragraph 3, open-account body | 3 pages | Home: one line plus button. Corporate: 4-bullet "how it works" plus link. Open-account: full detail. |
| D9 | "live traffic monitoring" / "plans every transfer with substantial traffic buffers" sentence | 10 route pages | Delete (unverifiable, identical). |
| D10 | H1 pattern "X Airport Transfers Fixed Price, Every Time" | 10 route pages | RT-7. |
| D11 | Waiting-charge sentence (1 hour free, then £20/£30) | hub, Rotherham, Doncaster FAQ | Keep, but link to one place (booking extras table) and shorten to "1 hour free after landing, then £20 an hour (£30 larger vehicles)". |
| D12 | Footer blurb and footer link lists (3 groups) | all 29 | Fine as site-wide. Only fix the address question (CONFIRM). |

---

## 5. New pages worth creating (backed by the data)

The data supports two pages. I looked at the rest of the query list and rejected the others.

| # | Page | Query cluster | Impressions | Why |
|---|------|---------------|-------------|-----|
| N1 | **Airports near Sheffield** (e.g. /airports-near-sheffield) | sheffield airport taxi 47 (pos 13.7), sheffield airport transfers 39 (pos 10.4), doncaster airport taxi 36 (pos 43), sheffield airport taxis 29 (pos 11.2), van hire doncaster airport 26, airport transfer sheffield to doncaster airport 22, sheffield airport transfer 12, old sheffield airport 9 (pos 4.2), airport sheffield 6, sheffield airport services 5 | about 274 | Searchers for "Sheffield airport" mostly mean the old Robin Hood / Doncaster Sheffield airport. We answer only with one FAQ on the hub. One short page: status of Doncaster Sheffield (closed to passengers for now, reopening planned in a few years), a table of Manchester / Leeds Bradford / East Midlands with about drive time and from price, links to the three route pages. Under 250 words. Link it from the hub FAQ and the Doncaster FAQ. |
| N2 | **Executive travel Sheffield** (guests and assistants), only if directors want it; otherwise add as a section on corporate-travel | executive travel sheffield 136 (pos 45), sheffield executive travel 118 (pos 48), executive travel assistance 37, business executive travel 35, executive travel coordinator 25, executive travel services 24, executive travel support 7, plus "can i arrange reliable corporate car services for visiting executives?" (5, pos 1.4) | about 380 for the Sheffield/assistance part (the full "executive travel" cluster is 656, but "agencies/agents" queries (about 180) want travel agents and will not convert) | Cluster is not served by any page and sits at pos 45 or worse. Content: how an assistant books for a visiting executive (online or phone, name board, flight tracked, invoice to the company), 4 bullets, link to open-account. Cannibalisation risk with corporate-travel is real; if the directors prefer, make this a section there and retitle. |

**Considered and rejected**
- "Luxury/premium airport transfers sheffield" (about 216 imps across 40 queries): banned words in the brief; the hub already carries "executive airport transfers" (281 imps).
- "Doncaster to Manchester airport" (14), "Chesterfield to Sheffield taxi" (9), "Worksop" (no data): too small.
- "Rolls-Royce chauffeur hire Sheffield": only 1 impression for "rolls royce"; the prom page already has the section.
- "Airport minibus transfers Sheffield" (97): minibus page exists; fix it instead.
- "Executive taxi sheffield" (about 85): "taxi" wording is out of scope per brief ("no taxi changes").
- "Sheffield to London / Heathrow" is already covered by route and long-distance pages (about 35 imps).

---

## 6. Items needing director confirmation

1. Footer registered office "32 Eyre Street, Sheffield S1 4QZ" on all pages versus the "no street address anywhere" rule (company website disclosure rules normally require the registered office).
2. Showing minibus and V-Class fares on the hub, V-Class and minibus pages (they exist on route pages but are not in the brief fact list).
3. Fares and sample times from Doncaster, Rotherham, Barnsley and Chesterfield (Sheffield fares are the only ones in the brief).
4. Covered towns: Worksop is on 9 route pages and the prom page; Wakefield is on the Manchester page (remove).
5. Whether hourly or day chauffeur hire is offered (V-Class, minibus, executive, prom pages).
6. Long distance: any "from" prices, Scotland coverage, Edinburgh and Glasgow times, deposit wording.
7. Event page: which festivals, racecourses, stadiums are really served; waiting charges on event returns.
8. Restating the cancellation policy (24-hour rule, airport notice times) on route and hub pages.
9. Wedding and prom: waiting time at venue, decoration, deposit for Rolls-Royce.
10. Business accounts: credit/payment terms, minimum spend, assistant booking for others.
11. Birmingham drive time (1 h 20 to 1 h 45 or 1 h 30 to 2 h 15); route road names for Stansted and Leeds Bradford; "J23A" and "J10" wording.
12. VIP: the brief bans it, but the retired VIP page had 250 impressions at pos 33. Decision needed on one neutral replacement.
13. Sheffield pickup-area list (Dore, Totley, Fulwood, Ecclesall, Ranmoor, Broomhill, Whirlow, Hillsborough, Stocksbridge) and railway-station collections.
14. Adding "£10 each" child seat price into T&C clause 6.1.

## 7. Defects seen while reading (outside the content brief)

- **Banned words still in visible copy:** "Ultimate", "definitive", "luxurious" (V-Class page); "immaculate", "impeccable", "prestigious", "unforgettable" (prom page); "VIP" (executive page, 2 places). Customer review quotes on the home page contain "Immaculate luxury car" and "prestige", which are quotes and can stay.
- **Wakefield** on the Manchester page (not a covered town in the brief).
- **Search Console shows staging.centralexecutivetransfers.co.uk pages** (home 17 imps, /widget/book 9, /my-account 1) and a query "command center client portal" (12 imps). Staging should be noindex. Not touched here.
- **www vs non-www** home pages split (see index).
- **Liverpool** has no impressions at all; check it is in the sitemap and internally linked.
