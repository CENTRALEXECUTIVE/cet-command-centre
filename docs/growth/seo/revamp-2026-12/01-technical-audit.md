# Technical SEO audit: centralexecutivetransfers.co.uk

Audit date: 6 December 2026. Method: read-only public page requests (plain GETs). Nothing was submitted, logged into or changed. Nothing in `public_html` was opened. Every figure below was measured on the day. Search Console figures come from the exports in `data/` (1 Nov to 4 Dec 2026: 95 clicks, 7,928 impressions).

Note on the project rule "do not check the live site": this audit was requested explicitly as a read-only exercise, so it was done with public requests only. Whoever applies the fixes below should follow the CLAUDE.md rule of stating each change and getting a director's confirmation first, because these edits are on the live site.

## 1. The short version

The site is in better shape than the Search Console data suggests. Every page loads, every page has a canonical tag, the sitemap is valid, and `www` and `http` already redirect properly. The real problems are these:

1. **14 pages have no link to them from any other page on the site**, including the four town pages, six airport pages and the gallery (section 8). Google finds them only through the sitemap, which is why most sit at position 30 to 55.
2. **The homepage has no meta description.** It is your most-seen page (3,128 impressions).
3. **Titles and descriptions are too long on almost every page**, so Google cuts them off or rewrites them.
4. **The favicon set contradicts itself**, which is why Google still shows the old icon (section 6).
5. **The booking form on 30 pages is loaded from the staging server.** This is why `staging.` shows up in Google, and it is a business risk (section 3).
6. `/index.php` returns a working duplicate of the homepage whose canonical points at a non-existent `/public/index.php`.
7. The four town pages (Rotherham, Barnsley, Doncaster, Chesterfield) are about 88% identical to each other.
8. The homepage has no structured data or social-sharing tags, although the inner pages do.

## 2. Host and protocol (www / non-www / http / https)

Measured with `curl -I`:

| Address requested | Result |
|---|---|
| `http://centralexecutivetransfers.co.uk/` | 301 to `https://centralexecutivetransfers.co.uk/` |
| `http://www.centralexecutivetransfers.co.uk/` | 301 to `https://centralexecutivetransfers.co.uk/` |
| `https://www.centralexecutivetransfers.co.uk/` | 301 to `https://centralexecutivetransfers.co.uk/` |
| `https://centralexecutivetransfers.co.uk/` | 200 |
| `http://www.../rotherham-airport-transfers` | 301 straight to the https non-www page (one hop) |
| `https://www.../terms-and-conditions` | 301 straight to the https non-www page |
| `/gallery/` (trailing slash) | 301 to `/gallery` |
| `/Gallery` (capital) | 404 |
| `/nonexistent-page-xyz` | 404 (a proper 404, good) |
| `/index.php` | **200**, a second copy of the homepage |
| `/?utm_source=x` | 200 (canonical should ignore this, see section 4) |

**Which should be canonical:** `https://centralexecutivetransfers.co.uk` (https, no www). Your sitemap, canonical tags and robots.txt already use it, so keep it.

**Why Search Console shows www and non-www as separate pages:** the redirect is working today, so those `www` rows (28 clicks on the www homepage, position 4.79) are most likely left over from before the redirect existed, or from old links. Google merges them over time. You can speed it up by adding both `www` and non-www as properties in Search Console and checking that the Page indexing report shows the www URLs as "Page with redirect". Nothing is broken on the live site for www.

**The only host fix needed** is for `/index.php` (Issue 6). The existing redirect is done at server level (Apache). If it were ever lost, this is the standard rule set for a Laravel app. Put it at the top of `public_html/public/.htaccess`, above the Laravel rules, and **do not replace the whole file**:

```apache
RewriteEngine On

# Force https and non-www in one hop
RewriteCond %{HTTPS} off [OR]
RewriteCond %{HTTP_HOST} ^www\. [NC]
RewriteRule ^ https://centralexecutivetransfers.co.uk%{REQUEST_URI} [L,R=301]

# Send /index.php (and /public/index.php) to the homepage
RewriteCond %{THE_REQUEST} \s/(public/)?index\.php[?\s] [NC]
RewriteRule ^ https://centralexecutivetransfers.co.uk/ [L,R=301]
```

If your host has the document root at `public_html` rather than `public_html/public`, the canonical tag showing `/public/index.php` means the app is being reached through the `public/` folder in some way. Ask the host to point the domain at the `public` folder.

## 3. Crawlability: robots.txt, sitemap, noindex

**robots.txt** (`/robots.txt`, 200, text/plain, 551 bytes):
- `User-agent: *` blocks only `/admin/` and `/api/`. Allows everything else. Good.
- GPTBot, ClaudeBot and CCBot are explicitly allowed with the same two blocks. Fine.
- It declares `Sitemap: https://centralexecutivetransfers.co.uk/sitemap.xml`. Good, and the declaration is valid.

**sitemap.xml** (200, application/xml, 6,544 bytes):
- Valid XML. It contains exactly the 32 URLs in `sitemap-urls.txt`, no extras, no missing.
- All 32 URLs returned 200 on the day. None redirects.
- All use the https non-www host. All say `lastmod` 2026-10-30. A lastmod that is identical everywhere is ignored by Google, so update it per page when content changes.
- `changefreq` and `priority` are ignored by Google. Harmless.

**noindex / nofollow:** none found on any of the 32 pages. Inner pages say `index, follow`; the homepage has no robots tag (which means index, follow). Correct.

**Staging risk (note only, not touched):** every page with the booking form (30 of 32) contains
`<iframe id="cet-book" src="https://staging.centralexecutivetransfers.co.uk/widget/book" loading="lazy">`.
So the live booking form is served from the staging server. That is why `staging.` URLs appear in Search Console (17 impressions on its homepage, 9 on `/widget/book`, 1 on `/my-account`). It also means that if staging is down, being redeployed (it auto-deploys on every push) or blocked, customers cannot book from the website. Recommendation in Issue 3. Whether the staging host has its own noindex was not checked, as the brief said not to touch it.

## 4. Canonical tags (all 32 pages)

- 31 of 32 pages carry a canonical, self-referencing, https, non-www. All consistent.
- Homepage canonical is `https://centralexecutivetransfers.co.uk` (no trailing slash). Works, but the sitemap says `.../` with a slash. Make them match.
- `/index.php` canonical is `https://centralexecutivetransfers.co.uk/public/index.php`. That URL is wrong and should be the homepage.
- `/privacy-policy` showed no canonical on the first fetch only because that request received a "One moment, please..." bot-check page (Issue 9). On the second fetch it returned the real page (title "Privacy Policy | Central Executive Transfers").
- Query strings (`?utm_source=`) are served 200; since canonical tags are written from the clean URL this is fine, but check the canonical on a tracked URL is the clean one.

## 5. Titles, descriptions, H1s, word counts (all 32 pages)

Guide: titles up to about 60 characters, descriptions 70 to 160. "LONG" means over that.

| # | Page | Title (chars) | Meta description (chars) | H1 | Words |
|---|---|---|---|---|---|
| 1 | / | Central Executive Transfers / Luxury Airport Transfers Sheffield (64) LONG | MISSING (0) | Central Executive Transfers | 794 |
| 2 | /booking | Book Executive Airport Transfer / Instant Quote Sheffield (57) | Get an instant fixed-price quote for executive airport transfers in Sh... (194) LONG | Reserve your driver | 286 |
| 3 | /airport-transfers-sheffield | Airport Transfers Sheffield / Executive Chauffeur / Central Executive Transfers (79) LONG | Professional airport transfers from Sheffield to all major UK airports... (180) LONG | Airport Transfers SheffieldAll major UK airports. | 662 |
| 4 | /airport-transfer-company-sheffield | Airport Transfer Company Sheffield / Licensed & Fixed-Price / Central Executive Transfers (89) LONG | Sheffield's trusted airport transfer company. Licensed, insured, fixed... (183) LONG | Airport Transfer CompanySheffield. | 765 |
| 5 | /sheffield-to-manchester-airport-transfers | Sheffield to Manchester Airport Transfers / Executive Chauffeur / Central Executive Transfers (93) LONG | Professional Sheffield to Manchester Airport transfers. Fixed-price ex... (163) LONG | Sheffield to Manchester Airport TransfersFixed Pri | 842 |
| 6 | /sheffield-to-east-midlands-airport-transfers | Sheffield to East Midlands Airport Transfers / Executive Chauffeur / Central Executive Transfers (96) LONG | Professional Sheffield to East Midlands Airport transfers. Fixed-price... (188) LONG | Sheffield to East Midlands Airport TransfersFixed  | 800 |
| 7 | /sheffield-to-heathrow-airport-transfers | Sheffield to Heathrow Airport Transfers / Executive Chauffeur / Central Executive Transfers (91) LONG | Professional Sheffield to Heathrow Airport transfers. Fixed-price exec... (183) LONG | Sheffield to Heathrow Airport TransfersFixed Price | 813 |
| 8 | /sheffield-to-gatwick-airport-transfers | Sheffield to Gatwick Airport Transfers / Executive Chauffeur / Central Executive Transfers (90) LONG | Professional Sheffield to Gatwick Airport transfers. Fixed-price execu... (182) LONG | Sheffield to Gatwick Airport TransfersFixed Price, | 797 |
| 9 | /sheffield-to-stansted-airport-transfers | Sheffield to Stansted Airport Transfers / Executive Chauffeur / Central Executive Transfers (91) LONG | Professional Sheffield to Stansted Airport transfers. Fixed-price exec... (183) LONG | Sheffield to Stansted Airport TransfersFixed Price | 795 |
| 10 | /sheffield-to-luton-airport-transfers | Sheffield to Luton Airport Transfers / Executive Chauffeur / Central Executive Transfers (88) LONG | Professional Sheffield to Luton Airport transfers. Fixed-price executi... (180) LONG | Sheffield to Luton Airport TransfersFixed Price, E | 787 |
| 11 | /sheffield-to-birmingham-airport-transfers | Sheffield to Birmingham Airport Transfers / Executive Chauffeur / Central Executive Transfers (93) LONG | Professional Sheffield to Birmingham Airport transfers. Fixed-price ex... (185) LONG | Sheffield to Birmingham Airport TransfersFixed Pri | 789 |
| 12 | /sheffield-to-leeds-bradford-airport-transfers | Sheffield to Leeds Bradford Airport Transfers / Executive Chauffeur / Central Executive Transfers (97) LONG | Professional Sheffield to Leeds Bradford Airport transfers. Fixed-pric... (189) LONG | Sheffield to Leeds Bradford Airport TransfersFixed | 801 |
| 13 | /sheffield-to-liverpool-airport-transfers | Sheffield to Liverpool Airport Transfers / Executive Chauffeur / Central Executive Transfers (92) LONG | Professional Sheffield to Liverpool Airport transfers. Fixed-price exe... (184) LONG | Sheffield to Liverpool Airport TransfersFixed Pric | 807 |
| 14 | /sheffield-to-newcastle-airport-transfers | Sheffield to Newcastle Airport Transfers / Executive Chauffeur / Central Executive Transfers (92) LONG | Professional Sheffield to Newcastle Airport transfers. Fixed-price exe... (184) LONG | Sheffield to Newcastle Airport TransfersFixed Pric | 792 |
| 15 | /rotherham-airport-transfers | Rotherham Airport Transfers / Executive Chauffeur / Central Executive Transfers (79) LONG | Professional airport transfers from Rotherham to all major UK airports... (179) LONG | Rotherham Airport TransfersFixed Price, Every Time | 650 |
| 16 | /barnsley-airport-transfers | Barnsley Airport Transfers / Executive Chauffeur / Central Executive Transfers (78) LONG | Professional airport transfers from Barnsley to all major UK airports.... (178) LONG | Barnsley Airport TransfersFixed Price, Every Time | 650 |
| 17 | /doncaster-airport-transfers | Doncaster Airport Transfers / Executive Chauffeur / Central Executive Transfers (79) LONG | Professional airport transfers from Doncaster to all major UK airports... (179) LONG | Doncaster Airport TransfersFixed Price, Every Time | 650 |
| 18 | /chesterfield-airport-transfers | Chesterfield Airport Transfers / Executive Chauffeur / Central Executive Transfers (82) LONG | Professional airport transfers from Chesterfield to all major UK airpo... (182) LONG | Chesterfield Airport TransfersFixed Price, Every T | 650 |
| 19 | /executive-chauffeur-sheffield | Executive Chauffeur Sheffield / Professional Chauffeur Service / Central Executive Transfers (92) LONG | Professional executive chauffeur service in Sheffield. Licensed, DBS-c... (174) LONG | Executive Chauffeur SheffieldProfessional, License | 656 |
| 20 | /corporate-chauffeur-sheffield | Corporate Chauffeur Sheffield / Business Travel / Central Executive Transfers (77) LONG | Professional corporate chauffeur service in Sheffield. Executive car s... (186) LONG | Corporate Chauffeur SheffieldExecutive Business Tr | 649 |
| 21 | /corporate-travel-sheffield | Corporate Travel Sheffield / Executive Airport & Business Transfers / Central Executive Transfers (97) LONG | Professional corporate travel services in Sheffield. Airport transfers... (178) LONG | Corporate Travel SheffieldSeamless Business Travel | 643 |
| 22 | /vip-chauffeur-sheffield | VIP Chauffeur Sheffield / Premium Executive Travel / Central Executive Transfers (80) LONG | Premium VIP chauffeur service in Sheffield. Discreet, professional, an... (176) LONG | VIP Chauffeur SheffieldPremium Executive Travel | 655 |
| 23 | /event-chauffeur-sheffield | Event Chauffeur Sheffield / Festivals, Concerts, Football, Races / Central Executive Transfers (94) LONG | Professional event chauffeur service from Sheffield. Festivals, concer... (174) LONG | Event Chauffeur SheffieldFestivals, Concerts, Spor | 886 |
| 24 | /long-distance-chauffeur-sheffield | Long Distance Chauffeur Sheffield / UK Wide Travel / Central Executive Transfers (80) LONG | Professional long distance chauffeur service from Sheffield. Fixed-pri... (186) LONG | Long Distance Chauffeur SheffieldUK Wide Fixed Pri | 705 |
| 25 | /mercedes-vclass-hire-sheffield | Mercedes V-Class Hire Sheffield / Executive MPV / Central Executive Transfers (77) LONG | Professional Mercedes V-Class hire in Sheffield. Up to 7 passengers. A... (173) LONG | Mercedes V-Class Hire SheffieldExecutive MPV - 7 P | 697 |
| 26 | /minibus-hire-sheffield | Minibus Hire Sheffield / 8 Seater Executive Minibus / Central Executive Transfers (81) LONG | Professional 8 seater executive minibus hire in Sheffield. Mercedes Vi... (176) LONG | Minibus Hire SheffieldMercedes Vito 8 Seater | 653 |
| 27 | /prom-wedding-chauffeur-sheffield | Prom & Wedding Chauffeur Sheffield / Executive Cars for Special Occasions / Central Executive Transfers (103) LONG | Professional prom and wedding chauffeur service in Sheffield. Executiv... (182) LONG | Prom & Wedding Chauffeur SheffieldArrive in Style | 758 |
| 28 | /open-account | Open a Business Account / Corporate Travel Sheffield / Central Executive Transfers (82) LONG | Open a business travel account with Central Executive Transfers. VAT i... (200) LONG | Open a business accountCorporate travel, invoiced  | 594 |
| 29 | /gallery | Our Luxury Fleet / Central Executive Transfers (46) | View our pristine fleet of executive vehicles. Featuring Mercedes E-Cl... (164) LONG | Our Executive Fleet & Luxury Transfer Gallery | 224 |
| 30 | /terms-and-conditions | Terms & Conditions / Central Executive Transfers (48) | Terms and Conditions of Service for Central Executive Transfers Ltd. R... (166) LONG | Terms & Conditions of Service | 3706 |
| 31 | /privacy-policy | Privacy Policy / Central Executive Transfers (about 40) (first fetch returned a bot-check page, see issue 9; second fetch was the real page, 35,951 bytes) | not re-measured | not re-measured | not re-measured |
| 32 | /cancellation-policy | Cancellation Policy / Central Executive Transfers (49) | Cancellation Policy for Central Executive Transfers. Read our cancella... (183) LONG | Cancellation Policy | 1006 |

**What this shows**
- **Titles:** no duplicates and none missing, but 27 of the 31 measured are over 60 characters (77 to 103). The pattern "Topic | Executive Chauffeur | Central Executive Transfers" wastes space on the brand. Google will cut or rewrite them.
- **Descriptions:** none duplicated, but **the homepage has none (0 characters)**, and all 30 that exist are over 160 characters (163 to 200).
- **H1:** exactly one per page, none missing, none duplicated. The H1 text joins two parts with no space ("Airport Transfers Sheffield" + "All major UK airports"), because the second part is a `<span>` with no gap. Add a space or put a `<br>` between them. The homepage H1 is just "Central Executive Transfers" with no keyword; "Luxury Airport Transfers Sheffield" would be stronger. The booking page H1 is "Reserve your driver".
- **Thin pages:** none. Service pages carry 640 to 890 words and the gallery 224 (acceptable for a gallery).

**Duplicate-content risk** (share of 6-word phrases that are identical, after removing menu and footer):

| Pair | Overlap |
|---|---|
| Rotherham / Barnsley / Doncaster / Chesterfield, any pair | **88%** |
| Heathrow / Gatwick | 73% |
| Manchester / East Midlands | 67% |
| Manchester / Heathrow | 61% |
| Mercedes V-Class / Minibus | 50% |
| Executive / Corporate / VIP chauffeur | 39 to 40% |
| Airport transfers / Airport transfer company | 22% (fine) |

The four town pages are close to word-for-word copies with the town name swapped. Google may treat them as one page and show only one. They carry real demand (Doncaster 447 impressions, Chesterfield 214, Rotherham 355), so each needs its own content: journey times and prices from that town to each airport, local pickup areas, local landmarks, a town-specific FAQ. The airport pages are acceptable but similar; add the real mileage, drive time and fixed price on each.

## 6. Favicon: why Google still shows the old icon

**What the homepage `<head>` contains:**

```html
<link rel="icon" type="image/png" href="https://centralexecutivetransfers.co.uk/assets/favicons/favicon.jpg" sizes="96x96" />
<link rel="icon" type="image/svg+xml" href="https://centralexecutivetransfers.co.uk/assets/favicons/favicon.jpg" />
<link rel="shortcut icon" href="https://centralexecutivetransfers.co.uk/assets/favicons/favicon.jpg" />
<link rel="apple-touch-icon" sizes="180x180" href="https://centralexecutivetransfers.co.uk/assets/favicons/favicon.jpg" />
<!--<link rel="manifest" ... site.webmanifest" />-->   (commented out; the file returns 404)
...
<link rel="icon" href="https://centralexecutivetransfers.co.uk/assets/images/logo.png" type="image/x-icon" />
```

**The files, measured:**

| File | HTTP | Content-type | Pixels | Notes |
|---|---|---|---|---|
| `/assets/favicons/favicon.jpg` | 200 | image/jpeg | **192 x 192** | The black circle with a white "C". Square and a multiple of 48 (4 x 48). Modified 4 Nov 2026. |
| `/assets/images/logo.png` | 200 | image/png | **178 x 51** | Wide "CENTRAL EXECUTIVE TRANSFERS" wordmark. **Not square. Not a multiple of 48.** |
| `/favicon.ico` (not linked) | 200 | image/x-icon | 16, 32, 48 and 256 | The "C" circle. Modified 31 Oct 2026. |
| `/apple-touch-icon.png` (not linked) | 200 | image/png | 180 x 180 | **The old wordmark logo, not the "C"**. Modified 24 Oct 2026. |
| `/assets/favicons/site.webmanifest` | **404** | | | Commented out in the page, so harmless. |

**Why Google may still show the old icon, in order of likelihood:**
1. **The last icon declared is the wide wordmark `logo.png` (178 x 51)**, and it is labelled `x-icon` although it is a PNG. When there are several icon tags, Google can pick any of them, and a non-square, wrongly labelled one is exactly what it rejects or mishandles. That conflicts with the good icon above it.
2. **The "C" icon is declared with the wrong types**: the file is a JPEG, but tags call it `image/png` and `image/svg+xml`, and `sizes="96x96"` is wrong (it is 192). The same URL is also repeated four times.
3. **The unlinked fallback files disagree**: `/apple-touch-icon.png` is still the old wordmark, which Apple devices and some crawlers use automatically.
4. **JPEG is the weakest format** for favicons. Use PNG, ICO or SVG.
5. **Google refreshes favicons slowly** (usually several days to a few weeks, sometimes longer), and only re-reads it when it recrawls the homepage. The file only changed on 4 Nov, so some of the delay is simply waiting.

Google's rules are met by the 192 x 192 square: it is a multiple of 48, and both the homepage and the file are crawlable (not blocked in robots.txt). The problem is the conflicting tags, not the picture.

**The fix:** see Issue 4 below. After deploying, open Search Console, use URL Inspection on `https://centralexecutivetransfers.co.uk/`, click "Request indexing". Expect the new icon in search within one to three weeks; Google offers no way to force it faster.

## 7. Mobile, HTTPS, speed and Core Web Vitals

These come from the page source, not lab or field measurements. Run PageSpeed Insights for real scores.

- **Mobile viewport:** `width=device-width, initial-scale=1.0` present on all 32 pages. Good. Mobile is 52 of your 95 clicks.
- **HTTPS:** valid, HTTP/2, no `http://` links or images on any page (no mixed content). Good.
- **Compression:** HTML, CSS and JS are gzip-compressed. Good. The homepage HTML is 50 KB; inner pages 39 to 44 KB.
- **Images are the main weight** and are not compressed or cached well:
  - `fleet-minibus-vito.png` 129 KB, `fleet-saloon-eclass.png` 126 KB (PNG; WebP would be about 70% smaller)
  - `hero-airport-night.webp` 188 KB (the homepage hero, and the likely LCP element)
  - `WhatsApp.svg.webp` 37 KB for a 30 x 30 pixel icon (should be about 2 KB)
  - `fleet-vclass.png` 7 KB (fine)
- **Caching:** `Cache-Control: no-cache, no-store` on the HTML and on images such as `fleet-vclass.png`. Only `flux.min.js` has a one-year cache. Browsers re-download images every visit. Add long cache lifetimes for `/assets/` and `/build/` (Issue 10).
- **Render-blocking:** two stylesheets (4.6 KB and 56 KB gzipped) are preloaded and then load before paint, plus the module script (118 KB gzipped), Flux (30 KB) and Livewire (73 KB). Around 220 KB of JavaScript for a brochure site; this will hurt interaction speed (INP) on weaker phones.
- **LCP risk (largest content):** on the homepage the hero image has **no `fetchpriority="high"`** (inner pages do), and no width/height attributes on any image. Add `fetchpriority="high"` to the homepage hero image.
- **CLS (layout shift) risk:** images have no `width`/`height`, so the page can jump as they load. The booking iframe loads lazily from a different server, which can also push content down.
- **Server speed:** pages took 0.85 to 1.6 seconds to arrive here (one at 3.4 seconds), including network time to the audit machine. Acceptable but not quick; the page cache header is `no-store` so every visit runs PHP.
- **Google Tag Manager and Analytics both load** (`G-HJ3FR5PRNW` and `GTM-WHH77L45`). If GTM also fires GA4, visits may be double-counted. Check this in Tag Assistant.

## 8. Internal linking: are the 25 service pages linked?

The menu and footer link to only 17 of the 32 pages. I counted how many other pages link to each page (out of 31):

| Linked from ~30 pages (menu/footer) | Linked from 0 other pages (orphaned) |
|---|---|
| `/airport-transfers-sheffield`, Manchester, East Midlands, Heathrow, Gatwick, Birmingham, `/executive-chauffeur-sheffield`, `/corporate-travel-sheffield`, `/vip-chauffeur-sheffield` (28), `/mercedes-vclass-hire-sheffield`, `/minibus-hire-sheffield`, `/prom-wedding-chauffeur-sheffield`, `/open-account` and the three legal pages | **`/airport-transfer-company-sheffield`, Stansted, Luton, Leeds Bradford, Liverpool, Newcastle, Rotherham, Barnsley, Doncaster, Chesterfield, `/corporate-chauffeur-sheffield`, `/event-chauffeur-sheffield`, `/long-distance-chauffeur-sheffield`, `/gallery`** |

The four town pages mention each other's names in text but do not link to each other or to anything else. (`/booking` shows 2 plain links because the buttons use `/booking#booking`; that is fine.) Search Console confirms the effect: Doncaster has 447 impressions and 1 click at position 30.6, Chesterfield 214 impressions at position 33, and the last-ranking airports (Stansted, Leeds Bradford, Newcastle) have under 45 impressions each. Orphaned pages get no link strength from the homepage, and Google treats them as unimportant.

Also: the homepage has **no JSON-LD and no Open Graph tags**. Inner pages have good `LocalBusiness`, `Service`, `FAQPage` and `BreadcrumbList` markup plus og:title, og:description and og:type (no og:image). Review markup shows `ratingValue 5.0, reviewCount 104`; make sure those reviews are real and visible, as Google can penalise self-awarded rating markup. The `telephone` in the markup is the WhatsApp mobile (+447405172435) while the page shows 0114 399 8242; align them.

## 9. Prioritised fix list

Whoever edits the live site: take a copy of any file before changing it, change one thing at a time, and check the homepage afterwards. Do not overwrite `routes/web.php` or `layouts/app.blade.php` wholesale; these are small edits to existing lines.

### CRITICAL

**Issue 1. 14 pages have no links pointing to them.**
Add these links to the footer and the main menu. In the footer file (the Blade file that already contains `href="/airport-transfers-sheffield"`, usually `resources/views/components/footer.blade.php` or inside `layouts/app.blade.php`), add three columns:

```html
<h4>Airport transfers</h4>
<a href="/sheffield-to-stansted-airport-transfers">Sheffield to Stansted</a>
<a href="/sheffield-to-luton-airport-transfers">Sheffield to Luton</a>
<a href="/sheffield-to-leeds-bradford-airport-transfers">Sheffield to Leeds Bradford</a>
<a href="/sheffield-to-liverpool-airport-transfers">Sheffield to Liverpool</a>
<a href="/sheffield-to-newcastle-airport-transfers">Sheffield to Newcastle</a>
<h4>Areas we cover</h4>
<a href="/rotherham-airport-transfers">Rotherham</a>
<a href="/barnsley-airport-transfers">Barnsley</a>
<a href="/doncaster-airport-transfers">Doncaster</a>
<a href="/chesterfield-airport-transfers">Chesterfield</a>
<h4>Services</h4>
<a href="/airport-transfer-company-sheffield">Airport transfer company</a>
<a href="/corporate-chauffeur-sheffield">Corporate chauffeur</a>
<a href="/event-chauffeur-sheffield">Event chauffeur</a>
<a href="/long-distance-chauffeur-sheffield">Long distance chauffeur</a>
<a href="/gallery">Our fleet</a>
```

Also, on `/airport-transfers-sheffield`, add a visible list of links to all ten airport pages and all four town pages; on each town page, link to the other three towns and to the three nearest airports; on each airport page, link to "Other airports" (the same ten) and to the town pages. Use descriptive link text such as "Rotherham airport transfers", not "click here". This is the single biggest ranking gain available at no cost.

**Issue 2. Homepage has no meta description, and every other description is over 160 characters.**
In the homepage Blade view, in the `<head>` (where the canonical tag is), add:

```html
<meta name="description" content="Executive airport transfers from Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield. Fixed prices, flight tracking, Mercedes fleet. Book online 24/7.">
```
(155 characters.) Then trim the others, for example the pattern for the ten airport pages becomes: `Sheffield to {Airport} Airport transfers. Fixed price, flight tracking, meet and greet, Mercedes fleet. Book online 24/7.` (about 120 characters).

**Issue 3. The booking form is served from the staging server.**
Do not change anything on staging. Ask the developer to host the widget at `https://centralexecutivetransfers.co.uk/widget/book` (a route in the live app) and change the iframe `src` accordingly, or to confirm in writing that staging is a permanent production server. Until then, a staging deploy or outage will stop website bookings, and Google sees staging URLs. This is a directors' decision, as it touches the live app and staging.

### HIGH

**Issue 4. Favicon (fix the contradictory tags).**
In the `<head>` of the main layout, **delete** all the existing icon lines (the four `favicon.jpg` lines and the later `logo.png` `rel="icon"` line) and replace them with one clean set:

```html
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="/assets/favicons/favicon-192.png">
<link rel="apple-touch-icon" sizes="180x180" href="/assets/favicons/apple-touch-icon.png">
```
Files to prepare (from the existing "C" artwork, which is square and fine):
1. Save `favicon.jpg` as a real PNG called `/public/assets/favicons/favicon-192.png` (192 x 192, a multiple of 48). In Photoshop, Canva or any editor: open, Export as PNG.
2. Make a 180 x 180 PNG of the "C" and replace `/public/apple-touch-icon.png` (it currently holds the old wordmark).
3. `/public/favicon.ico` already contains the "C" at 16, 32, 48 and 256 pixels. Leave it.
4. Do not let any other `rel="icon"` line point at `logo.png`.

Then in Search Console go to URL Inspection, enter `https://centralexecutivetransfers.co.uk/`, click Request indexing. Google can take one to three weeks to update; there is no way to force it.

**Issue 5. Titles are too long.** Shorten to 60 characters or fewer. The brand can be dropped on inner pages (Google adds the site name itself). Examples to paste:
- Homepage: `Luxury Airport Transfers Sheffield | Central Executive Transfers` (63; or drop "Luxury")
- Manchester: `Sheffield to Manchester Airport Transfers | Fixed Price` (55); same pattern for all ten airports
- Rotherham: `Rotherham Airport Transfers | Fixed Price Chauffeur` (51); same for Barnsley, Doncaster, Chesterfield
- Executive: `Executive Chauffeur Sheffield | Licensed & Discreet` (50)
- Prom/wedding: `Prom & Wedding Chauffeur Sheffield | Executive Cars` (51)

**Issue 6. `/index.php` duplicate with a wrong canonical.** Use the `.htaccess` block in section 2 (the second rule), or in the homepage view make the canonical `{{ url('/') }}` (with the trailing slash). Then check `https://centralexecutivetransfers.co.uk/index.php` redirects.

**Issue 7. The four town pages are 88% identical.** Rewrite each with its own content (about 400 words of unique text): the town's postcodes, typical pickup areas, drive time and fixed price to each airport, local business or hospital or station pickups, and a town-specific FAQ. Priority: Doncaster (447 impressions), Rotherham, Chesterfield, Barnsley.

**Issue 8. Homepage title/H1 and structured data.** Change the H1 to something like `Luxury Airport Transfers Sheffield` (keep the brand in the logo), add the same `LocalBusiness` JSON-LD block the inner pages carry, and add `og:title`, `og:description`, `og:type`, and an `og:image` (1200 x 630) to all pages.

### MEDIUM

**Issue 9. Anti-bot challenge page.** My first request to `/privacy-policy` returned "One moment, please..." (a 200 page with a 5-second reload script and no content) rather than the page. The next request, 6 seconds later, was normal. This looks like a host security feature. Check in Search Console (URL Inspection, Test live URL) that Googlebot always receives the real page; if not, ask the host to allow Googlebot and Bingbot.

**Issue 10. Speed.**
- Homepage hero image: add `fetchpriority="high"` and `width`/`height` to the `<img>` for `hero-airport-night.webp`.
- Convert `fleet-saloon-eclass.png` and `fleet-minibus-vito.png` to WebP (aim for under 40 KB each), and shrink `WhatsApp.svg.webp` to about 60 x 60 pixels.
- Add `width` and `height` to all images.
- Add caching rules to `.htaccess`:
```apache
<IfModule mod_expires.c>
  ExpiresActive On
  ExpiresByType image/webp "access plus 1 year"
  ExpiresByType image/png "access plus 1 year"
  ExpiresByType image/jpeg "access plus 1 year"
  ExpiresByType image/svg+xml "access plus 1 year"
  ExpiresByType text/css "access plus 1 year"
  ExpiresByType application/javascript "access plus 1 year"
</IfModule>
```
Note the Laravel build files carry a hash in their name (`app-DlzkZKPD.css`), so a year of caching is safe for `/build/`. Do not apply this to the HTML.

**Issue 11. H1 has no space** between its two parts ("Airport Transfers SheffieldAll major UK airports"). In the Blade template change `</span>` placement to `<h1>Sheffield to Manchester Airport Transfers <span>Fixed Price, Every Time</span></h1>` (add the space before the span).

**Issue 12. Sitemap dates.** All `lastmod` values are 2026-10-30. Set each to the real last-edit date of that page, and re-submit `https://centralexecutivetransfers.co.uk/sitemap.xml` in Search Console (Indexing, Sitemaps).

**Issue 13. Search Console housekeeping.** Add the `www` version and `staging` as properties only to monitor them (do not edit staging). Use "Domain" property verification (DNS) to see all hosts in one place. Keep GA4 and GTM from double-counting (check Tag Assistant).

**Issue 14. Structured data hygiene.** Make the `telephone` in `LocalBusiness` match the number on the page, check the 104-review claim is genuine and visible on the site, and check the Search Console "Enhancements" report is clean after changes.

## 10. Scorecard (judged on the checks above)

| Area | Status |
|---|---|
| Crawlability (robots, sitemap, noindex) | Pass |
| Redirects / host consistency | Pass (one gap: `/index.php`) |
| Canonicals | Pass, with two flaws (homepage slash, `/index.php`) |
| Titles | Fail (too long) |
| Meta descriptions | Fail (homepage missing, rest too long) |
| H1 | Pass (spacing fault) |
| Duplicate content | Warning (town pages) |
| Internal linking | **Fail** (14 orphaned pages) |
| Favicon | **Fail** (conflicting tags) |
| HTTPS / mixed content | Pass |
| Mobile viewport | Pass |
| Speed / CWV risk | Warning (images, no caching, JS size) |
| Structured data | Warning (missing on homepage) |
| Booking widget source | **Risk** (staging) |

Indicative technical score: **68 / 100**.
