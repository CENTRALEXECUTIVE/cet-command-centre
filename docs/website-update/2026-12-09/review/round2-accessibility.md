# Round 2: readability and contrast (rendered)

## How this was checked

- I built the pages with `tools/preview.py` and loaded all 29 new pages, plus the 29 `live-` pages for comparison, in Chromium at **390x844 and 1366x900**. I removed the preview bar, blocked staging and GTM, opened every FAQ (`.faq-item.open`) and turned animations off.
- I scrolled each page one viewport at a time. At each stop I measured every visible text box (text-node rects, not element boxes) and took two screenshots: one normal, and one with all text made transparent using inline `!important` on `color`, `-webkit-text-fill-color` and `text-shadow`, and `background-image:none` on gradient-clipped text. Contrast was worked out per pixel between the text colour (including `-webkit-text-fill-color`, alpha and ancestor opacity) and the **real rendered background**. That background includes hero photos, overlays and gradients. I scored each box on its worst 10% of background pixels. For gradient-clipped text (the gold hero line) I sampled the glyph pixels themselves. Pixels behind the floating WhatsApp button were left out.
- Results: 6,063 text boxes on the new pages and 4,858 on the live pages. I also checked the open mobile menu, horizontal overflow at 390px, and font loading.
- The booking form and the open-account form are iframes served by the Command Centre (`resources/views/widget/book.blade.php` and `open-account.blade.php`). I ran this repo locally on a scratch SQLite database and scanned both forms at the real iframe widths: 316/726 for the booking page and 348/1138 for open-account.

**What passes, so it is not listed below:** every FAQ question and answer (white or #e9e9ee on #101012, at least 15:1). Hero text over the photos: the worst case on any page is the Chesterfield eyebrow at 5.8:1, and all h1/sub/trust text is at least 12:1. The cancellation table (#e8e6e1/#fff on #070709). The terms and privacy body text. Footer links (#c7c7cf, 11.7:1). The gold labels (11.2 to 12.2:1). Black on gold buttons (11.4:1). The mobile menu. The gallery page text, which is dark on white. Sora and Inter both load.

Screenshots are in `review/shots2/a11y-*.png`.

---

1. **BLOCKER: the hero text still touches the screen edge at 390px on the homepage, the booking page and all 26 SEO/legal pages. The live site has the same problem.**
   Measured: the h1, sub line, buttons and trust row all start at **left = 0px**. See `shots2/a11y-home-top-390.png`, `a11y-heathrow-hero-390.png` and `a11y-booking-top-390.png`, and compare `a11y-home-top-390-FIXED.png`.
   Why the round-1 fix did nothing:
   - Homepage: `<style id="cet-home-fix">.hero-in.wrap{padding-left:1.5rem;...}` loses to `#cet-home .hero-in{padding:3rem 0}`, because the ID selector is more specific.
   - SEO/legal pages: `.hero-content{padding:5rem 0}` and `.hero-content{padding:3.25rem 0 !important}` both set the side padding to 0, which wipes out `.container{padding:0 1.25rem}`.
   - Booking: `#cet-booking .hero-in{padding:3.5rem 0}` does the same to `.wrap`.

   Fix (I tested it in the browser: h1 left moves from 0 to 24/20/20px, no horizontal scroll, and at 1366 the hero now lines up with the content column below it, 113px instead of 93px):
   ```css
   /* index (replace the cet-home-fix rule) */
   #cet-home .hero-in.wrap{padding-left:1.5rem;padding-right:1.5rem}
   /* all 26 SEO + legal pages (cet-readability-fix block) */
   .hero-content.container{padding-left:1.25rem !important;padding-right:1.25rem !important}
   /* booking */
   #cet-booking .hero-in.wrap{padding-left:1.25rem;padding-right:1.25rem}
   ```

2. **BLOCKER: the gallery footer heading "Ready to travel in comfort?" is almost invisible. It is 1.22:1, dark grey on black. This is new; live is fine.**
   Page: gallery, at both widths. See `shots2/a11y-gallery-footer-cta-390.png` and compare `a11y-live-gallery-footer-cta-390.png`.
   Problem: `updated/gallery.html` changed `<h3>Ready to travel in comfort?</h3>` to `<h2 class="h3">…</h2>`. The footer CSS only styles `.cf-cta h3`, so the h2 picks up the theme's `*{color:var(--color-text-primary)}`, which is #212121, at 16px.
   Fix: keep the h2 (it is right for heading order) and add it to the footer rule:
   `.cf-cta h2,.cf-cta h3{color:#fff;font-size:1.5rem;font-weight:800;letter-spacing:-.02em;margin:0 0 .5rem}`
   I tested this: the heading renders white at 24px, the same as on the homepage.

3. **SHOULD: the footer copyright line fails contrast at 3.64:1 (needs 4.5:1). It is the same on live.**
   Pages: home, booking, gallery (the Livewire-layout footer), at both widths. See `shots2/a11y-booking-footer-bottom-390.png`.
   Problem: `.cf-bottom small{color:#6a6a6a;font-size:.78rem}` on #0b0b0b, at 12.5px.
   Fix: `.cf-bottom small{color:#8c8c8c;font-size:.8125rem}`. That is 5.85:1, the same grey as the Terms/Privacy links beside it.

4. **SHOULD: the booking form (in the booking page and the "Book your transfer" block on all 26 SEO pages) has grey text below AA.**
   File: `resources/views/widget/book.blade.php`, in the dark theme block (`:root{--paper:#131318;...}`). It ships through the Command Centre's staging deploy, not public_html, so it needs the directors' "deploy".
   - Placeholders "Start typing — or type your full address" and "Postcode": `#6d6d78` on #1b1b22 = **3.35:1**.
   - `--muted-2:#6f6f7a` is used for "— standard price, no VAT reclaim needed", "— I'll reclaim VAT…" (3.53:1), the step labels "Vehicle" and "Details" (3.70:1 at 12px), and the vehicle price `.sub` and "(optional)" labels on steps 2 and 3.

   Fix: change two values in that block:
   `--muted:#a2a2ac; --muted-2:#9a9aa6;` (6.3:1 on #19191e)
   `.cet-field input::placeholder,.cet-field textarea::placeholder{color:#8e8e9a}` (5.3:1, and still clearly lighter than typed text)

5. **SHOULD: on the booking page at 390px the form is squeezed to 316px and the address placeholder gets cut off ("Start typing — or type your f"). It is the same on live.**
   Problem: the iframe sits inside `#cet-booking .embed{...padding:1rem;border:1px solid...}`, inside `.wrap{padding:0 20px}`, and the form then adds its own 20px of side padding. See `shots2/a11y-booking-form-390.png`.
   Fix (booking page): `@media(max-width:560px){#cet-booking .embed{padding:.25rem;border-radius:16px}}`. This gives an iframe of about 340px, the same as the SEO pages.
   Optional, in `book.blade.php`: `@media(max-width:400px){.cet-body{padding:10px 14px 14px}}`.

6. **SHOULD: the open-account form has a faint "(optional)" and low-contrast placeholders.**
   File: `resources/views/widget/open-account.blade.php` (a light card).
   Problem: `.field label .opt{color:var(--muted-2)}`, where `--muted-2:#9a9aa2`, is **2.79:1** on white at 12.5px. The placeholders "07…", "At least 8 characters" and "Re-type it" use the browser default #757575 on #fbfaf6, which is **4.41:1**.
   Fix: `.field label .opt{color:var(--muted)}` (#6a6a70, 5.37:1), plus `.field input::placeholder,.field textarea::placeholder{color:#6a6a70}` (5.14:1).

7. **SHOULD: some body text on the 26 SEO pages is under 14px on mobile. It is the same on live.**
   Measured at 390px:
   - hero trust row ("Licensed operator", "VAT registered"): 13.1px
   - fleet card lines ("Mercedes E-Class or similar • 4 passengers…"): 13.1px
   - "Why choose" card text: 13.8px
   - footer tagline: 13.8px
   - footer trust line and copyright: 12.8px

   Fix (add to `cet-readability-fix`; it keeps the look, and most of these only move from about 13px to 14px):
   ```css
   @media(max-width:560px){
   .hero-trust,.feature-card p,.fleet-card p,.cet-footer .cf-tag{font-size:.875rem !important}
   .cet-footer .cf-trust,.cet-footer .cf-bottom{font-size:.8125rem !important}
   }
   ```

8. **SHOULD: the same small-text problem on home, booking, open-account and the Livewire footer. It is the same on live.**
   Problem: home `.trust{font-size:.86rem}` (13.8px), `.rev .who{font-size:.85rem}` (13.6px), booking `.reassure{font-size:.86rem}`, open-account `.how-step p{font-size:.86rem}`, and the footer `.cf-legal a{font-size:.78rem}` (12.5px).
   Fix: `.trust,.reassure,.how-step p,.rev .who{font-size:.875rem}` and `.cf-legal a{font-size:.8125rem}`.

9. **NICE: the gold uppercase labels are very small, though their contrast is fine (at least 5.8:1).**
   Problem: `.eyebrow{font-size:.68rem}` (10.9px, all pages) and the footer `.cf-col h4{font-size:.7rem}` (11.2px). Letter spacing of .3em helps, but at 390px they are the smallest text on the page apart from the logo.
   Fix: `.eyebrow{font-size:.72rem}` and `.cf-col h4{font-size:.75rem}`. Leave the logo sub-lines ("EXECUTIVE TRANSFERS", 8.8 to 9.3px) as they are, because they are part of the logotype.

10. **NICE: the booking and account form labels are 12 to 12.5px, and the footnotes are 11.5px.**
    Files: the widget blades. The rules are `.cet-field label` (12px), `.cet-veh-cap` (11.5px), `.cet-foot` and open-account `.foot` (11.5px).
    Fix: `.cet-field label{font-size:13px}`, `.cet-veh-cap,.cet-foot{font-size:12.5px}`, and in open-account `.foot{font-size:12.5px}`.

11. **NICE: on the cancellation policy page at 390px, the paragraph after each table sits right against the table's bottom border.**
    See `shots2/a11y-cancellation-table-390.png`.
    Fix: `.cancel-table{margin:0 0 1.25rem}`.

12. **NICE (outside my remit, flagged for the design reviewer):** the gallery is the only page whose headings are Inter, not Sora, and it has a white body. Every other page measured Sora for h1 to h3. If the directors want fonts to match, use `#gallery h1,#gallery h2{font-family:'Sora',sans-serif}`, or the gallery's real wrapper id. The page also needs the Sora stylesheet link, because Sora is not loaded on the gallery.

Not covered: steps 2 and 3 of the booking form (vehicle choice, payment) need a live quote, so I did not render them. The `--muted-2` change in item 4 fixes the grey text on those steps too. Hover states were not scored.

Scanner and raw data, which may be cleared from scratch: `/tmp/claude-0/s/181899906569/scratchpad/a11yscan/` (`scan.cjs`, `analyse.py`, `report.py`, `out/_rows.json`, `live/_rows.json`).
