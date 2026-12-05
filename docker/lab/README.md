# SEO-OPS Docker lab (PostgreSQL only)

Local lab for import/export rehearsals on PostgreSQL. Not a production deployment.

| Service | Image | Notes |
|---|---|---|
| `postgres` | `pgvector/pgvector:0.8.0-pg16` | No published port. One role + DB per connection, `PUBLIC` revoked, `vector` only in the semantic DB. |
| `app` | `seo-ops-lab-php:dev` (Dockerfile target `dev`) | PHP 8.3 FPM + pdo_pgsql. Code bind-mounted at `/srv/seo-ops-lab`. Vendor, storage and bootstrap cache live in volumes. The host `.env` is masked. |
| `web` | `nginx:1.27-alpine` | Published only on `127.0.0.1:${LAB_WEB_PORT}`. Serves `/storage/*` from the lab storage volume (read-only `app/public`), never from the host. |
| `worker` | same as app | `queue:work --queue=client-transfer --timeout=900 --tries=1`. |
| `semantic-api` | `seo-ops-lab-semantic:dev` (built from `../seo-ops-semantic`) | Own DB and role. `HF_HUB_OFFLINE=1` (the model loads from the cache only); `start` seeds the model cache volume read-only from `seo-ops-semantic_model_cache`. `SEMANTIC_ENABLED` / `SEMANTIC_TAGS_ENABLED` are on for the app; `semantic-api` is the only egress-allowlisted host. |

There is no scheduler service, and `schedule:*` is refused in lab mode anyway. Lab mode has three independent signals, so turning off one is not enough to disable it:

- `SEO_OPS_LAB_MODE=true`
- the app folder `/srv/seo-ops-lab`
- database names containing `_lab_`

## Commands (Git Bash)

```bash
docker/lab/scripts/lab.sh start           # generates env/lab.env (random local secrets), builds, loads PG baseline
docker/lab/scripts/lab.sh status|logs [svc]|stop
docker/lab/scripts/lab.sh reload            # rebuild Laravel/Filament caches + reload php-fpm: run after code/env changes
docker/lab/scripts/lab.sh artisan <cmd>    # e.g. seo-ops:transfer-verify <run> <zip>
docker/lab/scripts/lab.sh backup           # pg_dump of every lab DB + storage/app -> docker/lab/backups/<ts>/
docker/lab/scripts/lab.sh migrate          # backup, then seo-ops:pg-migrate --pretend (MySQL-only scan), then apply
docker/lab/scripts/lab.sh restore <dir> --yes
docker/lab/scripts/lab.sh reset --yes      # deletes this compose project's volumes only
docker/lab/scripts/pg-lane.sh              # real-PostgreSQL PHPUnit lane (group pgsql), throwaway containers
```

## Schema

PostgreSQL starts from `database/pg-baseline/*.sql` and does not replay the MySQL migration chain. `php artisan seo-ops:pg-baseline-load` loads a baseline in one transaction; it refuses non-pgsql connections and non-empty databases.

To regenerate the baselines: build a throwaway MySQL from migrations, then run `scripts/maintenance/pg-baseline/generate_pg_baseline.py` (usage is in the file header).

## Migrations after the baseline

`php artisan seo-ops:pg-migrate` runs the migrations newer than the baseline on every connection (core + addon connections; plain `migrate` only covers core). `--status` lists pending ones; `--pretend` renders their SQL and scans it for MySQL-only constructs. A connection is not migrated when the scan finds one, or when the dry run did not render every pending migration (fail closed). Use `lab.sh migrate`, which takes a backup first.

Limitation: migrations that branch on schema introspection (`if (! hasTable(...))`) render only the introspection query under `--pretend`, so their DDL is not scanned. Their DDL comes from the Schema builder (driver grammar), which is portable; raw `DB::statement` SQL inside such a branch is not covered by the scan.

## Smoke tools (lab only)

All refuse to run outside the lab folder or as root, and never print passwords, cookies or tokens.
Run them as the web user, e.g. `docker exec -u www-data -w /srv/seo-ops-lab seo-ops-lab-app-1 php scripts/dev/lab-smoke-http.php <email> <path>`
(root-owned cache files make php-fpm fail with HTTP 500).

- `scripts/dev/lab-app-init.php`: installer steps 5/5b/6 (service catalog, service DB handoff, system user, core settings) for a baseline-loaded lab. `lab.sh start` runs it.
- `scripts/dev/lab-smoke-admin.php`: `lab-smoke@seo-ops.lab` (owner of an empty account, admin panel) and `lab-smoke-manager@seo-ops.lab` (staff with the SEO `manager` role under the imported owner with the most sites). Password: `LAB_SMOKE_ADMIN_PASSWORD` in `env/lab.env`.
- `scripts/dev/lab-smoke-http.php <email> <path>`: one GET through the HTTP kernel as a smoke account (status, final path, time, queries, first exception).
- `scripts/dev/lab-smoke-api.php <page> <METHOD> <uri> [json]`: JSON API call with browser-equivalent CSRF.
- `scripts/dev/lab-smoke-editor-save.php <article>`: editor session, explicit save with a marker, verify, restore the original HTML, close.
- `scripts/dev/lab-isolation-check.php`: lab mode, lab-only DB targets, egress blocked (imported WordPress host, AI provider), queue allowlist, mail log-only.

## Public hostname via a host-run Cloudflare Tunnel (current setup)

Used when `cloudflared` runs on the Windows host (service) with origin `http://127.0.0.1:8090`.

1. The tunnel's public hostname must be covered by a Cloudflare Access application (allowlist). Keep that tunnel to this one hostname: on the host it can reach every loopback port, including other projects.
2. Copy `env/public.env.example` to `env/public.env` (gitignored) and set `LAB_PUBLIC_URL=https://<lab hostname>`.
3. Restart app and worker: `scripts/lab.sh` adds `docker-compose.public.yml` automatically while `env/public.env` exists (`lab.sh start`, or `docker compose ... -f docker-compose.public.yml --env-file env/public.env up -d app worker`), then `scripts/lab.sh reload`.

The overlay sets `APP_URL` to the public URL (forced HTTPS URLs, redirects, Livewire, assets, `/storage`), Secure session cookies, `TRUSTED_PROXIES` limited to the Docker private ranges, and keeps self-registration off. nginx passes `HTTPS=on` to PHP when `X-Forwarded-Proto: https` arrives (otherwise `EnsureCanonicalHttps`, which runs before `TrustProxies`, redirects every page to itself). With the overlay up, plain `http://127.0.0.1:8090` pages redirect to the public hostname. To stop exposure: remove `env/public.env`, restart app and worker, and stop the tunnel.

Performance: the code is a Windows bind mount. `php/lab.ini` turns off opcache timestamp checks and `lab.sh reload` caches config/routes/events/views/Filament components; **run `scripts/lab.sh reload` after any code or env change**, or the old code keeps being served.

## Cloudflare Tunnel in Docker (alternative, lab only)

`docker-compose.tunnel.yml` adds a `cloudflared` container on its own `edge` network, which it shares only with `web`. It cannot reach postgres, php-fpm, the worker or semantic-api, and nothing new is published on the host.

Before starting it:

1. Create a tunnel for the lab only in Cloudflare Zero Trust. Route its public hostname to `http://web:80`. Never reuse a production tunnel or hostname.
2. Create a Cloudflare Access application for that hostname with an allowlist policy: named emails or the team's IdP group. This is mandatory: the lab holds a copy of real data (self-registration is off in lab mode, see `config/seo-ops-lab.php`).
3. Copy `env/tunnel.env.example` to `env/tunnel.env` (gitignored). Set a pinned `CLOUDFLARED_IMAGE`, `LAB_TUNNEL_TOKEN` and `LAB_PUBLIC_URL` (https).
4. Run `php scripts/dev/lab-isolation-check.php` in the app container as `www-data`. It must print only PASS lines.

Then start the overlay:

```bash
docker compose --project-directory . -f docker-compose.yml -f docker-compose.tunnel.yml   --env-file env/lab.env --env-file env/tunnel.env up -d --wait
```

`LAB_PUBLIC_URL` (https) turns on `app.force_https`, so `http://127.0.0.1:8090` redirects to the public hostname while the overlay is up. To stop exposure, start without the overlay again (`lab.sh start`).

## Real package import (Checkpoint F)

1. Make a sanitized copy. The original is never modified:
   ```bash
   python -I scripts/maintenance/client-transfer/sanitize_package.py <original.zip> <lab-copy.zip> --report <report.json>
   ```
2. Upload the copy through the lab UI (Import), so it goes through the queue and the worker.
3. Verify:
   ```bash
   lab.sh artisan seo-ops:transfer-verify <run_id> <path-in-container> --json=storage/app/verify.json
   ```

## Templates

- `docker-compose.yml` + `env/lab.env.example`: the dev/test lab.
- `docker-compose.prod.yml` + `env/prod.env.example`: a prod-oriented rehearsal. It uses the baked image (target `prod`) and has no bind mounts. Lab mode stays on.
