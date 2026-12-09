# Schema review (JSON-LD in updated/*.html)

Scope: all 29 files in updated/. Local files only.

## What passed (no action)

- Every JSON-LD block parses as valid JSON (0 invalid). Totals: 1 block on index.html; 3 blocks (Service, BreadcrumbList, FAQPage) on 24 pages; 2 blocks (Service, FAQPage) on open-account.html; 0 on booking, cancellation-policy, gallery, privacy-policy, terms-and-conditions.
- No `aggregateRating`, no `streetAddress`, no "unbranded" anywhere in updated/.
- Telephone is `+441143998242` everywhere it appears.
- `@context` is `https://schema.org` everywhere. All URLs are absolute.
- FAQPage text matches the visible FAQ exactly (question and answer, whitespace and entities normalised) on all 23 pages that have one. The number of FAQ items in the schema equals the number of visible `.faq-q` items on every page.
- Every Service `url` matches the page's canonical.
- Breadcrumb `item` URLs match real page canonicals.

## Findings, most important first

### 1. SHOULD: Page-level `provider` blocks redefine the business and contradict the homepage entity (all 24 Service pages)

Each Service embeds a full `LocalBusiness` that reuses `"@id": "https://centralexecutivetransfers.co.uk/#business"` but carries different properties from the homepage node. It has no `@type` array, no `email`, `logo`, `image` or `sameAs`, and it has `address`, `geo` and a flat string `areaServed`. The homepage node has none of `address` or `geo`. Parsers merging by `@id` get a conflicting entity. It also repeats about 400 characters of data on every page.

Fix on every Service page: replace the whole `provider` object with a reference only.

```json
"provider": {"@id": "https://centralexecutivetransfers.co.uk/#business"}
```

The full business node stays only on the homepage (see item 5 for its corrected content). Note that Google resolves `@id` references only within the same page, so for the strongest result keep a short stub on each page instead:

```json
"provider": {"@type": "LimousineService", "@id": "https://centralexecutivetransfers.co.uk/#business", "name": "Central Executive Transfers", "url": "https://centralexecutivetransfers.co.uk/", "telephone": "+441143998242"}
```

Use the stub on all pages (it is identical, so it is safe to paste into the Blade layout as a partial).

### 2. SHOULD: `geo` pins an exact point on every page, and `address` is still emitted (all 24 Service pages)

The brief says no street address and a service-area business. The current block has:

```json
"address": {"@type":"PostalAddress","addressLocality":"Sheffield","addressRegion":"South Yorkshire","addressCountry":"GB"},
"geo": {"@type":"GeoCoordinates","latitude":53.3811,"longitude":-1.4701}
```

The `geo` point is a specific location (roughly Sheffield centre), which reads as a premises pin. It also disappears from one page only (see item 3).

Fix: delete `geo` from all provider blocks and from the homepage plan. Keep the locality-only `address` solely on the homepage entity (no street, no postcode). It is still acceptable to Google and is what makes LocalBusiness eligible. Remove `address` from the Service provider stubs (item 1 stub already does this).

### 3. SHOULD: Liverpool page is inconsistent with the rest

`sheffield-to-liverpool-airport-transfers.html`: the provider has no `geo`, whereas the other 23 do. Resolved automatically by item 1/2. Mentioned so the web person does not "fix" it the wrong way round.

### 4. SHOULD: Duplicate breadcrumb step (2 pages)

`airport-transfers-sheffield.html` has positions 2 and 3 both pointing at `/airport-transfers-sheffield` ("Airport Transfers" then "Airport Transfers Sheffield"). `executive-chauffeur-sheffield.html` has positions 2 and 3 both at `/executive-chauffeur-sheffield` ("Services" then "Executive Chauffeur"). Google treats a repeated step as a malformed trail.

Fix: a hub page has a two-step trail.

airport-transfers-sheffield.html:
```json
{"@context":"https://schema.org","@type":"BreadcrumbList","itemListElement":[
 {"@type":"ListItem","position":1,"name":"Home","item":"https://centralexecutivetransfers.co.uk/"},
 {"@type":"ListItem","position":2,"name":"Airport Transfers","item":"https://centralexecutivetransfers.co.uk/airport-transfers-sheffield"}]}
```

executive-chauffeur-sheffield.html:
```json
{"@context":"https://schema.org","@type":"BreadcrumbList","itemListElement":[
 {"@type":"ListItem","position":1,"name":"Home","item":"https://centralexecutivetransfers.co.uk/"},
 {"@type":"ListItem","position":2,"name":"Executive Chauffeur","item":"https://centralexecutivetransfers.co.uk/executive-chauffeur-sheffield"}]}
```

Also check that the visible breadcrumb trail on those two pages (if any) shows the same two steps.

### 5. SHOULD: Homepage has only a LocalBusiness; no WebSite or Organization, and a generic type (index.html)

Current: one block, `"@type":"LocalBusiness"`, no `address`, no `geo`, no `WebSite`, no `Organization`. Google's LocalBusiness guidance lists `address` as required, so the block as written is incomplete. A more specific type, `LimousineService` (a LocalBusiness subtype), fits better. (`TaxiService` is a subtype of Service, not LocalBusiness, so it does not fit as the entity type.) Do not add `aggregateRating`.

Replace the homepage block with this `@graph` (locality-only address, no street, no geo, no rating; all facts come from the existing block and the brief):

```json
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "LimousineService",
      "@id": "https://centralexecutivetransfers.co.uk/#business",
      "name": "Central Executive Transfers",
      "legalName": "Central Executive Transfers Ltd",
      "url": "https://centralexecutivetransfers.co.uk/",
      "telephone": "+441143998242",
      "email": "admin@centralexecutivetransfers.co.uk",
      "image": "https://centralexecutivetransfers.co.uk/assets/images/hero-1.jpg",
      "logo": "https://centralexecutivetransfers.co.uk/favicon-192x192.png",
      "priceRange": "££",
      "description": "Executive chauffeur and fixed-price airport transfer company based in Sheffield, serving Sheffield, Rotherham, Barnsley, Doncaster and Chesterfield. Licensed private hire operator, open 24/7.",
      "address": {"@type": "PostalAddress", "addressLocality": "Sheffield", "addressRegion": "South Yorkshire", "addressCountry": "GB"},
      "areaServed": [
        {"@type": "City", "name": "Sheffield"},
        {"@type": "City", "name": "Rotherham"},
        {"@type": "City", "name": "Barnsley"},
        {"@type": "City", "name": "Doncaster"},
        {"@type": "City", "name": "Chesterfield"}
      ],
      "openingHoursSpecification": {"@type": "OpeningHoursSpecification", "dayOfWeek": ["Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"], "opens": "00:00", "closes": "23:59"},
      "sameAs": ["https://www.facebook.com/profile.php?id=61569869435959", "https://www.linkedin.com/company/central-exec-transfers/"]
    },
    {
      "@type": "WebSite",
      "@id": "https://centralexecutivetransfers.co.uk/#website",
      "url": "https://centralexecutivetransfers.co.uk/",
      "name": "Central Executive Transfers",
      "publisher": {"@id": "https://centralexecutivetransfers.co.uk/#business"},
      "inLanguage": "en-GB"
    }
  ]
}
```

Do not add a separate `Organization` node: a LimousineService is already an Organization, and two nodes for one entity risks the entity-split problem item 1 is fixing. Do not add `SearchAction`: the site has no search.

### 6. SHOULD: Homepage URL form is inconsistent (index.html and all breadcrumbs)

Canonical is `https://centralexecutivetransfers.co.uk` (no slash). The homepage `url`/`@id` and the suggested `WebSite` use `https://centralexecutivetransfers.co.uk/`; every breadcrumb step 1 and every Service provider `url` uses no slash. For a root URL both are the same resource and Google normalises them, so this is cosmetic. Pick one. Recommendation: use the trailing-slash form in schema (it is the exact form a browser requests) and leave the canonical tag alone. In all 23 breadcrumb blocks change step 1 to `"item": "https://centralexecutivetransfers.co.uk/"`.

### 7. SHOULD: open-account.html has no BreadcrumbList

It is the only page with a Service block but no breadcrumb. Add (assuming the visible trail is Home > Open an Account; match the visible label):

```json
{"@context":"https://schema.org","@type":"BreadcrumbList","itemListElement":[
 {"@type":"ListItem","position":1,"name":"Home","item":"https://centralexecutivetransfers.co.uk/"},
 {"@type":"ListItem","position":2,"name":"Open an Account","item":"https://centralexecutivetransfers.co.uk/open-account"}]}
```

### 8. NICE: Service blocks lack `@id`, and the breadcrumb parent for service pages is a hub with a different topic

Add a stable `@id` per Service so other nodes can reference it, for example on the Manchester page: `"@id": "https://centralexecutivetransfers.co.uk/sheffield-to-manchester-airport-transfers#service"`. Low value, but costs nothing.

### 9. NICE: Service `areaServed` is a single City on the route pages

All 17 route pages and 5 service pages give `"areaServed": {"@type":"City","name":"Sheffield"}`, while the provider says five towns. That is consistent enough (the service starts in Sheffield), but the hub pages (airport-transfers-sheffield, executive-chauffeur-sheffield, corporate-travel-sheffield, open-account) describe South Yorkshire coverage. Suggested for those four only:

```json
"areaServed": [{"@type":"City","name":"Sheffield"},{"@type":"City","name":"Rotherham"},{"@type":"City","name":"Barnsley"},{"@type":"City","name":"Doncaster"},{"@type":"City","name":"Chesterfield"}]
```

### 10. NICE: Optional `offers` on route pages (only if the prices are final)

The brief's fixed prices could be marked up as `Offer` on the route pages (for example Manchester executive from £105). It is not required for any Google feature on a Service and it creates a second place to keep prices in sync with the visible text, which already differs by page. Recommendation: do not add. Listed so it is a conscious decision.

### 11. NICE: FAQPage carries no Google rich result

FAQ rich results were retired for all sites on 7 May 2026. The 23 FAQPage blocks are valid, match the visible text and are harmless, so keep them (Info only; no SERP benefit and any AI/GEO benefit is unconfirmed). Do not spend effort extending them. If the page template ever changes the visible FAQ wording, the JSON must change with it, since they currently match exactly.

## Single combined fix for items 1, 2, 3 (all 24 Service pages)

Replace the entire `provider` object with:

```json
"provider": {"@type": "LimousineService", "@id": "https://centralexecutivetransfers.co.uk/#business", "name": "Central Executive Transfers", "url": "https://centralexecutivetransfers.co.uk/", "telephone": "+441143998242"}
```

Nothing else in the Service blocks needs changing for these items.

## TO CONFIRM (not added, no source in the files)

- Exact opening hours beyond "24/7" (homepage already says 00:00 to 23:59 every day).
- Any `Offer` prices (item 10).
- Whether a visible breadcrumb trail exists on open-account (item 7 label).
