# FINAL QA: website update 9 Dec 2026

Checked locally: `updated/` (29 pages), `files/`, the 9 review files. No page was edited.

## Verdict: FIX FIRST (small fixes, about an hour)

Most of the nine reviews are applied. All BLOCKERs are done except the three below (items 1, 3, 4). One new fault was introduced by the fix scripts (item 1) and would have gone live.

Automated results:
- `tools/check.py`: 29 pages, problems NONE.
- JSON-LD: every block on every page parses (0 invalid). 23 FAQPage blocks match the visible FAQ questions exactly. No `aggregateRating`, `streetAddress` or `geo` anywhere.
- Titles and descriptions: no duplicates. Canonical, `og:url` and `og:title` present and `og:url` equals canonical on all 29. `og:image` present on all 29, but see item 1.
- Em dashes (`—`, `&mdash;`) in visible copy: 0. (One remains in a CSS comment in index.html line 194, harmless.)
- Stale `£100`, `5 &#11088;`, `Admin@`, links to the 3 retired pages: 0. Sitemap has 29 URLs, none retired; redirects file is ready.
- Banned words still in visible copy: see item 3. "premier" is gone except "Premier League" (event page, correct).
- Tag balance: no page has a different open/close count from its original for div, section, ul, table, tr, td, th, p, a, h1 to h4, nav, caption, etc. No new broken HTML.

## NOT DONE (most important first)

1. **BLOCKER (new fault, introduced by tools/improve.py). gallery.html social image is garbage.** Lines 20, 22 and 29: `og:image`, `og:image:secure_url` and `twitter:image` all read `content="https://centralexecutivetransfers.co.ukimage.thumb_url ?? (image.image_url ?? '/storage/' + image.image)"`. The script grabbed the Alpine `:src` text. The original had `/assets/images/logo.png`. Fix: set all three to `https://centralexecutivetransfers.co.uk/assets/images/hero-1.jpg`. Fix the logic in improve.py too so it cannot recur.
2. **SHOULD (local 5, content 15). Town pages: meta description and Service schema description are still the generic template.** Rotherham, Doncaster, Barnsley and Chesterfield metas read "Airport transfers from X to all major UK airports...". Schema `description` says "...and all UK airports" (Rotherham, Barnsley, Doncaster, Chesterfield), and the Chesterfield schema lists Heathrow while the visible text lists Birmingham. Fix: use the local review text, for example Rotherham "Airport transfers from Rotherham, Wickersley, Dinnington and Wath to Manchester, Leeds Bradford and East Midlands. Fixed price, 24/7. Book online." Make the schema description match, and say "major UK airports".
3. **BLOCKER (copy rules): banned or hype words remain in new or edited copy.**
   - gallery.html H1 "Our Executive Fleet &amp; Luxury Transfer Gallery" and meta/og/twitter description "plus luxury cars for weddings and VIP travel". Fix: H1 "Our Executive Fleet", description "...plus a Rolls-Royce for weddings and special occasions. Book online."
   - prom-wedding-chauffeur-sheffield.html: meta description (line 17 and og/twitter) "immaculate executive Mercedes cars... Arrive in style"; body line 346 "our immaculate Mercedes fleet"; FAQ schema line 195 "our immaculate Mercedes fleet"; line 354 "absolute luxury". Fix: "well-presented", "Mercedes cars or a Rolls-Royce", delete "Arrive in style" and "in absolute luxury". Keep visible text and FAQ schema identical.
   - mercedes-vclass-hire-sheffield.html: meta line 30 "8-seater luxury MPV" and FAQ lines 195 and 385 "premium executive MPV". Fix: "executive MPV" in meta, visible FAQ and schema.
   - executive-chauffeur-sheffield.html FAQ lines 195 and 382 "in a premium vehicle". Fix: "in a Mercedes vehicle".
   - Rolls-Royce fleet card on 24 pages: `<h3 class="sora">Luxury</h3>` and `alt="Rolls-Royce luxury chauffeur Sheffield"` (index.html line 326: `alt="Luxury Rolls-Royce"`). Fix: h3 "Rolls-Royce"; alts "Rolls-Royce chauffeur car, Sheffield".
   - Customer review quote "Immaculate luxury car" (index.html) is a quote. Leave it.
4. **BLOCKER (content 3). "No hidden charges" still on 22 route/service pages, plus event-chauffeur (lines 195, 401) and minibus-hire (line 347).** The booking page line is fixed. T&C 3.4 charges waiting beyond the free period, tolls and parking as extras. Fix: replace with "Your price is confirmed at booking." (visible text and FAQ schema together on event-chauffeur).
5. **SHOULD (technical 8). gallery.html images are all `loading="eager"` with `fetchpriority="high"`** (lines 234 and 279). Fix: `loading="lazy"` and remove `fetchpriority`.
6. **SHOULD (content 17, sxo 20). corporate-travel-sheffield.html FAQ "Which sectors do you serve?"** still claims "legal, finance, healthcare, technology, engineering, and professional services" (visible and FAQPage schema). The intro paragraph is fixed. Fix: delete this Q&A from both.
7. **SHOULD (sxo 18, geo 8, sxo 21). executive-chauffeur-sheffield.html FAQ "What vehicles are available?"** lists saloon, V-Class and minibus only (visible and schema, line 195). Fix: append "and a Rolls-Royce for weddings and special occasions". The corporate and executive pages still send account enquiries to "contact us directly"; fix: link to /open-account, and add a hero button "Open a business account" on corporate-travel-sheffield.html.
8. **SHOULD (local 10, sxo 10). "5.0 100+ Google reviews" chip is plain text on 28 pages.** The Google link `https://g.co/kgs/CQqsY6t` appears on index.html only. Fix: wrap the chip text in that link (no new styling), `rel="noopener"` if `target="_blank"`.
9. **SHOULD (sxo 8). Hero "Get an instant price" goes to `/booking#booking` on pages that already have the widget.** Example: sheffield-to-manchester-airport-transfers.html and rotherham-airport-transfers.html (both contain `id="booking"`). Fix: `href="#booking"` on the hero button only.
10. **SHOULD (sxo 9). Doncaster Sheffield Airport closure is only in the FAQ** (doncaster lines 195/373, airport hub lines 195/374). Fix: add "Doncaster Sheffield Airport is closed to passengers for now." to the first visible paragraph of both pages.
11. **SHOULD (sxo 14). Child seat FAQ missing** on Manchester, Heathrow, Chesterfield, Doncaster and Rotherham (only the airport hub and Barnsley have it). Fix: "Do you provide child seats?" / "Yes, on request when you book. Tell us the age of each child so we can bring the right seat." in visible FAQ and schema. Same wording as the hub.
12. **SHOULD (sxo 4). Meta descriptions have no price on index, airport-transfers-sheffield and 6 route pages** (Manchester, Leeds Bradford, East Midlands, Birmingham, Liverpool, Newcastle). Gatwick, Heathrow, Luton, Stansted have "From £x". Fix: add "From £105/£105/£105/£150/£170/£255" to match (Manchester title already says £105). For index: "...Fixed prices from £105..." (keep under 160 characters).
13. **SHOULD (a11y 6). FAQ buttons have no `aria-controls`**, answers have no id. Fix in the shared FAQ partial: `aria-controls="faq-a-N"`, `id="faq-a-N"` on `.faq-a`.
14. **SHOULD (technical 7). legal pages (privacy, terms, cancellation) still jump from `<h2>` to footer `<h4>`.** Fix: footer headings `<h3>` or `<p class="footer-title">` (check CSS `.cf-col h4`).
15. **SHOULD (visual 5). index.html fleet alts are bare** (lines 323 to 326: "Executive Saloon", "8 Seater Minibus", "Mercedes V-Class", "Luxury Rolls-Royce"). Fix: "Mercedes executive saloon for Sheffield airport transfers", "8 seater minibus Sheffield", "Mercedes V-Class executive MPV Sheffield", "Rolls-Royce chauffeur car, Sheffield".
16. **SHOULD (sxo 19). executive-chauffeur-sheffield.html has no price signal** (`£105` appears 0 times). Fix: add "Airport transfers start from £105, fixed. For day hire or several stops, call 0114 399 8242." to the first paragraph.
17. **NICE items left (no action needed before upload):** review quotes on index end mid-word and say "Verified Google review"; two stacked CTAs at the bottom of index; footer has no `<nav>`/lists or `aria-current`; cancellation `<th>` have no `scope` and "Journey Type" title case; keyword tag is already removed; Heathrow/other route FAQ has no DBS Q; sitemap home URL has a trailing slash while the home canonical and og:url do not (cosmetic, Google normalises).

## DEFERRED-OK

- Staging host indexed by Google (keyword 7): a Command Centre staging change (noindex header or auth), not a public page; director decision.
- Booking widget loads from `staging.centralexecutivetransfers.co.uk` on 24 pages (sxo 7): confirm with the developer that this is the intended live widget host. It is the highest deploy risk after item 1.
- Manifest and icons (technical 1): `files/site.webmanifest` and icons now exist. Deploy step: confirm Laravel serves `/site.webmanifest`, `/favicon.ico`, `/favicon.svg`, the PNGs and `/apple-touch-icon.png` with a 200, and add `/llms.txt` and the redirect rules above the Laravel rewrite block (three 301s carry about 660 impressions).
- Worksop on 10 route pages and "Worksop and Wakefield" on the Manchester page (local 9): director decision on whether the service area includes them. Recommendation is to remove.
- Minibus and V-Class prices in Manchester and Heathrow FAQs (sxo 6: £140/£165 and £340/£450): not in the brief; directors confirm they are current fares.
- Town page starting prices (sxo 5): directors confirm Doncaster fares and that East Midlands from Chesterfield is £105.
- Home page "At a glance" price block (geo 2): partly met (hero line has "Manchester Airport from £105", cards carry DBS and one hour free waiting). A full price list on the home page would add text the directors rejected.
- `offers` price markup on Service schema (geo 12): schema review advises against it (second place to keep prices in sync).
- GBP URL in schema `sameAs` (local 4, geo 6): add only once the directors confirm the exact GBP link; GBP name, categories and service areas must be checked in the profile itself.
- Company No. 15749931 / Operator Licence in the footer (content 19): directors decide whether to publish.
- Route page extra Q&As on waiting and driver checks (geo 9): waiting and DBS are already on each page; extra FAQs add length.
- Rolls-Royce "price on request" wording and Rolls-Royce in route FAQs: done as "Rolls-Royce on request".
- Review-schema, `llms.txt` and robots.txt AI-crawler block: `files/llms.txt` exists; robots.txt is live-site and not touched.

## Reviewer items checked as DONE (summary)

Technical: 1 (manifest), 2 (favicon.svg on 29), 3 and 4 (index og and robots), 5 (og:image and og:url on 29, but see item 1), 6 (gallery H2 and `&amp;`), 9 (index lazy and fetchpriority), 10 (single font request). Schema: 1 to 7 (stub provider, no geo or address on pages, Liverpool, 2-step hub breadcrumbs, @graph with WebSite, slash form, open-account breadcrumb). Local: 1 to 3, 6 to 8 (postcodes, Doncaster, email case, area lines, town links in route pages, Chesterfield wording). Content: 1, 2, 4 to 7 (hero, dashes, corporate H1, "all major" airports, child seats, free of charge), 8 to 16, 18, 20. Keyword: 1 to 6, 8 to 14, 16, 17, 21. GEO: 1, 7 to 11. SXO: 1 to 3, 12, 13, 15 to 17, 22. Accessibility: 1 to 5, 7. Visual: 2, 3, 4, 7 to 9, 13 to 15.
