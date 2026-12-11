# Phone visual review (390px), 29 pages

## Method note (read first)
The supplied `all/*-m.png` captures are missing most of each page: everything below the first screen is blank dark space (e.g. homepage 1,100–7,700px). The cause is the scroll-reveal script (`cet-polish-js`). It sets `opacity:0` on every section that starts below the fold and only fades it in when the section scrolls into view, which a single full-page capture never does. On a real phone the sections appear as you scroll, and a 6s timeout reveals them anyway, so this is **not a live bug**. It does mean those captures can't be used to review anything below the hero.
To review the actual content, every page was re-rendered from the same local HTML with `prefers-reduced-motion: reduce` (the script skips the reveal in that mode), with a scroll pass to load the lazy images. Output: `review-m/rr/*.png`, tiled into `review-m/t/*.png`. Every tile of all 29 pages was read. The known offline artefacts were ignored as briefed.

## Page verdicts

| # | Page | Verdict | Issues (location, severity) |
|---|------|---------|-----------------------------|
| 1 | index (home) | OK, minor | Footer trust line ends with an orphan "•" after "from 100+ Google reviews" (polish). Uses footer variant A (different from SEO pages, see Top issues). |
| 2 | airport-transfers-sheffield | OK, minor | H1 "Airport Transfers Sheffield" runs straight into "All major UK airports." with no punctuation (polish). "Our fleet", "Why choose", "Drive time" have no gold eyebrow while FAQ/Get in touch do (polish). Drive-time table: "Leeds Bradford" wraps; its first column is indented differently from the fares table above (polish). |
| 3 | barnsley-airport-transfers | Should-fix | Hero eyebrow reads "SHEFFIELD · SOUTH YORKSHIRE · 24/7" on the Barnsley page (Chesterfield correctly says CHESTERFIELD · DERBYSHIRE). Fare table headers "Executive from" / "V-Class from" wrap to 2 lines, and "Leeds Bradford" wraps (polish). Town-fare FAQ present and renders fine. |
| 4 | booking | OK, minor | "Extras, shown before you pay" table renders cleanly. The "Included in your fare" list is gone, as intended. Trust strip under the form has 4 centred lines about 48px apart and looks sparse, then the Extras heading switches to left-aligned (polish). Footer variant A. |
| 5 | cancellation-policy | OK, minor | 3-column charges table is cramped but legible. CTA box ("Need to make a booking?" + small Book Now) uses a different style from every other page's "Ready when you are" band (polish). Headings are Title Case while the rest of the site uses sentence case (polish). |
| 6 | chesterfield-airport-transfers | OK | Eyebrow correct. Same table header wrap as Barnsley (polish). |
| 7 | corporate-travel-sheffield | OK, minor | Review carousel: arrows sit at the card edges, dots centred between them, "Read all our Google reviews" link below. Correct. The first slide's reviewer shows as lowercase "gray bones", which looks unpolished (polish). "What customers say" has no eyebrow, unlike FAQ (polish). The H1 runs to 4 lines with two headlines stacked (polish). |
| 8 | doncaster-airport-transfers | Should-fix | Eyebrow says SHEFFIELD on the Doncaster page (same as Barnsley). Otherwise clean. |
| 9 | event-chauffeur-sheffield | OK, minor | New hero photo (V-Class at night) is so dark on phone that only a faint Mercedes star and "V-CLASS" plate show, behind the Call button. It reads as a black box. It also looks like the same photo as the V-Class page hero (polish). |
| 10 | executive-chauffeur-sheffield | OK | Carousel correct (arrows, dots, link). No layout faults. |
| 11 | gallery | Should-fix (minor) | Page renders **392px wide on a 390px viewport**, so there is 2px of horizontal scroll and a visible white sliver down the right of the footer. Grid empty ("No images found.") is the known DB artefact. |
| 12 | long-distance-chauffeur-sheffield | OK, minor | H1 is 5 lines ("Long Distance Chauffeur Sheffield UK Wide Fixed Price Travel"), which pushes the CTAs down to about 460px (polish). |
| 13 | mercedes-vclass-hire-sheffield | OK, minor | H1 line starts with a hyphen ("- 7 Passengers") (polish). V-Class fares table: "Manchester, Leeds Bradford, East Midlands" wraps to 4 lines because the columns are split 50/50 around a short price (polish). |
| 14 | minibus-hire-sheffield | OK, minor | Hero background is the Rolls-Royce/plane image, on a minibus page (polish). Table fine. |
| 15 | open-account | OK, minor | Eyebrow "CORPORATE · SHEFFIELD & SOUTH YORKSHIRE" wraps; the second line drops under the rule (polish). H1 breaks badly: "Open a / business account" (polish). Blank form box is the known artefact. |
| 16 | privacy-policy | OK, minor | Same CTA-box and Title Case notes as the cancellation page (polish). |
| 17 | prom-wedding-chauffeur-sheffield | OK, minor | "Which car" 3-column table is very cramped: "Executive saloon (Mercedes E-Class or similar)" takes 5 lines and the link breaks as "Mercedes V- / Class" (should-fix, polish level). |
| 18 | rotherham-airport-transfers | Should-fix | Eyebrow says SHEFFIELD on the Rotherham page. Otherwise clean. |
| 19 | sheffield-to-birmingham | Should-fix | "Meeting your driver at Birmingham" section renders well. **"Other airports from Sheffield:" paragraph is glued to the last FAQ card** with no top margin, and the two link paragraphs have no gap between them. "V- / Class hire" link breaks at the hyphen. (Same on all 10 airport pages.) |
| 20 | sheffield-to-east-midlands | Should-fix | Same FAQ / "Other airports" spacing fault. Meeting section OK. |
| 21 | sheffield-to-gatwick | Should-fix | Same spacing fault. The "Terminals" cell in the glance table runs 11 lines (polish). Meeting section OK. |
| 22 | sheffield-to-heathrow | Should-fix | Same spacing fault. Carousel correct (Emma Drohan slide first). Meeting section OK. |
| 23 | sheffield-to-leeds-bradford | Should-fix | Same spacing fault. Meeting section OK. |
| 24 | sheffield-to-liverpool | Should-fix | Same spacing fault. Meeting section OK. |
| 25 | sheffield-to-luton | Should-fix | Same spacing fault. Meeting section OK. |
| 26 | sheffield-to-manchester | Should-fix | Same spacing fault (zoom-confirmed). Carousel correct, but it opens on the same "gray bones" review as Corporate (polish). Meeting section OK. |
| 27 | sheffield-to-newcastle | Should-fix | Same spacing fault. Meeting section OK. |
| 28 | sheffield-to-stansted | Should-fix | Same spacing fault. Meeting section OK. |
| 29 | terms-and-conditions | OK, minor | Clause 1 prints the terms URL as plain, unlinked text that wraps mid-word, and the WhatsApp button covers it on first view (polish). Long but tidy. |

No blockers found: no overlapping or clipped content, no broken buttons, carousel arrows and dots are placed correctly on all 4 carousel pages, and every "Meeting your driver" section renders cleanly.

## Top issues (fix tonight, in order)
1. **"Other airports from Sheffield" glued to the FAQ, on all 10 airport pages (should-fix).** Give that block about 32px top margin, and put about 12px between its two paragraphs. Add `hyphens:manual` (or a non-breaking hyphen `&#8209;` in "V‑Class") so the link doesn't split as "V- / Class". The same split shows up in the prom table.
2. **Wrong hero eyebrow on Barnsley, Doncaster and Rotherham (should-fix).** All three say "SHEFFIELD · SOUTH YORKSHIRE". Use "BARNSLEY · SOUTH YORKSHIRE · 24/7" and so on, matching Chesterfield.
3. **Gallery overflows to 392px (should-fix, small).** Something inside is 2px wider than the viewport. Find the element whose right edge passes 390 and fix it, or as a quick guard add `overflow-x:clip` on `body`/`main` for that page.
4. **Two footer designs (should-fix for consistency).** Footer A on home, booking and gallery: Services first, a Get in touch block, social icons, links "Terms Privacy Cancellation". Footer B on every other page: Airport transfers first, no contact/social, links "Privacy · Terms · Cancellation". Pick one, ideally A since it carries the phone number, and use it everywhere.
5. **Mismatched CTA bands (polish).** There are three: "Ready to travel in comfort?" (home/booking/gallery), "Ready when you are" (SEO pages), and the small boxed "Book Now" (legal pages). Standardise on one component.

## Design improvements that would most raise quality
1. **Hero headline length and wraps.** Most H1s stack a keyword title and a gold tagline into 4–5 lines at about 38px. Turn the gold tagline into a sub-heading: `.hero h1 .accent{display:block;font-size:.62em;margin-top:.35em;line-height:1.15}`, and set `text-wrap:balance` on `h1,h2`. That fixes "Open a / business account" and "- 7 Passengers", and brings the CTAs above about 400px on every page.
2. **Consistent section headers.** Give every H2 section the gold eyebrow and rule that FAQ and Get in touch already use (e.g. "THE FLEET" over "Our fleet", "REVIEWS" over "What customers say", "WHY US" over "Why choose…"). Right now about half the sections have one, so the page rhythm looks accidental.
3. **Data tables on phone.** Use `table-layout:auto`, keep the price columns tight (`td:not(:first-child){white-space:nowrap;width:1%}`), and shorten the headers to "Exec" / "V-Class". On the 3-column prom and cancellation tables, below 420px switch to stacked rows (`display:block` per row with the label above the value). That removes the 4–5-line cells.
4. **Hero imagery.** Make sure each hero photo matches its page (no Rolls-Royce on Minibus, no shared photo between Event and V-Class). Position the subject to the right of the text column (`background-position: 70% 40%`) and lighten the overlay on mobile (e.g. `linear-gradient(180deg,rgba(10,10,12,.55),rgba(10,10,12,.92) 75%)`) so the car is actually visible instead of a black slab.
5. **Booking trust strip and the WhatsApp button.** Lay the 4 trust lines out as a compact 2×2 grid of pills (`display:grid;grid-template-columns:1fr 1fr;gap:8px`, 13px text, gold icon) instead of 4 widely spaced centred lines. Separately, give the content `padding-bottom:88px` on mobile, or shrink the floating button to 48px, so it stops sitting on top of the line after "Book your transfer" and the legal-page text.
