# omnichannel-client

Thin Laravel shell with embedded platform runtime (`app/Core`). Current source code is the final authority.

## Mandatory coding skill

For all coding, editing, debugging, implementation, and testing tasks, apply `.agents/skills/compact-coding/SKILL.md`.

## Owns / does not own

- Owns: bootstrap / env / public entry, root config, storage / app lifecycle, `App\Core\*` (addon discovery, registries,
  migration guards, SaveCoordinator JS), External Agent MCP + Manager API (`app/Api/ExternalAgent`,
  `routes/api-external-agent.php`, guide package `resources/external-agent/**`), Help seed (`resources/help-seed/**`).
- Does NOT own: business SEO, Content, Media, WordPress, Publishing, Site Sync, Prompts, Search Intelligence, Agent
  runtime, Keyword Foundation — see sibling `omnichannel-addons/AGENTS.md`.
- The server-side chat runtime was retired (D-45); conversations run in the Native Manager Desktop (`desktop-agent`
  repo). The in-repo `desktop-agent/` folder is a stale copy, not the Desktop source.

Editor widget locks: all registered Editor widgets locked except `seo`. See `addons/content/editor-widget-locks.json`,
`npm run check:editor-widget-locks`, `npm run widget-lock -- status`.

## Production facts

- Native VPS (systemd, nginx, php8.3-fpm, PostgreSQL 16 + pgvector SSOT since 2026-12-06, redis). No Docker, MySQL or
  aaPanel in production; `docker/lab` is a local PostgreSQL import lab only. Connection key `mysql` is a historical name.
- No separate test environment (D-74): deploy to the native VPS and accept live; Edit Article and Content Project must
  keep working. File-copy deploy with backup and rollback: `docs/operations/DEPLOYMENT.md`.

## Docs

- Index: `docs/README.md`. Keep repo docs short and current; fix a doc when it conflicts with source.
- Reports, audits, plans, deploy reports and evidence go to `D:\AI-Workspace\docs\seo-ops\`, never into this repo.
- Docs updates are manual / on request (optional skill `.agents/skills/docs-update-on-xong/SKILL.md`).

## Test / tool / debug artifact placement

- Repository root holds entry/config files only: no temporary tests, probes, debug/repair scripts, reports, logs or dumps.
- App tests: `tests/Unit`, `tests/Feature`; addon tests in the addon's `tests/`; fixtures in `tests/Fixtures`.
- Reusable dev tools: `scripts/dev/`; repeatable maintenance: `scripts/maintenance/`. Generated output goes to an ignored
  temp directory. Delete one-off probes before finishing.

## Local development

- App: `http://seo-ops.test/` (Article Editor `http://seo-ops.test/seo/articles/{id}/edit?site_id={site_id}`).
- Do not run `php artisan serve`, start another dev/Vite server, or change `APP_URL` / vhosts to make testing work.
  Do not restart existing web server processes without approval.
- Build frontend with the existing scripts when needed; do not claim browser verification from a build. Browser E2E
  only when requested; the user does manual UI testing. If login is required and no session exists, report it — do not
  change auth configuration or create accounts.
