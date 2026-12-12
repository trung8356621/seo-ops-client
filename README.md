# omnichannel-client

Thin Laravel 12 application shell with embedded `App\Core` platform runtime. Business addons come from the path package
`../omnichannel-addons` (junction `addons/` → `../omnichannel-addons`, gitignored).

Related repos: `omnichannel-addons` (business addons), `desktop-agent` (Native Manager Desktop), `seo-ops-semantic`
(Python semantic engine), `wp-seo-ai` (WordPress bridge).

## Production

Native VPS (systemd, nginx, php8.3-fpm, PostgreSQL 16 + pgvector, redis) — no Docker, no MySQL, no aaPanel.
App `/www/wwwroot/seo-ops-client`, addons `/www/wwwroot/seo-ops-addons`; deployed by file copy with backup.
Deploy / rollback: [`docs/operations/DEPLOYMENT.md`](docs/operations/DEPLOYMENT.md).

## Local

`composer install`, create the `addons` junction, `npm run build` when Vite entries change. The local app is
`http://seo-ops.test/` (managed outside the agent: do not start `php artisan serve` or another dev server).
Tests: `php vendor/bin/phpunit --filter <Test>` (see [`docs/operations/TESTING.md`](docs/operations/TESTING.md)).

## Docs

Index: [`docs/README.md`](docs/README.md). AI execution: [`docs/architecture/AI_EXECUTION_ROUTING.md`](docs/architecture/AI_EXECUTION_ROUTING.md).
