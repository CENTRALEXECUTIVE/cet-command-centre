# GEO / AI-answer readiness review of updated/

Scope: local files only, nothing fetched. Heuristic checklist review, not a prediction of citations. Point-in-time; recheck 9 Jan 2027 with a few manual searches (brand name, "Sheffield to Manchester Airport transfer price", "airport taxi Sheffield") in Google AI Overviews, ChatGPT, Perplexity and Copilot.

Overall: the route and service pages already have good entity basics (consistent name, phone +441143998242, one shared `@id`, FAQPage, BreadcrumbList). The home page is the weak spot: it carries the least plain facts and still has the old hype copy. Fixes below, most important first.

1. BLOCKER. index.html. The hero and body still use banned wording: "Sheffield's premier executive chauffeur service &mdash; fixed-price airport transfers, corporate travel and luxury chauffeur hire... immaculate Mercedes... Arrive in a class of your own." Also `&mdash;` appears about six times (hero, "Why Central Executive", "Ready when you are", etc.), and "never a gig-economy stranger". Besides breaking the directors' rules, this is the least quotable text an AI can lift. Fix the hero to: "Executive chauffeur and fixed-price airport transfers in Sheffield and South Yorkshire. Flight tracking, meet and greet, 24 hours a day." Replace each `&mdash;` with a full stop or colon. Replace the "Licensed & professional" body with "Every driver is enhanced DBS-checked and licensed by Sheffield City Council."

2. BLOCKER. index.html. The home page has no stated prices, no DBS, no free waiting, no fleet-with-Rolls summary in plain sentences. These are the facts assistants look for first on a brand page. Add one short "At a glance" block under the hero (4 lines, plain text, no badges):
   "Fixed prices from Sheffield: Manchester, Leeds Bradford and East Midlands from £105. Liverpool £170. Birmingham £150. Heathrow £290."
   "One hour of free waiting after your flight lands."
   "Enhanced DBS-checked drivers, licensed by Sheffield City Council."
   "Mercedes executive saloon, V-Class, minibus and a Rolls-Royce."
   Keep the existing 5.0 / 100+ Google reviews line visible.

3. SHOULD. index.html. No Open Graph / Twitter tags at all (`og:` count 0; route pages have them). Link previews and some AI/search fetchers use them. Add `og:title`, `og:description`, `og:url`, `og:image` (hero-1.jpg), `og:type=website`, matching the title and meta description.

4. SHOULD. All service/route/area pages (e.g. sheffield-to-manchester-airport-transfers.html, open-account.html, 23 pages). The Service schema redeclares the whole business inline as `"provider": {"@type":"LocalBusiness","name":...,"address":{...},"geo":{...},"priceRange":...,"@id":".../#business"}` while the home page defines the same `@id` with different properties (home has no `address`/`geo`; pages have `address` locality and `geo` 53.3811,-1.4701). Two conflicting descriptions of one entity. Fix: on every page replace the provider object with `"provider": {"@id": "https://centralexecutivetransfers.co.uk/#business"}` and keep the full definition only on the home page. If you want the geo/addressLocality, add them once to the home node (locality and region only, no street, which fits the service-area rule).

5. SHOULD. index.html. Home schema: add `"@type": ["LocalBusiness","TaxiService"]` is not needed, but add a short `description` of fleet and DBS, `"hasMap"` is not needed, and add `"knowsAbout"`-free minimal items: `"slogan"` not needed. Do add `"areaServed"` Worksop (the FAQ pages say Worksop is covered, home lists five towns only) or drop Worksop from the FAQ text so both agree. Also add `"contactPoint": {"@type":"ContactPoint","telephone":"+441143998242","contactType":"reservations","availableLanguage":"English"}` and a `WebSite` node with `"publisher": {"@id": ".../#business"}`. No `aggregateRating` (correct as it is now).

6. SHOULD. index.html `sameAs`. Only Facebook and LinkedIn are listed. If the Google Business Profile, Instagram, X or YouTube pages exist, add their URLs so assistants can confirm the entity. Do not add any that do not exist yet. Make sure each profile bio uses the same wording: "Executive chauffeur and fixed-price airport transfers, Sheffield. 0114 399 8242. centralexecutivetransfers.co.uk". (Off-site; not checked here, nothing was fetched.)

7. SHOULD. All route pages, FAQ "How much does ... cost?" e.g. Manchester: "Our fixed prices are: Executive Saloon £105, 8 Seater Minibus £140, Executive V-Class £165. All confirmed at booking with no hidden charges." The answer is not self-contained (no route, "Our" has no subject once quoted alone) and leaves out the Rolls-Royce. Fix pattern: "A Sheffield to Manchester Airport transfer with Central Executive Transfers costs £105 in an executive saloon, £140 in an 8 seater minibus and £165 in a V-Class. Prices are fixed at booking. Rolls-Royce on request." Apply the same pattern to all ten route pages with their own prices, in both the visible FAQ and the FAQPage JSON-LD (they must stay identical).

8. SHOULD. Route-page FAQs, e.g. Manchester "What vehicles are available?": lists saloon, V-Class, minibus only, while the same page's fleet block lists the Rolls-Royce. Fix: "Central Executive Transfers offers a Mercedes executive saloon, a Mercedes V-Class, an 8 seater Mercedes Vito minibus and a Rolls-Royce." Keep it identical in visible text and JSON-LD.

9. SHOULD. Route pages' FAQ coverage. Every route FAQ lacks the two facts people ask assistants about: waiting time and driver vetting. Add two short Q&As (visible and in JSON-LD):
   "Is waiting time included at the airport?" / "Yes. Your chauffeur waits up to one hour free after your flight lands." 
   "Are your drivers checked?" / "Yes. All Central Executive Transfers drivers are enhanced DBS-checked and licensed by Sheffield City Council."
   (Manchester, East Midlands, Leeds Bradford, Birmingham already contain the one-hour phrase somewhere; confirm wording is the same on all pages, and add to Heathrow, Gatwick, Stansted, Liverpool, Luton, Newcastle and the town pages Barnsley, Chesterfield, which have no "1 hour" text.)

10. SHOULD. sheffield-to-manchester-airport-transfers.html, FAQ "Do you track my flight...": "If your flight is delayed or lands ahead of schedule your chauffeur adjusts accordingly with no additional charge." This conflicts with the free waiting limit (Doncaster and Rotherham pages say waiting after one hour is charged). An assistant may quote "no additional charge" for any delay. Fix: "If your flight is delayed or early, your chauffeur adjusts the pickup time. You get one hour of free waiting after landing." Check the same sentence on the other route pages.

11. SHOULD. All route pages, "Can I book an early morning transfer?": begins "Absolutely." Answer passages should open with the fact. Fix: "Yes. Central Executive Transfers runs 24 hours a day, every day of the year, including early morning departures and late-night arrivals."

12. SHOULD. Route Service schema has no price. Add to each route Service: `"offers": {"@type":"Offer","priceCurrency":"GBP","price":"105","description":"Executive saloon, fixed price from Sheffield"}` (use the page's own lowest fare: Manchester/LBA/EMA 105, Birmingham 150, Liverpool 170, Luton/Newcastle 255, Stansted 280, Heathrow 290, Gatwick 350). Prices must match the visible text.

13. NICE. Route and town pages. Meta/title say "Licensed" only. Where space allows, put the plain fact in the first paragraph of each page, e.g. "Central Executive Transfers is a Sheffield chauffeur company. Fixed prices, enhanced DBS-checked drivers, 24 hours a day." One sentence, not a block.

14. NICE. Doncaster page. The "Doncaster Sheffield Airport open?" answer is clear and quotable. Add the entity name to the answer start so it stands alone: "Doncaster Sheffield Airport is closed to passengers for now. Reopening is planned in a few years." Then: "Central Executive Transfers takes Doncaster customers to Leeds Bradford, East Midlands and Manchester." Keep visible and schema text the same.

15. NICE. Consistency of the vehicle name: pages use "Executive Saloon", "Executive", "Mercedes E-Class or similar", "Executive V-Class", "Mercedes V-Class", "8 Seater Minibus", "Mercedes Vito". Choose one set for headings and schema: "Executive saloon (Mercedes E-Class or similar)", "V-Class (Mercedes)", "8 seater minibus (Mercedes Vito)", "Rolls-Royce". Models quote better when names do not vary.

## robots.txt for AI crawlers

Helpful and low risk: there is no robots.txt in files/ and I was told not to fetch the live one, so I cannot tell what is live. If the current file already has `User-agent: *` with `Allow: /` (or no Disallow beyond admin paths), nothing is needed for AI search bots. Add the block below only to make intent explicit and to make sure no default blocks them. It also keeps the sitemap line. Do not remove existing Disallow lines (for example admin, booking-confirmation or track paths). These bots only matter for search citation, not ranking.

```
# AI search crawlers (allowed so the site can be cited in answers)
User-agent: OAI-SearchBot
Allow: /

User-agent: Claude-SearchBot
Allow: /

User-agent: PerplexityBot
Allow: /

User-agent: Bingbot
Allow: /

User-agent: Googlebot
Allow: /

Sitemap: https://centralexecutivetransfers.co.uk/sitemap.xml
```

Notes: GPTBot, ClaudeBot, Google-Extended, Applebot-Extended and CCBot are training crawlers (Google-Extended also covers Gemini grounding). Blocking them does not remove the site from ChatGPT Search, Claude search, Google Search or AI Overviews. Leave them alone unless the directors want to opt out of training. If the Laravel app puts `/booking` or `/track` behind noindex or Disallow, keep that.

## llms.txt

Drafted at review/llms.txt. Worth adding: it is cheap, all facts in it are from the brief and match the pages, and it gives assistants and agents one plain summary plus the page list. Be honest about its value: it has no Google ranking weight and no major assistant is confirmed to depend on it, so treat it as a small extra. Upload to `public/llms.txt` so it serves at `/llms.txt`. Keep it in step with the prices if they change (it repeats the price list). Item 12 and 7 do more than this file.

## Not listed because fine

Brand name, phone, `@id` linkage across pages, no street address, no aggregateRating, 24/7 hours, Doncaster airport status wording, BreadcrumbList, canonical tags on the pages checked.
