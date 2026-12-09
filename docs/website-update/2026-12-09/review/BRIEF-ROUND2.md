# Round 2 brief (read BRIEF.md first, then this)

The directors looked at version 4 and said: some places are not readable, fonts must match
and the look must stay premium (dark, gold #FBBA2A, white; Sora headings, Inter body), the
homepage text sat against the screen edge (fixed), two "Ready..." blocks (fixed), gallery
looked broken (that was the preview missing Livewire/Alpine; fixed).

RENDER THE PAGES (don't judge from source alone):
  cd /home/user/cet-command-centre/docs/website-update/2026-12-09
  python3 tools/preview.py /tmp/<your-name>-preview      # builds new + live pages, assets, Livewire
  (cd /tmp/<your-name>-preview && python3 -m http.server <free port 82xx> &)
  Playwright: require('playwright'); chromium.launch(); viewports 390x844 and 1366x900.
  Block network to staging.* and googletagmanager. Pages: <page>.html (new), live-<page>.html (live), home.html = homepage.
  The green bar at the top (#cet-preview-bar) is preview-only: remove it before judging.

Write findings to review/round2-<your-agent-name>.md: numbered, BLOCKER/SHOULD/NICE, page,
what's wrong (screenshot path if useful, save shots in review/shots2/), and the exact fix
(CSS rule or HTML replacement). Fixes must keep the live design and short copy. Do not edit
updated/ yourself. If a problem is also on the live page, say so (we still fix it).
