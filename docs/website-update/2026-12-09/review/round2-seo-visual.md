# Round 2 visual review (rebuilt build, 390px and 1366px)

Pages checked: gallery, booking, home, sheffield-to-manchester-airport-transfers. Shots in `review/shots2/` (`<page>-m.png` = 390px, `<page>-d.png` = 1366px). Compared with the local copy of the live pages in `original/`; nothing was fetched from the live site.

Now fine on the new build: hero text no longer touches the screen edge, no horizontal scroll, one footer and one "Ready..." block per page, gallery is dark and its heading is readable, all gallery images load, the hamburger menu opens, the FAQ accordions open on the route page, and the cookie bar renders and is usable.

Not faults: the blank booking widget is preview-only (needs the live Livewire/Twilio-free server), and the blank gallery tiles and fleet images in full-page shots are lazy images that load on scroll.

## Still there

1. SHOULD, all four pages at 390px (also on live): the footer email breaks mid-word, "admin@ centralexecutivetransf / ers.co.uk", because the contact column is half width.
   Fix, in the footer CSS next to `.cf-contact a{word-break:break-word}`:
   `@media(max-width:560px){.cf-contact{grid-column:1/-1}}`
   Check the contact block carries the class `cf-contact`. The email then fits on one line.

2. NICE, route page at 390px (also on live): the H1 leaves "Time" alone on the last line ("Fixed Price, Every / Time").
   Fix: `.hero h1 span{display:block;font-size:clamp(1.9rem,8.5vw,2.6rem)}`, or shorten the gold line to "Fixed Price".

3. NICE, home at 390px: the eyebrow "SHEFFIELD · SOUTH YORKSHIRE · 24/7" wraps and leaves "24/7" alone on a second line.
   Fix: `@media(max-width:560px){#cet-home .eyebrow{letter-spacing:.12em;font-size:.68rem}}`, or drop "SOUTH YORKSHIRE" on mobile.

4. NICE, all pages at 390px: the cookie bar takes about 120px of the first screen and covers the hero trust chips (★ 5.0 / Licensed operator) until it is answered.
   Fix: set the bar's padding to `.6rem .8rem`, let Accept and Reject sit side by side with the text on one line above, and keep the bar at `bottom:0;left:0;right:0` (full width, no radius). Alternatively leave it, since it is a normal consent bar.

No other problems on these four pages. The fare table on airport-transfers-sheffield was checked on the earlier build (Manchester, Leeds Bradford, East Midlands £105, then £150, £170, £255, £255, £280, £290, £350: correct order) and was not re-checked on the rebuild.
