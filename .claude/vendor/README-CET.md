# Third-party SEO agents (installed 6 Dec 2026 at the directors' request)

- `claude-seo/` = https://github.com/AgriciDaniel/claude-seo (MIT): helper scripts, schema and
  reference files for the 20 `seo-*` agents in `.claude/agents/` and the `seo*` skills in
  `.claude/skills/` (its `seo-audit` skill is installed as `seo-site-audit`, ours is kept).
  `${CLAUDE_PLUGIN_ROOT}` was rewritten to `.claude/vendor/claude-seo`.
  NOT installed: its hooks (they would intercept every Read/Write in this project).
  Runtime: `CLAUDE_PLUGIN_ROOT=$PWD/.claude/vendor/claude-seo .claude/vendor/claude-seo/scripts/claude-seo setup`.
  Its fetcher refuses a local HTTP proxy (cloud sessions), so agents fall back to WebFetch there.
- wshobson/agents (MIT) SEO plugins: seo-meta-optimizer, seo-keyword-strategist, seo-structure-architect,
  seo-snippet-hunter, seo-content-writer, seo-content-planner, seo-content-auditor, seo-authority-builder,
  seo-cannibalization-detector, seo-content-refresher (copied into `.claude/agents/`).

The live website (public_html) is still off-limits: these produce files for the directors to upload.
