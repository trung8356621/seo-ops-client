# omnichannel-client

Thin Laravel shell with embedded platform runtime (`app/Core`). Current source code is the final authority.

## Mandatory coding skill

For all coding, editing, debugging, implementation, and testing tasks, apply `.agents/skills/compact-coding/SKILL.md`.

## Owns / does not own

- Owns: bootstrap / env / public entry, root config, storage / app lifecycle, `App\Core\*` (addon discovery, registries,
  migration guards, SaveCoordinator JS), External Agent MCP + Manager API (`app/Api/ExternalAgent`,
  `routes/api-external-agent.php`, guide package `resources/external-agent/**`), Help seed (`resources/help-seed/**`).
- Does NOT own: business SEO, Content, Media, WordPress, Publishing, Site Sync, Prompts, Search Intelligence, Agent
  runtime, Keyword Foundation — see sibling `../addons/AGENTS.md`.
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

## Test policy (Owner decision, 2026-12-30)

- PostgreSQL is the default test database. Run MySQL only when compatibility between the two engines is itself in question; otherwise do not start it. Keep MySQL support and the existing MySQL tests.
- Run the focused tests for what the change affects, not the full regression after each fix.
- Work in this checkout. No clone, worktree, temporary source copy, Docker or new environment is required.
- Rules that protect production, data, permissions and secrets are unchanged. Commands and setup: `../AGENTS.md`.

## Local development & VPS-first workflow

- **VPS-first:** Read and edit code locally in this `client` checkout and sibling `../addons`; audit runtime and accept UI directly on the VPS (`https://seo-ops.duckdns.org`) via SSH (`ssh seo-ops`).
- **Deployment:** Prioritize `D:\Projects\seo-ops-sync` (read `D:\Projects\seo-ops-sync\README.md` first; never modify `seo-ops-sync` source) or follow `docs/operations/DEPLOYMENT.md` backup/rollback.
- **No local env setup:** Do not run `php artisan serve`, `php -S`, start Docker Desktop, or create new local test/demo environments.
- **Auth & smoke tests:** Use SSH and authenticated HTTP kernel smoke tests (`scripts/smoke_browser_check.php` pattern); never ask the owner to log in manually in a browser or create accounts/change passwords.
- Build frontend with the existing scripts when needed; do not claim browser verification from a build.
