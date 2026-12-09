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

## Waiting on the directors (not done on purpose)

- Show the company number (15749931) and operator licence (OP037) in the footer? (trust signal)
- Is meet and greet free on every fixed-fare route? Copy no longer says "free of charge" until confirmed.
- Worksop and Wakefield are named on route pages: keep (they're served) or remove to match the Google Business Profile service area?
- Real client sectors for the corporate page (now says manufacturing and engineering firms to offices).
