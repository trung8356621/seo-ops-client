# omnichannel-client

Laravel 12 application shell of **SEO-OPS** with the embedded `App\Core` platform runtime. It hosts the web app,
authentication, the External Agent MCP + Native Manager API, and loads the business addons from `omnichannel-addons`.

## Role in SEO-OPS

| Repo | Role |
| --- | --- |
| `omnichannel-client` | Laravel 12 application shell + `App\Core` runtime, External Agent MCP / Manager API |
| `omnichannel-addons` | Business addons (SEO, Content, Content Projects, Keyword Foundation, …) |
| `desktop-agent` | Native Manager Desktop (Electron) — native AI providers, Keyword Foundation Survey |
| `seo-ops-semantic` | Python semantic engine — embeddings, keyword grouping |

PostgreSQL is the only source of truth; the Desktop keeps research data locally until it is synced.

## Requirements

PHP 8.2+ (production 8.3), Composer, Node 20+, PostgreSQL 16 + pgvector, Redis.

## Local setup

```bash
composer install
# junction/symlink addons -> ../omnichannel-addons (gitignored)
npm install && npm run build      # rebuild when Vite entries change
```

Local app: `http://seo-ops.test/` (managed outside the agent; do not start `php artisan serve` or another server).

## Tests

```bash
php vendor/bin/phpunit --filter <TestName>    # client + addon tests (phpunit.xml lists addon test folders)
php scripts/check-docs-links.php              # Markdown link check
```

See [docs/operations/TESTING.md](docs/operations/TESTING.md).

## Production

Native VPS (systemd, nginx, php8.3-fpm, PostgreSQL 16, Redis) — no Docker, MySQL or aaPanel.
App `/www/wwwroot/seo-ops-client`, addons `/www/wwwroot/seo-ops-addons`; file-copy deploy with backup and rollback:
[docs/operations/DEPLOYMENT.md](docs/operations/DEPLOYMENT.md). No separate test environment (D-74).

## Structure

`app/Core` platform runtime · `app/Api/ExternalAgent` MCP + Manager API · `routes/` · `resources/external-agent` guide
package · `resources/help-seed` Help · `database/migrations` core schema · `scripts/` ops and dev tools.

## Documentation

[docs/README.md](docs/README.md) (index) · [AGENTS.md](AGENTS.md) (rules for AI agents) ·
[docs/architecture/AI_EXECUTION_ROUTING.md](docs/architecture/AI_EXECUTION_ROUTING.md).
