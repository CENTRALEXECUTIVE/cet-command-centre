# Sentura Chauffeurs: local and reputation research

Status: NOT COMPLETED. No evidence gathered. Date attempted: 2026-12-12.

## What happened

Every fetch failed with `getaddrinfo ENOTFOUND`. This session's network allowlist
does not include these hosts, so nothing could be read:

- senturachauffeurs.co.uk (the target site)
- uk.trustpilot.com
- find-and-update.company-information.service.gov.uk (Companies House)

No search tool (WebSearch) was available in this session either. Only WebFetch
and Bash were. Nothing below is guessed.

## Findings (all "not found / not checked")

| Item | Result |
|---|---|
| GBP rating, review count, review dates, velocity (3/6/12 months) | Not checked. Google Maps/Search is not reachable. |
| Review authenticity (reviewer history, clusters, owner replies) | Not checked |
| Service area, address type (office vs virtual/residential) | Not checked |
| Trustpilot | Blocked |
| Yell, Facebook, Tripadvisor, Bark, Checkatrade | Not attempted |
| Companies House (incorporation date vs "years trading" claim) | Blocked |
| NAP on site, schema, citations | Not checked (site blocked) |
| Instagram / Facebook / TikTok / LinkedIn followers, posting, engagement | Not attempted |

## To unblock

1. Allow these domains in the session's network settings: senturachauffeurs.co.uk,
   uk.trustpilot.com, find-and-update.company-information.service.gov.uk,
   www.yell.com, www.facebook.com, www.instagram.com, www.tiktok.com,
   www.linkedin.com, www.tripadvisor.co.uk, www.bark.com, www.checkatrade.com.
2. Provide a search tool, or the Google Maps place URL for Sentura. GBP review
   data is mostly JavaScript-rendered and may need DataForSEO output passed in.
3. Re-run the task.

Manual check the directors can do meanwhile: open Sentura's Google Maps listing,
sort reviews by Newest, and count reviews dated in the last 3, 6 and 12 months.
Then look at whether many reviews land on the same few days.
