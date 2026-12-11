# On-page SEO review: planned pages in update/updated/ (29 pages)

Reviewed 11 Dec 2026, local files only. Checked: title, meta description, H1 count and wording, H2/H3 order, primary and secondary terms in the first 100 words, body links, image alt text, route-to-route and town-to-town duplication, FAQ, above-the-fold call to action, doubtful claims. I read round3-content-scorecard, seo-keyword-strategist, seo-sxo, FINAL-QA, CHANGES.md and docs 04 and 05 first, so settled points are not repeated.

Not possible from files: live rankings, competitor pages, search volumes, backlinks, Google Business Profile state.

## What I measured and found sound (no action)

- All 29 titles are unique, 46 to 60 characters. All 29 meta descriptions are unique, 137 to 154 characters. Every page has one H1, a canonical, robots index,follow.
- Round 1 to 3 blockers are applied in the planned pages: executive H1 now holds "Chauffeur Service Sheffield"; hub has the "Airport Taxis and Executive Airport Transfers" H2; VIP FAQ is on the executive page; "corporate chauffeur" is in the corporate H2; booking H1 and title no longer chase "airport transfer".
- Primary term is inside the first 100 visible words (H1 plus hero line plus first paragraph) on every page.
- Hero shows a Get an instant price button and the phone number on every service page. The price is in the hero line on all 10 route pages and the homepage.
- Route pages share about 50 to 58 percent of sentences (the shared part is mostly header, "why choose", fleet and footer). Each carries 260 to 320 words of its own. Town pages share 30 to 38 percent and carry 255 to 360 words of their own. Neither set is thin or duplicate enough to be filtered.
- No hype words in site copy (the exceptions are listed per page below). No "directors drive", "owner-run" or small-firm wording, except one mild case on Rotherham.

## Blockers and important items in one list (fix before upload)

| # | Where | Severity | One line |
|---|-------|----------|----------|
| 1 | Hub FAQ "Do you collect outside Sheffield?" | blocker | Says "the same fixed price". False: Doncaster Manchester is £140 not £105, Chesterfield East Midlands is £90, Barnsley Birmingham is £165. |
| 2 | Rotherham and Barnsley blanket fares | blocker | "Same airport fares as Sheffield" and "£105 / £170" stated flat, but S25 (Dinnington) to Manchester is £125 and S62 to S66, S71, S72, S75 to Liverpool is £175. |
| 3 | Gallery title | blocker (carry-over) | Still "Executive Car Hire Sheffield". Strategist item 3 is not applied. The gallery has 339 words and competes with the executive page. |
| 4 | Long-distance meta and OG description | important | Promises Edinburgh. No Edinburgh on the page and no fare for it. |
| 5 | Route pages and hub | important | No body link from any route page to the hub, V-Class, minibus or corporate. |
| 6 | Executive, event, prom, corporate pages | important | Little or no price and few body links to each other or to the hub. |
| 7 | Meta descriptions without a call to action | important | Hub, 10 routes, 4 towns, corporate, executive, V-Class and minibus end on a fact, not "Book online". |

## Page by page

### index
| Issue | Severity | Fix |
|-------|----------|-----|
| H3 "Open a business account." sits under H2 "Choose your car." so the outline says it is part of the fleet | nice | Make it an H2. |
| H2 "Chauffeur service across Sheffield and South Yorkshire" repeats the executive page's target "chauffeur service sheffield" | nice | "Airport and chauffeur travel across Sheffield and South Yorkshire". Keeps the executive page as the only owner of the phrase. |
| Review cards cut mid-sentence with "..." and always the same 5 | nice | Show full short quotes. Customer quotes may keep "luxury" and "prestige" (their words) but do not copy those words into site copy. |
| No FAQ schema although the FAQ is visible | nice | Optional. Google now shows FAQ rich results for few sites, so this helps AI answers only. Do not add review or rating schema from the site's own reviews. |

### airport-transfers-sheffield (hub)
| Issue | Severity | Fix |
|-------|----------|-----|
| FAQ "Do you collect outside Sheffield?" says "the same fixed price" (see item 1). The same text is in the FAQPage JSON-LD, so change both | blocker | "Yes. We cover Rotherham, Barnsley, Doncaster and Chesterfield as well as Sheffield, around the clock. Fares from each town are on its page, and your fixed price is confirmed when you book." |
| Town names in the intro are plain text, so the hub does not pass links to the four town pages in body copy | important | "We provide airport transfers from Sheffield, [Rotherham](/rotherham-airport-transfers), [Barnsley](/barnsley-airport-transfers), [Doncaster](/doncaster-airport-transfers) and [Chesterfield](/chesterfield-airport-transfers)." |
| No body link to executive, corporate or V-Class and minibus | important | Add under the fares table: "Travelling for work? See [corporate travel](/corporate-travel-sheffield). Six or more passengers? See [V-Class hire](/mercedes-vclass-hire-sheffield) and [minibus hire](/minibus-hire-sheffield)." |
| Meta description has no call to action (137 characters) | important | "Fixed-price airport transfers from Sheffield to all major UK airports, with flight tracking and meet & greet. Executive chauffeurs, 24/7. Book online." (150) |
| FAQ has 6 questions, none on terminals or luggage | nice | Add "How much luggage fits?" with the fleet table figures (Executive 2 suitcases, V-Class 7, minibus 8). |

### Route pages (all 10 sheffield-to-*-airport-transfers)
| Issue | Severity | Fix |
|-------|----------|-----|
| No call to action in the meta description (142 to 153 characters) | important | Template (138 to 145 characters): "From £105, fixed price. Sheffield to Manchester Airport (MAN) with flight tracking, meet & greet and a licensed chauffeur. Book online, 24/7." Prices: Manchester, Leeds Bradford, East Midlands £105; Liverpool £170; Birmingham £150; Heathrow £290; Gatwick £350; Stansted £280; Luton and Newcastle £255. |
| No body link to the hub, V-Class, minibus or corporate. Today the "Other airports" line is the only onward link | important | After that line: "All airports and fares: [airport transfers Sheffield](/airport-transfers-sheffield). Travelling with 5 or more? See [V-Class hire](/mercedes-vclass-hire-sheffield) or [minibus hire](/minibus-hire-sheffield)." |
| The 6 FAQs are the same questions on every route with the airport name swapped. This is the main duplicate-content risk across the site | important | Add one route-only FAQ with the town fares already on the town pages. Manchester: "How much from Rotherham, Barnsley, Chesterfield or Doncaster?" "Executive saloon: Rotherham £105, Barnsley £105, Chesterfield £110, Doncaster £140." Same pattern per route (Leeds Bradford 105/105/115/140; East Midlands 105/105/90/120; Birmingham 150/165/140/185; Liverpool 170/170/185/210; Heathrow 290/290/285/320). Values come from the town tables and round3-fares.md. CONFIRM before use. Add "S62 to S66, S71, S72, S75 and S25 can be a few pounds higher; the booking form shows the exact fare." |
| "Also pick up from Worksop" sits beside fares that are Sheffield fares. Worksop is mileage-priced, not fixed (open question in CHANGES.md, line 82) | important | "Pickups from Worksop are priced in the booking form." Or remove Worksop. |
| Manchester title is "Sheffield to Manchester Airport Taxi | From £105 | CET" and has no "transfers", the form searched most (216 impressions, plus "sheffield to manchester airport transfers") | important | "Sheffield to Manchester Airport Transfers | Taxi From £105" (58). Keeps the directors' "taxi" wording. |
| Terminal and airline allocations (Manchester T2 for all airlines except Ryanair, Heathrow by airline, Gatwick by airline) are dated facts also in FAQPage schema. A wrong terminal sends a passenger to the wrong hall | nice | Keep the hedge "check your booking" and add a date: "Terminal allocations are correct at December 2026 and airlines change them." Re-check each season. |
| Manchester route text calls the A628 Woodhead Pass "the usual way". It closes often | nice | "The route is the A628 over the Woodhead Pass when it is open, or the M1 north and M62 west." Check with the drivers. |
| Fleet card alt text is identical on every page ("Executive Saloon Sheffield airport transfer") | nice | Vary by page, for example "Executive Mercedes E-Class for Sheffield to Heathrow transfers". Hero alts are already route-specific. |
| First H2 on every page is the generic "Book your transfer" | nice | "Book Sheffield to Manchester Airport" (one H2 per route). |
| Titles: Birmingham, East Midlands, Leeds Bradford omit "| CET" while the rest carry it | nice | Add " | CET" where the title stays at or under 60 (Leeds Bradford is at 59 so leave it). |

### rotherham-airport-transfers
| Issue | Severity | Fix |
|-------|----------|-----|
| "Rotherham uses the same airport fares as Sheffield" and the FAQ "an Executive saloon is £105 ... same price" are flat statements. Dinnington (S25, listed on the page) is £125 to Manchester. S62 to S66 (also listed) is £175 to Liverpool | blocker | Table: "Fixed fares from Rotherham town, to the airport". Card: "Sheffield fares, with small differences". FAQ: "From Rotherham to Manchester Airport an Executive saloon is from £105 and a V-Class from £165. Dinnington (S25) is £125 to Manchester. Leeds Bradford and East Midlands are from £105." |
| "pre-booked 24/7 with a licensed local firm" reads small | nice | "pre-booked 24/7 with a Sheffield City Council licensed operator". |
| Hero line has no price | important | "From £105 fixed to the airport • Flight tracking • 1 hour free waiting • 24/7" |
| No body link to the executive or corporate pages (Barnsley, Chesterfield and Doncaster have both) | nice | Copy the line from Barnsley: "See our executive chauffeur and corporate travel pages." |
| Only 4 FAQs | nice | Add "Which Rotherham postcodes do you cover?" using the S60 to S66 and S25 list already on the page. |

### barnsley-airport-transfers
| Issue | Severity | Fix |
|-------|----------|-----|
| FAQ "Liverpool is £170" is wrong for S71, S72 and S75 (Royston, Cudworth, Darton and Dodworth, all listed on the page). They are £175 | blocker | "Liverpool is from £170 and £225." Table header "Executive from" already allows this. |
| Title leads with "Barnsley Chauffeur Hire", but the query is "airport transfers barnsley" (79 impressions) | nice | Keep unless the directors want the plan's wording "Airport Transfers Barnsley | Fixed Price Chauffeur | CET" (56). |
| Hero line has no price | important | "From £105 fixed to the airport • Flight tracking • 1 hour free waiting • 24/7" |
| Meta description has no call to action | important | "Chauffeur hire and airport transfers from Barnsley, Penistone and Wombwell to Leeds Bradford, Manchester and East Midlands. Fixed prices. Book online." (150) |

### chesterfield-airport-transfers
| Issue | Severity | Fix |
|-------|----------|-----|
| The page shows Chesterfield's own fares (East Midlands £90, Manchester £110). CLAUDE.md says Chesterfield is on Sheffield's fares. One of them is out of date | important | CONFIRM with the directors which is current. The page matches round3-fares.md. If CLAUDE.md is right, every Chesterfield figure is wrong. |
| Hero line has no price | important | "From £90 to East Midlands • Flight tracking • 1 hour free waiting • 24/7" |
| Meta description has no call to action | important | "Chauffeur service and airport transfers from Chesterfield, Dronfield and Staveley to East Midlands, Manchester and Birmingham. From £90. Book online." (149) |
| H2 "Business accounts" FAQ is the first FAQ but the page is about airport runs | nice | Move it to last. Lead with the East Midlands price FAQ (the most searched airport from Chesterfield). |

### doncaster-airport-transfers
| Issue | Severity | Fix |
|-------|----------|-----|
| Hero line has no price | important | "From £120 to East Midlands • Flight tracking • 1 hour free waiting • 24/7" |
| Deep Doncaster (DN6 to DN9, DN12, listed on the page) carries +£10 on every fare but the FAQs say "starts at £140" (that is a "from", so it holds) | nice | Add to the first price FAQ: "Hatfield, Thorne, Auckley and Conisbrough add £10." |
| Meta description has no call to action | important | "Chauffeur service and airport transfers from Doncaster, Thorne and Bawtry to Leeds Bradford, East Midlands and Manchester. Fixed prices. Book online." (149) |
| Page now covers both "chauffeur service" and airport transfers. Good for the 407 query impressions | none | No action. |

### executive-chauffeur-sheffield
| Issue | Severity | Fix |
|-------|----------|-----|
| No price on the page that targets a price-led term. Competitors show an hourly or airport rate | important | Add to the second paragraph: "Fixed airport fares start at £105 and Sheffield to London starts at £320 in an Executive saloon." Add FAQ "How much does a chauffeur in Sheffield cost?" with the same sentence plus "Hourly and day hire is quoted on request." Both figures are in the brief and fares file. |
| No body link to the hub or the corporate page | important | "See [airport transfers from Sheffield](/airport-transfers-sheffield) and [corporate travel](/corporate-travel-sheffield)." under "Use it for". |
| Meta description has no call to action | important | "Executive chauffeur service in Sheffield with licensed drivers and Mercedes cars. Airport, corporate and event travel. Fixed prices. Book online." (145) |
| "Discreet, experienced chauffeurs" in the VIP FAQ: "experienced" is unverifiable | nice | "Discreet, uniformed chauffeurs and our Rolls-Royce for VIP travel, with a fixed price agreed when you book." |
| FAQ "Can I book a regular chauffeur?" ends "Contact us directly" | nice | "Yes. Open a [business account](/open-account) for monthly invoicing, or call 0114 399 8242." |

### corporate-travel-sheffield
| Issue | Severity | Fix |
|-------|----------|-----|
| No body link to the executive chauffeur page or the hub | important | In "What we do for business": link "Client collection and drop-off" to /executive-chauffeur-sheffield and add "Airport runs: [airport transfers Sheffield](/airport-transfers-sheffield)". |
| FAQ "Do you provide invoices for VAT purposes?" says "Contact us to discuss account terms", which contradicts the clear answer on open-account | nice | "Yes. Business accounts get VAT invoices (20% VAT added) and one monthly statement. See [how a business account works](/open-account)." |
| Meta description has no call to action | important | "Corporate travel in Sheffield: airport transfers, client meetings and events with licensed chauffeurs. Fixed prices, monthly invoicing. Open an account." (152) |
| No proof of business use beyond a sector line | nice | CONFIRM with the directors whether a named client (for example a manufacturer) may appear. If yes: "Used by manufacturing and engineering firms across South Yorkshire, including [name]." |

### long-distance-chauffeur-sheffield
| Issue | Severity | Fix |
|-------|----------|-----|
| Meta and OG say "London, Edinburgh". The page has no Edinburgh and no fare | important | "Long distance chauffeur service from Sheffield to London, Bristol, Glasgow and across the UK. Fixed prices agreed up front, licensed drivers. Get a quote online." (about 152) Change meta description, og:description and twitter:description. |
| Only 4 fare rows, and the title promises "UK Fixed Prices" | nice | Add Cardiff, Edinburgh, Newcastle rows only once the directors give fares. Until then keep the line "Not listed below? Get an instant price online". |
| No link to the executive page or the hub | nice | "See also our [executive chauffeur service](/executive-chauffeur-sheffield)." |

### event-chauffeur-sheffield
| Issue | Severity | Fix |
|-------|----------|-----|
| One body link (corporate). Vehicle names in the "Which vehicle" table are plain text | important | Link V-Class to /mercedes-vclass-hire-sheffield, minibus to /minibus-hire-sheffield, Rolls-Royce to /prom-wedding-chauffeur-sheffield, and "Executive saloon" to /executive-chauffeur-sheffield. |
| No price and only 3 FAQs | important | CONFIRM a sample fare, then add: "Sheffield city centre to Utilita Arena Sheffield or Hillsborough is from £[x] each way." If the directors will not give one, add the FAQ "How is an event transfer priced?" "Enter the pick-up and venue in the booking form for an instant fixed price. Return transfers with waiting are quoted by the office." |
| Meta description is fine (has "Book online") | none | None. |

### prom-wedding-chauffeur-sheffield
| Issue | Severity | Fix |
|-------|----------|-----|
| Title and H1 lack "car hire", the form searched (prom car hire sheffield 54 impressions; the plan used it) | important | Title: "Prom Car Hire Sheffield | Wedding & Prom Chauffeurs | CET" (57). H1 stays. |
| H1 sub-line "Arrive in Style" is a cliché close to hype | nice | "Mercedes and Rolls-Royce with a uniformed chauffeur". Hero line "Rolls Royce" lacks the hyphen used elsewhere. |
| No link to the executive, event or hub pages. Doc 05 lists event as a related page | nice | Add under the table: "For a wedding party, see also [event chauffeur](/event-chauffeur-sheffield) and the [executive chauffeur service](/executive-chauffeur-sheffield)." |
| Wedding queries are not in the title or H1 at all except through "Wedding Chauffeur" | nice | FAQ 1 already says "wedding car hire"; keep it. |

### mercedes-vclass-hire-sheffield
| Issue | Severity | Fix |
|-------|----------|-----|
| Meta description has no call to action (153) | important | "Mercedes V-Class hire in Sheffield with a licensed chauffeur, up to 7 passengers. Airports, corporate groups, families. Fixed prices. Book online." (146) |
| FAQ uses "ideal for" (soft hype) | nice | "The Mercedes V-Class suits group airport transfers to Manchester, Heathrow, Birmingham and the other UK airports from Sheffield." Same in FAQPage schema. |
| No link to the hub or the airport routes | nice | "Fares by airport: [airport transfers Sheffield](/airport-transfers-sheffield)." |

### minibus-hire-sheffield
| Issue | Severity | Fix |
|-------|----------|-----|
| Meta description has no call to action (151) | important | "8-seater Mercedes Vito minibus hire in Sheffield with a licensed chauffeur. Airport transfers, groups and events. Fixed prices. Book online." (140) |
| No link to the hub or event page, although the copy lists events and conferences | nice | "See [airport transfers Sheffield](/airport-transfers-sheffield) and [event chauffeur](/event-chauffeur-sheffield)." |
| FAQ answers "ideal" nowhere, but "particularly popular" is unverifiable | nice | "The 8 seater minibus suits group airport transfers to ..." |

### open-account
| Issue | Severity | Fix |
|-------|----------|-----|
| "Account clients go to the front of the queue" is an unverifiable promise and reads as unprofessional | important | "Account bookings are handled first for early starts and short-notice requests." Only if true. CONFIRM. Otherwise remove "priority" from the card and the H3. |
| FAQ "Most applications are reviewed within one working day" | important | CONFIRM with the office. If unsure: "We confirm by email once your account is active." |
| No link to the executive page | nice | Add to "See also": "[executive chauffeur service](/executive-chauffeur-sheffield)". |

### booking
| Issue | Severity | Fix |
|-------|----------|-----|
| No "Sheffield" in title, H1 or description. The page has 443 words | nice | Title "Book an Executive Transfer Sheffield | Fixed Price | CET" (54). H1 "Book your executive transfer in Sheffield". |
| "Ready to travel in comfort?" is an H3 under an H2 about extras | nice | Make it an H2 (same on gallery and homepage). |
| The booking form is an iframe from staging.centralexecutivetransfers.co.uk, lazy-loaded, on 23 pages | important | See verdict, point 1. |

### gallery
| Issue | Severity | Fix |
|-------|----------|-----|
| Title "Executive Car Hire Sheffield | Our Fleet | CET" competes with the executive page (see item 3) | blocker | "Our Fleet | Mercedes E-Class, V-Class and Rolls-Royce | CET" (59). |
| Images are drawn by Livewire from the database after load, so the HTML has no image or alt text for Google to read. Only the fleet table is crawlable | important | Server-render the first 8 images as plain `<img>` with width, height and alt. |
| Alt text in the database uses "luxury" in 5 of 20 images, "providing premium transport", "private jet transfers" (Farnborough sign), and 8 near-identical "three black Mercedes E-Class" lines | important | Edit in admin. Example: "Three black Mercedes E-Class executive cars outside the Royal Victoria Hotel, Sheffield". Replace "luxury" with "executive", delete the Farnborough "private jet transfers" claim, give each photo one distinct alt, and delete duplicate uploads (CHANGES.md line 89). |
| H1 "Our Executive Fleet & Gallery" has no location | nice | "Our Executive Fleet in Sheffield". |

### cancellation-policy, privacy-policy, terms-and-conditions
| Issue | Severity | Fix |
|-------|----------|-----|
| Cancellation Deposits paragraph says "Rolls Royce and luxury vehicle reservations" | nice | "Rolls-Royce reservations". |
| Terms (3,651 words) and privacy have no contents list or anchors | nice | Jump list of the H2s at the top. |
| Titles, descriptions, H1s | none | Fine. |

## Overall verdict

On-page basics are now sound on all 29 pages, and the owner can fairly be told they meet the usual checklist: unique titles and descriptions, one H1 with the page's own term, the term in the first 100 words, FAQs, schema, fares in the hero on routes, and no hype words. The work is not "everything needed" yet. What still stops these pages ranking well, in order:

1. **The booking form is hosted on the staging domain, and staging is indexed.** Every service page's main call to action is a lazy-loaded iframe from staging.centralexecutivetransfers.co.uk, which Search Console already shows with impressions (/widget/book, /my-account). Add noindex on staging (header or password) and confirm the widget host is intended. This is a staging-server change, not a live-site change, so it needs the directors' go-ahead.
2. **Price accuracy.** The four wrong or overstated fare claims (items 1 and 2) must be fixed first. A wrong price on a page that ranks is worse than none.
3. **Internal links are thin.** Route pages do not link to the hub, the hub does not link to the town pages in text, and executive, corporate, event and prom pages link to each other very little. Adding the lines above is about 15 minutes of work and lifts the weakest pages (executive pos 55, hub pos 55).
4. **Route pages are one template.** Unique value is the at-a-glance block and the fare line. The route-only town-fares FAQ gives each route something the others do not.
5. **Money pages without a price** (executive, event, prom, corporate) rely on "ask us". Competitors show a rate. Two figures are available now (airports from £105, London from £320).
6. **Gallery** keeps the executive page's target in its title, and its images and alts are not in the HTML.
7. **Proof sits only on the homepage.** Reviews appear once. Adding one real review quote to the executive, corporate and Heathrow/Manchester pages, and a named client if the directors agree, would help trust and local-search credibility.
8. **Outside these files:** most of these pages sit at positions 14 to 55 with few clicks. On-page changes alone will not move them to the top. Local ranking will depend on the Google Business Profile, citations and links, which I could not check.

Do not rewrite any page. Apply the items above, then re-run the checks.
