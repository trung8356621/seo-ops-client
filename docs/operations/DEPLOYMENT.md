# Deployment

> Status: Canonical  
> Owner: core ops  
> Last verified: 2026-12-12 (native VPS)

Production is a **native VPS** (Ubuntu 24.04, `seo-ops.duckdns.org` / 221.132.16.15): nginx, `php8.3-fpm`, PostgreSQL 16 +
pgvector (source of truth since 2026-12-06), redis, systemd. **No Docker, no MySQL, no aaPanel.** There is no separate
test environment (D-74): features are deployed to this host and accepted live; Edit Article and Content Project must keep
working.

| Item | Value |
| --- | --- |
| Client | `/www/wwwroot/seo-ops-client` (PHP user `www-data`) |
| Addons | `/www/wwwroot/seo-ops-addons` |
| Semantic engine | `semantic-api.service` + `semantic-worker.service`, `http://127.0.0.1:8088`, code `/www/seo-ops-semantic` |
| Scheduler + queue workers | `/etc/cron.d/seo-ops` (see [SCHEDULER_AND_WORKERS.md](SCHEDULER_AND_WORKERS.md)) |
| Logs | `storage/logs/web-app-*.log`, `journalctl -u semantic-api`, `/var/log/nginx/seo-ops.*.log`, `/var/log/postgresql/` |

## 1. Deploy (file copy)

1. Backup first in `/root/backups/<name>-<UTC ts>/`: `pg_dump -Fc` of the touched databases (`seo_ops_core`,
   `seo_ops_seo`, …) and a `tar` of every file that will be overwritten + the list of new files.
2. Check drift: the files on the host must match the commit you deploy from (md5, ignore CR).
3. Copy files from `git archive <commit>`; keep owner/mode of overwritten files, new files `www-data:www-data 644`;
   `php -l` each PHP file.
4. Migrations (if any): `php artisan migrate --force` (as `www-data`).
5. Caches: `php artisan optimize:clear && php artisan config:cache`; `php artisan queue:restart` when queued code changed
   (Site Sync, Content Project, automation); `systemctl reload php8.3-fpm`.
6. Frontend: `npm run build` locally when Vite entries changed, deploy `public/build`.
7. Semantic engine: copy files, import-check with `.venv/bin/python -c "import app.api.app"`, then
   `systemctl restart semantic-api` (a copied file is not live until restart) and check `/health/ready`.

## 2. Post-deploy checks

- `php artisan seo:queue-runtime-check` exits 0 (retry_after > job timeout, dedicated `seo-content-run` consumer).
  Repair: `sudo bash /www/wwwroot/seo-ops-client/scripts/ops/ensure-seo-content-run-cron.sh`.
- Edit Article opens (manager + staff); Content Project list/editorial open.
- Changed APIs answer 200; out-of-scope site → 403.
- No new ERROR/CRITICAL in `web-app-*.log`; `failed_jobs` unchanged.
- One Content Project generation smoke only when that path changed (dispatch ≠ consumed: check the job ran).

## 3. Rollback

Restore the code tarball from the backup folder (and delete new files), `systemctl reload php8.3-fpm`
(`restart semantic-api` for the engine). Roll back a migration only when its data may be lost; restore a database
with `pg_restore -d <db> --clean <dump>` only as last resort.

## 4. Queues (minimum)

| Queue | Worker | Why |
|-------|--------|-----|
| `automation-critical` / `automation-external` / `automation-policy` | automation | Rules / WP external nodes / CP policies |
| `seo-audit` | SEO maintenance (low concurrency) | `AuditLinkStatusJob` |
| `automation`, `seo`, `media_generation`, `default` | general | Automation nodes, Site Sync, SEO jobs, images, notifications |
| `seo-content-run` | **dedicated** | `RunContentProjectArticleJob` (`$timeout=900`, `$tries=1`); never on the general worker |

Do not put `seo-audit` or `automation-policy` on the worker that listens to `automation-external`.

Related: [SCHEDULER_AND_WORKERS.md](SCHEDULER_AND_WORKERS.md), [TROUBLESHOOTING.md](TROUBLESHOOTING.md),
[TESTING.md](TESTING.md), [../contracts/QUEUE_SCHEDULER_AND_IDEMPOTENCY.md](../contracts/QUEUE_SCHEDULER_AND_IDEMPOTENCY.md).
