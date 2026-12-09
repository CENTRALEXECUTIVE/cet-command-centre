# Round 2: UI designer review (look, fonts, spacing, consistency)

Rendered all 29 new pages and their live-<page>.html versions at 390x844 and 1366x900 with Playwright. The preview bar was removed, and staging and GTM were blocked, so the booking iframes show empty.
Screenshots: `review/shots2/ui-designer/` (`new-<page>-m|d.png`, `fixed-<page>-*.png` = the CSS below injected, `gallery-before|after-*.png`).

What I measured (computed styles on every page):
- **Fonts:** every page except the gallery loads Sora and Inter correctly. All H1/H2 are Sora 800 and body text is Inter.
- **Gallery fonts:** the gallery loads no Sora at all, and its H1 is Inter 700 in black.
- **Overflow:** no horizontal scroll on any page at 390px.
- **Live vs new:** most of the problems below are also on the live pages. The update changed copy, not the templates. The one new regression is item 4.

The fixes use the existing tokens (#FBBA2A / #E9A413, #070709, Sora/Inter) and add no copy.

---

## BLOCKERS

**1. BLOCKER: hero text touches the left screen edge on mobile (all 25 hero-template pages: routes, towns, services, open-account and the 3 legal pages). Also on live.**
- What's wrong: at 390px the H1, sub-line, buttons and trust row start at x=0 (`new-sheffield-to-heathrow-airport-transfers-m.png`). Every other section starts at x=20.
- Desktop is affected too: the hero starts at x=93 while every section below starts at x=113, so the hero sits 20px left of the content.
- Cause: `<div class="hero-content container">` gets its side padding from `.container{padding:0 1.25rem}`, but `.hero-content{padding:5rem 0}` and the density fix `.hero-content{padding:3.25rem 0 !important}` set the sides to 0.
- Fix: in the `cet-readability-fix` block, replace `.hero-content{padding:3.25rem 0 !important}` with:
```css
.hero-content.container{padding:3.25rem 1.25rem !important}
```
(Checked: H1 and all H2s now line up at x=20 on mobile and x=113 on desktop. See `fixed-sheffield-to-heathrow-airport-transfers-m.png`.)

**2. BLOCKER: homepage hero still touches the screen edge on mobile. The round-1 fix does not apply. Also on live.**
- What's wrong: at 390px the H1, lead, sub and buttons start at x=0 (`new-home-m.png`). On desktop the hero starts at x=83 while the sections start at x=111.
- Cause: `<style id="cet-home-fix">.hero-in.wrap{padding-left:1.5rem...}` has lower specificity (0,2,0) than `#cet-home .hero-in{...padding:4rem 0}` (1,1,0) and the mobile rule `#cet-home .hero-in{padding:3rem 0}`, so it loses at every width.
- Fix: delete the `cet-home-fix` style tag and edit the two home rules:
```css
#cet-home .hero-in{position:relative;z-index:2;padding:4rem 1.75rem;width:100%}
/* inside @media(max-width:560px) */
#cet-home .hero-in{padding:3rem 1.25rem}
```

**3. BLOCKER: /booking hero touches the screen edge on mobile. Also on live.**
- Cause: same as item 2. `#cet-booking .hero-in{position:relative;z-index:2;padding:3.5rem 0}` overrides the `.wrap` padding.
- Fix:
```css
#cet-booking .hero-in{position:relative;z-index:2;padding:3.5rem 1.25rem}
```

**4. BLOCKER: gallery footer heading "Ready to travel in comfort?" is invisible: dark grey 16px on black. New in this update.**
- Page: gallery.
- What's wrong: the update changed `<h3>Ready to travel in comfort?</h3>` to `<h2 class="h3">Ready to travel in comfort?</h2>`. The CSS still only targets `.cf-cta h3`, so the H2 renders as Inter 16px 400 rgb(33,33,33) (`gallery-before-d.png`, footer).
- Fix (keep the H2 for the outline and style it):
```css
.cf-cta h2,.cf-cta h3{color:#fff;font-family:'Sora',sans-serif;font-size:1.5rem;font-weight:800;letter-spacing:-.02em;line-height:1.2;margin:0 0 .5rem}
```
Put this rule in the shared footer partial so home and booking (which still use `<h3>`) also get Sora (see item 11).

---

## SHOULD

**5. SHOULD: the gallery is a white Tailwind page inside a dark site. It should follow the dark theme.**
- What's wrong: the fleet photos sit in white cards with `object-contain`, so wide photos get white bands above and below and the one portrait photo ("The Grand") is a thin strip. The H1 is Inter, not Sora, in black, and is not aligned with the header logo (x=90 vs 111).
- Live has the same white page. I tested the CSS below: `gallery-after-d.png` / `gallery-after-m.png`.

(a) In the gallery view's `<head>`, add the font link the other pages use. The gallery page currently loads no Sora:
```html
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
```

(b) On the Alpine wrapper, change
```html
<div x-data="{ ... }" class="container mx-auto px-4 py-10">
```
to
```html
<div x-data="{ ... }" class="cet-gallery container mx-auto">
```
Then change the H1 classes from `class="text-4xl md:text-5xl font-bold mb-6 text-black scroll-animate-y-reverse ease-in!"` to `class="scroll-animate-y-reverse ease-in!"`. The grid can show 2 photos per row on phones, so the page is not 21 full-width photos long: change `grid grid-cols-1 sm:grid-cols-2` to `grid grid-cols-2`.

(c) Add this style block to the gallery view only:
```css
body{background:#070709 !important}
.cet-gallery{max-width:1200px !important;padding:3.25rem 1.75rem 4rem !important}
.cet-gallery>h1{font-family:'Sora',sans-serif;font-weight:800;letter-spacing:-.02em;line-height:1.08;color:#fff;font-size:clamp(2.1rem,5vw,3.2rem);margin:0 0 2rem}
.cet-gallery>h1::before{content:"Our fleet";display:block;font-family:'Inter',sans-serif;font-size:.68rem;font-weight:700;letter-spacing:.3em;text-transform:uppercase;color:#FBBA2A;margin-bottom:1rem;padding-left:42px;background:linear-gradient(#FBBA2A,#FBBA2A) left center/30px 1px no-repeat}
.cet-gallery .grid>div>div{background:#0d0d12;border:1px solid rgba(255,255,255,.1);border-radius:18px;box-shadow:0 20px 50px -30px rgba(0,0,0,.9);transition:border-color .2s}
.cet-gallery .grid>div:hover>div{border-color:rgba(251,186,42,.5)}
.cet-gallery .grid img{height:auto !important;aspect-ratio:4/3;object-fit:cover !important;display:block}
.cet-gallery .col-span-full{color:#9a9aa6}
@media(max-width:560px){.cet-gallery{padding:2.5rem 1.25rem 3rem !important}.cet-gallery .grid{gap:.75rem}}
```
The lightbox already uses `bg-black/90` and works on dark unchanged.

**6. SHOULD: two-line section headings have very loose line spacing (all hero-template pages and home, worst on mobile).**
- What's wrong: H2s inherit the body's `line-height:1.6`. Tailwind's reset sets heading line-height to inherit. Example: "Why choose Central / Executive Transfers" at 28px has 45px between lines, and "Airport Taxis and Executive Airport Transfers from / Sheffield" shows the same gap on desktop. It looks unfinished next to the tight H1.
- Fix:
```css
/* hero-template pages (cet-readability-fix block) */
h2.sec,.booking-section h2,.cta-section h2,.content-section h2,.faq-section h2{line-height:1.15}
/* home */
#cet-home h2{line-height:1.12}
```

**7. SHOULD: card and band titles render in Sora weight 400 (thin) while the rest of the site is 700/800 (all hero-template pages, home, open-account).**
- What's wrong: `.feature-card h3`, `.fleet-card h3`, the open-account step titles (`.how-step h3`), `#cet-home .card h3` and the home "Open a business account." band title have no `font-weight`. Tailwind's reset gives them `inherit`, which is 400. The home band title "Open a business account." looks especially out of place: light 32px next to 800 headings.
- Fix:
```css
.feature-card h3,.fleet-card h3,.how-step h3{font-weight:700;line-height:1.3}
#cet-home .card h3,#cet-home .fleet-card h3{font-weight:700}
#cet-home .band h3{font-weight:800;line-height:1.15}
```

**8. SHOULD: legal pages (privacy, terms, cancellation) have a mostly empty hero, and the hero is not aligned with the text column.**
- What's wrong: `.policy-hero{min-height:38vh}` is overridden by the density fix `.hero{min-height:58vh !important}`. That leaves about 200px of empty black under "How we collect, use and protect your personal data" on desktop, and the hero is about 500px tall on mobile.
- The title also sits at x=93 while the article column is centred at x=293, so the heading and the text start in different places.
- Fix:
```css
.hero.policy-hero{min-height:0 !important}
.policy-hero .hero-content.container{max-width:820px;padding:3rem 1.25rem 1rem !important}
```
(Checked: title and article now both at x=293 desktop and x=20 mobile. See `fixed-cancellation-policy-m.png`.)

**9. SHOULD: legal page details look unfinished (privacy, terms, cancellation; also on live).**

(a) Bullet lists have no bullets. The Tailwind reset removes them, so items read as stray indented lines. Fix:
```css
.article ul{list-style:disc;padding-left:1.1rem;margin-left:0}
.article li::marker{color:#FBBA2A}
```

(b) Cancellation: the paragraph after each table touches the table's last row. Fix: `.cancel-table{margin:0 0 1.25rem}`

(c) The "Book Now" button in `.legal-cta` is a flat Inter button. Every other gold button on the site is the Sora gradient `btn-gold`. Fix:
```css
.article .legal-cta a{background:linear-gradient(180deg,#FBBA2A,#E9A413);font-family:'Sora',sans-serif;border-radius:12px;padding:.9rem 1.6rem;text-decoration:none}
```

(d) `<div class="container article">` is never closed: there are 2 `<div` and 1 `</div>` before `</section>` on all 3 pages. Add `</div>` before `</section>` after the `legal-cta` block.

**10. SHOULD: emoji icons look cheap and one of them is almost invisible (all hero-template pages, home, open-account; also on live).**
- What's wrong: the feature tiles use emoji (`&#128737;` shield, `&#128176;` money bag, `&#128336;` clock, `&#128664;` car, `&#128747;` plane, and on open-account receipt, calendar, bolt and handshake). The shield renders dark grey on the dark-gold tile and nearly disappears (1st tile on route pages, 4th tile on home). The emoji also look different on iPhone, Android and Windows.
- Fix: swap them for line icons in gold, keeping the same tiles.

CSS:
```css
.feature-icon svg,#cet-home .card .ic svg{width:22px;height:22px;fill:none;stroke:#FBBA2A;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
```

Replacements, one for one:
- Shield `&#128737;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6l8-3z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg>`
- Money bag `&#128176;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.5"/></svg>`
- Clock `&#128336;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>`
- Car `&#128664;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 16l1.6-5.2A2 2 0 0 1 7.5 9.4h9a2 2 0 0 1 1.9 1.4L20 16v3h-2.5v-1.5h-11V19H4z"/><path d="M4 16h16"/></svg>`
- Plane `&#128747;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 21l1.5-1 1.5 1v-5.5l7.5 2v-2.2l-7.5-4.8V4.5a1.5 1.5 0 0 0-3 0v6l-7.5 4.8v2.2l7.5-2z"/></svg>`
- Receipt `&#129534;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6"/></svg>`
- Calendar `&#128197;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>`
- Bolt `&#9889;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/></svg>`
- Handshake `&#129309;` → `<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>`

**11. SHOULD: the site has two different footers, so pages look like they come from two websites (also on live).**
- Footer A, on home, gallery and booking:
  - logo "CENTRAL / EXECUTIVE TRANSFERS" (same as the header)
  - 4 columns, headings Inter 700 white
  - 2-column link lists on mobile
  - CTA button "Get an instant quote" (flat, Inter, 10px radius)
- Footer B (`.cet-footer` .cf-grid), on the 26 other pages:
  - logo "CENTRAL EXECUTIVE / TRANSFERS · SHEFFIELD"
  - headings Sora 400 grey
  - one long single column on mobile: 10 airports, 10 services and 4 areas, about 1,300px of scrolling
- The rest of the site says "Get an instant price" on Sora gradient buttons.
- Smallest fix, without rebuilding either footer:

(a) Footer B logo: replace `<div class="cf-logo">CENTRAL EXECUTIVE<span>TRANSFERS &middot; SHEFFIELD</span></div>` with `<div class="cf-logo">CENTRAL<span>EXECUTIVE TRANSFERS</span></div>`

(b) Footer B CSS:
```css
.cf-col h4{font-family:'Inter',sans-serif;font-weight:700;color:#fff !important;-webkit-text-fill-color:#fff !important}
@media(max-width:560px){.cf-grid{grid-template-columns:1fr 1fr;gap:2rem 1.25rem}.cf-grid>div:first-child{grid-column:1/-1}}
```

(c) Footer A CTA: change the text `Get an instant quote` to `Get an instant price`, and the CSS to:
```css
.cf-btn{padding:.9rem 1.7rem;border-radius:12px;font-weight:700;font-size:.95rem;text-decoration:none;transition:.2s;display:inline-block;font-family:'Sora',sans-serif}
.cf-btn.gold{background:linear-gradient(180deg,#FBBA2A,#E9A413);color:#0b0b0b;box-shadow:0 12px 38px -10px rgba(251,186,42,.55)}
```

**12. SHOULD: the booking widget sits in a white 940px box on the hero-template pages and open-account, but in a dark glass frame on /booking (also on live).**
- What's wrong: `.book-embed-wrap{background:#fff}` with `max-width:940px !important`. The widget (`/widget/book`) has a transparent body and a 600px card, so desktop shows a large white slab with the card lost inside it. /booking shows the same widget floating on dark glass, which looks right.
- Fix, matching /booking:
```css
.book-embed-wrap{max-width:760px !important;background:rgba(255,255,255,.055);border:1px solid rgba(255,255,255,.1);border-radius:20px;padding:1rem;backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px)}
```
I could not see the live widget because staging is blocked in the preview. Check one page on staging after the change.

**13. SHOULD: home "Register your business →" button wraps onto two lines on mobile and is right-aligned inside a centred band.**
- Fix:
```css
#cet-home .btn-gold{white-space:nowrap}
@media(max-width:900px){#cet-home .band>div:last-child{text-align:center !important}}
```

**14. SHOULD: the mobile side gutters differ (header 28px, home sections 24px, other pages 20px), so the logo, headings and text start at three different x positions.**
- Fix: use 20px everywhere on phones.
```css
@media(max-width:560px){.cet-hd .bar{padding:.85rem 1.25rem}}
/* home, inside @media(max-width:560px) */
#cet-home .wrap{padding:0 1.25rem}
```

**15. SHOULD: /booking repeats itself.**
- What's wrong: the H1 "Book your executive transfer" with "Search your journey, choose your vehicle and price, then complete details and payment in one secure flow…" is followed straight away by the H2 "Book instantly" with "Search, choose your vehicle and price, then complete details and payment in one flow." It looks like a template mistake.
- Fix: delete `<p>Search, choose your vehicle and price, then complete details and payment in one flow.</p>` from `.book .head`. The H2 can stay.

---

## NICE

**16. NICE: FAQ "+" sits lower than the question text on single-line questions (all FAQ pages).**
- Fix: `.faq-q{align-items:center;line-height:1.4}`

**17. NICE: price table on airport-transfers-sheffield.**
- What's wrong: the prices are plain Inter 400, and the table uses inline styles.
- Fix: give the table `class="fare-table"`, move the inline styles into CSS, and make the prices stand out:
```css
.fare-table td{font-family:'Sora',sans-serif;font-weight:700;color:#fff;text-align:right;white-space:nowrap}
```

**18. NICE: footer A email breaks mid-word on mobile ("admin@centralexecuti / vetransfers.co.uk").**
- Fix: write it as `admin@<wbr>centralexecutivetransfers.co.uk` in the link text.

**19. NICE: on mobile the home eyebrow "SHEFFIELD · SOUTH YORKSHIRE · 24/7" wraps "24/7" onto its own line, and the hero trust row leaves "VAT registered" alone on a second line with a large gap.**
- Fix:
```css
@media(max-width:400px){.eyebrow,#cet-home .eyebrow{letter-spacing:.2em}}
.hero-trust,#cet-home .trust{gap:.5rem 1.1rem}
```

**20. NICE: gallery content (admin, not code).**
- Several photos are uploaded twice: the 3-car line-up shows 3 times and the row of saloons twice.
- Thumbnails are the 5000x3750 originals because `thumb_url` is empty, so the page downloads very large files on mobile. Remove the duplicates and generate thumbnails in the admin.

**21. NICE: spaced hyphens used as dashes in short copy.**
- Examples:
  - "Sheffield to Heathrow Airport - Route Detail" (route H2s)
  - "Ready whenever you need us - early mornings…" (feature card)
  - "Fill in your company details below - a couple of minutes"
  - "application - no credit is extended…" (open-account)
- These read like the em dashes the directors banned. Fix: use a colon or a full stop, e.g. "Sheffield to Heathrow Airport: route detail", "Ready whenever you need us: early mornings, late nights, weekends and bank holidays."

---

### One paste-in block for the hero-template pages (items 1, 6, 7, 8, 9, 11b, 12, 16)
Append to `<style id="cet-readability-fix">` in the shared SEO layout:
```css
.hero-content.container{padding:3.25rem 1.25rem !important}
h2.sec,.booking-section h2,.cta-section h2,.content-section h2,.faq-section h2{line-height:1.15}
.feature-card h3,.fleet-card h3,.how-step h3{font-weight:700;line-height:1.3}
.faq-q{align-items:center;line-height:1.4}
.hero.policy-hero{min-height:0 !important}
.policy-hero .hero-content.container{max-width:820px;padding:3rem 1.25rem 1rem !important}
.cancel-table{margin:0 0 1.25rem}
.article ul{list-style:disc;padding-left:1.1rem;margin-left:0}
.article li::marker{color:#FBBA2A}
.article .legal-cta a{background:linear-gradient(180deg,#FBBA2A,#E9A413);font-family:'Sora',sans-serif;border-radius:12px;padding:.9rem 1.6rem;text-decoration:none}
.book-embed-wrap{max-width:760px !important;background:rgba(255,255,255,.055);border:1px solid rgba(255,255,255,.1);border-radius:20px;padding:1rem;backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px)}
.cf-col h4{font-family:'Inter',sans-serif;font-weight:700;color:#fff !important;-webkit-text-fill-color:#fff !important}
@media(max-width:560px){.cf-grid{grid-template-columns:1fr 1fr;gap:2rem 1.25rem}.cf-grid>div:first-child{grid-column:1/-1}.cet-hd .bar{padding:.85rem 1.25rem}}
```
(And remove the old `.hero-content{padding:3.25rem 0 !important}` line it replaces.)
