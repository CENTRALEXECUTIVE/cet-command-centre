# SEO revamp — start here (6 Dec 2026)

Five specialist SEO agents (claude-seo + wshobson, installed 6 Dec) audited
centralexecutivetransfers.co.uk read-only. Nothing on the live site was changed: every fix
below is for whoever edits the website (public_html), with the exact text or code in the
numbered files.

**Where we are:** Google, 1 Nov–4 Dec: 95 clicks, 7,928 impressions, average position ~20.
Impressions are growing; clicks are flat. The pages are ~5 weeks old (3–6 months is normal for
money terms), but the audit found real problems holding them back.

## The 10 actions, in order (most bookings for least effort first)

| # | Action | Who | Time | Detail |
|---|--------|-----|------|--------|
| 1 | **Fix the favicon set**: remove the `rel="icon"` pointing at `logo.png` (the old wordmark), give the JPEG its real type, replace `/apple-touch-icon.png` with the "C". Then request indexing of the homepage in Search Console. | Web person | 10 min | 01 §6 |
| 2 | **Link the 14 orphaned pages** (4 town pages, Stansted, Luton, Leeds Bradford, Liverpool, Newcastle, airport-company, corporate chauffeur, event, long-distance, gallery) from the menu/footer/home — Google barely values pages nothing links to. | Web person | 30 min | 01 §8, 05 (linking table) |
| 3 | **Paste the new titles + descriptions** for all 32 pages (27 titles are too long, all descriptions too long, the homepage has none). Biggest quick wins: homepage, corporate travel (pos 5, 0 clicks), executive chauffeur for "chauffeur service sheffield" (pos 7.5, 0 clicks). | Web person | 1 hr | 04 |
| 4 | **Google Business Profile**: check the name is exactly "Central Executive Transfers" (the linked profile reads differently — suspension risk), set categories (Chauffeur service + Airport shuttle / Taxi / Limousine), add services + the 594-char description, start weekly posts. | Directors | 1 hr, then 10 min/week | 02 |
| 5 | **Ask every happy customer for a Google review** (template + timing in 02). Reviews drive the map pack, where most local clicks are. | Office | ongoing | 02 |
| 6 | **Fix the business info Google reads (schema)**: homepage has none; town pages show the WhatsApp mobile instead of 0114 399 8242, say Sheffield-only, and carry a hard-coded "5.0 from 104 reviews" that can't be verified (remove it — Google can penalise unverifiable ratings). Ready-to-paste JSON-LD in 02. | Web person | 30 min | 02 |
| 7 | **Merge overlapping pages** with 301s: airport-transfer-company → airport-transfers-sheffield; vip-chauffeur → executive-chauffeur; corporate-chauffeur → corporate-travel. | Web person (directors approve) | 15 min | 03 §2 |
| 8 | **Publish the rewritten /airport-transfers-sheffield page** (fixed-fare table, 8 FAQs, trust block, booking buttons). It ranks ~55 today. | Web person | 30 min | 03 (copy-paste block) |
| 9 | **Rewrite the 4 town pages** (Rotherham, Doncaster, Barnsley, Chesterfield are ~88% identical — doorway-like). Per-town checklist in 02; copy Rotherham's structure (best local page). | Directors + web person | 2 hrs | 02, 05 |
| 10 | **Get listed**: Bing Places, Apple Business Connect, then the directory list in 02 with exactly the same name/address/phone everywhere. | Directors | 2 hrs | 02 |

Then add the missing pages in priority order (Manchester taxi price, business accounts,
Sheffield to London, arrival-direction pages…) from 05, and re-measure in Search Console after
4–6 weeks.

## Already done on our side
- **Command Centre kept out of Google** (staging was showing in search, partly because 30 of 32
  live pages load the booking form from staging): noindex on every Command Centre page — waiting
  for "deploy".
- www → non-www and http → https already redirect in one hop; the www rows in Search Console are
  leftovers that will fade.

## Directors' answers (6 Dec 2026) — use these everywhere
1. **Manchester Airport, Executive: £105 from Sheffield.** Fares depend on the pickup area; there is
   no £100 fare any more. Say "from £105 (Sheffield)" and "get an instant quote" for other areas.
2. **Free waiting at the airport: 1 hour** after the flight lands (then charged hourly).
3. **All drivers are DBS-checked** — OK to say so.
4. **5.0 / 104 reviews:** KEEP it visible on the page (it builds trust) as long as it matches the
   real Google reviews, ideally linked to them and kept up to date. REMOVE it from the hidden
   schema code: Google doesn't show stars for a business's own rating and can penalise
   unverifiable rating markup.
5. **Address: none on the website or directories.** Service-area business; the address lives only
   on the Google Business Profile (set to hidden/service area). Use name + phone + website +
   areas served everywhere else, identically.
6. **Doncaster Sheffield Airport:** describe it as closed to passengers for now, with plans to
   reopen in a few years (not "closed for good"). Keep a short FAQ so the searches still land on us.

## Files
- 01-technical-audit.md — favicon, orphan pages, titles, duplicates, speed, fixes with code
- 02-local-seo-and-maps.md — GBP, reviews plan, schema JSON-LD, directories, town pages
- 03-search-intent-and-content.md — why pages lose, merges, full rewritten airport page
- 04-titles-and-descriptions.md — new title + description for all 32 pages (copy-paste)
- 05-keywords-and-content-plan.md — 30 target searches, 22 FAQs, competitor gaps, 10 new pages, linking plan
