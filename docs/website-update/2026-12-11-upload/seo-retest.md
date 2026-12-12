# SEO retest, centralexecutivetransfers.co.uk (12 Dec 2026)
Read-only GET/HEAD only, authorised by Abdi (director) for this task. Raw data: /tmp/claude-0/s/181899906569/scratchpad/site/raw/audit.json

## Scorecard
| Area | Result |
|---|---|
| 1 Canonicalisation | PASS with 1 minor issue. http-www takes 2 hops. |
| 2 robots / sitemap / llms | PASS (robots is open, sitemap clean) |
| 3 Per-page on-page (29 URLs) | PASS, no title/desc/h1/canonical/og/JSON-LD failures |
| 4 noindex pages | ISSUE: /booking-success is not noindex |
| 5 Speed signals | PASS with notes |
| 6 Links / mixed content | PASS |

### 1 Redirects (all 301 unless noted)
- http://apex -> https apex: 1 hop. https://www -> apex: 1 hop.
- http://www -> https://www -> apex: 2 hops (requested: one 301). Minor.
- /index.php, /public/index.php, /home, /header, /footer -> / (1 hop each).
- vip-chauffeur-sheffield -> /executive-chauffeur-sheffield; corporate-chauffeur-sheffield -> /corporate-travel-sheffield; airport-transfer-company-sheffield -> /airport-transfers-sheffield; minibus-hire-sheffield-1 -> /minibus-hire-sheffield. All 1 hop, final 200.

### 2 Files
- robots.txt: `User-agent: *` / `Disallow:` (allows everything). It has no Sitemap: line and does not block /admin, /account or /booking-success.
- sitemap.xml: 29 URLs, no duplicates, lastmod on all (2026-12-09), no retired pages. Every URL returns 200 with no redirect, and each canonical equals its URL.
- llms.txt: 200, accurate summary (fleet, fixed prices, phone).

### 3 Sitemap pages
All 29: status 200, one h1, canonical = URL, `index, follow`, og:url = URL. Titles are 51-60 chars and descriptions 126-154 chars. No duplicate titles or descriptions. JSON-LD parses on every page that has it. All 23 FAQPage pages have a question count equal to the visible FAQ count (checked per page, e.g. Manchester 8/8, Doncaster 5/5).
Types: home = LocalBusiness + WebSite; service and route pages = LocalBusiness + Service + FAQPage + BreadcrumbList.
| Page | Issue |
|---|---|
| /booking, /cancellation-policy, /privacy-policy, /terms-and-conditions, /gallery | No JSON-LD (low value on legal pages. Add WebPage/ImageGallery/Breadcrumb at most) |
| /gallery | 1 of 3 images has no width/height |
| /booking | Indexable and in the sitemap at priority 0.9. It is a form page with thin content. Check it has real copy, or noindex it and remove it from the sitemap. |
| / | No BreadcrumbList (not needed). No AggregateRating/Review anywhere (fine, avoids spam-markup risk). |
Every other page has no issues.

### 4 noindex
- /account: `noindex, follow` OK. /login 302 -> /admin/login, which is `noindex, follow` OK.
- /booking-success: **200 with no robots meta, and no header X-Robots-Tag.** It returns a bare HTML fragment with no `<head>`, so there is no title or canonical either. It is only reachable post-booking, so the risk is low. Fix it anyway.

### 5 Speed
- Hero is preloaded as AVIF with srcset (640/960/1280) and fetchpriority=high on both pages tested. The home hero img is webp, the route hero img is jpg inside `<picture>` with AVIF sources.
- Render-blocking: two Vite CSS files (preloaded), no sync scripts in head, and 12-24 KB of inline critical CSS. The route page loads the Google Fonts stylesheet in `<head>` (preconnect present). The home page has no fonts link in head.
- Images: width/height on all images checked (home 6, route 5). Below-fold fleet images are lazy. The hero is not lazy.
- Gzip on. Assets: CSS immutable 1 year, images 30 days.
- Weights: fleet-vclass.png is 157 KB. hero-21.jpg is 305 KB (avif is what is preloaded). Fleet PNG/JPG have no AVIF/WebP variants in `<img src>` (could be inside `<picture>`; check).
- HTML is `Cache-Control: no-store` on the home page. This is not a ranking factor but it hurts back/forward cache.
- No field data (CrUX/Lighthouse) was run. Real LCP/INP are unverified.

### 6 Links / mixed content
- Home: 29 internal links, all 200, all in the sitemap. Route page (Manchester): 29 internal, all 200. No http:// resources (only the w3.org SVG namespace string).
- **The booking iframe on the route page points at https://staging.centralexecutivetransfers.co.uk/widget/book.** The live booking funnel depends on staging. If staging is down or blocks framing, bookings fail. Staging should be noindex and blocked from crawling (not checked, the brief covers the live domain only). The same applies to any other page embedding it (only the route page was checked).

## Prioritised fixes
Blocker: none for on-site SEO.
Important
1. Add noindex (meta or X-Robots-Tag) and a full layout/head to /booking-success.
2. Confirm that depending on the staging widget is deliberate. Make sure staging pages (e.g. /widget/book) carry noindex, and have a monitoring alert. A staging outage means lost bookings.
3. Add `Sitemap: https://centralexecutivetransfers.co.uk/sitemap.xml` to robots.txt. Consider disallowing /admin, /account, /booking-success.
4. Decide on /booking: unique copy, or noindex and drop from the sitemap.
Nice
5. Make http://www go straight to https apex in one 301.
6. Add WebPage/BreadcrumbList to legal pages and /gallery. Add the missing width/height in /gallery.
7. Serve fleet PNG/JPG as AVIF/WebP. Shrink hero-21.jpg. Consider self-hosting fonts.
8. Remove no-store on HTML if there is no private data on public pages.
9. Run PageSpeed/CrUX for real LCP/INP/CLS.

## Verdict
On-site technical SEO is now clean. Canonicalisation, sitemap, metadata, schema and FAQ parity all pass on all 29 pages, and there are no duplicate titles or descriptions. The remaining on-site items are minor (booking-success noindex, the staging iframe).
What still limits rankings is off-site and content, not markup: backlinks and citations (Google Business Profile, directories, local press), review volume (no review markup, so earn reviews on Google), the thin or templated feel of 14 near-identical airport route pages (same 7-FAQ pattern, so add unique local detail), and unmeasured Core Web Vitals. Allow 2-6 weeks for Google to recrawl the redirects and retired URLs. Google Search Console (index coverage, queries) is the next source of truth and was not available to me.
