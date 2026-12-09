# Round 3 brief: make every page meet SEO standards (read BRIEF.md first, its rules still apply)

The directors asked: "pages weren't fulfilling SEO criteria, sort it". Round 1 and 2 fixed titles, schema, design,
compliance. Round 3 is CONTENT: each page must fully answer what a searcher for its main query wants, beat the
top Google results on usefulness, and not be a near-copy of another page, WITHOUT turning into long copy
(directors: "people would give up"). Prefer short sections, facts, tables and lists over paragraphs.

Inputs:
- updated/*.html = current pages (29). Read the visible text, not just tags.
- docs/growth/seo/revamp-2026-12/data/ = Google Search Console exports (queries, impressions, positions per page).
- review/*.md = round 1/2 findings (seo-content-auditor.md, seo-keyword-strategist.md, seo-sxo.md, seo-local.md).
- Facts you may use (nothing else may be stated as fact): BRIEF.md facts, plus
  * Prices are to the airport; airport collections add £10 meet and greet. Waiting after the free hour: £20/hr
    Executive, £30/hr larger vehicles. Child seats £10 each. VAT invoices available (+20%).
  * Holiday surcharges on Christmas, New Year, Halloween (included in the quote).
  * Pre-booked 24/7. Flight tracked when the flight number is given. Driver waits in arrivals with a name board.
  * Vehicles: Executive saloon (Mercedes E-Class or similar, 4 passengers), Mercedes V-Class (up to 7),
    8-seater minibus (Mercedes Vito), Rolls-Royce Ghost or similar on request.
  * Covered towns: Sheffield, Rotherham, Barnsley, Doncaster, Chesterfield (and the towns around them).
  * Distances / drive times / terminals / airport facts: allowed only if generally true and phrased "about";
    check them with a web search and cite the source in your report.
- No street address, no aggregateRating, no hype words (premier, seamless, elevate, luxury, VIP, immaculate),
  no em dashes, no "no hidden charges", no "taxi" changes (keep existing use).

Output: write review/round3-<your-name>.md. Do NOT edit pages.

## Round 3 writers: deliverable format (STRICT)

Read first: review/round3-content-scorecard.md (what each page needs), review/round3-route-facts.md (sourced
route facts; use only rows not marked uncertain), review/round3-fares.md (real fares; use only the sheffield,
rotherham, barnsley, chesterfield, doncaster rows). Directors' decisions (9 Dec 2026):
- Vehicle prices from round3-fares.md may be shown. Hourly/day hire IS offered (price on request).
- Keep Worksop as "we also pick up from"; REMOVE Wakefield. Keep "taxi" where it already is. No "VIP" except
  the one existing FAQ on the executive page. No PVT LTD. Do NOT mention airport drop-off fees.
- Cancellation policy and airport notice times may be restated, linking /cancellation-policy.
- Manchester Terminal 1 closed in 2026: never say "Terminal 1" for Manchester.

Write ONE JSON file: review/round3-copy-<group>.json, shaped exactly like:
{
  "<page-slug without .html>": {
    "replace": [["<exact text copied from updated/<page>.html>", "<new text>"]],
    "remove_sections": ["<exact h2 text of a section to delete>"],
    "add_sections": [{"before_h2": "<exact existing h2 text>", "h2": "<new heading>",
                      "html": "<p>..</p><ul><li>..</li></ul><table class=\"info-table\"><tr><th scope=\"row\">..</th><td>..</td></tr></table>"}],
    "faq_remove": ["<exact visible question text>"],
    "faq_add": [["<question>", "<one or two sentence answer>"]]
  }
}
Rules for the content: allowed tags p, ul, li, strong, a (site-relative href like /sheffield-to-heathrow-airport-transfers),
table/tr/th/td only. Every "replace" old string must exist exactly once in that page (check with grep). Keep every
section SHORT: a table or 3-5 bullets beats paragraphs; a page should not grow by more than ~150 words net, and
should shrink where it repeats itself. Make each page unique (no sentence copied across pages). UK English, plain,
no hype, no em dashes. FAQ answers must be self-contained. Do not touch <head>, schema, footer, header or the booking widget.
