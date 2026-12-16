# Local SEO and Maps audit - Central Executive Transfers (6 Dec 2026)

Read-only audit. Public pages only; nothing submitted, nothing changed, no live-site files touched.
Search Console window: 1 Nov to 4 Dec 2026. Facts are taken from `docs/growth/BUSINESS_FACTS.md`
and from what the live pages and Companies House show publicly.

## 0. What I could and could not check (read this first)

| Source | Result |
|---|---|
| Live homepage, 4 city pages, Manchester route page, robots.txt, sitemap | Fetched and read. |
| Companies House (15749931) | Fetched and read. |
| Google search results / Maps / local pack | **Not possible.** Google returns a consent/bot page; Bing returned unrelated results; DuckDuckGo showed a bot check. I did not try to get round these. |
| Yell, Yelp, Cylex, Trustpilot | **Blocked (HTTP 403).** Presence unverified. |
| Facebook | Page link found on the site; search blocked (HTTP 400). |
| GBP rating, review count, categories, posts, photos | **Not visible to me.** Only the short link `https://g.co/kgs/CQqsY6t` (on the homepage) could be followed; it resolves to a Knowledge Graph ID, `kgmid=/g/11wxpqck5k`, and a Google search for the name shown in section 1. |
| Competitor ratings and review counts | **Not verifiable** from here. Section 6 gives a 15-minute method for a director to fill them in. I have not named competitors from memory, because an unverified name in a report is worse than a gap. |

Anything marked **[CHECK]** needs a director to look at it in the signed-in GBP or in a normal browser.

**Provisional Local SEO score: about 38 / 100** (estimate, because GBP and citation data were not visible).

| Dimension | Weight | Est. | Why |
|---|---|---|---|
| GBP signals | 25 | 9 | Profile exists, linked from site; name looks different from the brand; no Maps embed, no address shown. Rest unverified. |
| Reviews and reputation | 20 | 12 | Site claims "100+ Google reviews, 5 star"; cannot confirm. Review velocity unknown. |
| Local on-page | 20 | 7 | City pages are template swaps; homepage has no meta description; www/non-www split. |
| NAP and citations | 15 | 4 | No address anywhere on site; old company names exist; citations unverified. |
| Local schema | 10 | 3 | No JSON-LD on the homepage; wrong phone, thin address, self-served rating on service pages. |
| Local links and authority | 10 | 3 | Only Facebook and LinkedIn linked; no local directory or chamber links found. |

Proximity is outside our control (about 55% of local ranking variance in the Search Atlas study). A service-area business with a hidden address will rarely beat a competitor whose pin sits in the search area, so the gains below come from category, reviews, service pages and citations.

## 1. NAP audit

Business type detected: **service-area business** (no street address on the site, "serving" language, no Maps embed). Vertical: **chauffeur / airport transfer (transport)**.

| Source | Name | Address | Phone | Issue |
|---|---|---|---|---|
| Site header and footer (homepage) | Central Executive Transfers | None. "Sheffield / South Yorkshire" only | 0114 399 8242 (tel link `+441143998242`) | Fine for an SAB. |
| Site footer | "Central Executive Transfers Ltd" (c) 2026 | None | Same, plus WhatsApp `wa.me/447405172435`, email `Admin@centralexecutivetransfers.co.uk` | Email shows capital "A"; use lower case everywhere. |
| Contact page | **Does not exist.** `/contact`, `/contact-us`, `/about`, `/about-us`, `/reviews` all return 404 | - | - | **Gap.** The menu says "Contact" but there is no crawlable contact or about page (check where it points). |
| Homepage JSON-LD | **None at all** (0 blocks) | - | - | **Gap.** |
| City/route page JSON-LD (Service > provider LocalBusiness) | Central Executive Transfers | Locality "Sheffield", region "South Yorkshire", GB; no street, no postcode | **+447405172435** (the WhatsApp mobile, not the office line) | **Phone mismatch** against the visible 0114 number. |
| Same JSON-LD | - | geo 53.3811, -1.4701 (4 decimals) | - | Needs 5 decimals; and it is a city-centre point, not a real premises. |
| Same JSON-LD | - | - | - | `aggregateRating` 5.0 / 104 hard-coded on every service page; `areaServed` is only "Sheffield" even on the Rotherham, Doncaster, Barnsley, Chesterfield pages. |
| Companies House | CENTRAL EXECUTIVE TRANSFERS LTD (15749931), incorporated 30 May 2024, active, SIC 49320 Taxi operation | Registered office **32 Eyre Street, Sheffield, England, S1 4QZ** | - | Registered office is not published on the site. **Previous names: SWYFT TRANSPORT LTD (30 May to 29 Aug 2024), CENTRAL TRAVELS LTD (29 Aug 2024 to 20 May 2025).** Any directory or old listing under those names is a mismatch. |
| Google Business Profile (via site's g.co link) | The link's search text reads "**Central (Executive Airport Transfers & Long Distance)**" (link dated Feb 2025) | Not visible **[CHECK]** | **[CHECK]** | **Name mismatch.** Our own GBP notes say the name must be exactly "Central Executive Transfers". The profile may still carry the old keyword-style name, which is also a suspension risk. |
| Facebook | Link on site: `facebook.com/profile.php?id=61569869435959` | **[CHECK]** | **[CHECK]** | No vanity URL; check the About tab matches. |
| LinkedIn | `linkedin.com/company/central-exec-transfers/` | **[CHECK]** | - | Slug says "central-exec-transfers"; fine, but check the name shown. |
| Yell, Bing Places, Apple Business Connect, Yelp, Cylex etc. | **Unverified (blocked)** | - | - | See section 4. |
| Google Ads text (history) | "Central Travels", "Central Transfers" appeared in old ads (`docs/growth/ads`) | - | - | Old brand names are still out there; make sure none sits in a citation. |

### The one NAP to use everywhere (the "golden record")

```
Name:      Central Executive Transfers
Legal:     Central Executive Transfers Ltd (Company No. 15749931)
Address:   Service-area business. Hide the address on Google, Bing, Apple.
           Where a directory insists on an address, use the registered office:
           32 Eyre Street, Sheffield, S1 4QZ  [CONFIRM with directors that this can be public]
Phone:     0114 399 8242
WhatsApp:  +44 7405 172435
Email:     admin@centralexecutivetransfers.co.uk
Website:   https://centralexecutivetransfers.co.uk/
Hours:     Open 24 hours, 7 days
Licence:   Sheffield City Council private hire operator licence OP037
```

Decision for the directors: is 32 Eyre Street a real premises where you operate, or only the registered office (an accountant or virtual address)? Google forbids a virtual office as a GBP address. Keep it hidden on GBP either way; never make up a different address to look local.

## 2. Schema audit and corrected JSON-LD

### What is wrong today

1. **Homepage has no structured data.** It carries most of the site's clicks (72 of about 95 page clicks, across the www and bare versions). Add the block below.
2. **Telephone is the WhatsApp mobile** in schema but 0114 on the page. Use the office line; list the mobile as a second contact point.
3. **`aggregateRating` (5.0 from 104) is hard-coded on every service page.** It cannot be confirmed from the public pages. Google also does not give rich results for a business rating the business writes about itself. If the number drifts from the real GBP count it is a misleading-markup risk. **Remove it from schema** until someone checks the live count; keep the visible "100+ Google reviews" only if it is true on the day. The block below has no rating.
4. **`areaServed` is "Sheffield" only**, even on Rotherham/Doncaster/Barnsley/Chesterfield pages.
5. **No `@id`**, so the many provider blocks are not joined into one entity. No `openingHoursSpecification`, no `sameAs`, no `logo`/`image`, no `identifier`.
6. **Subtype.** `LimousineService` is **not a schema.org type** (I checked: 404). `TaxiService` exists but is a subtype of **Service**, not of LocalBusiness, so it cannot be the business type. Correct pattern: the business is **`LocalBusiness`** (with `additionalType` pointing to the Wikipedia chauffeur page is optional, left out to keep it clean), and each thing sold is a **`Service`** with `serviceType` and `areaServed`. Google reads the GBP category, not the schema type, for category.
7. **geo**: use 5 decimal places. Because this is an SAB with a hidden address, **do not publish a street address in `address`** unless you decide to show 32 Eyre Street publicly. The block uses locality and postcode area only, plus `areaServed`. The coordinates below are the same Sheffield centre point already on the site, to five decimals; replace with your real base point only if it is a public premises. **[CONFIRM]**

### Homepage JSON-LD (paste into the `<head>` of the homepage, one block)

Facts used: name, company number, licence, phones, email, 24/7, areas, vehicles. No ratings, no reviews, no addresses beyond Sheffield.

```html
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "LocalBusiness",
      "@id": "https://centralexecutivetransfers.co.uk/#business",
      "name": "Central Executive Transfers",
      "legalName": "Central Executive Transfers Ltd",
      "url": "https://centralexecutivetransfers.co.uk/",
      "description": "Sheffield private hire operator providing fixed-price executive chauffeur and airport transfers across Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield and North Derbyshire, and UK-wide. Flight tracking, meet and greet, live driver tracking and corporate accounts with VAT invoices.",
      "telephone": "+441143998242",
      "email": "admin@centralexecutivetransfers.co.uk",
      "image": "https://centralexecutivetransfers.co.uk/images/logo.png",
      "logo": "https://centralexecutivetransfers.co.uk/images/logo.png",
      "priceRange": "££",
      "address": {
        "@type": "PostalAddress",
        "addressLocality": "Sheffield",
        "addressRegion": "South Yorkshire",
        "addressCountry": "GB"
      },
      "geo": {
        "@type": "GeoCoordinates",
        "latitude": 53.38110,
        "longitude": -1.47010
      },
      "openingHoursSpecification": [
        {
          "@type": "OpeningHoursSpecification",
          "dayOfWeek": ["Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"],
          "opens": "00:00",
          "closes": "23:59"
        }
      ],
      "areaServed": [
        {"@type": "City", "name": "Sheffield"},
        {"@type": "City", "name": "Rotherham"},
        {"@type": "City", "name": "Barnsley"},
        {"@type": "City", "name": "Doncaster"},
        {"@type": "City", "name": "Chesterfield"},
        {"@type": "AdministrativeArea", "name": "North Derbyshire"},
        {"@type": "AdministrativeArea", "name": "South Yorkshire"},
        {"@type": "Country", "name": "United Kingdom"}
      ],
      "contactPoint": [
        {
          "@type": "ContactPoint",
          "contactType": "customer service",
          "telephone": "+441143998242",
          "areaServed": "GB",
          "availableLanguage": "English"
        },
        {
          "@type": "ContactPoint",
          "contactType": "reservations",
          "telephone": "+447405172435",
          "description": "WhatsApp",
          "areaServed": "GB"
        }
      ],
      "identifier": [
        {"@type": "PropertyValue", "name": "Companies House number", "value": "15749931"},
        {"@type": "PropertyValue", "name": "Private hire operator licence (Sheffield City Council)", "value": "OP037"}
      ],
      "sameAs": [
        "https://g.co/kgs/CQqsY6t",
        "https://www.facebook.com/profile.php?id=61569869435959",
        "https://www.linkedin.com/company/central-exec-transfers/"
      ],
      "hasOfferCatalog": {
        "@type": "OfferCatalog",
        "name": "Chauffeur and airport transfer services",
        "itemListElement": [
          {"@type": "Offer", "itemOffered": {"@type": "Service", "name": "Airport transfers", "serviceType": "Airport transfer"}},
          {"@type": "Offer", "itemOffered": {"@type": "Service", "name": "Executive chauffeur", "serviceType": "Chauffeur service"}},
          {"@type": "Offer", "itemOffered": {"@type": "Service", "name": "Corporate travel accounts", "serviceType": "Corporate transport"}},
          {"@type": "Offer", "itemOffered": {"@type": "Service", "name": "Mercedes V-Class and minibus hire with driver", "serviceType": "Group transport"}},
          {"@type": "Offer", "itemOffered": {"@type": "Service", "name": "Wedding, prom and VIP chauffeur", "serviceType": "Chauffeur service"}}
        ]
      }
    },
    {
      "@type": "WebSite",
      "@id": "https://centralexecutivetransfers.co.uk/#website",
      "url": "https://centralexecutivetransfers.co.uk/",
      "name": "Central Executive Transfers",
      "publisher": {"@id": "https://centralexecutivetransfers.co.uk/#business"}
    }
  ]
}
</script>
```

Notes on the block: the logo path is a placeholder, so swap in the real logo URL **[CONFIRM]**. Also add the `sameAs` Bing/Apple/Yell URLs once they exist.

### City and route pages (replace the existing Service block on each page)

Use this pattern. Change the four values in capitals per page. The business is referenced by `@id`, not repeated, so there is no second rating, phone or address to go out of sync.

```html
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "Service",
  "@id": "https://centralexecutivetransfers.co.uk/rotherham-airport-transfers#service",
  "name": "Rotherham Airport Transfers",
  "serviceType": "Airport transfer",
  "description": "Fixed-price executive airport transfers from Rotherham to Manchester, Leeds Bradford, East Midlands, Heathrow and other UK airports, with flight tracking and meet and greet.",
  "url": "https://centralexecutivetransfers.co.uk/rotherham-airport-transfers",
  "provider": {"@id": "https://centralexecutivetransfers.co.uk/#business"},
  "areaServed": {"@type": "City", "name": "Rotherham"},
  "availableChannel": {
    "@type": "ServiceChannel",
    "serviceUrl": "https://centralexecutivetransfers.co.uk/booking",
    "servicePhone": {"@type": "ContactPoint", "telephone": "+441143998242"}
  }
}
</script>
```

Per page: Barnsley, Doncaster, Chesterfield swap the name, URL, `@id` and `areaServed`. For route pages (for example Sheffield to Manchester Airport) use `areaServed` of "Sheffield" plus the destination in the description.

Also fix: the Doncaster, Barnsley and Chesterfield breadcrumbs all use "City Transfers" linking to the Rotherham page. Point it to `/airport-transfers-sheffield`. Keep the existing FAQPage and BreadcrumbList blocks.

Validate every block at https://validator.schema.org and Google's Rich Results Test before it goes live.

## 3. Google Business Profile

### What I can see
Only that a profile exists (Knowledge Graph ID `/g/11wxpqck5k`) and that its name in the link reads "Central (Executive Airport Transfers & Long Distance)". Categories, rating, review count, reply rate, posts and photos are **not visible** to me **[CHECK]**.

Site claim to verify on the day: "5 star, 100+ Google reviews". The review link on the homepage is a short link; also add a direct review link (below).

### Exact categories
- **Primary: Chauffeur service.** (Primary category is the single biggest local ranking factor; a wrong one is the biggest negative.)
- **Secondary (add in this order):**
  1. Airport shuttle service
  2. Taxi service (your searches show about 880 impressions on "taxi" wording and "airport taxi sheffield" 179; pre-booked private hire is a legitimate taxi service in the UK. The cost: a few "I need a cab now" calls.)
  3. Limousine service (weddings, proms and VIP; the Rolls-Royce is on request only)
  4. Corporate transportation service (only if it appears in the list when you type it)
  5. Minibus taxi service / Minibus rental (only if it appears; V-Class and minibus are 17 of the listed queries)
- Do **not** add categories you cannot back with a visible service. Remove anything that is not on the list above.

### Business name, address, hours
- Name: **Central Executive Transfers** (no keywords). If it currently shows the longer keyword name, edit it (steps below); a name edit can trigger a re-verification, so do it on a weekday morning with the office phone near.
- Address: hide it (service-area business). Service areas (max 20): Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield, Mexborough, Worksop, Dronfield, Bakewell, Matlock, Wakefield, Leeds. **[CONFIRM the outer towns you really cover and price.]** Do not list airports as areas.
- Hours: open 24 hours, all 7 days. Add special hours for 25 and 26 Dec and 1 Jan **[CONFIRM]**.
- Phone: 0114 399 8242 as primary; add +44 7405 172435 as additional.
- Website: `https://centralexecutivetransfers.co.uk/` (add `?utm_source=gbp&utm_medium=organic` so the Growth dashboard counts it; your earlier notes already use `utm_source=gbp`).
- Booking link: `https://centralexecutivetransfers.co.uk/booking`.

### Services list (paste each as name + description; no prices unless confirmed)

| Service | Description (max ~300 chars) |
|---|---|
| Airport transfers from Sheffield | Fixed-price chauffeur transfers to Manchester, East Midlands, Leeds Bradford, Heathrow and other UK airports. Flight tracking and meet and greet included. |
| Manchester Airport transfers | The most-booked route from Sheffield and South Yorkshire. Price fixed when you book; driver waits in arrivals with a name board. |
| Airport transfers from Rotherham, Barnsley, Doncaster, Chesterfield | Pickup from your door anywhere in South Yorkshire and North Derbyshire at a fixed price. |
| Executive chauffeur | Mercedes executive saloon with a licensed, enhanced-DBS-checked driver for meetings, client visits and business travel. |
| Corporate accounts | Monthly invoicing, VAT invoices, PO or cost-centre on each journey, 30-day terms. |
| Mercedes V-Class hire with driver | Up to 7 passengers and 7 suitcases for families, teams and groups. |
| Minibus transfers | 8-seater minibus for groups, airport runs and events. |
| Wedding, prom and VIP chauffeur | Executive cars for special days; Rolls-Royce on request. |
| Long-distance UK transfers | City to city and door to door anywhere in the UK at a fixed price. |
| Event and night-out transfers | Concerts, Utilita Arena, Crucible, graduations and Christmas parties; return journeys planned. |

### Business description (594 characters; limit 750)

```
Central Executive Transfers is a Sheffield private hire operator (Sheffield City Council Operator Licence OP037) providing executive chauffeur and airport transfers across Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield and North Derbyshire, and UK-wide. Every price is fixed and quoted up front. Airport pickups include flight tracking and meet and greet, and you receive a live driver tracking link. Choose an executive saloon, Mercedes V-Class, minibus or, on request, a Rolls-Royce. Business accounts with VAT invoices. Open 24 hours, every day. Get an instant price on our website.
```

(No links, no phone numbers, no claims such as "best" or "number one", per Google's rules and the ASA/CAP rule in BUSINESS_FACTS.)

### Click-by-click: fix the profile (director, signed in with the owner Google account)
1. Go to google.com and search **Central Executive Transfers Sheffield** while signed in (or search "my business").
2. Click **Edit profile**.
3. **Business name**: check it reads exactly `Central Executive Transfers`. If not, change it and Save.
4. **Business category**: set Primary to `Chauffeur service`; under Additional add those in the list above. Save.
5. **Business location and areas**: confirm "Show business address to customers" is **off**; in Service areas add the towns above. Save.
6. **Hours**: Open 24 hours for each day. Add special hours for Christmas and New Year.
7. **Contact**: phone, website and the booking link as above.
8. **Services**: Edit services, add each row from the table.
9. **About / description**: paste the 594-character text.
10. **Attributes**: tick the ones that are true (Online appointments / bookings, Wheelchair accessible vehicle only if you have one). Do not tick anything untrue.
11. **Photos**: see section 3 plan; add logo, cover, 10 own photos.
12. **Get reviews link**: click **Ask for reviews** and copy the short link. Save it in `docs/growth/retention`, put it in the QR/WhatsApp template.
13. Go to **Q&A** (search the profile on Google, click Ask a question) and post the 8 questions from `google-business-profile.md`, then answer from the owner account.
14. Screenshot the profile (name, categories, rating, count) and save it in this folder so the next audit has real figures.

### 4-week posting and review-request plan (start Mon 7 Dec 2026)

Rules: posts by a director by hand; every post has one real photo and a button; no discounts for reviews; no named clients; no fake or edited reviews; reply to every review within 48 hours, usually the same day. Dates for event claims **[CONFIRM before posting]**.

| Week | Tue post | Fri post | Photos | Review requests |
|---|---|---|---|---|
| 1 (7 to 13 Dec) | Christmas and New Year: book your airport run early; festive surcharge dates published, no hidden fees **[CONFIRM dates]**. Button: Book. | Meet and greet explained: flight tracking, name board, driver waits in arrivals. Button: Learn more -> `/sheffield-to-manchester-airport-transfers`. | Upload 10 own photos: exterior, interior, V-Class, minibus, driver in uniform (with consent), luggage in boot, airport drop-off, logo, cover. | Every completed customer from the last 14 days: WhatsApp the review link (manual, by a director). Target 8 asks, aim for 3 new reviews. |
| 2 (14 to 20 Dec) | Corporate: executive chauffeur for meetings and clients; VAT invoices, monthly billing. Button: Call. | Fleet: seats and bags for each vehicle. Button: Book. | 3 photos | Send within 2 hours of each completed job. Reply to every review, using the reviewer's first name and the route (not the full address). |
| 3 (21 to 27 Dec) | Christmas travel notice: closing times for the office, 24-hour booking line stays open **[CONFIRM]**. Button: Call. | Airport tip: leave extra time for early flights and winter weather; we track your landing. Button: Book. | 3 photos | Ask returning airport customers (arrivals) the day after they land. |
| 4 (28 Dec to 3 Jan) | New Year's Eve and January getaway: book now for early flights; groups in V-Class or minibus. Button: Book. | Local: Rotherham, Doncaster, Barnsley, Chesterfield airport transfers, one line each. Button: Learn more -> `/airport-transfers-sheffield`. | 3 photos | Review the month: count new reviews, response time, calls and website clicks from GBP Performance; write them in HANDOVER.md. |

### Review-request message (copy and paste; WhatsApp, sent by a director after the job)

```
Hi [first name], thank you for travelling with Central Executive Transfers today. If you were happy with the journey, would you mind leaving a short Google review? It takes under a minute and helps other people find us: [GBP review link]. Thank you, Abdi and Maj
```

### Review reply (positive)
```
Thank you, [first name]. We're glad your [route] went smoothly. We look forward to driving you again. Central Executive Transfers
```
### Review reply (negative or problem)
```
Thank you for telling us, [first name], and we're sorry the journey was not as it should have been. Please call the office on 0114 399 8242 or email admin@centralexecutivetransfers.co.uk with your booking reference so one of the directors can put it right.
```
Never offer a discount or gift in return for a review, never post as a customer, and never delete a genuine review.

## 4. Citations (20 best UK sources)

Status for every row is **unverified** - Yell, Yelp UK, Cylex and Trustpilot block automated access (403), and Bing, DuckDuckGo and Google search could not be read. To check each one, search `"Central Executive Transfers" Sheffield` and `"0114 399 8242"` in a normal browser; a director can then tick the Status column.

Use the golden NAP in section 1 on every one. Choose the category "Chauffeur service" or "Airport transfers". Do not list under the old names SWYFT TRANSPORT or CENTRAL TRAVELS.

| # | Directory | Type | Priority | Status | Note |
|---|---|---|---|---|---|
| 1 | Google Business Profile | Core | Critical | Exists; name needs checking | Section 3. |
| 2 | Bing Places for Business (bingplaces.com) | Core | Critical | Unverified | Import from GBP in one click; feeds Bing, DuckDuckGo, Copilot and in-car maps. |
| 3 | Apple Business Connect (businessconnect.apple.com) | Core | Critical | Unverified | Feeds Apple Maps and Siri; choose "service area" and no address. |
| 4 | Facebook business page | Social | High | Page exists (profile.php id 61569869435959) | Add the golden NAP, category, hours, and a vanity URL. |
| 5 | LinkedIn company page | Social | High | Exists (central-exec-transfers) | Match name, site, phone in About. Matters for corporate trust. |
| 6 | Yell.com | UK general | High | Unverified | Free listing; verify phone by call. Biggest UK directory. |
| 7 | Trustpilot | Reviews | High | Unverified | Claim `centralexecutivetransfers.co.uk`. Collect real reviews only. Reviews here also show in Google results. |
| 8 | Thomson Local | UK general | Medium | Unverified | thomsonlocal.com. |
| 9 | FreeIndex | UK general | Medium | Unverified | Free; also collects reviews. |
| 10 | Cylex UK | UK general | Medium | Unverified | cylex-uk.co.uk. |
| 11 | Hotfrog UK | UK general | Medium | Unverified | hotfrog.co.uk. |
| 12 | Scoot | UK general | Low | Unverified | Smaller now; free. |
| 13 | Yelp UK | UK general | Low | Unverified | Weak in the UK for transport, but cheap to claim. |
| 14 | Sheffield Chamber of Commerce (and Business Sheffield) | Local / authority | High | Unverified | Membership is paid; gives a strong local link and corporate networking. Ask the price before agreeing **[directors decide]**. |
| 15 | Welcome to Sheffield / Visit Sheffield business listing | Local / tourism | Medium | Unverified | Tourist-board listing for visitors landing in the region; check eligibility. |
| 16 | Sheffield Star / local business directory (JPIMedia, "Local Business Listings") | Local | Low | Unverified | Check it exists and is free. |
| 17 | Chauffeur and transport industry body, e.g. a UK chauffeur or private hire association | Industry | Medium | Unverified | Needs membership; it is a trust and link signal. Pick the one the directors are eligible for. |
| 18 | Online booking/transfer marketplaces and wedding directories (for example Hitched, Bridebook, local prom/wedding supplier lists) | Industry / vertical | Medium | Unverified | Only for wedding, prom and VIP. Do not use if they take commission you cannot afford. |
| 19 | Manchester Airport / East Midlands Airport approved ground transport listings | Industry | Medium | Unverified | Check whether transfer-company listings exist and what rules apply (pickup permits). |
| 20 | Companies House (done) plus Sheffield City Council licensed operator list | Authority | Done / Check | Companies House is correct | Check the council's list, if public, shows the right trading name. |

Order of work: do 2 and 3 on day 1 (30 minutes each), 6, 7 and 4/5 on days 2 to 3, then 8 to 13 in one sitting with a spreadsheet of NAP, then 14 to 19 as time allows.

Aggregators note: Yell, Thomson, FreeIndex and Cylex often copy from each other. Create the golden-record file once, paste it into each, and record the URL and login in the password manager (not in the repo).

## 5. Location pages: unique or doorway?

**Verdict: doorway-like. Fix this first of the on-page items.**

Evidence: the Rotherham, Barnsley, Doncaster and Chesterfield pages are **about 672 words each and identical apart from the town name**. A diff of Rotherham against Barnsley with the town names normalised differs only by the order of one list item. The intro paragraph, "Why choose" block, fleet block, FAQs and schema are the same text. The FAQ answers, the airport list and the `areaServed` are the same. The swap test (change the town name; does the page still read the same?) fails.

Search Console confirms Google sees little value: Doncaster 447 impressions at position 30.6 (1 click); Chesterfield 214 at 33.4 (1 click); Barnsley 84 at 32.3 (0); Rotherham 355 at 14 (5 clicks). Local queries list: Doncaster terms about 407 impressions in total and 0 clicks; Chesterfield about 108; Barnsley about 79; Rotherham about 177 with 1 click. Doncaster is the biggest unclaimed demand.

What to add to **every** location page so each is at least 60 percent unique (aim for 700 to 900 words of real local content):

1. **A real price table** from your price matrix: from [town] to Manchester, East Midlands, Leeds Bradford, Heathrow, Birmingham, Gatwick, for executive saloon / V-Class / minibus. Only prices the directors have confirmed (BUSINESS_FACTS gives Barnsley to Manchester £110, to Heathrow £320, to East Midlands £100, executive saloon; the Sheffield to Manchester page shows Executive £100, minibus £140, V-Class £165). Everything else **[CONFIRM]**.
2. **Journey facts per town**: distance and typical time to Manchester Airport and East Midlands Airport from that town, and the main road used (A630/M18/M1 for Doncaster and Rotherham, A61/M1 for Barnsley and Chesterfield, A57 Snake Pass or A628/M67 for Manchester) **[CONFIRM with driver experience]**.
3. **Local pickup points and landmarks** (check each is accurate before publishing):
   - Rotherham: Rotherham Interchange and Parkgate, Magna, Rotherham Minster, AESSEAL New York Stadium, Meadowhall side of town.
   - Doncaster: Doncaster railway station, Frenchgate, Racecourse (St Leger meeting), Eco-Power Stadium, Lakeside. **Do not market "Doncaster Sheffield Airport" - it closed to passengers in October 2022**; the old GBP notes still list "Doncaster Sheffield/Humberside" and should be updated. Check the airports shown for Doncaster customers are Leeds Bradford, Manchester, East Midlands, Humberside.
   - Barnsley: Barnsley Interchange, Metrodome area, Oakwell, Cannon Hall, Elsecar Heritage Centre, Hoyland, Wombwell.
   - Chesterfield: Chesterfield station, the Crooked Spire, Queen's Park, Chesterfield Royal Hospital, Peak District edge (Baslow, Bakewell) and Dronfield.
4. **Home postcodes and villages covered**: S60 to S66 Rotherham, S70 to S75 Barnsley, DN1 to DN12 Doncaster (per your pricing zones), S40 to S45 Chesterfield; the S25/S26 Dinnington/Anston area goes to Manchester at its own fare.
5. **Town-specific FAQ (3 to 5 new questions each)**, for example "How far is Doncaster from Manchester Airport?", "Can you collect from Doncaster railway station?", "Do you cover Hatfield and Thorne?" (those are Deep Doncaster; fares include the zone uplift), "Is there a fixed price from Chesterfield to East Midlands Airport?". Add each as FAQPage JSON-LD.
6. **A real, permitted review quote** from a customer in that town (with their written permission and first name only) or the Google review count. If there is none, say nothing; do not invent.
7. **A local proof line**: "Based in Sheffield; our directors drive the executive jobs" is true and already in BUSINESS_FACTS.
8. **Internal links**: link each town page to its top 3 route pages (for example Doncaster to Manchester, East Midlands, Leeds Bradford), to `/booking`, and back to `/airport-transfers-sheffield`. Link the route pages back to the town pages. Today the town pages are linked mainly from the hub.
9. **A Maps embed or a "Service area" map** (service-area polygon image) and a "Get an instant price" form defaulted to that town.
10. **Unique title and meta**, each with its own proposition, for example `Doncaster Airport Transfers from £[CONFIRM] | Fixed Price | Central Executive Transfers`. Today they differ only by name.

Priority order: Doncaster (biggest impression pool), Rotherham (already position 14, nearest to page-1), Chesterfield, Barnsley.

**Do not create more near-identical town pages** (Mexborough, Worksop, Dronfield) until the four above are rewritten. Group extra towns into the existing pages as "also covers".

Route pages (Manchester, East Midlands, Heathrow, Leeds Bradford...) are less doorway-like because they carry route-specific FAQs and prices, but check each carries its own journey time and real prices; Manchester is the model to copy.

## 6. Competitors (top 5 for the three queries)

I could not read live Google results or Maps, so I have **not** listed competitors. The data below shows where you stand; the table is a template a director can fill in 15 minutes.

Our own standing (Search Console, 1 Nov to 4 Dec):

| Query | Impressions | Position | Clicks |
|---|---|---|---|
| chauffeur service sheffield | 203 | 7.5 | 0 |
| sheffield chauffeur service | 132 | 14.1 | 0 |
| airport transfers sheffield | 424 | 30.0 | 1 |
| airport taxi sheffield | 179 | 14.1 | 0 |
| executive car hire sheffield | 106 | 15.7 | 1 |
| central executive transfers (brand) | 33 | 1.2 | 19 |

Of the 39 clicks across the listed queries, 19 are brand searches. 0 clicks at average position 7.5 on "chauffeur service sheffield" suggests the result shows below a map pack or in a weak snippet. Mobile CTR (1.9 percent) beats desktop (0.7 percent), consistent with local/map behaviour.

### How to fill the competitor table (private/incognito browser, UK, signed out)
1. Search each of the three phrases on google.co.uk on a phone, location set to Sheffield.
2. For each of the first 5 different businesses in the map pack and the top organic results, record: name, rating, review count, primary category (shown under the name), photos count (open profile), posts (Updates tab), whether the site has route and town pages.
3. Paste into this table.

| Rank | Business | Rating | Reviews | Primary category | Last post | Pages that rank (route, town, fleet) | What they do better |
|---|---|---|---|---|---|---|---|
| 1 | | | | | | | |
| 2 | | | | | | | |
| 3 | | | | | | | |
| 4 | | | | | | | |
| 5 | | | | | | | |

Likely gaps to look for, because they are the usual winners in this market (to be confirmed, not asserted): more reviews with recent dates; a pin inside the Sheffield area with a visible address; dedicated pages for each airport route; a "pricing" page; reviews that mention service words (airport, Manchester, chauffeur) in the text.

## 7. Other findings (found while auditing)

1. **www and non-www both appear in Search Console**: `www.centralexecutivetransfers.co.uk/` has 28 clicks at position 4.8 and the bare domain 44 clicks at position 18.5; ranking signals are split. Choose one version, 301 the other, and set canonical tags. (This is a server/web change for the directors to do or approve.)
2. **Staging URLs are showing in Google** (`staging.centralexecutivetransfers.co.uk/`, `/widget/book`, `/my-account`). Add `noindex` and an auth gate on staging; request removal in Search Console. These belong to the Command Centre, not the public site; do not edit the live site's files.
3. **Homepage has no meta description** (the `<head>` has charset, viewport, author only). Add one, for example: `Executive chauffeur and fixed-price airport transfers from Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield. Flight tracking, meet and greet, 24/7. Get an instant price.`
4. **No contact or about page** (404 on the usual URLs). Create `/contact` with the golden NAP, the 0114 number as a tap-to-call link, WhatsApp, the email, a "Service area" map, opening hours (24/7), the licence number OP037, Company No. 15749931, and a link to the Google reviews. A visible registered office or "Sheffield" base improves trust.
5. **Rating claim**: homepage says "Rated 5 by over 100 customers" and schema says 104. Keep the number only if the live GBP agrees on the day, and show where it comes from.
6. **Fleet figures differ**: the site says "8 Seater Minibus (Vito)"; BUSINESS_FACTS lists standard minibus 7 and XL 8. Make GBP, site and Q&A say the same.
7. **robots.txt and sitemap**: fine (32 URLs in the sitemap, 29 in the working list).
8. **Airports on GBP notes**: remove Doncaster Sheffield Airport (closed to passengers since October 2022) from the Q&A and service text.

## 8. Top 10 prioritised actions

| # | Priority | Action | Who | Effort |
|---|---|---|---|---|
| 1 | Critical | **Open the GBP and check the name.** Change it to exactly "Central Executive Transfers" if it still shows the keyword name; set primary category to Chauffeur service; add the secondaries; paste the description; screenshot rating and review count into this folder. | Director | 45 min |
| 2 | Critical | **Start the review habit**: send the review link to every completed customer by WhatsApp within 2 hours; reply to every review. Target 8 asks a week. | Director | 10 min a day |
| 3 | Critical | **Fix the phone mismatch in schema and remove the self-served `aggregateRating`** from all service pages; paste the homepage JSON-LD. | Web upload (directors) | 1 hour |
| 4 | High | **Rewrite the Doncaster and Rotherham pages** with prices, journey facts, landmarks, FAQs (section 5); then Chesterfield and Barnsley. | Content, then upload | 2 hours a page |
| 5 | High | **Claim Bing Places and Apple Business Connect** with the golden NAP (service area, address hidden). | Director | 1 hour |
| 6 | High | **Add a `/contact` page** and a homepage meta description. | Web upload | 1 hour |
| 7 | High | **Choose one domain version (www or bare) and 301 the other**; add `noindex` to staging. | Hosting | 1 hour |
| 8 | Medium | **Claim Yell, Trustpilot, Facebook details, LinkedIn, FreeIndex, Thomson, Cylex, Hotfrog** with the same NAP; check no listing uses SWYFT TRANSPORT or CENTRAL TRAVELS. | Director or VA | 3 hours |
| 9 | Medium | **Post twice a week on GBP and add 10 real photos** (section 3 plan); seed the Q&A. | Director | 30 min a week |
| 10 | Low | **Join the Sheffield Chamber of Commerce / an industry body** if the price is right; fill in the competitor table (section 6) and revisit in 4 weeks. | Directors | 1 hour |

## Limitations

- No live Google results, Maps, local pack, or GBP dashboard data were available; the GBP rating, review count, categories, posts and photos could not be assessed.
- Yell, Yelp, Cylex, Trustpilot and Facebook search blocked automated access (403/400), so citation presence is unverified rather than negative.
- No DataForSEO data was supplied, so there are no rank-grid, citation-count or competitor review numbers.
- The score is an estimate.
- "Landmarks" and route facts in section 5 come from general knowledge and must be checked by someone who drives the routes before publishing. Prices are only those in BUSINESS_FACTS and on the live Manchester page.
- This audit was read-only. No page, listing or form was changed or submitted, and nothing under `public_html` was read or touched; the live pages were read over public HTTP only.
