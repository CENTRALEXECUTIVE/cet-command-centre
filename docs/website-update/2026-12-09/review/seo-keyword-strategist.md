# SEO keyword strategist review: updated/ pages

Reviewer: keyword strategist (read-only). No page was edited. Local files only; no website fetched.

Inputs read:
- `docs/growth/seo/revamp-2026-12/05-keywords-and-content-plan.md`, `04-titles-and-descriptions.md`
- `docs/growth/seo/revamp-2026-12/data/Queries.csv` (site-wide queries, 1 Nov to 4 Dec 2026), `Pages.csv` (per page)
- `docs/website-update/2026-12-09/updated/*.html` (titles, meta descriptions, H1, H2, first paragraph, FAQ JSON-LD)
- `docs/website-update/2026-12-09/files/htaccess-redirects.txt`, `files/sitemap.xml`

Caveats:
- Queries.csv is not broken down by page, so each query is mapped to a page by intent. Page-level impressions come from Pages.csv.
- The export is small. Positions on queries with fewer than 10 impressions are noisy.
- Prices checked against the brief match the pages: Manchester, East Midlands, Heathrow, Gatwick, Stansted, Luton, Newcastle, Birmingham, Liverpool.
- Titles checked: no duplicate `<title>` values across the 29 updated pages. The titles and meta descriptions I measured are 52 to 60 characters (titles) and 141 to 154 characters (descriptions).

## Numbered findings (most important first)

1. **BLOCKER. Homepage and executive page compete for "chauffeur service sheffield" (203 imp, pos 7.5) and "sheffield chauffeur service" (132 imp).**
   - Page: `/` (`index.html`) and `/executive-chauffeur-sheffield`.
   - Problem: the homepage title is `<title>Sheffield Chauffeur Service and Airport Transfers | CET</title>` and its H1 is "Sheffield Chauffeur & Airport Transfers". The executive page title is "Chauffeur Service Sheffield | Executive Chauffeur Hire | CET". The plan said the homepage should keep the brand and airport angle, not the exact phrase.
   - Fix: homepage `<title>Central Executive Transfers | Licensed, Fixed Prices</title>`. H1: "Executive Transfers in Sheffield". Meta: "Licensed Sheffield executive transfers and chauffeurs. Fixed-price airport transfers, flight tracking and meet and greet, 24/7. Get your price online."

2. **BLOCKER. Executive page H1 does not contain its primary term.**
   - Page: `/executive-chauffeur-sheffield`.
   - Problem: H1 is "Executive Chauffeur Sheffield Professional, Licensed, Discreet". The target "chauffeur service sheffield" (203 imp) is not in the H1.
   - Fix: H1 "Chauffeur Service Sheffield". Keep the existing line "Professional, licensed, discreet" as the sub-line under it.

3. **BLOCKER. Gallery title takes the executive page's target "executive car hire sheffield" (106 imp, pos 15.7).**
   - Page: `/gallery`.
   - Problem: `<title>Executive Car Hire Sheffield | Our Luxury Fleet | CET</title>`.
   - Fix: `<title>Our Fleet | Mercedes E-Class, V-Class and Rolls-Royce | CET</title>`. Use "executive car hire" once on the executive page instead (item 11).

4. **BLOCKER. Airport taxi queries have no visible home after the 301.**
   - Page: `/airport-transfers-sheffield` (receives `/airport-transfer-company-sheffield`, 219 imp).
   - Problem: "airport taxi sheffield" (179 imp, pos 14), "sheffield airport taxi" (47), "airport taxis sheffield" (35), "sheffield airport taxis" (29), "airport taxis from sheffield" (51) total about 340 impressions. The hub has the word "taxi" only in the meta keywords tag. The visible H2 is "Airport Transfers from Sheffield".
   - Fix: change the H2 to "Airport Taxis and Executive Airport Transfers from Sheffield". This also covers "executive airport transfers" (281 imp, pos 21) and "luxury airport transfers sheffield" (50 imp).

5. **BLOCKER. VIP queries are redirected to a page that never uses "VIP".**
   - Page: `/executive-chauffeur-sheffield` (receives `/vip-chauffeur-sheffield`, 250 imp, pos 33).
   - Problem: the word "VIP" appears on the homepage and gallery only, not on this page. Queries include "vip transportation" (7 imp, pos 30) and "executive vip transport" (6 imp).
   - Fix: add one FAQ, and add it to the FAQPage JSON-LD so the schema matches the visible text. Q: "Do you offer a VIP chauffeur service?" A: "Yes. Discreet, experienced chauffeurs and our Rolls-Royce for VIP travel, with fixed prices agreed at booking."

6. **BLOCKER. Corporate chauffeur queries are redirected to a page that never says "corporate chauffeur".**
   - Page: `/corporate-travel-sheffield` (receives `/corporate-chauffeur-sheffield`, 189 imp, pos 43).
   - Problem: the phrase "corporate chauffeur" appears 0 times on this page (only on the gallery). Queries include "corporate chauffeur services" (7 imp), "corporate chauffeur service" (4), "corporate chauffeur" (3).
   - Fix: keep the current title (it is the plan's winner for "corporate travel sheffield", pos 4.9). Rename the H2 "Sheffield Corporate Travel Services" to "Corporate Chauffeur Service in Sheffield", and add one sentence at the start of the first paragraph: "Our corporate chauffeur service covers airport transfers, client meetings and events."

7. **BLOCKER (SEO, outside the updated pages). Staging is indexed by Google.**
   - Host: `staging.centralexecutivetransfers.co.uk`.
   - Problem: Pages.csv shows staging `/` (17 imp), `/widget/book` (9), `/my-account` (1). Query "command center client portal" (12 imp, pos 14) is a staging leak.
   - Fix: send `X-Robots-Tag: noindex` from the staging host, or put it behind basic auth. This is a Command Centre staging change, not a public-page change. Director decision needed per the plan.

8. **SHOULD. Booking page competes with the hub for "airport transfer sheffield" (119 imp, 0 clicks).**
   - Page: `/booking`.
   - Problem: `<title>Book an Airport Transfer Sheffield | Instant Price | CET</title>`. H1 is "Reserve your driver".
   - Fix: title `Book Your Executive Transfer | Instant Fixed Price | CET`. H1 "Book your executive transfer". This also serves "executive transfer quote" (99 imp, pos 32) and "executive transfers" (63 imp).

9. **SHOULD. Open-account and corporate-travel compete for "corporate travel".**
   - Page: `/open-account`.
   - Problem: H1 is "Open a business account Corporate travel, invoiced monthly." The phrase "corporate travel" is the target of `/corporate-travel-sheffield` (pos 4.9).
   - Fix: H1 "Open a business account". Sub-line "Invoiced monthly, with VAT invoices."

10. **SHOULD. Brief breach and keyword weakness: "premier" on the homepage.**
    - Page: `/` (`index.html`).
    - Problem: first paragraph reads "Sheffield's premier executive chauffeur service — fixed-price airport transfers...". The brief bans "premier" and em dashes.
    - Fix: "Sheffield's executive chauffeur service: fixed-price airport transfers, corporate travel and luxury chauffeur hire."

11. **SHOULD. Brief breach on the executive page H2, and the H2 misses its own term.**
    - Page: `/executive-chauffeur-sheffield`.
    - Problem: H2 "Sheffield's Premier Executive Chauffeur Service". "Premier" is banned.
    - Fix: H2 "Executive Chauffeur Service in Sheffield" (target "executive chauffeur service", 15 imp). Add one short line under it: "Executive car hire with a licensed chauffeur, for airports, meetings and events."

12. **SHOULD. Doncaster page has no chauffeur wording, but about 200 impressions are chauffeur queries.**
    - Page: `/doncaster-airport-transfers`. Pages.csv: 447 imp at pos 31.
    - Problem: title "Airport Transfers Doncaster | Fixed Price Chauffeur | CET", H1 "Doncaster Airport Transfers Fixed Price, Every Time". The queries "doncaster chauffeur service" (38 imp, pos 11.7), "executive chauffeur hire doncaster" (43), "executive chauffeurs doncaster" (39), "chauffeur hire doncaster" (29), "chauffeurs doncaster" (24), "chauffeur services doncaster" (34) have no matching wording.
    - Fix: title `Doncaster Chauffeur Service and Airport Transfers | CET`. H1 "Doncaster Chauffeur Service and Airport Transfers". Add H2 "Executive Chauffeur Hire in Doncaster".

13. **SHOULD. Barnsley page: chauffeur queries not covered.**
    - Page: `/barnsley-airport-transfers`. Queries: "executive chauffeur hire barnsley" (22 imp), "executive chauffeurs barnsley" (14), "chauffeur hire barnsley" (7).
    - Fix: title `Barnsley Chauffeur Hire and Airport Transfers | CET`. H1 "Barnsley Chauffeur Hire and Airport Transfers".

14. **SHOULD. Chesterfield page: chauffeur queries not covered.**
    - Page: `/chesterfield-airport-transfers`. Queries: "chesterfield chauffeur service" (29 imp, pos 17.8), "chauffeur service chesterfield" (21 imp, pos 26.9). Page has 214 imp at pos 33.
    - Fix: title `Chesterfield Chauffeur Service and Airport Transfers | CET`. H1 to match.

15. **SHOULD. Town pages are near-duplicates, so they compete with each other.**
    - Pages: `/rotherham-airport-transfers`, `/barnsley-airport-transfers`, `/doncaster-airport-transfers`, `/chesterfield-airport-transfers`.
    - Problem: word-level similarity is 76 to 77% between any two town pages, and about 75% between each town page and the hub. Only the town name changes.
    - Fix: give each town one unique H2 and two lines using the areas named in that page's own FAQ. Doncaster: "Bawtry and Thorne". Rotherham: "Swinton, Wath, Dinnington and Maltby". Barnsley and Chesterfield: use their own FAQ areas.

16. **SHOULD. Manchester route: no "taxi", singular title, and no price in the title.**
    - Page: `/sheffield-to-manchester-airport-transfers`.
    - Problem: title "Sheffield to Manchester Airport Transfer | Fixed Price | CET". Queries "sheffield to manchester airport taxi" (17 imp, pos 42), "airport transfers sheffield to manchester" (44 imp, pos 26), "sheffield to manchester airport taxi price" (family about 90 imp). Price "Executive Saloon £105" is only in the FAQ.
    - Fix: title `Sheffield to Manchester Airport Taxi | From £105 | CET`. The £105 is the Executive Saloon fare shown on the page and matches the brief.

17. **SHOULD. Retired pages need their 301s live with the new pages.**
    - File: `files/htaccess-redirects.txt`.
    - Problem: the three 301s carry about 660 impressions in total (219 + 250 + 189). If the new pages go live without the redirects, those URLs return 404.
    - Fix: upload the redirect rules in the same release, above the Laravel rewrite block, as the file says.

18. **SHOULD. Hub FAQ answers a question people search, but the question is worded differently.**
    - Page: `/airport-transfers-sheffield`. FAQ currently reads "Is Doncaster Sheffield Airport open to passengers?"
    - Queries: "old sheffield airport" (9 imp, pos 4.2), "is there an airport in sheffield" (4 imp), "sheffield closest airport" (3 imp, pos 2.7).
    - Fix: add as the first FAQ, "Is there an airport in Sheffield?" Answer: "Doncaster Sheffield Airport is closed to passengers for now, with plans to reopen in a few years. Doncaster travellers mostly use Leeds Bradford, East Midlands or Manchester." Confirm the wording with the directors before publishing.

19. **NICE. Route and town H1 repeats the same tagline on every page.**
    - Pages: all 10 `sheffield-to-*` routes and 4 town pages.
    - Problem: H1 ends "Fixed Price, Every Time". The phrase is slogan-like and repeats the template.
    - Fix: drop the tagline. Example H1: "Sheffield to Heathrow Airport Transfers".

20. **NICE. Route meta descriptions lack the "from" price that searchers look for.**
    - Pages: `/sheffield-to-east-midlands-airport-transfers`, `/sheffield-to-heathrow-airport-transfers`, `/sheffield-to-gatwick-airport-transfers`, `/sheffield-to-stansted-airport-transfers`, `/sheffield-to-luton-airport-transfers`, `/sheffield-to-birmingham-airport-transfers`, `/sheffield-to-liverpool-airport-transfers`, `/sheffield-to-newcastle-airport-transfers`.
    - Fix: add the executive fare the page already shows, for example East Midlands "from £105", Heathrow "from £290", Gatwick "from £350", Stansted "from £280", Luton "from £255", Birmingham "from £150", Liverpool "from £170", Newcastle "from £255". Use the Executive Saloon figure only. Leeds Bradford is not in the brief; use the figure the page already shows.

21. **NICE. Minibus page misses "airport minibus hire" and "minibus hire with driver".**
    - Page: `/minibus-hire-sheffield`. Queries: "airport minibus hire sheffield" (31 imp, pos 37), "minibus hire sheffield with driver" (11 imp).
    - Fix: add H2 "Airport Minibus Hire in Sheffield, With Driver".

22. **NICE. "Executive travel" queries have no page section.**
    - Queries: "executive travel sheffield" (136 imp, pos 45), "sheffield executive travel" (118 imp, pos 48).
    - Fix: add an H2 to `/executive-chauffeur-sheffield`: "Executive Travel in Sheffield". One sentence under it, using "executive travel" once. Do not repeat the phrase.

23. **NICE. London queries are answered only by airport pages.**
    - Queries: "sheffield to london heathrow" (6 imp), "sheffield to london luton airport" (5 imp).
    - Fix: no new page needed now. Add the H2 "Sheffield to London Chauffeur" to `/long-distance-chauffeur-sheffield`, which already has the FAQ "Can you take me from Sheffield to London?".

24. **NICE. Over-use of "airport transfer" on hub and town pages.**
    - Pages: `/airport-transfers-sheffield` and the four town pages.
    - Problem: "airport transfer" appears 10 times in about 590 words (about 1.7% of words). It is above the 0.5 to 1.5% guide. Fixes 12 to 15 will remove some of it naturally.
    - Fix: keep it in the H1, the first paragraph and one H2. Replace repeated body uses with "transfers", "pick-up" or the airport name.

25. **NICE. Meta keywords tags remain on 25 pages.**
    - Problem: `<meta name="keywords" ...>` lists 5 to 10 phrases, for example Doncaster: "Doncaster airport transfers, airport taxi Doncaster, Doncaster Manchester Airport transfer...". Google ignores the tag, but it reads as stuffing.
    - Fix: delete the tag from all pages.

26. **NICE. Chauffeur service near me (160 imp, pos 6.2, 4 clicks) is a Google Business Profile task, not a page fix.**
    - Fix: check the profile's primary category and business description use "chauffeur service" and "Sheffield". The homepage already has "Sheffield" in its H1 and meta.

## Cannibalisation summary

| Term family | Pages that compete | Resolve with |
|---|---|---|
| chauffeur service sheffield | `/`, `/executive-chauffeur-sheffield` | Item 1 and 2 |
| executive car hire sheffield | `/gallery`, `/executive-chauffeur-sheffield` | Item 3 |
| airport transfer sheffield | `/booking`, `/airport-transfers-sheffield` | Item 8 |
| corporate travel | `/open-account`, `/corporate-travel-sheffield` | Item 9 |
| Doncaster, Barnsley, Chesterfield | the four town pages (near-duplicates) | Item 15 |

## Top queries with no page covering them

- "executive travel sheffield" (136 imp) and "sheffield executive travel" (118): item 22.
- "vip transportation" and VIP family: item 5.
- "corporate chauffeur services" and corporate chauffeur family: item 6.
- "old sheffield airport" (9) and "is there an airport in sheffield" (4): item 18.
- "sheffield to london heathrow" (6) and "sheffield to london luton airport" (5): item 23.
- "airport minibus hire sheffield" (31): item 21.
- "executive transfer quote" (99): item 8 (booking page).

## Items that are fine (not listed as issues)

- Route titles and H1s for the 10 airport routes contain the airport and "Sheffield to".
- Town title pattern is unique across pages (no duplicate `<title>` values).
- Meta descriptions on the pages measured are 141 to 154 characters.
- The FAQ JSON-LD on the route pages matches the visible questions.
- Prices on route pages match the brief.
- Rotherham page (355 imp, pos 14) is the strongest local page. Keep its structure as the model.

## Not reviewed

- Copy claims, DBS and licensing statements, and the "Rated 5 by over 100 customers" block were not checked against the brief for facts. This is outside the keyword remit.
- The live site (`public_html`) was not read or changed.
