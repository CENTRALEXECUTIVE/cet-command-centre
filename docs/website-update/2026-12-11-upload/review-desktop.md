# Desktop visual review: 29 pages at 1366px (11 Dec 2026)

## How this was reviewed

The supplied `*-d.png` files show **nothing below the hero/booking box on every page**: just empty dark bands. That is the reveal-on-scroll animation: `html.cet-anim .cet-reveal{opacity:0}`. A full-page screenshot never scrolls, so the elements never get `.in`. The script has a 6s failsafe, so real visitors are not affected. It is a screenshot artefact, but it meant the supplied files could not be reviewed as they were.

So I re-rendered all 29 local HTML files with Playwright at 1366px. I scrolled each page to trigger lazy images, forced `.cet-reveal` visible, and removed the offline `#navigation-loader` overlay (and the gallery lightbox overlay, which shows because Alpine is not running). I then read every page top to bottom in 2–5 crops and zoomed to full resolution where something looked off. Renders: `/tmp/claude-0/s/181899906569/scratchpad/vis/review-d/full/*.png`, crops: `/tmp/claude-0/s/181899906569/scratchpad/vis/review-d/*.jpg`.

**Fix the screenshot pipeline for future checks:** before `screenshot({fullPage:true})`, add `document.documentElement.classList.remove('cet-anim')` (or wait 6.5s).

Known offline artefacts were ignored: the empty booking iframe, the empty gallery grid, the homepage reviews box, the white open-account form, and the loader dots.

**No blockers found.** Nothing overlaps, clips, scrolls horizontally or shows a broken button. The issues are consistency and spacing.

## Page-by-page verdicts

| # | Page | Verdict | Issues (where, severity) |
|---|------|---------|--------------------------|
| 1 | index (home) | Should-fix | (a) "Choose your car." and "Airport transfers across Sheffield & South Yorkshire." headings sit only ~12px above their grids, while sections with a lede get ~25px. They look cramped (polish). (b) "Rated 5.0 on Google…" heading is left-aligned but the review box and "See all reviews" link below it are centred in a narrower column, so the alignment is mixed (polish). (c) "Areas we cover" has 4 tiles in a 3-column grid, leaving Chesterfield alone on row 2 (polish). (d) Footer is a different component from 26 other pages; see Top issue 2 (should-fix). (e) Footer trust list has stray trailing "•" dots after "from 100+ Google reviews" and "Sheffield City Council licensed", and the email breaks as "admin@ / centralexecutivetransfers.co.uk" (should-fix). |
| 2 | airport-transfers-sheffield | Should-fix | (a) The fare table is only ~45% of the container width (ends at about x=630 of 1366), while the drive-time table directly below is full width with indented cells. Two table styles sit one above the other (should-fix). (b) The FAQ list is ~780px left-aligned while the tables are full width (polish). (c) Hero photo (airport tower, hero-1) is also used on long-distance and minibus (polish). |
| 3 | barnsley-airport-transfers | Should-fix | Hero eyebrow reads "SHEFFIELD · SOUTH YORKSHIRE · 24/7" on the Barnsley page; Chesterfield correctly says "CHESTERFIELD · DERBYSHIRE" (should-fix). Otherwise clean. |
| 4 | booking | OK (polish) | "Extras, shown before you pay" looks clean and readable: label/value rows with hairlines and links in the note. Polish: its container (~1000px, left edge x≈183) matches neither the booking box above (760px) nor the 1140px site container, so it looks slightly off-axis. It also has no eyebrow, unlike other sections. Footer is the "home" variant (Top issue 2). |
| 5 | cancellation-policy | OK | Clean legal layout with readable tables. Polish: the closing box CTA ("Need to make a booking? / Book Now", Title Case) is a third CTA style. |
| 6 | chesterfield-airport-transfers | OK | Correctly localised eyebrow. Table, cards and FAQ are consistent. |
| 7 | corporate-travel-sheffield | OK (polish) | The review carousel works: card centred, ‹ › arrows vertically centred outside the card, dots and link below, nothing clipped. Polish: (a) the heading is left-aligned while the carousel is centred; (b) the first slide is the same review as Manchester ("gray bones", lower-case name); (c) in the "What we do for business" table, some first-column cells are gold links and others are plain bold white, so the column looks uneven; (d) the hero photo is identical to Executive and Open account (hero-7). |
| 8 | doncaster-airport-transfers | Should-fix | Eyebrow says "SHEFFIELD · SOUTH YORKSHIRE" instead of Doncaster (should-fix). The fare table is not sorted (Manchester £140, Leeds Bradford £140, East Midlands £120…) (polish). |
| 9 | event-chauffeur-sheffield | Should-fix | The new hero photo (hero-10) is **the same image as the V-Class page hero**, so the change has created a duplicate (should-fix). The image is also very dark: the car is barely visible behind the CTAs (polish). Rest of page OK. |
| 10 | executive-chauffeur-sheffield | OK (polish) | The carousel is good (Russell Vinter slide, arrows and dots correct). Polish: (a) the first block stacks 4 text sub-sections ("Executive Chauffeur Service", "Executive travel", "What is included", "Use it for") with short bullet lists and ~90px gaps, so it reads like a document; (b) the hero duplicates Corporate (hero-7). |
| 11 | gallery | OK (polish) | The fleet spec table is fine, but the "Hand carry" header wraps onto 2 lines because the last column is squeezed (polish). The CTA under the table is a bare text link "Get an instant price" rather than a button (polish). Footer is the "home" variant. |
| 12 | long-distance-chauffeur-sheffield | OK (polish) | Clean. The hero is an airport control tower (hero-1), which is off-message for long distance (polish). |
| 13 | mercedes-vclass-hire-sheffield | Should-fix | (a) Hero is the same image as Event (should-fix; pick one page to change). (b) In "V-Class fares from Sheffield" the 2-column table has its value column starting at 50%, leaving the right half empty. London £470 is listed after Gatwick £550, so it is out of order (polish). (c) The H1 uses a hyphen in "Executive MPV - 7 Passengers"; it should be an en dash (polish). |
| 14 | minibus-hire-sheffield | OK (polish) | The hero shows an airport tower with a Rolls-Royce and a V-Class, not a minibus (polish). The Rolls-Royce card image was blank in one render (lazy load; layout intact). |
| 15 | open-account | Should-fix | The "Who a business account suits" section starts only ~30px below the divider, against ~60px everywhere else, so it looks jammed against the form section (should-fix). The rest is strong: the 4 steps and the cards. |
| 16 | privacy-policy | OK | Clean. |
| 17 | prom-wedding-chauffeur-sheffield | OK (polish) | The hero sub-line says "Rolls Royce" without a hyphen; the rest of the site uses "Rolls-Royce" (polish). |
| 18 | rotherham-airport-transfers | Should-fix | Eyebrow says "SHEFFIELD · SOUTH YORKSHIRE" (should-fix). Otherwise clean. |
| 19 | sheffield-to-birmingham | Should-fix | "Meeting your driver at Birmingham" looks good and matches the section style. **Shared bug:** the "Other airports from Sheffield: …" link paragraph sits ~5px under the last FAQ card, touching it (should-fix; Top issue 1). |
| 20 | sheffield-to-east-midlands | Should-fix | Meeting section OK. Shared FAQ-links gap (should-fix). The FAQ intro wraps at ~430px and leaves "transfers." alone on line 2 (polish). |
| 21 | sheffield-to-gatwick | Should-fix | Meeting section OK. Shared FAQ-links gap. |
| 22 | sheffield-to-heathrow | Should-fix | The carousel is good (Emma Drohan slide) and the meeting section is OK. Shared FAQ-links gap. |
| 23 | sheffield-to-leeds-bradford | Should-fix | Meeting section OK. Shared FAQ-links gap. The H1 breaks "Sheffield to Leeds / Bradford Airport Transfers", splitting the airport name (polish). The FAQ intro has an orphaned "transfers." (polish). |
| 24 | sheffield-to-liverpool | Should-fix | Meeting section OK. Shared FAQ-links gap. FAQ intro orphan line (polish). |
| 25 | sheffield-to-luton | Should-fix | Meeting section OK. Shared FAQ-links gap. The H1 sets "Sheffield to Luton Airport Transfers" on one line; it runs to x≈1180 and "Transfers" lies directly over the "London Luton Airport" sign in the photo, so the two sets of lettering clash. It is also the only airport page with a 2-line H1; the others use 3 lines (should-fix). |
| 26 | sheffield-to-manchester | Should-fix | The carousel is good and the meeting section is OK. Shared FAQ-links gap (confirmed at full resolution). |
| 27 | sheffield-to-newcastle | Should-fix | Meeting section OK. Shared FAQ-links gap. |
| 28 | sheffield-to-stansted | Should-fix | Meeting section OK. Shared FAQ-links gap. |
| 29 | terms-and-conditions | OK (polish) | Clean. Polish: the clause 4.4 airport cut-offs are plain paragraphs while the cancellation page shows the same data as a table; clause 3.8 says "Rolls Royce". |

## Top issues (ranked)

1. **FAQ follow-on links glued to the last FAQ card: all 10 sheffield-to-\* pages (should-fix).** The "Other airports from Sheffield: … / All airports and fares: …" paragraph has ~5px top spacing, so it touches the accordion. Fix: give it `margin-top:2rem`, or better, the chip treatment in Improvement 2.
2. **Two different footers and three different closing CTAs (should-fix).**
   - Home, booking and gallery use a 4-column footer with a "Get in touch" column and social icons. Its trust items are stacked with stray "•" separators, and the bottom links read "Terms Privacy Cancellation".
   - The other 26 pages use a 3-column footer with no contact column, the columns in a different order, and "Privacy · Terms · Cancellation".
   - The CTA bands differ too: "Ready to travel in comfort?" (small heading, 2 buttons), "Ready when you are" (large heading, 1 button, followed by a separate "Talk to the office" block), and a boxed "Book Now" on the legal pages.
   - A visitor moving between pages sees two different sites.
3. **Hero eyebrow not localised on Barnsley, Rotherham and Doncaster (should-fix).** All three say "SHEFFIELD · SOUTH YORKSHIRE · 24/7", while Chesterfield says "CHESTERFIELD · DERBYSHIRE". Use "BARNSLEY · SOUTH YORKSHIRE · 24/7" and so on.
4. **Duplicate hero photos (should-fix for Event/V-Class).** Event and V-Class both use hero-10, so the event-hero change has created a clash. Executive, Corporate and Open account share hero-7. Airport, Long distance and Minibus share hero-1 (an airport tower on the minibus and long-distance pages).
5. **Luton H1 collides with the photo's signage (should-fix):** see row 25.
6. **Inconsistent tables (should-fix / polish):**
   - airport-transfers-sheffield: half-width fare table above a full-width drive-time table.
   - V-Class: half-empty 2-column table, out of price order.
   - Doncaster: unsorted.
   - Gallery: "Hand carry" header wraps.
   - Mixed link/plain first-column cells on Corporate.
7. **Spacing inconsistencies (should-fix / polish):** open-account "Who a business account suits" (~30px top, against ~60px elsewhere); homepage headings tight on grids; orphan words in the FAQ intros (EMA, LBA, Liverpool); the LBA H1 splitting "Leeds Bradford".

The new items checked: the review carousels on Manchester, Heathrow, Executive and Corporate are correct (arrows centred on the card, dots and link below, no clipping). "Meeting your driver at …" is present and consistently styled on all 10 airport pages. The booking page extras section is clean. The extra FAQ about town fares is present in the FAQ lists.

## Improvements that would most raise quality

1. **One closing sequence and one footer component sitewide.** Keep the large "Ready when you are" band (it is the stronger design), then "Talk to the office", then the 4-column footer with the contact column. Fix the trust row with `.cf-trust{display:flex;flex-wrap:wrap;gap:.35rem .9rem}` and `.cf-trust span+span::before{content:"·";margin-right:.9rem;opacity:.5}`, instead of trailing dots on stacked lines. Stop the email splitting with `white-space:nowrap` on the address, or shorten it to "Email us".
2. **Turn the FAQ follow-on links into a "Related routes" chip row.** For example: `.cet-related{margin-top:2.25rem;display:flex;flex-wrap:wrap;gap:.5rem}` and `.cet-related a{padding:.5rem .9rem;border:1px solid rgba(255,255,255,.12);border-radius:999px;background:rgba(255,255,255,.03);color:#fff;text-decoration:none;font-size:.9rem}` with `.cet-related a:hover{border-color:#FBBA2A;color:#FBBA2A}`. This fixes Top issue 1 and replaces a wall of underlined gold links.
3. **Fleet cards: drop the stark white image panels.** On a near-black page, four white rectangles are the loudest thing on screen and look like stock catalogue art. Use `.fleet-img{background:radial-gradient(120% 90% at 50% 75%,#2b2b30 0%,#141417 70%)}` with transparent PNG/WebP cut-outs and `filter:drop-shadow(0 18px 18px rgba(0,0,0,.6))`. If cut-outs are not available tonight, a warm off-white `#f3f2ee` with `box-shadow:inset 0 -1px 0 rgba(0,0,0,.08)` is softer than pure white.
4. **One table style for all fare and spec tables:**
   - `width:100%`, `th{white-space:nowrap}`, `td:first-child{width:40%}`.
   - Price columns right-aligned with `font-variant-numeric:tabular-nums;text-align:right`.
   - Rows sorted by price ascending.
   - First-column links styled the same as plain cells (bold white, gold only on hover) so the column reads evenly.
   - This fixes the Airport, V-Class, Doncaster, Gallery and Corporate inconsistencies in one rule set.
5. **Hero text safety and typesetting:**
   - Give every hero overlay a left-weighted scrim so photo signage can never fight the H1: `background:linear-gradient(90deg,rgba(8,8,10,.94) 0%,rgba(8,8,10,.8) 40%,rgba(8,8,10,.35) 75%,rgba(8,8,10,.15) 100%)`.
   - Cap the H1 with `max-width:16ch` so Luton breaks into 3 lines like the others.
   - Add `text-wrap:balance` on `h1,h2` and `text-wrap:pretty;max-width:62ch` on section ledes and FAQ intros to remove the orphaned "transfers.".
   - Use `&nbsp;` in "Leeds&nbsp;Bradford".
   - Give Event its own photo (an arena/venue arrival, not hero-10).
