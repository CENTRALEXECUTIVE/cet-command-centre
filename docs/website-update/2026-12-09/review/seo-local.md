# Local SEO review (updated/ pages)

Scope: NAP, service-area signals, the four town pages, town/route linking, service-area-business (SAB) fit with Google Business Profile (GBP). Local files only; nothing fetched. Pages not mentioned are fine on these points.

Checked and fine (not listed below): phone is 0114 399 8242 / +441143998242 in all 107 `tel:` links and all 23 JSON-LD blocks; WhatsApp is +447405172435 everywhere; no street address, postcode or Eyre Street on any page; no aggregateRating or ratingValue in any schema; no "unbranded"; every page links to all four town pages through the footer; Doncaster Sheffield Airport wording is correct on the Doncaster and Sheffield airport pages.

1. BLOCKER. rotherham-airport-transfers.html, intro paragraph. Text: "every postcode from S60 to S66". It then names Dinnington, which is S25, so the postcode claim is wrong for a place the page itself lists (and the FAQ repeats Dinnington). Fix: "We collect from Masbrough, Wickersley and Dinnington and every postcode from S60 to S66, plus S25, in a Mercedes Executive saloon, V-Class or minibus."

2. SHOULD. doncaster-airport-transfers.html, intro paragraph. Text: "and all DN postcodes we serve". It is vague, and "all DN" would wrongly imply Grimsby, Scunthorpe and Goole. Fix: "Pickups cover Bessacarr, Balby, Thorne, Bawtry and postcodes DN1 to DN12." This matches the actual fixed-fare area.

3. SHOULD. Email capitalisation (NAP). index.html:524, booking.html:327 and gallery.html:363 show `Admin@centralexecutivetransfers.co.uk` in both the `mailto:` and the visible text, while the homepage schema uses lower case. Fix: change all three to `admin@centralexecutivetransfers.co.uk`. Also confirm the same address is on the GBP and directories.

4. SHOULD. Homepage schema (index.html) is the only block that defines the business fully, yet it has no `address` and no `geo`. The other 22 pages declare the same `@id` (`/#business`) with address, geo and a smaller property set, so one entity gets two different definitions. Fix: add the same address block to the homepage so both agree, and add the GBP link to `sameAs`:
   `"address":{"@type":"PostalAddress","addressLocality":"Sheffield","addressRegion":"South Yorkshire","addressCountry":"GB"}`
   `"sameAs":[ ...existing two..., "https://g.co/kgs/CQqsY6t"]`
   Still no street address. If the GBP uses a different Maps URL, use the one the directors confirm.

5. SHOULD. Town pages: place names are not reflected in the meta description. All four use the same template: "Airport transfers from Rotherham to all major UK airports at fixed prices. Executive chauffeur, flight tracking, meet & greet, 24/7. Book online." Fix, one per page (short, all under 160 characters):
   - Rotherham: "Airport transfers from Rotherham, Wickersley, Dinnington and Wath to Manchester, Leeds Bradford and East Midlands. Fixed price, 24/7. Book online."
   - Doncaster: "Airport transfers from Doncaster, Bawtry, Thorne and Bessacarr to Leeds Bradford, East Midlands and Manchester. Fixed price, 24/7. Book online."
   - Barnsley: "Airport transfers from Barnsley, Penistone, Wombwell and Royston to Leeds Bradford, Manchester and East Midlands. Fixed price, 24/7. Book online."
   - Chesterfield: "Airport transfers from Chesterfield, Dronfield, Clay Cross and Bolsover to East Midlands, Manchester and Birmingham. Fixed price, 24/7. Book online."
   Also set the `description` inside each Service JSON-LD to match. Chesterfield's schema text names "Manchester, East Midlands, Heathrow", so it also disagrees with the visible airports (East Midlands, Manchester, Birmingham). Make the visible and schema lists the same.

6. SHOULD. The four town pages have about two short unique paragraphs and four FAQs. The hero, "Why choose" block, fleet block and CTA are copied word for word, and the hero line is identical ("Fixed Price, Every Time"). The unique part is real (the place names differ and are correct), so with the directors' short-copy rule I would not add text. The cheap fix is to add the postcodes to the existing "Areas we cover" line, which makes each page more local without adding a paragraph:
   - Rotherham: "Areas we cover: Rotherham town centre and Masbrough (S60, S61), Rawmarsh and Parkgate (S62), Wath-upon-Dearne (S63), Swinton (S64), Thrybergh (S65), Wickersley and Maltby (S66), Dinnington (S25)."
   - Doncaster: "Areas we cover: Doncaster town centre (DN1), Bessacarr and Cantley (DN4), Balby (DN4), Armthorpe (DN3), Bentley (DN5), Hatfield (DN7), Thorne (DN8), Bawtry (DN10), Conisbrough (DN12)."
   - Barnsley: "Areas we cover: Barnsley town centre (S70), Worsbrough (S70), Royston and Athersley (S71), Cudworth (S72), Wombwell (S73), Hoyland (S74), Darton and Dodworth (S75), Penistone (S36)."
   - Chesterfield: "Areas we cover: Chesterfield town centre (S40, S41), Brimington and Staveley (S43), Wingerworth (S42), Clay Cross (S45), Bolsover (S44), Dronfield (S18)."
   Ask the web person to check each postcode against the booking form before upload. Brimington and Staveley both being S43 and Bolsover being S44 are the ones worth a second look.

7. SHOULD. Contextual links between town pages and route pages are thin. Town pages link to three airports each (good, and the airports chosen are sensible), but the route pages and airport-transfers-sheffield.html name the towns as plain text, so the only links between them are footer links. Examples: sheffield-to-manchester-airport-transfers.html:345 and 352 ("including Rotherham, Barnsley, Doncaster, and Chesterfield"), airport-transfers-sheffield.html intro ("from Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield"), and the same sentence on the other 13 pages that use it. Fix: link each town name to its page, for example `<a href="/rotherham-airport-transfers">Rotherham</a>`. This costs no extra words.

8. SHOULD. Factual error on 14 pages: Chesterfield is in Derbyshire, not South Yorkshire. Text: "We cover all areas of Sheffield and South Yorkshire including Rotherham, Barnsley, Doncaster, and Chesterfield" (all 10 route pages at about line 345) and "We cover Sheffield and all of South Yorkshire including Rotherham, Barnsley, Doncaster, and Chesterfield" (executive-chauffeur-sheffield.html:193 JSON-LD and :381 visible FAQ, plus the other pages the grep matched). Fix: "We cover Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield, and the towns around them." Same wording in the schema answer text.

9. SHOULD. Service-area drift against GBP. Route pages add "along with Worksop" (10 pages) and the Manchester page adds "Worksop and Wakefield" (sheffield-to-manchester-airport-transfers.html:352). The homepage, town pages, schema `areaServed` and footer list only Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield. Wakefield is not a town page and is outside the stated area, and Worksop has no page. A GBP service area should match the site. Fix: remove "and Wakefield" and "along with Worksop" (end the sentence "...and Chesterfield for Manchester Airport transfers."), or add Worksop to the GBP service area and the schema deliberately. Ask the directors which. I recommend removing.

10. SHOULD. GBP link is only on the homepage (`g.co/kgs/CQqsY6t`, one occurrence in all 26 pages). Every page shows "5.0 100+ Google reviews" with no link to where the reviews are. Fix: link the visible rating text on the town pages (and ideally all pages) to the GBP/review URL, and keep it plain text with no new badge styling. This is also the main proof a Maps profile exists for those towns.

11. SHOULD. Town/route/service pages repeat the full provider block (22 times) including `geo` 53.3811, -1.4701. For a service-area business that point is a city-centre coordinate, not premises, and it is 4 decimals. Two options: (a) drop `geo` from the 22 provider blocks and the homepage, since the address is hidden and Google does not need it; or (b) keep it and write it as `53.38110`, `-1.47010` everywhere. I recommend (a), as publishing a fake premises point is the opposite of hiding the address on GBP. Also make the provider block just `{"@id":"https://centralexecutivetransfers.co.uk/#business","@type":"LocalBusiness","name":"Central Executive Transfers"}` and let the homepage hold the full definition. This removes the 22-times duplication.

12. SHOULD. Homepage copy breaks the directors' style rules in the hero (index.html:276): "Sheffield's premier executive chauffeur service &mdash; fixed-price airport transfers, corporate travel and luxury chauffeur hire... Arrive in a class of your own." It uses "premier", an em dash, and "luxury", and it is long. Fix: "Executive chauffeur and fixed-price airport transfers across Sheffield and South Yorkshire. Flight tracking, Mercedes vehicles, licensed and DBS-checked drivers, 24/7." Another "premier" copy: Premier on event-chauffeur-sheffield.html:193, 346, 394 and executive-chauffeur-sheffield.html:342 (check; these may be in schema and visible text). Also corporate-travel-sheffield.html:316 "Seamless". Other agents may report these too.

13. NICE. Homepage schema `image` is `hero-1.jpg` and `logo` is `favicon-192x192.png`. A favicon works as a logo but is weak. Use the real logo file if one exists (check /assets/images/).

14. NICE. airport-transfers-sheffield.html BreadcrumbList has positions 2 and 3 pointing to the same URL ("Airport Transfers" and "Airport Transfers Sheffield"). Fix: drop position 3, or make this page position 2 only.

15. NICE. Doncaster FAQ: "Doncaster travellers mostly use Leeds Bradford, East Midlands or Manchester." "Mostly use" is an unverifiable claim. Fix: "We run transfers from Doncaster to Leeds Bradford, East Midlands and Manchester." Change both the visible FAQ and the JSON-LD.

16. NICE. Town page hero and "Why choose" blocks say "Premium executive fleet ... immaculately maintained" on all 25+ pages. "Premium" and "immaculately" lean towards the hype words the directors do not want. Fix: "Executive fleet" and "Executive Saloon, V-Class, 8-Seater Minibus and Rolls-Royce, all well maintained."

## GBP conflict checks (service-area business)

- No street address, Maps embed or "visit us" wording anywhere: consistent with a hidden-address SAB. Good.
- Schema address is locality only, which is fine for an SAB.
- Needs a director check outside the files (I cannot see GBP): the profile name must be exactly "Central Executive Transfers" (the earlier audit saw an older keyword-style name in the g.co link), the service areas should be the five places above, and the primary category should be a transport/chauffeur category, not a generic one. Old names (Swyft Transport, Central Travels) must not appear in any citation.
- "Sheffield City Council licensed" on pages aimed at Rotherham, Barnsley, Doncaster and Chesterfield is accurate for a Sheffield licence and is a trust point, but the directors should be happy it will not be read as "local to Chesterfield".

## Not assessable without paid tools or live access

GBP categories, review count and velocity, citation listings (Yelp, Yell, Bing Places), and the local pack ranking. Proximity is the biggest ranking factor and is outside the site's control.
