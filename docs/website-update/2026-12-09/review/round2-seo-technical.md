# Round 2 SEO technical regression pass

Scope: `updated/` (29 pages), `files/`. Local files only. `python3 tools/check.py`: 29 pages, problems NONE.

## Verified OK (no regression from the latest round)
- Every page has one title, one description, one H1, canonical = `og:url` = sitemap URL (home aside, see 9). No duplicate titles or descriptions.
- All JSON-LD parses. Exactly one full `LimousineService` (index only, with `@id` `/#business`). Every Service block elsewhere has a provider stub pointing to `/#business`. No `aggregateRating`, `streetAddress` or `geo`.
- All 23 FAQPage blocks: every question and answer appears in the visible page text.
- BreadcrumbList last item = the page URL on all pages that carry it.
- Sitemap: 29 URLs = the 29 pages, no retired URL. No internal link to the 3 retired pages. No broken internal links or anchors (`/#contact` exists on index).
- gallery.html og:image and twitter:image are fixed (hero-1.jpg). All new og:image `hero-N.jpg` files exist in `docs/website-backup/2026-12-07`.
- Favicon, manifest and apple-touch links present; `files/` has every icon the head references. `llms.txt` matches `review/llms.txt`, lists only live pages, prices match the brief. Redirect rules cover the 3 retired pages plus `/index.php`.
- Images: every `<img>` has alt, width and height except gallery (see 5).

## Issues

1. **BLOCKER (copy rule, SEO text). prom-wedding-chauffeur-sheffield.html** still has banned words in visible text and meta. Fix:
   - Line 17 and og/twitter description: remove "immaculate" and "Arrive in style" (use "well-presented Mercedes cars or a Rolls-Royce").
   - Line 346: "our immaculate Mercedes fleet" -> "our well-presented Mercedes fleet". Same string in the FAQ JSON-LD (about line 195): change both together.
   - Line 354: "Arrive at your venue in absolute luxury, with ... immaculate interior" -> "Arrive at your venue with a professionally presented chauffeur and a spotless interior."
2. **BLOCKER. "No hidden charges" is still on 4 pages** (T&C 3.4 charges waiting, tolls and parking as extras): event-chauffeur-sheffield.html lines 195 (FAQ schema) and 401 (visible), mercedes-vclass-hire-sheffield.html line 386 ("fixed at the time of booking with no hidden charges or surcharges"), minibus-hire-sheffield.html line 347. Fix: replace with "Your price is confirmed at booking." Change event-chauffeur schema and visible text together.
3. **SHOULD. mercedes-vclass-hire-sheffield.html** meta line 30 "8-seater luxury MPV" -> "8-seater executive MPV". "premium" at lines 195 and 385 (FAQ schema and visible, same text) and 347 ("premium throughout", "premium group journeys"): use "executive" / "well-finished" / "group journeys". Edit line 195 and 385 together.
4. **SHOULD. gallery.html** description, og:description and twitter:description (lines 14, 19, 29) say "weddings and VIP travel". Fix: "...plus a Rolls-Royce for weddings and special occasions. Book online." in all three.
5. **SHOULD. gallery.html line 279** `<img x-show="images.length" loading="eager" ...>` has no width/height and is eager. Fix: `loading="lazy"` and add `width="800" height="533"` (or the real ratio) to stop layout shift. Check line 234 for the same.
6. **SHOULD. Town pages (rotherham, doncaster, barnsley, chesterfield) Service JSON-LD description** (line 30) still reads "...Heathrow and all major UK airports. Fixed prices, 24/7 service." while the new meta descriptions name Manchester, Leeds Bradford, East Midlands (Chesterfield: East Midlands, Manchester, Birmingham). Fix: align each schema description with its meta description, for example Chesterfield: "Executive airport transfers from Chesterfield to East Midlands, Manchester and Birmingham. Fixed prices, 24/7 service." Chesterfield schema names Heathrow while the page leads with Birmingham.
7. **NICE. Meta descriptions 161 to 162 characters** on Gatwick, Heathrow and Stansted route pages (may truncate). Trim a word or two to 160 or fewer.
8. **NICE. Twitter cards:** 28 pages only carry `twitter:card`; no `twitter:title` or `twitter:image` (only gallery has them). Platforms fall back to og:, so no action is needed unless you want parity: copy the og:title and og:image values into `twitter:title` and `twitter:image`.
9. **NICE. Home URL form:** sitemap has `https://centralexecutivetransfers.co.uk/`, index canonical and `og:url` have no trailing slash. Google normalises; for tidiness make them `https://centralexecutivetransfers.co.uk/` (canonical and og:url) and match the `url`/`@id` in JSON-LD.
10. **NICE. Legal pages** (privacy, terms, cancellation) and gallery still go H2 to footer H4. Change footer headings to H3 or a styled `<p>`.
11. **NICE. FAQ buttons have no `aria-controls`** (0 pages). Add `aria-controls="faq-a-N"` and `id="faq-a-N"` in the shared partial.
12. **Deploy risk (unchanged).** Booking widget loads from the staging host on 24 pages; confirm with the developer it is the intended live host. Staging is also indexable.
