# Technical SEO checklist: what is still missing after the update upload

Checked: live robots.txt, sitemap.xml and status codes (read-only GETs), `views/`, `web.php`, `htaccess-live`, `update/updated/*.html`, `update/files/*`, `update/CHANGES.md`.

Status key: DONE = already in update/. MISSING = nothing in update/ covers it. PARTIAL = update/ covers part of it.

## Verified clean in update/updated (29 pages)
- Each page has one `<h1>`.
- Each page has a self-referencing canonical, and `og:url` equals the canonical on all 29.
- Each canonical matches its sitemap `<loc>`. There are 29 URLs in `update/files/sitemap.xml`, with no trailing slashes and no retired pages.
- Internal links are clean root-relative, canonical URLs. None point to retired pages, `-1`, `/home`, `index.php` or no-"to" URLs.
- Viewport meta is present on every page.
- JSON-LD parses on every page (the 29 pages have 0 errors). Images all have alt text and width/height. Below-the-fold images are lazy.
- No hreflang is needed (UK only).
- 404 handling is correct. The `/{slug}` route uses `abort_unless(view()->exists(), 404)`, and a live junk URL returned a true 404.

## BLOCKERS

### B1. No http to https and www to non-www rule (MISSING)
- Live `http://` and `http://www.` return 200 with the bot-check page instead of a 301.
- `htaccess-live` has no such rule, and `htaccess-redirects.txt` does not add one.
- Fix in `public/.htaccess`: put this immediately after `RewriteEngine On`. It goes before the Authorization lines, the trailing-slash rule and the front-controller rule:
```apache
# 1. Force https + non-www in ONE hop (keep ACME/AutoSSL validation reachable)
RewriteCond %{REQUEST_URI} !^/\.well-known/ [NC]
RewriteCond %{HTTPS} !=on [OR]
RewriteCond %{HTTP_HOST} ^www\. [NC]
RewriteRule ^ https://centralexecutivetransfers.co.uk%{REQUEST_URI} [L,R=301]
```
- If the server sits behind a proxy and `%{HTTPS}` is always off, that rule loops. Use this variant, which has no OR chain:
```apache
RewriteCond %{HTTP:X-Forwarded-Proto} =http [NC,OR]
RewriteCond %{HTTP_HOST} ^www\. [NC]
RewriteRule ^ https://centralexecutivetransfers.co.uk%{REQUEST_URI} [L,R=301]
```
- Bot-check caveat: the "One moment, please..." page is served by the host, not Laravel.
  - If it is injected before Apache reads `.htaccess` (a WAF or Imunify360-style layer), the rule cannot fix it. In that case ask GoDaddy to enable "Force HTTPS" in cPanel (Domains > Force HTTPS Redirect), which does the same thing at the host level.
  - After uploading, test with `curl -sI http://centralexecutivetransfers.co.uk/` and `curl -sI http://www.centralexecutivetransfers.co.uk/foo`. Both must give `301` with `location: https://centralexecutivetransfers.co.uk/...`.
  - Also test with a Googlebot user agent. If the bot-check still intercepts it, ask the host to allowlist Googlebot and Bingbot. A JS challenge that crawlers cannot pass is a crawl blocker in its own right.
- Placement ambiguity: `htaccess-speed.txt` says "top of public_html/.htaccess" but `htaccess-redirects.txt` says `public_html/public/.htaccess`.
  - The live `/public/index.php` returns 200, which suggests the document root is `public_html` with a root `.htaccess` rewriting into `public/`.
  - If so, add the https/www block, the `index.php` rule (B2) and the redirect block to the root `.htaccess` too, or confirm which file Apache reads first.
  - Run `curl -sI https://centralexecutivetransfers.co.uk/public/` to find out.

### B2. `/index.php` duplicate (PARTIAL)
- `htaccess-redirects.txt` has the rule `RewriteCond %{THE_REQUEST} \s/+index\.php[\s?]` plus `RewriteRule ^index\.php$ / [R=301,L]`, which is fine.
- Live `/index.php` is 200, and its canonical is `https://centralexecutivetransfers.co.uk/public/index.php`.
- The `/public/index.php` URL is also 200, so the rule must catch both paths. Change the block to:
```apache
RewriteCond %{THE_REQUEST} \s/+(public/)?index\.php[/?\s] [NC]
RewriteRule ^ / [R=301,L]
```
- It must sit ABOVE the `index.php` front-controller line (`RewriteRule ^ index.php [L]`). Rewrites, which are internal, do not match `THE_REQUEST`, so there is no loop.
- Order of the blocks: https/www block, then index.php/retired redirects, then the Authorization lines, then the trailing-slash rule, then the front controller.
- The update's rule is anchored `^index\.php$` and uses `[ \s?]`, which is fine, but it does not cover `/public/index.php`.

### B3. `/home` duplicate homepage, canonical `/home` (MISSING)
- Live `/home` returns 200 with `<link rel="canonical" href=".../home">`. It comes from `layouts/app.blade.php` line 19, `url()->current()`, and the `frontend.pages.home` view.
- `web.php` already has `Route::view('/', 'frontend.pages.home')`, but the `/{slug}` catch-all also serves `/home`.
- Fix in `web.php`, above the catch-all:
```php
Route::redirect('/home', '/', 301);
```
- Or add `RewriteRule ^home/?$ / [R=301,L]` to `.htaccess`.
- Also stop the catch-all from serving partials (see B5).

### B4. Retired pages and `minibus-hire-sheffield-1` still live and indexable (PARTIAL)
- DONE: the 3 retired URLs get 301s in `htaccess-redirects.txt`. All three targets are valid, canonical, indexable pages.
  - airport-transfer-company-sheffield to airport-transfers-sheffield
  - vip-chauffeur-sheffield to executive-chauffeur-sheffield
  - corporate-chauffeur-sheffield to corporate-travel-sheffield
- DONE: the new sitemap omits all three.
- MISSING:
  - `minibus-hire-sheffield-1` has no redirect. Live it returns 200 with a canonical to `/minibus-hire-sheffield`. It is thin, duplicate-ish and still crawlable. Add:
    `RewriteRule ^minibus-hire-sheffield-1/?$ /minibus-hire-sheffield [R=301,L]`
  - The `.blade.php` files for the retired pages and the `-1` page must be deleted (CHANGES.md step 5 only says "delete or don't upload"). Otherwise, if the `.htaccess` rules are lost, the old pages come back.
    - The files are `frontend/pages/airport-transfer-company-sheffield.blade.php`, `vip-chauffeur-sheffield.blade.php`, `corporate-chauffeur-sheffield.blade.php` and `minibus-hire-sheffield-1.blade.php`.
    - Do the same for the `frontend/layouts/*` copies of them.
  - The 3 retired URLs are in the LIVE sitemap. They are replaced by the new `sitemap.xml`. Make sure that file is actually overwritten, then resubmit it in Search Console.
  - The redirect rules use `[R=301,L]` without `NE`. That is fine, as the targets have no special characters.

### B5. Partials, auth and junk pages served as public routes (MISSING)
The `/{slug}` catch-all serves ANY `frontend.pages.*` view. The live results were:
- `/footer` returns 200. It is an empty-title partial, so crawlers can index a page with no title or `<h1>`.
- `/header` returns 500 (renders a server error to bots).
- `/home_page` returns 404, as it is in a subfolder or fails.
- `/register` returns 500 (`Server Error` page).
- `/account` returns 200, titled "My Account", with canonical `/account` and no `noindex`. It is a login-gated page.
- `/booking-success` returns 200 with no title, canonical or robots tag.

Fixes (any one of these):
- Whitelist in `web.php`:
```php
Route::get('/{slug}', function (string $slug) {
    abort_if(in_array($slug, ['footer','header','home','home_page','booking-success'], true), 404);
    ...
```
- Or move the partials out of `frontend/pages/` to `frontend/partials/`. This is the cleaner fix.
- Fix the `/register` 500 (route or view missing). Either disable the route (404) or make it work.
- Also add `noindex` to `/account`, `/booking-success`, `/login`, `/register` and the `/track/*` pages. Use `<meta name="robots" content="noindex, nofollow">`.
- Do NOT add `Disallow:` for these in robots.txt. A disallowed URL cannot show Google its `noindex`.

## IMPORTANT

### I1. `seo.blade.php` layout cannot carry the new head (MISSING in update/)
- The update ships rendered HTML. CHANGES.md step 2 says "copy the `<head>` ... into the Blade view".
- `layouts/seo.blade.php` has only these yields and stacks: `title`, `description`, `keywords`, `canonical`, `og_title`, `og_description`, `@stack('schema')` (line 35), `@stack('styles')` (line 40), `@yield('content')` (194) and `@stack('scripts')` (196).
- The new pages need `og:url`, `og:image`, `og:site_name`, `og:locale`, the Twitter tags, the hero `<link rel="preload">`, the Consent Mode default script before GTM, the cookie bar and the footer. These have no home in the layout.
- If the web person pastes them inside `@section`/`@push('schema')` it works, but it is fragile. If they paste a whole `<head>` into a page that `@extends` the layout, the result is duplicate `<title>`, `<html>` and tags in the body.
- Fix: edit the one layout once.
  - Add `@stack('head')` after line 35.
  - Add `@yield('og_url')`, `@yield('og_image')` and `@yield('robots')`.
  - Make line 34 `<meta name="robots" content="@yield('robots','index, follow')"/>`.
  - Put the Consent Mode `gtag('consent','default',...)` script BEFORE the GTM snippet (lines 3-7). GTM currently loads first. Consent defaults must precede it or the "denied until Accept" behaviour does not hold.
  - Put the cookie bar and its script in the layout once instead of in 29 pages.
- `index.html` hard-codes `data-csrf="..."` and absolute `/livewire/...?id=` URLs from the rendered output. Never paste those into Blade. Take only the head content, the section text and the schema.

### I2. noindex on non-landing pages (MISSING)
- `booking.html` and `open-account.html` are in the new sitemap and have `index, follow`. That is acceptable: they are conversion pages with unique titles and ~2 KB of copy.
- Keep them indexable only if you want "book executive transfer" traffic. `booking` has thin content around a Livewire form.
- Add `noindex, follow` to: `booking-success`, `account`, `login`, `register`, `user/*`, `track/*`, `/password/*`.
- `robots.txt` (live, 551 bytes, last modified 26 Jan 2026) blocks only `/admin/` and `/api/`. Fine as it is. It declares `Sitemap: https://centralexecutivetransfers.co.uk/sitemap.xml`, which is correct.
- Optional: add `Disallow: /livewire/` is NOT recommended, as it blocks the JS that renders the page. Do not do it.
- `llms.txt` is in `update/files/` and is 404 live today. Upload it to `public/`.

### I3. Sitemap (mostly DONE)
- DONE: 29 canonical URLs, no retired pages, `lastmod` present.
- PARTIAL: every `lastmod` is `2026-12-09`. That is accurate for this release, but tie it to real change dates. Google ignores a constant `lastmod`.
- `priority` is ignored, so it is harmless. Do not add `changefreq`.
- The "-to-" URLs match the canonicals and the route aliases. No change needed.
- Upload `files/sitemap.xml` to `public/sitemap.xml`. Check the live copy does not stay (it still lists the retired pages, 32 `<loc>`).
- Confirm the file is served as `application/xml` and is not cached by `Expires` for more than 1 hour.

### I4. 404 and error pages (PARTIAL)
- Correct status codes: unknown slugs return a real 404, and `/Booking` (capitalised) returns 404, which is fine.
- The 404 body is Laravel's plain "Not Found". Add `resources/views/errors/404.blade.php` with the site header and links to `/airport-transfers-sheffield` and `/`. Add `errors/500.blade.php`.
- Add `<meta name="robots" content="noindex">` to those pages.
- Soft-404 risk: none found. Retired URLs return 301s, not 200 or 404.
- Consider returning `410` for the retired pages instead, but the 301s are the better choice because they carry about 660 impressions.

### I5. Heading order (PARTIAL)
- DONE: all 29 pages have one `<h1>`, and the service pages have no skipped levels.
- Skips (h2 to h4):
  - `cancellation-policy.html`
  - `privacy-policy.html`
  - `terms-and-conditions.html`
  - `gallery.html`
- Change `h4` to `h3`, or CSS-style an `h3`.
- Homepage: h1, h2, h3, fine.
- In `gallery.html` one image has no width/height (`nodim`: 1). That risks CLS. Add `width` and `height`.

### I6. Structured data (PARTIAL, valid but check these)
- Valid JSON on all pages. Types in use: LimousineService + WebSite (home), Service + BreadcrumbList + FAQPage (service pages).
- No LocalBusiness `aggregateRating` and no address (a deliberate choice in CHANGES.md; this stays safe against Google policy).
- FAQPage rich results are limited to government and health sites since 2023. They are harmless, but do not expect a snippet.
- Breadcrumb item 1 uses `https://centralexecutivetransfers.co.uk` (no slash) while the home canonical is `https://centralexecutivetransfers.co.uk/`. Make them identical.
- Pages that have no schema at all: booking, gallery and the legal pages. `WebPage` or `BreadcrumbList` is optional.
- Run the Rich Results Test on `index`, `airport-transfers-sheffield` and one route page after upload.

### I7. Core Web Vitals risks in source (PARTIAL)
- DONE: AVIF/WebP hero with `fetchpriority=high` preload, below-the-fold images lazy, width/height on images (except the one in `gallery.html`).
- STILL OPEN (Web person list in CHANGES.md "Speed"):
  1. `htaccess-speed.txt` is not applied. Without gzip/Brotli, about 1.3 MB of CSS/JS ships raw. The `.htaccess` text is correct, but the `FilesMatch` `Cache-Control: immutable` line affects `.php` too, so check it does not clash with Laravel's headers. It does not, as it matches `.php` only as the file extension, not routes.
  2. Google Fonts: the layout still has the `@import` in the Tailwind CSS, and the head has a render-blocking `<link href="fonts.googleapis.com...">` (`seo.blade.php` line ~38 and `index.html` line 248, which adds Sora). Self-host Inter and Sora as woff2, preload them, and use `font-display: swap`.
  3. `flux.min.js` and `livewire.min.js` load on every page, including static ones with no Livewire component.
  4. GoDaddy's injected `_trfq` / performance-monitoring script (`index.html` line 717) is outside your control. Ask the host to disable it.
  5. The Vite `app-*.css` (about 1 MB of CSS in total across files) is render-blocking. Pages preload it, but a critical-CSS split would help. Lower priority.
  6. Gallery images up to 6.7 MB each (33 MB page). Resize them to 1200 px WebP and add `loading=lazy` plus `width`/`height`. This is not a ranking blocker, but it hurts LCP and mobile usability.
- Mobile: viewport is correct and the update raises text to 14 px and gives the cookie bar a readable size. No `maximum-scale` or `user-scalable=no` was found.

### I8. Canonical/internal-link consistency (DONE, one caveat)
- Canonical, `og:url`, sitemap and internal links agree on all 29 pages.
- Caveat: `layouts/app.blade.php` line 19 (`url()->current()`) builds canonicals from the request. So `/home`, `/account`, `/index.php` all self-canonicalise.
  - For the homepage, hard-code `https://centralexecutivetransfers.co.uk/` instead.
  - Never output a canonical on non-indexable pages.

## NICE

- N1. Add an `X-Robots-Tag: noindex` header for `/build/`, `/vendor/livewire/` JSON endpoints. Optional.
- N2. `Header always set` for `X-Frame-Options`, HSTS (`Strict-Transport-Security: max-age=31536000`). Add HSTS only AFTER B1 is verified. A broken https redirect plus HSTS is hard to undo, so start with `max-age=300`.
- N3. Add `<link rel="alternate" type="text/plain" href="/llms.txt">`: optional.
- N4. `site.webmanifest` and icons: DONE. Make sure `public/favicon.ico` is the new file (live favicons may still be the wordmark version).
- N5. Add `Cache-Control` for `sitemap.xml` of 1 hour (DONE in `htaccess-speed.txt`).
- N6. The trailing-slash 301 in `htaccess-live` uses `%1`, a host-relative redirect. Placed after B1 it is fine. Before B1 it would be a second hop on http.
- N7. Consider a `/sitemap` HTML page or a link to a sitemap hub for crawlers. Not needed at 29 pages.
- N8. Search Console after upload: submit `sitemap.xml`, inspect and request indexing for `/`, `/airport-transfers-sheffield` and the four town pages (already in CHANGES.md). Also add the retired URLs to URL Inspection to confirm they show "Page with redirect".
- N9. Verify `https://www.` still 301s to non-www after the new block (live today: good).

## Upload order (technical)
1. Upload `files/assets/` and the `sitemap.xml`, `llms.txt`, icons and manifest.
2. Update the `seo.blade.php` layout (I1), then the pages.
3. Delete the 4 retired/duplicate Blade files (B4), then move the partials (B5) and add the `/home` redirect (B3).
4. Add the `.htaccess` blocks (B1, B2, B4) in the order given. Test with the curl commands above.
5. `php artisan view:clear` and `route:clear`. Then check these status codes: `/`, `/index.php`, `/public/index.php`, `/home`, `/footer`, `/header`, `/register`, the 3 retired URLs and `/minibus-hire-sheffield-1`.
