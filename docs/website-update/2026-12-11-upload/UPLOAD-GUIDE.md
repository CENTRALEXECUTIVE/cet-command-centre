# Website update: upload guide (11 Dec 2026)

Everything in the `public_html` folder of this zip goes into **your** `public_html`, in the same place.
Every file keeps its real name and folder. Nothing is deleted. Your routes (`web.php`) are **not** touched.

## Before you start (2 minutes)
1. cPanel → **Backup** → download a full backup (or at least zip `public_html/resources/views` and `public_html/public/.htaccess`).
   That is your undo button.

## Upload (4 steps)
1. In File Manager open `public_html`, click **Upload**, choose `cet-website-update.zip`.
2. Tick the zip → **Extract** → extract to `/public_html`. When asked, **overwrite** existing files.
   (The zip's top folder is `public_html/...`; if cPanel creates `public_html/public_html`, move its contents up one level.)
3. Delete the uploaded zip from the server.
4. cPanel → **Domains** → turn on **Force HTTPS Redirect** for centralexecutivetransfers.co.uk.
   (This fixes `http://` showing the "One moment, please" page. It's a switch, so it can be turned off again.)

## Check (5 minutes, on your phone is fine)
- Open the homepage, a route page (Sheffield to Manchester), the gallery and the booking page. They should look like the preview.
- Book-form loads on the booking page.
- `centralexecutivetransfers.co.uk/vip-chauffeur-sheffield` should land on the Executive Chauffeur page.
- `centralexecutivetransfers.co.uk/index.php` should land on the homepage.
- `http://centralexecutivetransfers.co.uk` should land on `https://centralexecutivetransfers.co.uk`.

If a page looks wrong: put back just that file from your backup. The full list of files is below.

## After it's live (Google)
- Google Search Console → Sitemaps → submit `https://centralexecutivetransfers.co.uk/sitemap.xml`.
- URL Inspection → "Request indexing" for the homepage, the airport hub and the Manchester page.

## Files in this zip
**Pages** (`public_html/resources/views/`):
- `frontend/layouts/seo.blade.php` (shared head, header for the 26 service/route/town/policy pages)
- `frontend/layouts/app.blade.php` (homepage, gallery, booking; account/login pages unchanged except they're now kept out of Google)
- `frontend/pages/home.blade.php` (titles, descriptions, social and Google data for homepage, gallery, booking)
- `frontend/pages/*.blade.php` (26 pages: airport hub, 10 routes, 4 towns, 7 services, open-account, 3 policies)
- `livewire/frontend/home_page.blade.php`, `gallery.blade.php`, `booking.blade.php`
- `livewire/frontend/partials/footer.blade.php` (footer + cookie notice)

**Public files** (`public_html/public/`):
- `.htaccess` (your existing rules kept; added redirects for old/duplicate pages and speed/caching)
- `sitemap.xml`, `llms.txt`, `site.webmanifest`, icons (`favicon.*`, `apple-touch-icon.png`, `web-app-manifest-*.png`)
- `assets/` (new small AVIF/WebP image sizes and the WhatsApp icon; existing images are not replaced)

## Optional tidy-up (any time, not needed for the update)
These old files are no longer used (the redirects above cover them). Delete only if you want:
`resources/views/frontend/pages/airport-transfer-company-sheffield.blade.php`, `vip-chauffeur-sheffield.blade.php`,
`corporate-chauffeur-sheffield.blade.php`, `minibus-hire-sheffield-1.blade.php`, and the `*.navbak` / `*.jsbak` copies.
