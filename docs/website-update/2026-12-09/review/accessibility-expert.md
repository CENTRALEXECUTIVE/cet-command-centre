# Accessibility and readability review (changes in updated/ vs original/)

Scope: only what changed between original/ and updated/. That means the new in-text links, the fare table, the rewritten FAQ items, the footer link lists, the cancellation-table / legal "Book Now" CSS and the image attribute changes. I worked out contrast with the WCAG 2.x formula against the page background (`--ink #070709`, footer `#050507`, homepage footer `#0b0b0b`).

These changes are fine and are not listed below: the space before `<span>` in every hero `<h1>` (screen readers no longer read "TransfersFixed"), the new page titles, the image `width`/`height`, the black-on-gold legal "Book Now" (12.2:1), gold on the dark background (11.4 to 11.7:1), footer link colours `#c7c7cf` (11.7:1) / `#a6a6b0` (8.2:1) / homepage `#8c8c8c` (5.9:1), cancellation table text `#e8e6e1` / `#fff`, and footer link tap height (about 32px, which passes 2.5.8).

---

1. **BLOCKER: the new in-text links can only be told apart by colour (WCAG 1.4.1, failure F73).**
   Pages: rotherham-, barnsley-, chesterfield-, doncaster-airport-transfers, airport-transfers-sheffield.
   Problem: the new sentence `Popular airports from Rotherham: <a href="/sheffield-to-manchester-airport-transfers">Manchester Airport</a>, ...` sits inside `.content-section`, whose only link rule is `.content-section a{color:#FBBA2A !important;...}`. That rule has no underline, and the site's Tailwind base removes underlines. The contrast between gold `#FBBA2A` and the paragraph text `#e9e9ee` is **1.43:1**, but WCAG needs 3:1 or a non-colour cue. Colour-blind and low-vision users will not see that these words are links.
   Fix: add this one rule to the page `<style>` block on all 5 pages, next to the existing `.content-section a` rule:
   `.content-section p a{text-decoration:underline;text-underline-offset:3px;text-decoration-thickness:1px}`
   This only touches links inside paragraphs, so the fare-table links (item 2) and the layout stay the same.

2. **SHOULD: the fare table has no headers or caption (1.3.1 Info and Relationships).**
   Page: airport-transfers-sheffield.
   Problem: `<p>Fixed fares (Executive, from Sheffield), per journey:</p> <table style="..."> <tbody> <tr> <td ...><a ...>Manchester Airport</a></td> <td ...>from £105</td>` is a data table with no `<caption>` and no `<th>`. When a screen reader moves through it, each cell is read with no header, so the user doesn't know the table is "Executive fares from Sheffield".
   Fix: delete that `<p>` and make it the caption. Make the airport cell a row header:
   ```html
   <table style="width:100%;max-width:520px;border-collapse:collapse;margin:0 0 1rem;border-top:1px solid rgba(255,255,255,.1)">
   <caption style="caption-side:top;text-align:left;padding:0 0 .6rem;color:inherit">Fixed fares (Executive, from Sheffield), per journey:</caption>
   <tbody>
   <tr>
   <th scope="row" style="padding:.65rem 0;border-bottom:1px solid rgba(255,255,255,.1);text-align:left;font-weight:400">
   <a href="/sheffield-to-manchester-airport-transfers">Manchester Airport</a>
   </th>
   <td style="padding:.65rem 0;border-bottom:1px solid rgba(255,255,255,.1);text-align:right;white-space:nowrap;color:#fff">from £105</td>
   </tr>
   ...same for the other 5 rows...
   ```
   It looks exactly the same.

3. **SHOULD: on the homepage, "VIP chauffeur Sheffield" now goes to the Executive page (2.4.4 Link Purpose, and user expectation).**
   Page: index.
   Problem: `<a href="/executive-chauffeur-sheffield">VIP chauffeur Sheffield <span>&rarr;</span>`. The link text says VIP but the page it opens is titled "Executive Chauffeur". Screen-reader users who move through links by name (and everyone else) get a different page from the one they asked for. The homepage list may also now have two links to the same page under different names.
   Fix: `<a href="/executive-chauffeur-sheffield">Executive and VIP chauffeur Sheffield <span>&rarr;</span>`. If the list already has an "Executive chauffeur Sheffield" link, delete this one instead.

4. **SHOULD: the prom hero image alt text is double-escaped.**
   Page: prom-wedding-chauffeur-sheffield.
   Problem: `alt="Rolls Royce Wedding Chauffeur Sheffield - Prom &amp;amp; Wedding"`. Screen readers say "Prom amp semicolon Wedding" or "Prom ampersand amp Wedding". This was already on the live page, but this `<img>` tag was edited in this update (width/height added), so it can be fixed at the same time.
   Fix: `alt="Rolls-Royce wedding and prom chauffeur in Sheffield"`. In Blade, check the source uses `{{ }}` on a plain "&" (or `{!! !!}` on an already-escaped string), not both.

5. **SHOULD: the "+" sign in the new FAQ items is read aloud.**
   Pages: every page with FAQs. The new questions are on airport-transfers-sheffield and the 4 town pages.
   Problem: `<button class="faq-q" aria-expanded="false">Is the price fixed when I book?<span class="faq-plus">+</span></button>` is announced as "Is the price fixed when I book? plus, button, collapsed".
   Fix: `<span class="faq-plus" aria-hidden="true">+</span>`. This is one change in the shared FAQ partial.

6. **SHOULD: the FAQ buttons don't say which answer they open (4.1.2 / APG accordion).**
   Pages: as item 5.
   Problem: the button has `aria-expanded` but no `aria-controls`, and the answer `<div class="faq-a">` has no id.
   Fix (shared partial, using the loop index): `<button class="faq-q" aria-expanded="false" aria-controls="faq-a-1" id="faq-q-1">...</button><div class="faq-a" id="faq-a-1" role="region" aria-labelledby="faq-q-1">...</div>`. The existing JS keeps working.

7. **NICE: no focus style is set anywhere, so keyboard users only get the browser default.**
   Pages: all. This matters more now that the footer has about 24 links and the content has the new links.
   Problem: none of the updated pages has a `:focus` or `:focus-visible` rule. The hover state `.cf-col a:hover{color:var(--gold)}` has nothing to match it for keyboard users. Firefox's default blue ring (`#0060df`) is only 3.5:1 on `#0b0b0b`, and it is hard to see next to the gold buttons.
   Fix: add to the shared page style once (the gold outline is 11.4:1 on the dark background, and the offset keeps it visible on the gold buttons):
   `a:focus-visible,button:focus-visible{outline:2px solid #FBBA2A;outline-offset:3px;border-radius:4px}`
   `.cf-col a:focus-visible{color:#FBBA2A}`

8. **NICE: the new footer has about 24 links as bare `<a>` tags with no list or nav landmark.**
   Pages: all 29 (both footer variants).
   Problem: `<div class="cf-col"> <h4>Airport transfers to</h4> <a href="...">Manchester</a> <a ...>Heathrow</a> ...` (10 links), then 10 service links plus 4 area links in one column. Screen-reader users can't jump to the footer links or hear "list, 10 items", so they have to go through every link.
   Fix (no visual change): wrap each group as `<nav aria-label="Footer"> ... <h4>Airport transfers to</h4><ul style="list-style:none;margin:0;padding:0"><li><a href="/sheffield-to-manchester-airport-transfers">Manchester</a></li>...</ul>` and do the same for "Services" and "Areas we cover". The current `display:block` on `.cf-col a` still applies inside `<li>`.

9. **NICE: the short footer link names are unclear when read on their own.**
   Pages: all.
   Problem: links like `<a href="/sheffield-to-manchester-airport-transfers">Manchester</a>` and `<a href="/rotherham-airport-transfers">Rotherham</a>` are fine read under their heading (passes 2.4.4 AA), but in a screen reader's links list they appear as just "Manchester", "Rotherham", "Liverpool". The old footer said "Sheffield to Manchester".
   Fix: keep the short visible text and add hidden context. Define it inline, because Tailwind's `sr-only` may not be in the compiled CSS: `.vh{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}`. Then use `<a href="/sheffield-to-manchester-airport-transfers">Manchester<span class="vh"> Airport transfers from Sheffield</span></a>` and `<a href="/rotherham-airport-transfers">Rotherham<span class="vh"> airport transfers</span></a>`.

10. **NICE: the footer headings are `<h4>` under pages whose last heading is h2 or h3, and one more was added.**
    Pages: all.
    Problem: `<h4 style="margin-top:1.4rem">Areas we cover</h4>` is new. On route pages the footer h4s end up nested under the "Talk to the office > WhatsApp" h3 in the outline. On the homepage they skip a level.
    Fix: if you do item 8, the `<nav aria-label="Footer">` landmark fixes most of this. If the web person is happy to change the selector, change `.cf-col h4` to `.cf-col h2` and the tags to `<h2>`. It looks the same.

11. **NICE: footer links to the current page are not marked.**
    Pages: every page that appears in the new footer lists (for example the Rotherham page links to `/rotherham-airport-transfers`, and the gallery links to `/gallery`).
    Problem: users can't tell that "Rotherham" is the page they are already on.
    Fix: in the Blade footer, add `aria-current="page"` when the link matches the current route, for example `<a href="/rotherham-airport-transfers" @if(request()->is('rotherham-airport-transfers')) aria-current="page" @endif>Rotherham</a>`. Optionally add `.cf-col a[aria-current]{color:#FBBA2A}`.

12. **NICE: the cancellation tables have no row or column scope, and one header is in a different case.**
    Page: cancellation-policy. The new `.cancel-table` CSS is fine, and so is the contrast.
    Problem: `<tr><th>Notice given before pick-up</th><th>Journey Type</th><th>Charge</th></tr>`. "Journey Type" is in Title Case but the other headers are not. The first-column cells are plain `<td>`.
    Fix: `<tr><th scope="col">Notice given before pick-up</th><th scope="col">Journey type</th><th scope="col">Charge</th></tr>`. Do the same on the airport table: `<th scope="col">Pick-up airport</th><th scope="col">Notice required</th>`.

13. **NICE: the homepage H1 keywords are now gradient text, which may disappear in Windows High Contrast.**
    Page: index.
    Problem: `<h1>Sheffield Chauffeur &amp; <span class="shine">Airport Transfers</span>` uses `.shine{...background-clip:text;-webkit-text-fill-color:transparent !important;color:transparent !important}`. "Airport Transfers" is now the main part of the H1. In forced-colours mode the gradient is removed but a transparent fill can stay, so the words vanish.
    Fix: add `@media (forced-colors:active){#cet-home .hero h1 .shine{background:none!important;color:CanvasText!important;-webkit-text-fill-color:CanvasText!important}}`. Do the same for `.hero h1 span` on the other pages.

14. **NICE: the fleet-card links and the WhatsApp icon repeat their names.**
    Pages: all pages with fleet cards, and the homepage/booking/gallery WhatsApp button. These `<img>` tags were edited in this update.
    Problem: in `<a class="fleet-card"><img alt="Executive Saloon Sheffield airport transfer" ...><h3>Executive</h3><p>...</p></a>` the link is announced as "Executive Saloon Sheffield airport transfer Executive Mercedes E-Class or similar...". The WhatsApp `<a aria-label="Chat on WhatsApp">` holds `<img alt="Central Executive Transfers | WhatsApp" title="...">`, which is overridden anyway and adds a tooltip.
    Fix: give the fleet card images `alt=""` (the h3 names the card), or shorten them to the vehicle only, for example `alt="Mercedes E-Class"`. Give the WhatsApp icon `alt=""` and remove its `title`.

15. **NICE (readability): two of the new town-page sentences read awkwardly.**
    Pages: chesterfield, doncaster.
    Problem: "Type your postcode into the booking form and an instant fixed price follows." and "Pickups cover Bessacarr, Balby, Thorne, Bawtry and all DN postcodes we serve." The first is clumsy and the second is vague ("we serve").
    Fix: "Enter your postcode in the booking form for an instant fixed price." This is the same wording as the Rotherham page. For Doncaster: "We collect from Bessacarr, Balby, Thorne, Bawtry and across Doncaster."
