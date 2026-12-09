# SEO visual review: images and rendering

Scope: all 29 files in updated/ for image tags and og tags; rendered at 400px and 1440px: rotherham-airport-transfers, airport-transfers-sheffield, index, cancellation-policy. Screenshots in review/shots/ (e.g. rotherham-airport-transfers-m-01.png = mobile slice 1 of the page; -d- = desktop).

Test caveats (not site faults): external CSS (/build/assets), the booking widget (Livewire) and the WhatsApp icon (absolute URL) were blocked, so the white booking box and the broken WhatsApp icon in shots are artefacts. The 8px page margin seen on the index shots is also from the blocked stylesheet. Horizontal overflow checked: none on any of the four pages (the index review slider overflows by design).

What is fine: all `<img>` now have width/height that match the real files (hero 1600x900 or 1600x1066, fleet 480x263 / 480x320 / 800x491, hero-airport-night.webp 1600x1066, airport-transfer.webp 1011x710, WhatsApp 500x501); hero has `fetchpriority="high"` and is not lazy on all inner pages; the four fleet images are `loading="lazy"` on inner pages. First content section, FAQ, footer and CTA render cleanly at 400px and 1440px on the pages checked: no overlap, no clipping, no unreadable text. Cancellation table fits at 400px.

## Findings (most important first)

1. SHOULD. All 27 pages except booking and gallery: no og:image or twitter:image at all (and index has no og:* or twitter:* tags whatsoever; the others have og:type/title/description only). Shared links get no preview image. Fix: add to every page's head, using a file that exists, e.g. on airport pages the page's own hero:
   `<meta property="og:image" content="https://centralexecutivetransfers.co.uk/assets/images/hero-13.jpg"/>` (use that page's hero file) plus `<meta property="og:image:width" content="1600"/><meta property="og:image:height" content="1066"/>` (900 for the 16:9 heroes) and `<meta name="twitter:card" content="summary_large_image"/><meta name="twitter:image" content="...same URL..."/>`. For index use `/assets/images/home_page/hero-airport-night.webp` (or a JPG copy, as some scrapers dislike webp). For text pages with no hero (cancellation-policy, privacy-policy, terms-and-conditions, gallery) use hero-1.jpg.

2. SHOULD. index.html: add the og block (see 1) and also og:type/og:title/og:url/og:description/twitter:card, which are missing entirely. Fix: `<meta property="og:type" content="website"/><meta property="og:title" content="Sheffield Chauffeur Service and Airport Transfers | CET"/><meta property="og:description" content="(same as meta description)"/><meta property="og:url" content="https://centralexecutivetransfers.co.uk/"/>`.

2b. SHOULD. booking.html and gallery.html og:image/twitter:image is `/assets/images/logo.png` (178x51 px). Too small for any preview card. Fix: swap for hero-1.jpg (1600x900) with the width/height tags above. gallery.html also has `og:image:secure_url` as a relative path `/assets/images/logo.png`; make it absolute https or delete it.

3. SHOULD. index.html hero image (`hero-airport-night.webp`, the LCP element) has no `fetchpriority="high"`, and it is not preloaded. Every other page gets this. Fix: `<img src="/assets/images/home_page/hero-airport-night.webp" alt="..." fetchpriority="high" width="1600" height="1066" decoding="async">`.

4. SHOULD. index.html fleet images (`fleet-saloon-eclass.png`, `fleet-minibus-vito.png`, `fleet-vclass.png`, `fleet-rolls-royce.jpg`, around line 312) have no `loading="lazy"`; they sit about 2300px down the page. Fix: add `loading="lazy"` to all four. (`decoding="async"` is already there.)

5. SHOULD. index.html fleet alts are bare and not local: "Executive Saloon", "8 Seater Minibus", "Mercedes V-Class", "Luxury Rolls-Royce". Fix: match the inner pages: "Mercedes executive saloon for Sheffield airport transfers", "8 seater minibus Sheffield", "Mercedes V-Class executive MPV Sheffield", "Rolls-Royce chauffeur car Sheffield".

6. SHOULD. All inner pages: fleet alts are the same four strings on 24+ pages ("Executive Saloon Sheffield airport transfer" ...), including on Rotherham, Barnsley, Chesterfield and Doncaster pages, and the Rolls-Royce alt "Rolls-Royce luxury chauffeur Sheffield" (the brief bans hype words; "luxury" in alt is mild but out of style). The image is of the car, so identical alt on every page is acceptable and not stuffing, so do not localise the fleet alts per page. Only change the Rolls alt: `alt="Rolls-Royce chauffeur car, Sheffield"`. Also "Executive Saloon ... airport transfer" on the saloon image says what the page sells, not what the picture shows; prefer `alt="Mercedes E-Class executive saloon"` (file is named eclass). Confirm the real model before using that.

7. SHOULD. prom-wedding-chauffeur-sheffield.html line ~311 hero alt is double-escaped: `alt="Rolls Royce Wedding Chauffeur Sheffield - Prom &amp;amp; Wedding"` renders as "Prom &amp; Wedding" to screen readers and Google. Fix: `alt="Rolls-Royce wedding and prom chauffeur car, Sheffield"` (also removes the "&").

8. SHOULD. Local hero alts are keyword-label style rather than descriptive; the Rotherham, Barnsley, Chesterfield and Doncaster ones are fine ("Rotherham Town Centre - Airport Transfers" is acceptable, if clunky). The weak ones are the reused hero-1.jpg alts: long-distance-chauffeur-sheffield.html and minibus-hire-sheffield.html both use "Central Executive Transfers Sheffield - Premium Fleet" ("Premium" is a banned-style word, and the alt does not describe the picture; also hero-1.jpg is used on airport-transfers-sheffield, long-distance and minibus, three pages with one hero). Fixes: long-distance `alt="Executive chauffeur car on a long distance journey from Sheffield"`; minibus `alt="Minibus for group hire in Sheffield"` (check the picture matches; if hero-1 is a saloon, do not claim minibus and use a minibus picture instead, e.g. fleet-minibus-vito.png at 480 wide is too small for a hero, so keep hero-1 with a neutral alt: "Mercedes chauffeur car at night, Sheffield").

9. SHOULD. Hero images are re-used across pages: hero-7.jpg on corporate-travel-sheffield, executive-chauffeur-sheffield and open-account (three pages, same alt on the first two: "Executive Chauffeur Sheffield - Corporate Transfer"). Duplicate alt on near-duplicate topics is not harmful but an alt on corporate-travel that says "Executive Chauffeur" is off-topic. Fix corporate-travel: `alt="Corporate chauffeur transfer, Sheffield"`; keep executive-chauffeur as `alt="Executive chauffeur Sheffield"`; open-account is fine.

10. NICE. Page weights: heroes are 220 to 420 KB JPG (hero-5 413 KB, hero-13 369 KB, hero-8 340 KB) and fleet PNGs 120 to 155 KB each at 480px. Not a blocker. If time allows convert the four fleet PNGs to webp (about 60 to 70 percent smaller) and heroes to webp at 1600 wide; the dimension attributes stay the same.

11. NICE. Hero `width`/`height` are plausible, but mobile hero images are 1600px wide for a 400px screen. A `srcset` (800w + 1600w) would help LCP on phones. Only worth doing if the web person is already editing the tag.

12. NICE. Rendering: the gallery page has no `<img>` of its own beyond the WhatsApp icon (gallery items presumably load by script); I could not check them without the app JS. Confirm on the live preview that gallery photos have alt text.

## Copy and style spotted while rendering (index hero; outside my remit but visible on screen)

13. SHOULD. index.html hero `<p class="sub">` (line ~276): "Sheffield's premier executive chauffeur service &mdash; fixed-price airport transfers, corporate travel and luxury chauffeur hire. Real-time flight tracking, immaculate Mercedes, and licensed, vetted chauffeurs around the clock to Manchester, Heathrow and every UK airport. Arrive in a class of your own." Breaks the brief: "premier", "immaculate", an em dash, and 5 lines on a phone (shot index-m-00.png). Fix, shorter: "Fixed-price airport transfers, corporate travel and chauffeur hire in Mercedes cars. Flight tracking and licensed, DBS-checked drivers, 24/7."

14. SHOULD. index.html: em dashes remain in the "Why" cards and sub-heading ("One firm for every journey that matters &mdash; a 5am airport run...", "Early flight or a late landing &mdash; ...", "We watch your flight and adjust &mdash; ...", "&mdash; never a gig-economy stranger", the CTA "Get a fixed price in seconds &mdash; or open..."). Replace each with a full stop or comma. "never a gig-economy stranger" is a swipe at competitors; suggest "A fully licensed operator with vetted, professional chauffeurs."

15. SHOULD. index.html reviews heading: "Rated 5 ⭐ by over 100 customers." The emoji is out of style on the dark/gold design and renders as a different yellow star from the gold star glyphs used elsewhere. Also the hero shows "5 ⭐ 100+ Google reviews" while inner pages show "★ 5.0 from 100+ Google reviews". Fix: heading "Rated 5.0 by over 100 customers." and hero line "★ 5.0 100+ Google reviews" to match the inner pages.

16. NICE. index.html has two stacked CTA sections at the bottom: "Ready when you are." then "Ready to travel in comfort?" (shot index-m-04.png), each with the same two buttons. Looks repeated. Drop the second one or the first.

17. NICE. index.html link label "VIP chauffeur Sheffield" (href is correct, `/executive-chauffeur-sheffield`). The label is the retired page's name. Fix: "Executive chauffeur Sheffield" (the same list already has a link with that label, so use "Chauffeur hire Sheffield" or remove one duplicate).

## Layout notes (minor, 400px)

18. NICE. rotherham and airport-transfers-sheffield FAQ rows: question text is top-aligned while the "+" is centred, and on rotherham "Can you collect from Swinton or Wath?" runs almost to the "+" (shot rotherham-airport-transfers-m-03.png). Cosmetic; leave unless the CSS is touched. Add `padding-right: 40px` to the FAQ summary if so.

19. NICE. Footer legal row "Privacy · Terms · Cancellation" is about 13px text with roughly 20px tall tap targets on mobile (rotherham-airport-transfers-m-04.png). Add `padding: 6px 4px; display: inline-block` to those links to reach 24px minimum.

20. NICE. cancellation-policy.html: the page hero is about 250px of empty dark space under the H1 and subtitle on mobile (cancellation-policy-m-00.png), pushing the actual policy down. If it uses the shared hero class, reduce hero bottom padding on legal pages. Table and text are readable at 400px.
