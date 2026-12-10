# Round 3: speed and SEO readiness

Date: 10 Dec 2026. Scope: the `updated/` pages as built by `tools/preview.py`, measured at mobile size (390x844, DPR 2, Moto G class).
No page was edited. Nothing under `public_html` was read or written. The live site was not tested on purpose (see "Things you should know about this run").

## Verdict

**Not ready to go live on speed. Ready on on-page SEO.**

- Every page scores 57-61 on Lighthouse mobile performance. LCP is 9-12 s in Lighthouse's simulated slow 4G and about 8 s in a throttled real-browser run. The pass line is 2.5 s.
- The cause is not the hero image. The hero is already discoverable (`fetchpriority="high"`, `lcp-lazy-loaded` and `prioritize-lcp-image` both pass). On every page, first paint equals LCP at about 8 s, so the browser is held back until the render-blocking CSS chain arrives.
- That chain is a 408 KB Tailwind CSS file that `@import`s two more Google Fonts stylesheets. The page then also `<link>`s a third Google Fonts stylesheet. Fonts, CSS and 719 KB of JavaScript make the first screen late.
- The lab server sent no compression. The 408 KB CSS gzips to 55 KB, and the 395 KB app JS to 118 KB. If the live server is not compressing, that alone is a very large win. I did not probe the live server, so the .htaccess in section 6 should be applied and then checked by the web person.
- On-page SEO is clean (section 8). CLS is fine everywhere (0 to 0.009).

## 1. Results per page (mobile)

Two methods, because they answer different questions.

- **Lighthouse 12.8.2** (resolved by `npx lighthouse@12`), simulated Slow 4G and 4x CPU slowdown. It is a lab score, and the one that matches PageSpeed Insights most closely.
- **Playwright Chromium**, real throttling (1.6 Mbps, 150 ms RTT, 4x CPU). Weight and requests are counted after a full-page scroll so lazy images are included. Sizes are decoded body bytes, not wire bytes.

Google Tag Manager was blocked (the preview strips it as well). Nothing else was blocked, except the live-site hostname in the Playwright run (see the notes at the end).

| Page | LH perf | LH LCP | LH CLS | LH TBT | LH weight | LH requests |
|---|---|---|---|---|---|---|
| home | 57 | 12.0 s | 0 | 130 ms | 2,091 KiB | 25 |
| airport-transfers-sheffield | 59 | 9.0 s | 0 | 60 ms | 2,025 KiB | 38 |
| sheffield-to-manchester-airport-transfers | 61 | 9.7 s | 0 | 40 ms | 2,160 KiB | 41 |
| rotherham-airport-transfers | 58 | 11.0 s | 0 | 50 ms | 2,104 KiB | 40 |
| gallery | 58 | 9.3 s | 0 | 110 ms | **33,852 KiB** | 40 |
| booking | 60 | 8.9 s | 0.009 | 130 ms | 1,985 KiB | 41 |

| Page | PW LCP | PW FCP | PW CLS | PW TBT | PW weight (decoded) | PW requests | LCP element |
|---|---|---|---|---|---|---|---|
| home | 8.1 s | 7.7 s | 0.002 | 230 ms | 2,182 KB | 22 | hero-airport-night.webp |
| airport-transfers-sheffield | 8.5 s | 8.5 s | 0 | 244 ms | 3,063 KB | 38 | hero-1.jpg |
| sheffield-to-manchester | 8.4 s | 8.4 s | 0 | 418 ms | 3,075 KB | 38 | hero-21.jpg |
| rotherham | 8.8 s | 8.8 s | 0.0003 | 208 ms | 2,696 KB | 34 | hero-13.jpg |
| gallery | 7.5 s | 6.7 s | 0.0001 | 310 ms | 1,535 KB (live gallery images blocked) | 17 | h1 text |
| booking | 8.7 s | 8.7 s | 0.002 | 338 ms | 2,577 KB | 35 | airport-transfer.webp |

Other Lighthouse category scores (all pages): SEO 92, Best Practices 96 on home and gallery and 75 on pages with the booking iframe, Accessibility 88-93. Most of the misses are artefacts or small. See section 8.

How to read these:

- CLS passes everywhere. TBT is low in Lighthouse and 200-420 ms under the harsher real throttle. Neither is the problem.
- LCP fails everywhere (limit 2.5 s). Fixing render-blocking and compression is what moves it.
- Service and booking pages carry 27 other-origin requests and about 1.3 MB of script, because the booking iframe (staging widget, Google Translate, GoDaddy scripts) loads on them. Home and gallery have 10 other-origin requests.

## 2. Biggest files

### Home page, by size (uncompressed, as served by the lab server)

| KB | Type | File |
|---|---|---|
| 398 | CSS | `/build/assets/app-DlzkZKPD.css` (Tailwind build, plus two `@import` of Google Fonts) |
| 385 | JS | `/build/assets/app-kBlbfp2O.js` (contains jQuery, select2 and Swiper) |
| 216 | JS | `/vendor/livewire/livewire.min.js` (includes Alpine) |
| 183 | image | `/assets/images/home_page/hero-airport-night.webp` (1600x1066, the LCP image) |
| 153 | image | `/assets/images/fleet-vclass.png` (480x320, PNG) |
| 126 | image | `/assets/images/fleet-minibus-vito.png` |
| 122 | image | `/assets/images/fleet-saloon-eclass.png` |
| 118 | JS | `/flux/flux.min.js` |
| 104 | JS | GoDaddy `scc-c2.min.js` (injected by the host; appears twice on iframe pages) |
| 36 | image | `/assets/icons/WhatsApp.svg.webp` (500x501, shown at 30x30) |
| 31 | CSS | `/build/assets/app-5ipwPbsG.css` (Lighthouse: 100 percent unused on these pages) |

### Gzip size of the big three (measured)

| File | Raw | gzip -9 |
|---|---|---|
| app CSS | 408 KB | 55 KB |
| app JS | 395 KB | 118 KB |
| livewire.min.js | 222 KB | 73 KB |
| flux.min.js | 122 KB | 30 KB |

### Fonts

Three Google Fonts stylesheets are requested, from three places:

1. `<link>` in the head: Sora (400-800) and Inter (300-700).
2. `@import` inside `app-DlzkZKPD.css`: Inter variable with italics, plus Lato in nine weights with italics.
3. `@import` inside `app-DlzkZKPD.css`: Playfair Display 700 and Inter 300-700.

Result: 143 KB of font on home and gallery, **273 KB on service and booking pages** (five woff2 files, four of them Inter at different subsets and axes). `font-family: Lato` and Playfair appear to be leftovers. Sora and Inter are the brand fonts.

### Images used on the pages measured

| Page | Hero | Size | Format | Delivered at 390 px wide |
|---|---|---|---|---|
| home | hero-airport-night.webp | 1600x1066, 183 KB | WebP | 4x oversize |
| airport-transfers-sheffield | hero-1.jpg | 1600x900, 283 KB | JPEG | 4x oversize |
| sheffield-to-manchester | hero-21.jpg | 1600x900, 297 KB | JPEG | 4x oversize |
| rotherham | hero-13.jpg | 1600x1066, 369 KB | JPEG | 4x oversize |
| booking | airport-transfer.webp | 1011x710, 222 KB | WebP | 2.5x oversize |

All 23 `hero-N.jpg` files are 225-423 KB each (about 6.7 MB for the set). None has a `srcset`. All have `width` and `height`, which is why CLS is 0.

Below-the-fold images (all `loading="lazy"`, so not LCP, but they are weight):

| Image | Dimensions | Now | As WebP (measured, q80) | As AVIF (q55) |
|---|---|---|---|---|
| fleet-vclass.png | 480x320 | 153 KB | 10 KB | 6 KB |
| fleet-saloon-eclass.png | 480x263 | 122 KB | 9 KB | 5 KB |
| fleet-minibus-vito.png | 480x263 | 126 KB | 8 KB | 5 KB |
| fleet-rolls-royce.jpg | 800x491 | 44 KB | 12 KB at 640 | 7 KB at 640 |
| WhatsApp.svg.webp | 500x501 shown at 30x30 | 36 KB | 2.4 KB at 64x64 | n/a |

The WhatsApp icon is `loading="lazy"` on the home and service pages, but eager on booking and gallery, and it is a `.svg.webp` file, which is a raster image, not an SVG.

Measured conversions of the heroes (Pillow, resized, from the originals):

| Hero | Original | WebP 960 w | AVIF 960 w | AVIF 640 w | AVIF 1280 w |
|---|---|---|---|---|---|
| hero-1.jpg | 283 KB | 75 KB | 47 KB | 22 KB | 75 KB |
| hero-21.jpg | 297 KB | 81 KB | 51 KB | 24 KB | 82 KB |
| hero-13.jpg | 369 KB | 105 KB | 61 KB | 29 KB | 99 KB |
| hero-airport-night.webp | 183 KB | 53 KB | 39 KB | 19 KB | 60 KB |
| airport-transfer.webp | 222 KB | 62 KB | 38 KB | 20 KB | n/a |

### Gallery page: the heavy one

The gallery loads its photos from `/storage/gallery-images/...` (uploads through the admin). In the Lighthouse run, **20 gallery images added up to about 33 MB**. The biggest were 6.7 MB, 6.1 MB, 5.0 MB, 4.8 MB, 2.7 MB and 1.7 MB (all JPEG), plus a 1.2 MB PNG. The gallery shows them at 400 px wide. This one folder of uploads is more than 15 times the weight of any other page. On a phone with a data plan it is the worst thing on the site.

### JavaScript (Livewire, Flux, app build)

- Lighthouse "unused JavaScript": about 600 KB unused on every page (app JS 311 KB unused, Livewire 185 KB, Flux 116 KB on home).
- The 26 pages with no Livewire component carry all three scripts anyway. Counting `wire:snapshot`, `x-data` and `@click` in `updated/`: 0 on all 26 service, policy and route pages. Home and booking have 3, gallery has 8.
- `app-kBlbfp2O.js` bundles jQuery, select2 and Swiper (select2 is mentioned 175 times). The service pages use none of them.
- DOM size is fine (250-405 elements).

## 3. Render-blocking resources

From Lighthouse, home page (estimated saving 1,670 ms), and the same on the others:

| Resource | Why it blocks | Fix |
|---|---|---|
| `/build/assets/app-DlzkZKPD.css` (408 KB) | Stylesheet in the head. It is the biggest single blocker | Compress. Remove the `@import`s. Purge or split |
| `fonts.googleapis.com/css2?family=Inter...Lato...` | `@import` inside the app CSS. The browser only discovers it after the CSS arrives, so it is a chain | Remove (self-host) |
| `fonts.googleapis.com/css2?family=Playfair+Display...` | Same `@import` chain | Remove |
| `fonts.googleapis.com/css2?family=Sora...Inter...` | `<link rel="stylesheet">` in the head of every page | Self-host, or load non-blocking |
| `/build/assets/app-5ipwPbsG.css` (31 KB) | Stylesheet in the head, 100 percent unused on these pages | Drop it from pages that do not need it |
| `img1.wsimg.com/signals/js/clients/scc-c2/scc-c2.min.js` | GoDaddy script injected at the end of the HTML by the host. Lighthouse flags it as render-blocking (about 0.8-0.9 s estimated) | Switch the injection off in the hosting panel |
| `flux.min.js`, `livewire.min.js` | Parser-blocking `<script>` tags near the end of the body. Not the cause of the late first paint, but they add TBT and weight | Remove on pages that have no components |

Not blocking, and fine: `app-kBlbfp2O.js` is a module (deferred by nature), and gtag/GTM is `async`.

## 4. Caching and compression findings

The lab server here was Python's `http.server`: no compression, no cache headers. That is why the "uses-long-cache-ttl" audit lists 12 resources and why transfer size equals raw size in my numbers. I did not touch the live server, so I cannot say what it sends today. Lighthouse's own captured third-party responses show GoDaddy's `scc-c2.min.js` is cached only 30 minutes (`max-age=1800`), which is their setting and not ours.

Check on the live server once the snippet below is applied:

```
curl -sI -H 'Accept-Encoding: br, gzip' https://centralexecutivetransfers.co.uk/build/assets/app-DlzkZKPD.css | grep -iE 'content-encoding|cache-control|content-length|vary'
```

Expect `content-encoding: br` (or gzip) and `cache-control: public, max-age=31536000, immutable`.

## 5. Ranked fix list

Key: **FOLDER** = HTML/CSS in `updated/` can do it (after any new files exist). **WEB PERSON** = server, Blade, build, image export or upload.
Expected gains are estimates from the measurements above.

| # | Fix | Who | Expected impact |
|---|---|---|---|
| 1 | Turn on compression (gzip and brotli) for text assets | WEB PERSON (.htaccess, section 6) | Biggest cheap win if not already on. About 1.3 MB of CSS and JS drops to about 0.35 MB |
| 2 | Stop the Google Fonts blocking chain: delete both `@import` lines from the Tailwind CSS source, delete the head `<link>`, self-host Inter and Sora as variable woff2 and preload Inter | WEB PERSON (CSS source and Blade layout). FOLDER can then add the preload and `@font-face` to the static pages | Removes about 1.2-1.7 s from first paint (Lighthouse estimate) and 130-250 KB of font |
| 3 | Long-lived caching on hashed assets, fonts and images | WEB PERSON (.htaccess, section 6) | Repeat views are near-instant. Fixes the cache audit |
| 4 | Responsive AVIF and WebP heroes for mobile, with a preload | Export and upload: WEB PERSON. Then `<picture>` and preload in HTML: FOLDER | Hero drops from 183-369 KB to 19-29 KB at 640 w. LCP resource gets about 90 percent lighter |
| 5 | Gallery uploads: resize to about 1200 px, convert to WebP, and set `loading="lazy"`, `width`/`height` on every tile | WEB PERSON (the upload code and the existing `/storage/gallery-images` files). FOLDER can only fix the template markup | Page weight from about 33 MB to about 1-2 MB |
| 6 | Do not load Livewire, Flux and the 395 KB app bundle on pages with no components | WEB PERSON (Blade layout: `@livewireScripts` and the Vite include only where needed). FOLDER can strip the `<script>` tags from the 26 static pages in `updated/` as a stop-gap, but the Blade layout must change too or they come back | About 600 KB of JS and TBT 100-400 ms down on service pages |
| 7 | Fleet PNGs to WebP or AVIF | Export: WEB PERSON. `<picture>`: FOLDER | About 400 KB saved on home and every route page |
| 8 | WhatsApp icon: export a 64x64 WebP (2.4 KB). Make it lazy on booking and gallery | Export: WEB PERSON. `src`, `loading`: FOLDER | 34 KB per page |
| 9 | Turn off the GoDaddy "performance monitoring" scripts (`tccl.min.js`, `scc-c2.min.js`, `csp.secureserver.net` beacons) | WEB PERSON (hosting control panel or GoDaddy support; the inline comment in the page says to contact them to opt out) | 100-220 KB, 4-6 requests and about 0.8 s render blocking removed. Also clears the third-party-cookie warning |
| 10 | Booking widget: the iframe loads staging's `/widget/book` (178 KB document) which pulls Google Translate (about 320 KB) | WEB PERSON on the Command Centre side. FOLDER can switch the iframe to load on demand | Booking page about 0.5 MB lighter. Service pages are already `loading="lazy"` but still load it when scrolled close |
| 11 | Delete `app-5ipwPbsG.css` from pages that do not use it, and run Tailwind content purge on the main file | WEB PERSON | 31 KB, plus a smaller main CSS |

### Snippets

#### Fix 2: self-hosted fonts

Get the files once (the web person, on a dev machine):

```
npm i @fontsource-variable/inter @fontsource-variable/sora
cp node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2 public/assets/fonts/
cp node_modules/@fontsource-variable/sora/files/sora-latin-wght-normal.woff2  public/assets/fonts/
```

CSS (put in the Tailwind source, replacing both `@import` lines):

```css
@font-face{font-family:"Inter";font-style:normal;font-weight:100 900;font-display:swap;
  src:url(/assets/fonts/inter-latin-wght-normal.woff2) format("woff2");
  unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:"Sora";font-style:normal;font-weight:100 800;font-display:swap;
  src:url(/assets/fonts/sora-latin-wght-normal.woff2) format("woff2");
  unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
/* optional: stops a layout jump while the font swaps (values approximate, check in DevTools) */
@font-face{font-family:"Inter Fallback";src:local("Arial");size-adjust:107%;ascent-override:90%;descent-override:22%;line-gap-override:0%}
```

Head of every page (replaces the three `fonts.googleapis.com` / `fonts.gstatic.com` lines; also delete the two `preconnect` tags):

```html
<link rel="preload" href="/assets/fonts/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
```

If self-hosting cannot happen before launch, the minimum is to load the head `<link>` without blocking (FOLDER). This helps only partly, because the `@import` chain still blocks:

```html
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" onload="this.onload=null;this.rel='stylesheet'">
<noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap"></noscript>
```

#### Fix 4: convert the heroes (tested; Pillow 11 or newer has AVIF built in)

Run from a folder holding the originals. It writes 640, 960 and 1280 w in AVIF and WebP, plus a 960 w JPEG fallback.

```python
# make_heroes.py  (python3 -I make_heroes.py SRC_DIR OUT_DIR)
import sys, pathlib
from PIL import Image
src, out = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2]); out.mkdir(exist_ok=True)
for f in sorted(list(src.glob('hero-*.jpg')) + list(src.glob('home_page/*.webp'))):
    im = Image.open(f).convert('RGB')
    for w in (640, 960, 1280):
        if w > im.width: continue
        r = im.resize((w, round(im.height * w / im.width)), Image.LANCZOS)
        r.save(out / f'{f.stem}-{w}.avif', quality=50)
        r.save(out / f'{f.stem}-{w}.webp', quality=72, method=6)
        if w == 960: r.save(out / f'{f.stem}-{w}.jpg', quality=78, optimize=True, progressive=True)
```

Without Python, the same with command-line tools (resize first, then encode; `avifenc` is in `libavif-bin`, `cwebp` in `webp`):

```
convert hero-21.jpg -resize 960x -strip tmp-960.png
cwebp -q 72 -m 6 tmp-960.png -o hero-21-960.webp
avifenc --min 22 --max 38 -s 6 tmp-960.png hero-21-960.avif
```

Hero markup after upload (FOLDER; example for sheffield-to-manchester, replaces the current `<img>`):

```html
<picture>
  <source type="image/avif" srcset="/assets/images/hero-21-640.avif 640w, /assets/images/hero-21-960.avif 960w, /assets/images/hero-21-1280.avif 1280w" sizes="100vw">
  <source type="image/webp" srcset="/assets/images/hero-21-640.webp 640w, /assets/images/hero-21-960.webp 960w, /assets/images/hero-21-1280.webp 1280w" sizes="100vw">
  <img src="/assets/images/hero-21-960.jpg" alt="(keep the existing alt)" width="1600" height="900" fetchpriority="high" decoding="async">
</picture>
```

Preload in `<head>`, before the stylesheets (FOLDER). Because the hero is already in the HTML and has `fetchpriority="high"`, this alone gains little. It matters once the CSS chain is shortened, and it gets the hero going in parallel with the CSS:

```html
<link rel="preload" as="image" type="image/avif" fetchpriority="high"
      href="/assets/images/hero-21-960.avif"
      imagesrcset="/assets/images/hero-21-640.avif 640w, /assets/images/hero-21-960.avif 960w, /assets/images/hero-21-1280.avif 1280w"
      imagesizes="100vw">
```

Do **not** add the new `<picture>` or preload to pages until the files are on the server, or the hero will 404.

#### Fix 5: gallery (existing uploads, run on the server over a copy first)

```
cd storage/app/public/gallery-images
mkdir -p ../gallery-images-opt
for f in *.jpg *.jpeg *.png; do
  [ -e "$f" ] || continue
  convert "$f" -auto-orient -resize '1200x1200>' -strip -quality 80 "../gallery-images-opt/${f%.*}.webp"
done
```

Review the results, then replace the files and update the `image` column (or keep the same names and re-save as the same extension, which needs no database change: `-quality 80 "../gallery-images-opt/$f"`). Add the same resize to the upload handler so new photos never come in at 6 MB. Tile markup:

```html
<img src="..." alt="..." width="400" height="300" loading="lazy" decoding="async">
```

#### Fix 7 and 8: fleet and WhatsApp (FOLDER, after files are uploaded)

```html
<picture>
  <source type="image/avif" srcset="/assets/images/fleet-vclass.avif">
  <source type="image/webp" srcset="/assets/images/fleet-vclass.webp">
  <img src="/assets/images/fleet-vclass.png" alt="Mercedes V-Class executive MPV" width="480" height="320" loading="lazy" decoding="async">
</picture>
```

```
convert WhatsApp.svg.webp -resize 64x64 -quality 85 WhatsApp-64.webp
```

Keep `width="30" height="30"` on the tag so the layout does not change. Use `loading="lazy"` on every use except where it is in the first screen.

## 6. .htaccess for LiteSpeed or Apache

For `public_html/public/.htaccess` (the web person applies this; I have not touched it). Put it above the Laravel rewrite block, next to the redirect rules in `files/htaccess-redirects.txt`. Everything is wrapped in `IfModule` guards, so a missing module cannot give a 500. LiteSpeed reads this file natively.

```apache
# ---------- Compression ----------
<IfModule mod_deflate.c>
  AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml text/javascript
  AddOutputFilterByType DEFLATE application/javascript application/x-javascript application/json
  AddOutputFilterByType DEFLATE application/xml application/xhtml+xml application/rss+xml
  AddOutputFilterByType DEFLATE application/manifest+json image/svg+xml image/x-icon font/ttf font/otf
  # never re-compress images or woff2 (already compressed)
</IfModule>
<IfModule mod_brotli.c>
  AddOutputFilterByType BROTLI_COMPRESS text/html text/plain text/css text/xml text/javascript application/javascript application/json application/xml application/manifest+json image/svg+xml
</IfModule>
<IfModule mod_headers.c>
  Header append Vary Accept-Encoding
</IfModule>
# LiteSpeed: also tick Brotli in the cPanel/LiteSpeed WebAdmin "Enable Compression" setting,
# because LiteSpeed serves Brotli from its own setting, not from mod_brotli.

# ---------- MIME types ----------
<IfModule mod_mime.c>
  AddType image/avif .avif
  AddType image/webp .webp
  AddType font/woff2 .woff2
  AddType application/manifest+json .webmanifest
  AddType application/javascript .js .mjs
</IfModule>

# ---------- Browser caching ----------
<IfModule mod_expires.c>
  ExpiresActive On
  ExpiresDefault                          "access plus 1 hour"
  # Hashed Vite files (/build/assets/app-HASH.css|js) and ?id= versioned Livewire/Flux: safe for a year
  ExpiresByType text/css                  "access plus 1 year"
  ExpiresByType application/javascript    "access plus 1 year"
  ExpiresByType text/javascript           "access plus 1 year"
  # Fonts: a year (self-hosted woff2)
  ExpiresByType font/woff2                "access plus 1 year"
  # Images keep the same filename when replaced, so give them a month, not a year
  ExpiresByType image/avif                "access plus 1 month"
  ExpiresByType image/webp                "access plus 1 month"
  ExpiresByType image/jpeg                "access plus 1 month"
  ExpiresByType image/png                 "access plus 1 month"
  ExpiresByType image/svg+xml             "access plus 1 month"
  ExpiresByType image/x-icon              "access plus 1 month"
  ExpiresByType application/manifest+json "access plus 1 week"
  # Pages and feeds must stay fresh (Laravel also sets its own)
  ExpiresByType text/html                 "access plus 0 seconds"
  ExpiresByType application/xml           "access plus 1 hour"
  ExpiresByType text/plain                "access plus 1 hour"
</IfModule>
<IfModule mod_headers.c>
  <FilesMatch "\.(css|js|mjs|woff2)$">
    Header set Cache-Control "public, max-age=31536000, immutable"
  </FilesMatch>
  <FilesMatch "\.(avif|webp|jpe?g|png|svg|ico)$">
    Header set Cache-Control "public, max-age=2592000, stale-while-revalidate=86400"
  </FilesMatch>
  <FilesMatch "\.(html?|php)$">
    Header set Cache-Control "no-cache"
  </FilesMatch>
  # sitemap, robots, llms.txt
  <FilesMatch "^(sitemap\.xml|robots\.txt|llms\.txt)$">
    Header set Cache-Control "public, max-age=3600"
  </FilesMatch>
  # Light hardening, safe for this site
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
</IfModule>
```

Notes for the web person:

- The one-year rule on `.js` and `.css` is safe only because every script and stylesheet is versioned: Vite files have a hash in the filename, and Livewire and Flux carry `?id=`. Do not add an unversioned `.js` or `.css` file without a version string.
- `no-cache` on `.php` and `.html` does not stop LiteSpeed's server cache. It only tells browsers and proxies to revalidate. If you use LSCache for Laravel, set its own TTL separately.
- Pages served by Laravel have no `.html` extension, so their `Cache-Control` comes from Laravel. If the header is missing, add `Cache-Control: no-cache` in the middleware.
- Optional, LiteSpeed supports early hints: `Header add Link "</assets/fonts/inter-latin-wght-normal.woff2>; rel=preload; as=font; type=font/woff2; crossorigin"` on the home page only. Keep the HTML `<link rel=preload>` as the main route.

## 7. Estimated result after fixes 1-9

Estimates, not measured:

| Page | Weight now | After | Why |
|---|---|---|---|
| home | 2.1 MB decoded | about 0.5 MB on the wire | gzip on CSS and JS, AVIF hero and fleet images, self-hosted fonts |
| service and route pages | 2.0-3.0 MB | about 0.5-0.7 MB | the same, plus Livewire, Flux and app JS gone and the GoDaddy scripts gone |
| gallery | 33 MB (live images) | about 1-2 MB | resized WebP uploads |
| booking | 2.0-2.6 MB | about 0.8-1.1 MB (the widget iframe and Google Translate remain) | the same, and the widget is outside this folder |

Realistic target: LCP under 2.5 s on 4G for the home and route pages, once fixes 1, 2 and 4 are in. Verify with a fresh Lighthouse run after deploying to staging, and then with PageSpeed Insights and real-user (CrUX) data a few weeks after launch. A lab pass is not a field pass: Google judges the 75th percentile of real visits.

## 8. SEO readiness

Static scan of all 29 pages in `updated/` plus Lighthouse SEO audits.

Pass:

- Titles are 46-64 characters and all unique. Meta descriptions are 138-158 characters and all unique.
- Exactly one `<h1>` on every page.
- Every page has a self-referencing absolute canonical on the production host (e.g. `https://centralexecutivetransfers.co.uk/booking`).
- `robots` meta is `index, follow` everywhere (home adds `max-image-preview:large`).
- JSON-LD: every block parses (0 parse errors). Home has 1 block and the 20 route and service pages have 3 each. Booking, gallery and the four policy pages have none, which is acceptable.
- Open Graph and Twitter tags are present on every page; `og:image` is set. `lang="en"`, viewport, `alt` on every `<img>` (0 missing) and descriptive link text all pass.
- `width` and `height` are set on all fixed images (CLS 0).
- `sitemap.xml` in `files/` lists 29 URLs, with `lastmod` 2026-12-09. `llms.txt` and `site.webmanifest` are present.

Lighthouse "failures" that are **not real**, caused by `tools/preview.py` and not by the pages:

| Lighthouse item | Cause |
|---|---|
| `canonical` fails on every page (this is the only SEO miss; real SEO score is effectively 100) | The preview rewrites `https://centralexecutivetransfers.co.uk/x` to the local file name. The source files have the correct absolute canonical |
| `select-name`, `color-contrast` | The green "NEW version" bar that the preview injects at the top |
| `site.webmanifest` 404, favicon console errors | The preview copies only png/ico/svg. The manifest is in `files/` |

Real, small items for the final pass:

1. **Touch targets** (home): the five review dots `.rev-dot` in `#cet-rev-dots` are too small and too close. FOLDER: make each at least 24x24 CSS px including padding (the WCAG 2.2 AA minimum), 44 px preferred.
2. **Heading order** (gallery): the footer uses an `<h4>` straight after an `<h2>`/`<h1>` section. FOLDER: change the footer headings to `<h2>`/`<h3>` or a styled `<p>`.
3. **Gallery tile image with no dimensions** (in the template output): add `width` and `height`. WEB PERSON (Blade).
4. **Third-party cookies and DevTools issues** on the booking and route pages (Best Practices 75 instead of 96): they come from the staging widget iframe, which sets `_tccl_visitor`, `_tccl_visit` and `_scc_session` (GoDaddy script cookies). Fix 9 removes them. Mention the iframe cookies in the privacy policy or cookie text if they stay.
5. **Manifest icons** are declared only as `"purpose":"maskable"`. Add a second pair with `"purpose":"any"` (the plain icon) so the install icon is not cropped. FOLDER (`files/site.webmanifest`).
6. **Redirects**: the three 301 rules and the `index.php` rule in `files/htaccess-redirects.txt` are not yet on the server. They must go in with the launch. WEB PERSON.
7. **robots.txt** is not in this folder. Check the live one allows the site, lists `Sitemap: https://centralexecutivetransfers.co.uk/sitemap.xml`, and does not block `/build/` or `/assets/` (Google needs the CSS to render). WEB PERSON.
8. After upload, resubmit `sitemap.xml` in Search Console, and re-run the rich-results test on one route page and the home page.

## Things you should know about this run

- **One slice of Lighthouse traffic went to the live host, by accident.** On the gallery page the photo URLs are absolute `https://centralexecutivetransfers.co.uk/storage/gallery-images/...` addresses inside the Livewire data of the page, and the preview did not rewrite them. So the Lighthouse run for gallery fetched 20 public images from the live site (plain GET requests for public pictures, nothing sent, nothing changed). That is also where the 33 MB figure comes from. I noticed it, stopped, and rebuilt the Playwright runs with the live hostname blocked. All other pages sent nothing to the live host. Playwright still reached `staging.centralexecutivetransfers.co.uk` and Google/GoDaddy hosts, because the booking iframe and tracking scripts live there. If you want future runs to avoid even that, the preview needs those absolute gallery URLs mapped to a local fixture.
- I did not read or write anything under `public_html`, and I did not check the live site's headers. Section 4 and 6 are therefore a recommendation, not a diff against what is live.
- Tag Manager was blocked as asked. The numbers therefore exclude GTM's own cost, which on the live site will add to TBT (in the real world, usually 50-200 ms).
- Lighthouse was 12.8.2, the latest 12.x that `npx lighthouse@12` resolves. Lighthouse 13 scores differ slightly.
- Raw data and the scripts are in the scratchpad: `/tmp/claude-0/s/181899906569/scratchpad/lh/*.json` (Lighthouse), `/tmp/claude-0/s/181899906569/scratchpad/pw.json` (Playwright), and `/tmp/claude-0/s/181899906569/scratchpad/pw.js`.
