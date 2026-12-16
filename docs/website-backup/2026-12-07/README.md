# Live website backup — 7 Dec 2026

What visitors see on https://centralexecutivetransfers.co.uk, downloaded read-only (public pages
only; nothing on the site was touched): all 32 pages in the sitemap plus the homepage, with
their images, CSS, JS, favicon and manifest. Links are rewritten so it opens offline: open
`centralexecutivetransfers.co.uk/index.html` in a browser.

This is a copy of the PAGES (the rendered HTML), not the server: it does not contain the
Laravel source files, routes, .env, database or email. For a full restore, the host's own
backup (cPanel → Backup / JetBackup) is still needed.

The booking form inside the pages loads from the Command Centre (staging), so it only works online.
