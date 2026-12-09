# SEO / SXO review (search-intent match)

Method: local files only, no web fetch. Judged against what ranks in the UK for each main term, from three viewpoints: holidaymaker (price, airport, waiting time), business PA (account, invoice, reliability), family (child seats, luggage, 7 or 8 seats).

Overall: the pages already do the basics well. There is a booking widget straight under the hero, a visible "5.0 / 100+ Google reviews", licence and DBS facts, and a phone number. The main gap is that **the price is hidden on the pages where people search for a price**. Every fix below is one line or one swapped sentence, so the pages stay short.

---

## Price visible fast

1. **SHOULD (most important). The two route pages show no price until the FAQ.**
   Pages: sheffield-to-manchester-airport-transfers, sheffield-to-heathrow-airport-transfers (and the same template on the other 8 route pages if you want consistency).
   Problem: the hero line is "Fixed prices • Flight tracking • 24/7 service". The price (Manchester "Executive Saloon £105, 8 Seater Minibus £140, Executive V-Class £165"; Heathrow "£290 / £340 / £450") sits only in the 2nd FAQ, closed behind a "+". Searchers for "sheffield to manchester airport taxi" are price-checking and compare against Uber and local taxi firms. They will leave before opening an accordion.
   Fix: replace the hero line with:
   - Manchester: `From £105 fixed, per journey • Flight tracking • 1 hour free waiting • 24/7`
   - Heathrow: `From £290 fixed, per journey • Flight tracking • 1 hour free waiting • 24/7`
   Optionally add under the hero buttons one small line: `Executive £105 · V-Class £165 · 8-seat minibus £140` (Heathrow: `£290 · £450 · £340`).

2. **SHOULD. Home page shows no price at all.**
   Page: index. Hero says "fixed-price journeys" and "Get an instant price", but no figure appears anywhere.
   Fix: add one line under the hero sub-text, above the buttons:
   `Fixed prices from £105: Manchester, Leeds Bradford, East Midlands. Birmingham £150. Liverpool £170. Heathrow £290.`

3. **SHOULD. Airport page: the price list sits below the booking widget, and the hero does not mention it.**
   Page: airport-transfers-sheffield. Hero: "Fixed prices to every UK airport • Flight tracking • Meet & greet • 24/7 executive chauffeurs." A holidaymaker has to scroll past the tall iframe to find "from £105".
   Fix: hero line becomes `Fixed prices from £105 • Flight tracking • 1 hour free waiting • 24/7`. Also add one row to the price list so the other airports people search for are covered: `Gatwick £350 · Stansted £280 · Luton and Newcastle £255`. Keep the existing 6 rows.
   Also change "to every UK airport" in the hero and "All major UK airports" in the h1 span to match the Doncaster Sheffield closure (see 9): `Fixed prices to all major UK airports`.

4. **SHOULD. Meta descriptions carry no price, so the search result gives no reason to click.**
   Fix (each under 160 characters):
   - index: `Sheffield chauffeur service and airport transfers. Fixed prices from £105, flight tracking, 1 hour free waiting, DBS-checked drivers. Book online.`
   - airport-transfers-sheffield: `Airport transfers from Sheffield at fixed prices from £105. Manchester, Leeds Bradford, East Midlands, Heathrow and more. Flight tracking, 24/7. Book online.`
   - sheffield-to-manchester-airport-transfers: `Sheffield to Manchester Airport transfer from £105, fixed price. Flight tracking, 1 hour free waiting, licensed DBS-checked drivers, 24/7. Book online.`
   - sheffield-to-heathrow-airport-transfers: `Sheffield to Heathrow Airport transfer from £290, fixed price. Flight tracking, 1 hour free waiting, licensed DBS-checked drivers, 24/7. Book online.`

5. **SHOULD. The four town pages show no price anywhere.**
   Pages: rotherham, barnsley, chesterfield, doncaster airport-transfers. They say only "enter your postcode for an instant fixed price".
   Fix: add one sentence to the first paragraph.
   - Rotherham, Barnsley, Chesterfield (priced on Sheffield's fares): `Manchester, Leeds Bradford and East Midlands from £105.`
   - Doncaster has its own fixed fares. Directors to confirm the Doncaster starting fare before adding any figure. Until then leave it as it is.
   Note: Chesterfield's own most-searched airport is East Midlands. Confirm £105 applies from there before publishing.

6. **SHOULD (check with directors). Minibus and V-Class prices in FAQs are not in the brief.**
   Pages: Manchester (V-Class £165, minibus £140) and Heathrow (V-Class £450, minibus £340). The brief lists only the Executive price. If those figures are not current website fares, remove them from the visible FAQ and the FAQPage JSON-LD. A wrong price on a page that ranks is worse than no price.

## Booking obvious

7. **SHOULD. Check the booking widget address and loading.**
   Pages: all pages with the widget, e.g. Manchester line 335: `<iframe id="cet-book" ... src="https://staging.centralexecutivetransfers.co.uk/widget/book" ... loading="lazy">`.
   Problem: it loads from the staging host and is lazy-loaded. If staging is the intended widget host, fine. If not, bookings and anything in the iframe will break or look wrong to visitors. Please confirm with the developer before upload. It is also worth confirming the widget works without cookies and that Google can render it.
   Fix: none if intended. Otherwise point to the live widget URL.

8. **SHOULD. Hero "Get an instant price" button leaves the page when the widget is right below.**
   Pages: all route, airport and town pages. Button is `href="/booking#booking"`, but the widget is already at `#booking` on the same page. Click takes the visitor to a second page with the same form.
   Fix: on pages that contain the `id="booking"` section, change the hero button to `href="#booking"`. Keep fleet cards and the bottom button pointing to `/booking#booking`.

9. **SHOULD. Doncaster Sheffield Airport answer is hidden in an accordion.**
   Pages: doncaster-airport-transfers, airport-transfers-sheffield. People searching "Doncaster airport transfers" or "Sheffield airport taxi" are often looking for DSA and will otherwise assume we serve it or bounce.
   Fix: put the answer in the first visible paragraph.
   - Doncaster: after the first sentence add `Doncaster Sheffield Airport is closed to passengers for now.`
   - Airport page: add the same sentence at the end of the "Airport Transfers from Sheffield" paragraph. Keep the FAQ as it is.

## Trust shown

10. **SHOULD. "100+ Google reviews" is not a link and has no review text on any key page except the home page.**
    Pages: all except index. Problem: the chip claims the rating but gives nothing to check.
    Fix: link the chip to `https://g.co/kgs/CQqsY6t` (already used on the home page). On Manchester and Heathrow add one short real review under the hero, for example Heathrow: `"The driver turned up in plenty of time, helped with our bags and gave us a smooth ride to the terminal." Emma Drohan, Google review`. For Manchester use a real Manchester review (the home page has one: "airport transfer from Manchester to Sheffield... communication throughout has been perfect").

11. **NICE. Home page review quotes cut off mid-sentence.**
    Page: index. For example "The two drives were both through the..." and "Communicati...". Looks careless on a trust element.
    Fix: trim each quote to its last full sentence, no ellipsis in the middle of a word.

12. **SHOULD. "1 hour free waiting after landing" is missing from most key pages.**
    Present: airport page FAQ, Rotherham FAQ, Doncaster FAQ. Missing: index, Manchester, Heathrow, Barnsley, Chesterfield, executive, corporate. It is a strong holidaymaker and PA reassurance and a genuine differentiator.
    Fix: add `1 hour free waiting after landing` to the hero line (see 1 and 3) and change the index "Flights tracked, meet & greet" card text to `We watch your flight and adjust. Your chauffeur meets you in arrivals with a name board, with 1 hour free waiting after landing.`

13. **SHOULD. Route FAQ answer conflicts with the waiting rule.**
    Pages: Manchester and Heathrow, FAQ "Do you track my flight for the return pickup?": "...your chauffeur adjusts accordingly with no additional charge." A reader will take that as unlimited free waiting.
    Fix: `...your chauffeur adjusts to the real landing time. You get 1 hour free waiting after landing, then waiting is charged.` Update the same text in the FAQPage JSON-LD.

14. **SHOULD. Family: child seats and luggage are not mentioned on the route pages.**
    Pages: Manchester, Heathrow (the airport page, Barnsley and Rotherham have it; Chesterfield and Doncaster do not). Families are the group most likely to leave to check this.
    Fix: add one FAQ to Manchester, Heathrow, Chesterfield, Doncaster (and mirror it in the JSON-LD): Q `Do you provide child seats?` A `Yes. Child seats are available on request when you book. Tell us how many children and bags and we will suggest the right car.` For 5 to 7 people, the V-Class answer already exists in the fleet cards.

## Copy that breaks the directors' rules or overclaims

15. **SHOULD. Home page hero still has the old hype copy and em dashes.**
    Page: index, line 276: `Sheffield's premier executive chauffeur service &mdash; fixed-price airport transfers, corporate travel and luxury chauffeur hire. Real-time flight tracking, immaculate Mercedes, and licensed, vetted chauffeurs around the clock to Manchester, Heathrow and every UK airport. Arrive in a class of your own.`
    Problems: "premier", "luxury", "immaculate", "Arrive in a class of your own", em dashes (8 on the page: also "&mdash;" in the Why Central Executive intro, card text and CTA), and "every UK airport" while Doncaster Sheffield is closed.
    Fix: `Fixed-price airport transfers, executive chauffeur hire and business travel from Sheffield and South Yorkshire. Flight tracking, Mercedes cars and licensed, enhanced DBS-checked drivers, 24/7.`
    Also replace the other em dashes with a full stop or comma, and in the "24/7, any UK airport" card change the title to `24/7, all major UK airports` and the text to `Early flight or late landing, we run around the clock to Manchester, Heathrow and other major UK airports.`

16. **SHOULD. Home page trust wording is vague or gig-economy defensive.**
    Page: index. `A fully licensed operator with vetted, professional chauffeurs — never a gig-economy stranger.` The hero chip reads "5 ⭐" while every other page says "5.0".
    Fix: card text `Licensed by Sheffield City Council. Every driver is enhanced DBS-checked.` Hero chip: `★ 5.0` to match the other pages (the emoji star on the home page also differs in style from the text star on the others).

17. **SHOULD. Home page "VIP chauffeur Sheffield" link duplicates the Executive link.**
    Page: index, Popular routes: two tiles link to `/executive-chauffeur-sheffield` ("Executive chauffeur Sheffield" and "VIP chauffeur Sheffield"). The VIP page is retired by 301, so this label is stale and the duplicate wastes a slot.
    Fix: replace the VIP tile with `Minibus hire Sheffield` linking to `/minibus-hire-sheffield`.

18. **SHOULD. Executive page uses "Premier" and omits the Rolls-Royce.**
    Page: executive-chauffeur-sheffield. h2 `Sheffield's Premier Executive Chauffeur Service`; body "a modern Mercedes fleet including the E-Class Executive Saloon, Mercedes V-Class, and Mercedes Vito 8 Seater Minibus"; FAQ "What vehicles are available?" lists the same three. The Rolls-Royce is a main reason people search "chauffeur" rather than "taxi".
    Fix: h2 `Executive Chauffeur Service in Sheffield`. Body and FAQ: add `and a Rolls-Royce for weddings and special occasions`. Update the JSON-LD answer to match.

19. **SHOULD. Executive page gives no price signal and no clear next step beyond the widget.**
    Page: executive-chauffeur-sheffield. Searchers for "chauffeur service Sheffield" expect to see how they pay and what they get. We have fixed airport fares but no hourly or day rate to quote.
    Fix: add one sentence to the first paragraph: `Airport transfers start from £105, fixed. For day hire or several stops, call 0114 399 8242 for a quote.` Do not invent hourly rates.

## Business PA

20. **SHOULD. Corporate page claims clients and sectors that may not be true.**
    Page: corporate-travel-sheffield. `We currently serve corporate clients across Sheffield including companies in legal, finance, manufacturing, healthcare, and technology sectors. Our active corporate accounts include businesses in Rotherham, Barnsley, Doncaster, and Chesterfield.` plus FAQ "Which sectors do you serve? ... legal, finance, healthcare, technology, engineering, and professional services". A PA or buyer who asks for a reference would find this does not hold up, and it reads like generic filler.
    Fix: delete both sentences and the FAQ (and its JSON-LD entry). Replace the paragraph with the real benefits already used on the home page: `Business accounts include monthly invoicing, VAT invoices, priority booking and one point of contact. Set up takes a few minutes.`

21. **SHOULD. Corporate page has no business-account button.**
    Page: corporate-travel-sheffield. Hero buttons: "Get an instant price" and "Call". The page and the executive page both say "contact us directly" for accounts, yet /open-account exists and is in the main nav.
    Fix: add a second hero button `Open a business account` linking to `/open-account` (replacing or alongside "Call"). Change corporate FAQ answers "Contact us directly" / "Contact us to discuss account terms" to link to `/open-account`. On executive-chauffeur-sheffield change "For corporate accounts and regular bookings, please contact us directly." to `For corporate accounts, see [business accounts](/open-account).`

22. **SHOULD. Corporate h1 span uses a banned hype word.**
    Page: corporate-travel-sheffield. `<h1>Corporate Travel Sheffield <span>Seamless Business Travel</span></h1>`.
    Fix: `<span>Fixed Prices, Monthly Invoicing</span>`. (The title tag "Corporate Travel Sheffield | Business Accounts | CET" is fine.)

## Town pages

23. **NICE. Town pages: a family or holidaymaker has no reason to pick the town page over the route page.**
    The "Popular airports from Rotherham" line is plain links. Fix: show the link text with the start price where it is safe (see 5): `Manchester Airport from £105`.

24. **NICE. Rotherham FAQ has two overlapping answers.**
    "Can you collect from Swinton or Wath?" and "Do you cover Dinnington and Maltby?" both just list places. Fix: merge into one question `Which areas of Rotherham do you cover?` and use the saved slot for the child seat question (14). Keeps the page short.

---

## Fine as is (no change needed)

Title tags and h1s match the main term on all ten pages. The widget sits directly under the hero. Phone and WhatsApp are present in the hero and the footer block. Licence, DBS, 24/7 and fleet facts are consistent with the brief. No street address and no aggregateRating were seen in the schema. The route pages' journey time and terminal answers are useful and short.
