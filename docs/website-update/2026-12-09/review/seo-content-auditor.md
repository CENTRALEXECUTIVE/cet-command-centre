# SEO content audit: visible copy that changed (original/ vs updated/)

Scope: intros, FAQs, fare lists, homepage headline/lead, feature boxes, footers, titles/metas, checked against BRIEF.md and the T&Cs. Local files only. Pages are named by file. "All 22" means every airport/service/area page that carries the shared "Why choose" block.

Scorecard (updated pages):

| Category | Score | Main issue |
|---|---|---|
| Content depth | 7/10 | Area pages and airport hub lost the full airport list and price lines; free waiting is on only 4 pages |
| E-E-A-T signals | 6/10 | DBS/licence is consistent and good. Company number, operator licence and a "prices checked" line are absent. Some claims are unsupported |
| Readability | 7/10 | New area/airport intros are short and clear. Homepage lead and feature boxes are still long and dash-heavy |
| Keyword use | 8/10 | Titles and H1s are clean. Area pages say "all major UK airports" in the meta but list three |
| Overall | 7/10 | Fix the BLOCKERS below, then it is ready to upload |

## BLOCKERS

1. **index.html, hero lead (not changed from the original, but it sits under the new H1).** Text: "Sheffield's premier executive chauffeur service — fixed-price airport transfers, corporate travel and luxury chauffeur hire. Real-time flight tracking, immaculate Mercedes, and licensed, vetted chauffeurs around the clock to Manchester, Heathrow and every UK airport. Arrive in a class of your own."
   Problems: "premier" (banned hype word), "luxury", an em dash, "Arrive in a class of your own", "every UK airport" (overclaim), "vetted" (we say enhanced DBS-checked), 45 words.
   Fix: "Fixed-price airport transfers, corporate travel and chauffeur hire from Sheffield. Flight tracking, Mercedes cars, and enhanced DBS-checked drivers licensed by Sheffield City Council, 24/7." The sub-line above it, "Central Executive Transfers: fixed-price journeys across Sheffield & South Yorkshire.", repeats this. Delete the sub-line or the lead so the hero has the H1 plus one line.

2. **index.html, feature boxes and CTA copy.** Em dashes in all of these (the brief bans them):
   - "One firm for every journey that matters — a 5am airport run..." becomes "One firm for every journey that matters. A 5am airport run or a full day of meetings, same standard."
   - "We watch your flight and adjust — your chauffeur waits in arrivals with a name board, free of charge." becomes "We watch your flight and adjust. Your chauffeur waits in arrivals with a name board, and you get 1 hour of free waiting after landing." (This also drops "free of charge", see item 7.)
   - "Early flight or a late landing — we run around the clock to Manchester, Heathrow and every UK airport." becomes "Early flight or late landing, we run around the clock to Manchester, Heathrow and all major UK airports."
   - "A fully licensed operator with vetted, professional chauffeurs — never a gig-economy stranger." becomes "Licensed by Sheffield City Council, with enhanced DBS-checked chauffeurs." ("Gig-economy stranger" reads as a dig at competitors and is the most AI-sounding line on the page.)
   - "...a single point of contact — set up in minutes." becomes "...a single point of contact. Set up in minutes."
   - "Get a fixed price in seconds — or open a business account for your whole team." becomes "Get a fixed price in seconds, or open a business account for your whole team."

3. **booking.html, intro.** "No hidden fees — the price you see is the price you pay." has an em dash. It also conflicts with T&C 3.4, where waiting beyond the grace period, tolls, ULEZ and parking are charged extra.
   Fix: "Your price is fixed when you book. Waiting beyond the free period, tolls and parking are extra." If the directors prefer to keep it short: "Fixed price, confirmed at booking."
   The same issue affects the home feature box "No meters, no surge, no hidden extras" and "No hidden charges" in the "Why choose" block on all 22 pages. The softest safe fix is to drop "hidden extras" on the homepage and add one footnote line on the booking page (above). The route-page line can stay as "Your price is confirmed at booking." (delete the second sentence).

4. **corporate-travel-sheffield.html, H1 subtitle.** "Seamless Business Travel" uses a word the brief bans ("seamless").
   Fix: "Reliable Business Travel" or "Business Travel, Invoiced Monthly".

5. **index.html and airport-transfers-sheffield.html, "every UK airport" / "All UK Airports".** Home: "every UK airport" (two places). Airport hub hero: "Fixed prices to every UK airport". Airport hub title: "Airport Transfers Sheffield | Fixed Prices, All UK Airports". We publish ten airports. The body of the hub itself says "all major UK airports".
   Fix: title "Airport Transfers Sheffield | Fixed Prices to Major UK Airports"; hero "Fixed prices to all major UK airports • Flight tracking • Meet & greet • 24/7 executive chauffeurs." Home: "all major UK airports".

6. **Child seats: three pages promise availability, the T&Cs do not.** airport-transfers-sheffield FAQ: "Child seats are available on request when you book". barnsley FAQ: "Child seats are available on request when you book." T&C 6.2: "availability cannot always be guaranteed." The vehicle list ("Mercedes Executive saloon, V-Class or 8-seat minibus") is also not in the brief.
   Fix: "Yes, on request when you book. Tell us the child's age, height and weight so we can provide the right seat." Also remove the vehicle list. This matters because the answer is also in FAQPage schema.

7. **Meet & greet "free of charge" (index.html) and "meet and greet included" (area pages).** Home says the name-board meeting is "free of charge". T&C 4.5 says "Where included". The internal pricing rules add £10 meet & greet on some out-of-area airport pickups.
   Fix: drop "free of charge" from the homepage (done in item 2). Ask the directors to confirm that meet & greet is free on the fixed-fare routes before any page says "included".

## SHOULD

8. **Free waiting missing from most pages.** The brief's key trust fact (1 hour free waiting after landing) appears only on airport-transfers-sheffield, rotherham and doncaster. It is missing from the homepage, barnsley, chesterfield and all 10 route pages. The 10 route pages also say "your chauffeur adjusts accordingly with no additional charge" when a flight is delayed, which can be read as unlimited free waiting.
   Fix, route pages: in the "Do you track my flight" FAQ end with "You get 1 hour of free waiting after landing." and delete "with no additional charge". Barnsley and Chesterfield: add the same sentence to one FAQ. Home: item 2.

9. **airport-transfers-sheffield.html, fare list is incomplete.** It shows 6 airports and omits Gatwick £350, Stansted £280, Luton £255 and Newcastle £255, which are all in the brief. Readers will assume those are not offered or are dearer.
   Fix: add four rows in the same format: "Gatwick Airport from £350", "Stansted Airport from £280", "Luton Airport from £255", "Newcastle Airport from £255". Also link each airport name to its route page (internal links, currently none from the fare list).

10. **Rating shown two ways.** Home hero and footers (every page) use "5 ⭐ 100+ Google reviews" and "Rated 5 ⭐ by over 100 customers". Route/service pages use "★ 5.0 100+ Google reviews". The emoji also looks cheap against the dark/gold style.
    Fix: use "★ 5.0 from 100+ Google reviews" everywhere (footer included). Home heading: "Rated 5.0 on Google by 100+ customers". Keep this as visible text only, no aggregateRating schema.

11. **"Our company is licensed by Sheffield City Council" (airport-transfers-sheffield intro).** The brief's fact is that the drivers are licensed. Elsewhere the copy says "all drivers licensed with enhanced DBS checks".
    Fix: "Every driver is enhanced DBS-checked and licensed by Sheffield City Council." Same for the Barnsley FAQ ("We are licensed by Sheffield City Council and every driver...") and the "Licensed Sheffield operator" badge on booking.html if the operator licence is not Council-issued. Confirm with the directors.

12. **index.html, "VIP chauffeur Sheffield →" link label** (Popular routes & services). It now points to /executive-chauffeur-sheffield, but the page it replaced is retired. The label no longer matches the destination or the site's own naming. gallery.html also still says "VIP travel".
    Fix: "Executive chauffeur Sheffield →" for the link. The existing "Executive chauffeur Sheffield →" on the previous line already uses that text, so delete the VIP line and add "Long distance chauffeur →" or "Minibus hire →" instead, which have no homepage link in that block.

13. **"Premium executive fleet" in the "Why choose" block on all 22 pages** (plus "premium" in the intro and FAQ on executive-chauffeur-sheffield, and "complete peace of mind" on all 22). Hype and AI-sounding, and repeated word for word on every page.
    Fix: "Mercedes fleet" and "All drivers are enhanced DBS-checked and licensed by Sheffield City Council." (drop "for your complete peace of mind"). Executive page intro: "Central Executive Transfers provides an executive chauffeur service..." and FAQ: "...in a Mercedes vehicle".

14. **gallery.html, title and meta.** "Executive Car Hire Sheffield | Our Luxury Fleet | CET". "Car hire" suggests self-drive, which is misleading for a chauffeur firm and attracts the wrong searches. The meta also says "luxury cars for weddings and VIP travel" and does not name the Rolls-Royce.
    Fix: title "Chauffeur-Driven Fleet Sheffield | Mercedes and Rolls-Royce | CET"; meta "See our fleet: Mercedes executive saloon, V-Class, 8-seat Vito minibus and a Rolls-Royce. All with a licensed chauffeur. Book online."

15. **Area pages (rotherham, doncaster, barnsley, chesterfield): meta says "all major UK airports" but the body lists three and no longer mentions Heathrow, Gatwick etc. or any price.** The visible copy and the meta promise different things, and readers get no fare.
    Fix: add one short line under "Popular airports from X": "Also Heathrow, Gatwick, Stansted, Luton, Birmingham, Liverpool and Newcastle. See fares." with a link to /airport-transfers-sheffield. Keep the meta as it is.

16. **Doncaster body: "all DN postcodes we serve".** Vague, and the pricing rules cover DN1 to DN12 only (Grimsby, Scunthorpe and Goole are out of area).
    Fix: "Pickups cover Bessacarr, Balby, Thorne, Bawtry and postcodes DN1 to DN12." Also the FAQ sentence "Doncaster travellers mostly use Leeds Bradford, East Midlands or Manchester" is an unsupported claim. Fix: "From Doncaster we most often run to Leeds Bradford, East Midlands and Manchester."

17. **corporate-travel-sheffield.html, unverifiable client claim (unchanged).** "We currently serve corporate clients across Sheffield including companies in legal, finance, manufacturing, healthcare, and technology sectors. Our active corporate accounts include businesses in Rotherham, Barnsley, Doncaster, and Chesterfield." If this is not true it is an E-E-A-T risk. Our known accounts are manufacturing and engineering firms.
    Fix: "We run monthly-invoiced accounts for Sheffield and South Yorkshire businesses." Or name clients only with their written permission.

18. **Homepage title drops the brand.** "Sheffield Chauffeur Service and Airport Transfers | CET". "CET" means nothing to a first-time searcher and weakens brand search. All other titles also use "CET".
    Fix for the homepage only: "Sheffield Chauffeur Service & Airport Transfers | Central Executive Transfers" (68 characters, may truncate; "Central Executive Transfers" is the part that must survive, so put it first if needed: "Central Executive Transfers | Sheffield Chauffeur & Airport Transfers").

19. **Trust signals that could be added in one line each.**
    - Footer (all pages), after the licence line: "Central Executive Transfers Ltd, registered in England and Wales, Company No. 15749931." Confirm the directors are happy to show it. Operator Licence OP037 could go on the same line if it is a public licence number.
    - Airport hub and route pages: "Fares last checked 9 December 2026." Only if someone owns keeping it current.
    - Service-area wording for local relevance: "Based in Sheffield, South Yorkshire" is already present, so no address is needed.

20. **airport-transfers-sheffield.html, FAQ order and gaps.** The first FAQ is about Doncaster Sheffield Airport, which a minority of visitors ask. The page lost the 24/7, "Do you meet me", fixed-price and vehicle FAQs. FAQ schema is correct (it matches the visible four).
    Fix: put "How long do you wait after landing?" first. Add one FAQ: "Are prices fixed? Yes. Your price is confirmed when you book." Keep to five questions.

## NICE

21. **Area pages: H1 and H2 repeat each other.** H1 "Rotherham Airport Transfers Fixed Price, Every Time" then H2 "Rotherham Airport Transfers, Fixed Price". Change the H2 to "Airport transfers from Rotherham" (same for the other three).

22. **prom-wedding-chauffeur-sheffield.html, title vs H1.** Title "Prom Car Hire Sheffield | Wedding & Prom Chauffeurs | CET"; H1 "Prom & Wedding Chauffeur Sheffield". Same "car hire" problem as item 14, and "Arrive in style" in the meta is a stock phrase.
    Fix: title "Prom & Wedding Chauffeur Sheffield | Mercedes and Rolls-Royce | CET"; meta "Prom and wedding chauffeurs in Sheffield. Mercedes cars or a Rolls-Royce, licensed drivers, fixed prices. Book online."

23. **Manchester route text.** "follows the M1 northbound via the M67 corridor" is not a real route description (the M67 is east of Manchester and is reached by the A57 or M1/M62 depending on pickup). Fix: "follows the M1 and M62, or the A57 Snake Pass, depending on traffic." Ask the directors which route drivers actually use.

24. **Route pages, stock phrasing.** "Absolutely. ... Early morning departures and late-night arrivals are a core part of our service." and "Clear answers to common questions about our..." read as templated. Fix: "Yes, we run 24/7, 365 days a year, including early starts and late arrivals." Drop the "Clear answers..." sub-heading.

25. **Route FAQ "What vehicles are available?"** lists saloon, V-Class and minibus but not the Rolls-Royce shown in the fleet cards just above. Fix: add "and a Rolls-Royce on request" to the answer, and say "Rolls-Royce: price on request" so the missing price is explained.

26. **index.html, reviews.** Review excerpts end mid-word ("Communicati...", "The two drives were both through the...") and one name is lower case ("gray bones"). Fix: trim each excerpt to a full sentence, and use "Gray Bones" only if that is how it appears on Google. Also "Verified Google review" is not a Google label; "Google review" is enough.

27. **"Fixed transparent pricing"** heading is redundant (fixed prices are already transparent). Fix: "Fixed prices". Also "delivers comprehensive corporate travel solutions ... cost-effective" on the corporate page reads as sales copy: "We provide airport runs, client transfers and conference travel for businesses across South Yorkshire."

28. **Footer email shows "Admin@centralexecutivetransfers.co.uk"** (capital A) while schema uses lower case. Make both "admin@centralexecutivetransfers.co.uk".

## Checked and fine (no action)

- All 10 route-page prices match the brief (Manchester, Leeds Bradford, East Midlands £105; Liverpool £170; Birmingham £150; Heathrow £290; Gatwick £350; Stansted £280; Luton and Newcastle £255).
- Doncaster Sheffield Airport wording matches the brief ("closed to passengers for now", reopening "in a few years") on the airport hub and Doncaster page. No other page mentions it.
- "unbranded" appears nowhere. No street address appears. No aggregateRating in the page schema. Phone is 0114 399 8242 throughout.
- FAQPage schema matches the visible FAQs on the five pages checked.
- No British English problems found in the changed copy. Dashes: no em dashes in any new FAQ or intro, only in the homepage and booking.html lines listed above.
