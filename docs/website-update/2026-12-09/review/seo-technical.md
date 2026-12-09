# Technical SEO review (updated/ vs original/)

Checked across all 29 pages in updated/ by script: titles, descriptions, canonicals, robots, H1s, heading order, OG/Twitter, images, JSON-LD parse, internal links, favicon links.

Passed, so not listed below:
- Every title is unique and 52-60 chars.
- Every description is unique and 141-154 chars.
- Every page has exactly one canonical. It is absolute, self-referencing and has no query string.
- Every page has exactly one H1.
- All JSON-LD blocks parse.
- No link in updated/ points to the 3 retired URLs.
- Every page is linked from the shared footer, which has all 29 pages except /booking and /terms, /privacy, /cancellation (legal links sit in the bottom bar and the home page).
- No relative image or asset paths.
- All images have alt text.

1. BLOCKER (deploy dependency). Every page, e.g. updated/index.html line 19, has `<link rel="manifest" href="/site.webmanifest" />`. files/ has the icons but no `site.webmanifest` (brief says a manifest is "being added"). The old manifest lived at `/assets/favicons/site.webmanifest`. Fix: add `files/site.webmanifest` before upload, with icons `/web-app-manifest-192x192.png` and `/web-app-manifest-512x512.png` (`purpose: "maskable"`), `name`, `short_name`, `theme_color`, `background_color`, `display: standalone`. Also confirm the Laravel public root serves `/favicon.ico`, `/favicon-96x96.png`, `/favicon-192x192.png`, `/apple-touch-icon.png`, `/favicon.svg` with a 200. Otherwise this is a site-wide 404 on the manifest and favicon.

2. SHOULD. `favicon.svg` is in files/ but no page links it. Google's favicon guidelines prefer one clear icon. Fix: add `<link rel="icon" type="image/svg+xml" href="/favicon.svg" />` after the `.ico` line on all 29 pages. Keep `/favicon.ico` (48x48), since Google needs a multiple of 48px. The 96 and 192 PNGs are fine.

3. SHOULD. updated/index.html (the home page) has no Open Graph or Twitter tags, so shared links get no preview. The original had none either. Fix: add to `<head>`:
```
<meta property="og:type" content="website">
<meta property="og:title" content="Sheffield Chauffeur Service and Airport Transfers | CET">
<meta property="og:description" content="[same text as the meta description]">
<meta property="og:url" content="https://centralexecutivetransfers.co.uk">
<meta property="og:image" content="https://centralexecutivetransfers.co.uk/assets/images/home_page/hero-airport-night.webp">
<meta name="twitter:card" content="summary_large_image">
```

4. SHOULD. updated/index.html has no `<meta name="robots">`. Every other page has `index, follow`. Indexing still works by default. Fix: add `<meta name="robots" content="index, follow, max-image-preview:large">` for consistency.

5. SHOULD. 26 inner pages have `og:type`, `og:title` and `og:description` but no `og:image` and no `og:url`. This applies to all service, airport, town, legal and open-account pages. Only booking and gallery have the full set. Fix: add on each page `<meta property="og:url" content="[its own canonical]">` and `<meta property="og:image" content="https://centralexecutivetransfers.co.uk/assets/images/logo.png">` (or a fleet photo, 1200x630 ideal), plus `<meta name="twitter:card" content="summary_large_image">`.

6. SHOULD. updated/gallery.html: the H1 is followed straight by an H3 ("Ready to travel in comfort?", line 342), skipping H2. Fix: change that `<h3>` to `<h2>` and keep the CSS class. Also change `&` in the H1 to `&amp;`.

7. SHOULD. updated/privacy-policy.html, terms-and-conditions.html and cancellation-policy.html jump from H2 to H4 (footer `<h4>Services</h4>` etc. directly after content H2s). Fix: make the footer column headings `<h3>`, or `<p class="footer-title">`. Check that the footer heading style is class-based so the look does not change.

8. SHOULD. updated/gallery.html: the gallery `<img>` tags (lines 231 and 276) are Alpine-rendered (`:src="image.thumb_url ..."`). The images only exist after JavaScript runs, and every one is `loading="eager"` with `fetchpriority="high"`. Googlebot may index few or none. Fix: change the grid image to `loading="lazy"` and remove `fetchpriority="high"` (it is set on every image in the loop, so it means nothing). If the gallery images matter for image search, render them server-side in Blade. This is not new in the update (same in original).

9. SHOULD. updated/index.html: the 5 below-fold images (fleet cards lines 312-315, WhatsApp icon line 464) have no `loading` attribute, so all load at once. Fix: add `loading="lazy"` to the 4 fleet images and the WhatsApp icon. The hero image (line 269) is the LCP element: add `fetchpriority="high"` to it and no lazy.

10. SHOULD. Render-blocking on all 28 non-home pages (checked airport-transfers-sheffield.html lines 31-37): Google Fonts is requested twice as blocking stylesheets (an Inter-only link plus a Sora+Inter link), plus two `preconnect` pairs. Fix: delete the first set (lines 31-33, Inter only) and keep the Sora+Inter link. Optionally make it non-blocking:
`<link rel="preload" as="style" href="...css2?family=Sora...&display=swap" onload="this.rel='stylesheet'"><noscript><link rel="stylesheet" href="..."></noscript>`.

11. NICE. updated/booking.html: the `twitter:title` ("Book Executive Airport Transfer | Instant Quote Sheffield") and twitter description differ from the new `og:title` and title. Fix: set `twitter:title` to "Book an Airport Transfer Sheffield | Instant Price | CET" and `twitter:description` to the same text as the meta description. Same check for gallery.html twitter tags, which kept the old text.

12. NICE. updated/booking.html is a form page with the H1 "Reserve your driver". The `<title>` carries the keyword, so no problem for indexing. Optional: "Book an airport transfer in Sheffield". Skip if the directors like the current wording.

13. NICE (copy rule). updated/corporate-travel-sheffield.html H1 is "Corporate Travel Sheffield Seamless Business Travel". "Seamless" is on the directors' banned-word list. Fix: "Corporate Travel Sheffield, Business Travel Made Simple" or just "Corporate Travel Sheffield".

14. NICE. The home canonical is `https://centralexecutivetransfers.co.uk` (no trailing slash). That is fine, but the sitemap `<loc>` and the `og:url` on the home page must match it exactly, or add the slash everywhere. Likewise 29 pages link to `/booking#booking` and `/#contact`. Fragments are fine for crawlers, no action beyond keeping the sitemap clean.

15. NICE. updated/index.html uses `https://g.co/kgs/CQqsY6t` (a Google short link) as a plain link. Add `rel="noopener"` if it has `target="_blank"`. It is not a crawl issue.

Nothing found that would stop Google indexing: no noindex, no conflicting canonicals, no links to retired pages, no redirect-chain links. After upload, confirm that the 3 retired URLs return a single 301 and are removed from the sitemap. Also confirm that sitemap.xml lists exactly the 29 updated URLs, with the home page as `https://centralexecutivetransfers.co.uk/` or without the slash to match the canonical.
