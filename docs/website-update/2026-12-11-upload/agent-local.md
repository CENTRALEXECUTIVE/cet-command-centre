# Local SEO and structured-data review: Central Executive Transfers (updated/ pages, 11 Dec 2026)

Verdict key: DONE = already in update/updated. MISSING = fix still needed in the pages or files. OFF-SITE = a director task outside the website.

Method: I parsed all 23 JSON-LD blocks in update/updated/*.html with a script, resolved every @id, compared FAQ schema to visible text, and grepped NAP and address signals on all 29 pages. I also read seo-local.md, seo-schema.md, CHANGES.md and docs/growth/seo/revamp-2026-12/02-local-seo-and-maps.md. I fetched the schema.org vocabulary file. I made two read-only requests to the live site (llms.txt returned 404, robots.txt was readable). I should not have made them, because CLAUDE.md says the live site is not to be checked. Nothing was written to the live site, and I made no further live requests. Google, Yelp, Yell and BBB were not queried. Citation and GBP status are therefore unverified. No DataForSEO data was supplied.

## 1. Schema validity and consistency

| # | Item | Verdict |
|---|---|---|
| 1 | **`LimousineService` is not a schema.org type.** The current schema.org vocabulary file has no such class, and https://schema.org/LimousineService returns 404. 02-local-seo-and-maps.md (item 6) already said this. seo-schema.md recommended it anyway, and it is on the homepage and in all 22 inline `provider` blocks. Google will not read the entity as a LocalBusiness. Fix: use `"@type":"LocalBusiness"` on the homepage node and in every provider reference. If you want a hint of the vertical, add `"additionalType":"https://en.wikipedia.org/wiki/Chauffeur"` or leave it out. Do not use TaxiService as the main type, because it is a subtype of Service. | MISSING (blocker) |
| 2 | @id resolution. `/#business` and `/#website` are defined once, on the homepage. Every other page refers to `/#business`. Each `#service` @id is unique, and none are unresolved. | DONE |
| 3 | Provider blocks carry @type, @id, name, url and telephone. Because the @id matches, they merge with the homepage node. The extra properties are redundant but harmless. After fix 1, make sure the @type is the same everywhere. | DONE (re-check after fix 1) |
| 4 | Service nodes. Each page has one Service with a unique @id, `serviceType`, `areaServed` (City on town pages) and a `url` matching the canonical URL. There are no canonical mismatches. | DONE |
| 5 | FAQPage. The FAQ questions and answers match the visible text. My script flagged 8 pages, but only because links and spacing in the visible HTML differ from the plain schema text. The words are identical. | DONE |
| 6 | Breadcrumbs. The Home > Airport Transfers > town/route trail is correct. The earlier duplicate-URL fault on airport-transfers-sheffield is fixed. No breadcrumb has repeated URLs. | DONE |
| 7 | No self-serving review stars. No `aggregateRating`, `ratingValue`, `Review` or `itemprop` rating markup exists on any page. | DONE |
| 8 | Homepage entity completeness. It has name, legalName, url, telephone, email, image, logo, priceRange, description, locality-level address, areaServed (5 cities), openingHoursSpecification (24/7) and contactPoint. It lacks the GBP URL in `sameAs` (only Facebook and LinkedIn are there). Add `https://g.co/kgs/CQqsY6t`, or the director-confirmed Maps URL. `hasMap` is optional. | MISSING (small) |
| 9 | Logo is `favicon-192x192.png`. It works but is weak. Use a proper square logo of at least 112 px if one exists. | MISSING (nice) |
| 10 | The FAQPage markup no longer produces rich results for commercial sites. It is harmless and useful for AI search, so keep it, but do not count it as a ranking gain. | Note |
| 11 | Optional: add `hasOfferCatalog` or `makesOffer` on the business node, listing the Service pages. This helps AI search link the fares to the entity. | MISSING (nice) |

## 2. Is omitting the street address from schema right for a service-area business? Yes, with one caveat

- **Right:** Google's rule for a service-area business is to hide the address on the GBP. Schema with only `addressLocality`, `addressRegion` and `addressCountry` agrees with that. Schema `geo` should stay out, and it is out. This is a correct decision.
- **Caveat 1 (visible address):** every footer shows "Registered office: 32 Eyre Street, Sheffield S1 4QZ" and the VAT number. CHANGES.md says "no street address", which is true for schema but not for the pages. The footer text is a legal disclosure and should stay. Keep it worded as "Registered office", never as "Visit us" or "Our office". Do not add a Maps embed or directions link. A director must confirm that 32 Eyre Street is not presented on Google as a staffed premises, and that the GBP address stays hidden.
- **Caveat 2 (Google's "address" property):** Google lists `address` as required for LocalBusiness. Locality plus region is accepted for a service-area business. Optionally add `"addressLocality":"Sheffield"` with `"postalCode":"S1"`, but only if the directors are comfortable with it. It is not needed.
- **Verdict:** keep the address out of schema (DONE). Do not add `geo` (DONE).

## 3. NAP consistency across pages and footer

| Element | Result | Verdict |
|---|---|---|
| Phone | 107 `tel:` links, all `+441143998242`, shown as 0114 399 8242. The schema also uses +441143998242. The old +447405172435 mismatch in schema is gone. | DONE |
| WhatsApp | 55 links, all `wa.me/447405172435`, the office WhatsApp line. | DONE |
| Email | `admin@centralexecutivetransfers.co.uk` in lower case everywhere (the earlier capital "A" is fixed). | DONE |
| Name | "Central Executive Transfers" in schema, "Central Executive Transfers Ltd" as legalName and in the footer. No PVT LTD and no old names (Swyft Transport, Central Travels). | DONE |
| Footer | Company no. 15749931, registered office, VAT number, licence OP037 with "Sheffield City Council". It is the same on every page. Directors decided 9 Dec: no PVT LTD, and no ICO number shown. | DONE |
| GBP name, phone and category | Not visible to me. The older g.co link carried a keyword name ("Central (Executive Airport Transfers & Long Distance)"). | OFF-SITE |

## 4. Town pages (Rotherham, Barnsley, Doncaster, Chesterfield)

Done in updated pages: unique titles and meta descriptions naming real places; an "Areas we cover" list with postcodes; a per-town fares table with local prices (for example Chesterfield East Midlands £90, Doncaster Manchester £140); links to the other three towns, all ten airports and the hub; a Service schema per town with a town-specific `areaServed`; and the Rotherham S25, Doncaster DN1 to DN12 and Chesterfield county fixes. The old template-swap problem is mostly gone, so the doorway-page swap test now passes: the fares, areas and place names differ per page.

Still to fix:
- **Chesterfield eyebrow, MISSING (small):** the hero reads "Sheffield · South Yorkshire · 24/7" on every page, including Chesterfield, which is in Derbyshire. Change the Chesterfield eyebrow to "Sheffield · Chesterfield · 24/7" or drop the region.
- **Rotherham H1, MISSING (small):** it reads "Rotherham Airport Transfers Fixed Price, Every Time", which looks like two joined strings. Add a separator or put the second part in a subtitle.
- **Worksop, MISSING:** "We also pick up from Worksop" is still on the 10 route pages, and Worksop appears on the prom page too. It is not in the five-town area in schema, the footer or the town pages. CHANGES.md lists this as waiting on the directors. My recommendation: keep it only if Worksop is added to the GBP service area and to the schema `areaServed`. Otherwise remove it. Wakefield is already gone from the pages.
- **Local proof, MISSING (nice):** none of the four town pages has a local testimonial or a named local landmark. Add one real Google review per town only if it is genuinely from that area, and keep the copy short.
- **Contextual links, DONE:** the route pages link the town names inline (checked on the Manchester page).

## 5. Reviews on the page

- The visible "★ 5.0 / 100+ Google reviews" is on every page, and only the homepage links to the reviews ("See all reviews on Google" to g.co/kgs/CQqsY6t). Verdict: MISSING (small). Link the rating text on the town pages and the booking page to the same URL.
- The rating is kept out of schema, which is correct. Directors must confirm that "5.0" and "100+" are true on the day of upload. That is a CMA and ASA accuracy point.
- The homepage review carousel only ever shows the same five reviews from the Places feed. The web person should request `reviews_sort=newest`. This is already noted in CHANGES.md.

## 6. Google Business Profile: directors' off-site tasks (all OFF-SITE)

1. Check the profile name is exactly "Central Executive Transfers" (no keywords).
2. Primary category: Chauffeur service. Secondary: Airport shuttle service, Taxi service, Limousine service, Car hire with driver, Minibus taxi, Wedding transportation service. Use only categories that appear in the GBP list. A wrong primary category is the biggest negative factor.
3. Service area: Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield. Add Worksop only if the directors decide to keep it on the website. Keep the address hidden.
4. Phone: 0114 399 8242 as primary and the website URL as the homepage. Hours: open 24 hours, every day. Set special hours for Christmas and New Year.
5. Add Services with descriptions that match the website's fares. Add Products only if useful. Upload fresh photos of the fleet, drivers (with consent) and airport pickups. Use the same new hero photos as the website.
6. Review plan: ask every completed customer for a review through a short link, reply to every review, and keep a steady cadence. Never offer money or discounts for reviews. Corporate clients (JELD-WEN, LB Foster, Forged Solutions) can be asked, but with their consent.
7. Post an update at least weekly (free social-media plan) and add the new fares as a post.
8. Add the profile URL to the website: the homepage `sameAs` (see 1.8) and the review links.
9. Check there is no duplicate listing for "Central Travels", "Swyft Transport" or the keyword-name profile. Request removal or merge of any.

## 7. Citations and directories still needed

Status of all of these is unverified (blocked or not queried), so treat each as "check, then claim". The existing 02-local-seo-and-maps.md section 4 has the full list of 20.
- Core (OFF-SITE): Bing Places, Apple Business Connect (service area, no address), Facebook details with a vanity URL, LinkedIn, Yell, Trustpilot.
- Tier 1 and UK sources (OFF-SITE): Yelp UK, BBB is not relevant for a UK firm (use Checkatrade only if it suits chauffeurs), FreeIndex, Thomson Local, Cylex, Hotfrog, Sheffield Chamber of Commerce, Visit Sheffield or Sheffield City Region, and Made in Sheffield or similar local business listings.
- Industry (OFF-SITE): Sheffield City Council licensed-operator list entry, the airports' approved-supplier pages if any, wedding directories (Hitched, Bridebook) and a corporate-travel supplier listing.
- NAP rule: name "Central Executive Transfers", phone 0114 399 8242, website, address hidden. Where a directory forces an address, use the registered office and set it as hidden.
- Local links: ask the three corporate clients and local venues for a link or a mention. This is the weakest part of the profile (Local links score about 3 of 10 in the earlier audit).

## 8. AI search and llms.txt (update/files/llms.txt)

- **Already good (DONE):** the file has an H1 and a short summary naming the town and area, the fleet, fixed fares for all ten airports, free waiting, and links to all 14 airport and town pages, the 7 service pages, booking, business accounts and the policies. The Doncaster Sheffield Airport wording is correct. Its numbers match the pages (Manchester, Leeds Bradford and East Midlands from £105, and so on). robots.txt (as I saw it) already allows AI bots.
- **MISSING:** a "Contact" line (email, WhatsApp number); the company number and operator licence OP037 as trust facts; the town postcode lists (copy from the town pages); the gallery and the privacy policy are not linked (optional). Add a line such as "Registered in England and Wales, company 15749931. Private hire operator licence OP037, Sheffield City Council." Add "Booking: online with instant fixed price".
- **MISSING (nice):** an `llms-full.txt` with the fare table and FAQ text for the 10 airports and 4 towns, if the directors want one.
- **Upload order:** `llms.txt` is not live yet (404), as expected. It goes to public/ with the other files.
- Do not state the visible rating in llms.txt, and do not use the words "directors drive", "owner-run" or any small-firm wording.

## 9. Local SEO score (projected for the updated pages; GBP and citations unverified)

| Dimension | Weight | Est. | Note |
|---|---|---|---|
| GBP signals | 25 | 10 | Link on the homepage only. Off-site status unknown. |
| Reviews and reputation | 20 | 13 | Visible claim, no schema, one link. |
| Local on-page | 20 | 15 | Town pages are now genuinely local. Worksop and the eyebrow remain. |
| NAP and citations | 15 | 7 | Site NAP is consistent. Citations unverified. |
| Local schema | 10 | 6 | Would be 9 once LimousineService is replaced. |
| Local links and authority | 10 | 3 | Nothing new on the site. |
| **Total** | 100 | **about 54** | Up from about 38 before the update. |

Proximity (about 55% of ranking variance) is outside our control. A hidden-address business will rarely win the local pack in Sheffield city centre, so organic service and town pages and reviews do most of the work.

## 10. Top actions

1. Critical: replace `LimousineService` with `LocalBusiness` on the homepage and in all provider blocks (1.1).
2. Critical, off-site: verify the GBP name, primary category (Chauffeur service) and service area.
3. High: add the GBP URL to the homepage `sameAs` and link the visible rating on town and booking pages.
4. High, off-site: claim Bing Places, Apple Business Connect, Yell, Trustpilot and Facebook details with one NAP.
5. High: directors decide on Worksop (keep it in GBP, schema and pages, or remove it from the 11 pages).
6. Medium: fix the Chesterfield "South Yorkshire" eyebrow and the Rotherham H1.
7. Medium, off-site: set a review request routine with a reply to every review.
8. Medium: add contact, company number and licence lines to llms.txt.
9. Low: a real logo file in schema; `hasOfferCatalog`.
10. Low: a local testimonial per town page.

## Limitations

No live GBP, Google search, Yelp, Yell or BBB data was read. Rating, review count, velocity, categories and citation presence are all unverified. DataForSEO data was not supplied. The "about 54" score is a projection from the on-page evidence. The browser sandbox was not used; I did not render any page.
