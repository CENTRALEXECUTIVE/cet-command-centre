# Website update (version 4, 9 Dec 2026): upload guide

Built on the backup branch `backup/work-in-progress` (never deploys). Nothing on the live site
has been changed. Upload only after the directors approve the preview.

## What's in this folder

| Path | What it is |
|---|---|
| `original/` | The 29 live pages exactly as served on 9 Dec 2026 (rollback reference) |
| `updated/` | The 29 new pages. Copy each page's changes into its Blade view |
| `files/` | New files for `public_html/public/` (icons, manifest, sitemap, llms.txt, redirect rules) |
| `review/` | The eight specialist reviews, `BRIEF.md`, and `FINAL-QA.md` |
| `changes.json` | One line per page: what changed |
| `tools/` | `restore.py` → `improve.py` (+ `content_fixes.py`) → `check.py`; `preview.py` builds the preview |

Rebuild everything from scratch: `python3 tools/restore.py && python3 tools/improve.py && python3 tools/check.py`
(`check.py` must end with `problems: NONE`).

## What changed (all pages keep today's layout and style)

- **Titles and descriptions:** new on every page. Each page targets its own search terms, so no two pages compete (homepage = brand + executive transfers; executive page = "chauffeur service Sheffield"; hub = airport taxis/transfers; town pages = chauffeur + airport transfers).
- **Prices match the booking system:** Manchester, Leeds Bradford, East Midlands from £105; Birmingham £150; Liverpool £170; Heathrow £290; Gatwick £350; Stansted £280; Luton and Newcastle £255. Route pages show "From £X fixed" in the hero and description.
- **1 hour free airport waiting** stated consistently (it used to say delays cost "no additional charge").
- **Hype and AI-sounding copy removed:** premier, luxury, immaculate, "class of your own", "gig-economy", "seamless", em dashes. Claims the T&Cs don't support were softened (child seats on request, extras beyond the free time).
- **Town pages:** short local intro, postcode-annotated "Areas we cover", links to the three most-used airports and to all fares. Rotherham/Doncaster postcode slips fixed. Chesterfield no longer called South Yorkshire.
- **Airport hub:** full fare table (all ten airports), "Is there an airport in Sheffield?" FAQ, taxi wording for the retired airport-company page's searches.
- **Retired pages' searches covered:** VIP (executive page FAQ), corporate chauffeur (corporate page heading), airport taxi (hub heading).
- **Google data (schema):** one business entity (LimousineService) defined on the homepage with a WebSite node; every other page points to it. No street address, no map pin, no star rating in schema; office phone everywhere. Breadcrumbs fixed. FAQ data matches the visible FAQs word for word.
- **Share previews:** every page has og:title/description/url/image and a Twitter card, using a real photo.
- **Icons:** the "C" favicon set only (old wordmark icon links removed), plus favicon.svg.
- **Speed:** one Google Fonts request instead of two; hero loads first; below-the-fold images lazy.
- **Readability and accessibility:** cancellation table and "Book Now" button readable; in-text links underlined; fare table has a caption and row headers; FAQ "+" hidden from screen readers; visible keyboard focus.
- **Visible rating:** "★ 5.0 / 100+ Google reviews" everywhere (kept visible; not in schema).

## Upload steps (web person)

1. **Back up first:** cPanel full backup, downloaded.
2. For each page, copy from `updated/<page>.html` into its Blade view: the `<head>` (title, meta, og/twitter, icons, JSON-LD, the small `cet-a11y` style), the first content section, the FAQ block, the "Why choose" box text, the footer columns and the hero lines. Keep the Blade structure; never replace routes or layouts wholesale. The homepage's hero lines, feature boxes and links are in `updated/index.html`.
3. Upload everything in `files/` to `public_html/public/`, overwriting the old icons, `site.webmanifest` and `sitemap.xml`. `llms.txt` goes there too.
4. Add the rules in `files/htaccess-redirects.txt` to `public/.htaccess` where it says (above the Laravel rewrite block). **Same release as the pages:** the three retired URLs carry about 660 Google impressions.
5. Delete or don't upload the three retired pages: airport-transfer-company-sheffield, vip-chauffeur-sheffield, corporate-chauffeur-sheffield.
6. `php artisan view:clear`, then open the homepage, the airport page, one town page and one route page on a phone.
7. Google Search Console: submit `sitemap.xml`, then request indexing for the homepage, airport-transfers-sheffield and the four town pages.

## Round 2 (9 Dec 2026, from review/round2-*.md)

- Homepage: proper side margins; one "Ready to travel" block (the page had two); fare table Manchester first, then cheapest to dearest.
- Wording that clashed with our terms or pricing: no "no hidden charges" / "no surcharges"; holiday surcharges (Christmas, New Year, Halloween) mentioned where prices are promised; route prices say "to the airport" and that collections add £10 meet and greet; waiting £20/hr (£30 larger vehicles); child seats £10; "VAT registered" badge now "VAT invoices available"; reviews say "Google review" (not "Verified").
- Every footer: "Registered in England and Wales, company no. 15749931. Private hire operator licence OP037, Sheffield City Council." plus a Cookie settings link.
- Cookie bar (Accept / Reject, same size) on every page. Google tags stay in no-cookie mode until Accept.
- Banned hype words removed (prom, V-Class, gallery); Edinburgh/Cardiff journey times corrected; Rolls-Royce "or similar" on the prom page.
- Design and readability: hero text off the screen edge on every page (phones and desktop), dark gallery with the site fonts, gold line icons instead of emoji, bold card titles, one footer look, tidy legal pages, 14px minimum body text on phones, readable footer and cookie bar.
- Town pages: Google data names the same airports as the page. Social cards get title + image. Home URL in one form.

## Round 3 (9 Dec 2026): content to meet SEO standards (review/round3-*.md, copy in review/round3-copy-*.json)

- 10 airport pages: "at a glance" table (distance, drive time, terminals and airlines, fares per vehicle, free waiting, meet and greet), wrong facts fixed (Stansted route, Birmingham time, Leeds Bradford and Liverpool roads, Manchester Terminal 1 closed), per-airport notice time, better FAQs, links to every other airport, repeated "areas" text removed, Wakefield removed.
- Home, airports page, 4 town pages: fares blocks, drive-time table, how it works, each town's own fares and pickup areas, less duplicated text.
- Service pages: vehicle-by-occasion table (prom/wedding), group-size guides and fares (V-Class, minibus), long-distance fares (London, Bristol, Exeter, Glasgow), who business accounts suit, executive travel section, unverifiable event venue claims removed, booking page extras table, crawlable fleet text on the gallery.

## Homepage reviews (10 Dec 2026)

- The reviews box now has arrows (tap/click), swipe on phones, bigger dots, and stops moving once someone uses it (slower auto-move, 7s; none for people who turn off motion). All 5 reviews kept.
- **Web person:** the reviews come from Google's Places feed, which only ever gives a website 5 reviews, so it's always the same 5. To make them change over time, request them with `reviews_sort=newest` (the 5 newest), or keep a hand-picked list of more Google reviews in the template.

## Speed (10 Dec 2026, review/round3-speed-and-seo-readiness.md)

Phones currently wait 8 to 12 seconds for the main picture (Google wants under 2.5). Done in this folder:
- Small AVIF/WebP versions of every hero, fleet photo and the WhatsApp icon are in `files/assets/` (same paths as the live site). The pages use them, with the original image kept as the fallback. **Upload `files/assets/` BEFORE the pages**, or the pictures will be blank on modern phones.
- Home page images drop from about 700 KB to about 45 KB.

**Web person (in this order, biggest win first):**
1. Add `files/htaccess-speed.txt` to the top of the live `.htaccess` (compression + caching). About 1.3 MB of CSS/JS shrinks to about 0.35 MB.
2. Fonts: remove the two Google Fonts `@import` lines from the Tailwind CSS and self-host Inter and Sora (snippet in the report, fix 2).
3. Gallery: resize the uploaded photos to 1200 px WebP (they are up to 6.7 MB each, 33 MB for the page) and resize new uploads automatically (fix 5).
4. Only load Livewire, Flux and the app script on pages that use them (fix 6).
5. Ask GoDaddy to turn off their injected "performance monitoring" scripts (fix 9).

## Waiting on the directors (not done on purpose)

- Worksop and Wakefield are named on route pages: keep (they're served) or remove to match the Google Business Profile service area?
- Real client sectors for the corporate page (now says manufacturing and engineering firms to offices).
- **Ltd VAT number** for the footer line (the registered office, 32 Eyre Street, Sheffield S1 4QZ, is now in every footer).
- **Two-company set-up:** check with Sheffield City Council licensing (or a licensing solicitor) that PVT LTD taking payment for non-VAT bookings is fine under OP037. Then the Terms/Privacy/Cancellation pages say which company you contract with (wording in review/round2-compliance.md item 2).
- **Privacy policy rewrite** (who we share data with, retention, ICO complaint, cookies): draft in review/round2-compliance.md item 4; needs the ICO registration number(s) and your retention periods.
- **Terms updates** (drafts in review/round2-compliance.md items 7, 9, 11-13, 17, 18, 21): VAT wording, the surcharge list, waiting rates, flight tracking, assistance dogs at no extra charge, complaints contact, and softening clauses that are likely unenforceable (chargebacks, 24h amendments, "regardless of cause", "howsoever caused", 7-day complaints).
- **Booking and open-account forms (Command Centre, needs a deploy):** final button "Book and pay £X"; replace "I accept the Privacy Policy" tick with a short notice; lighter grey for placeholders and helper text so they pass contrast (review/round2-accessibility.md items 4, 6, 10).
- **Google Tag Manager:** remove the Conversion Linker / Ads tags now that ads have stopped.
- **Gallery photos (admin):** delete the duplicate uploads (three-car line-up shows 3 times, saloon row twice) and generate thumbnails.
- Directors, 9 Dec 2026: no PVT LTD on the website; keep the "taxi" wording; ICO number not shown.
