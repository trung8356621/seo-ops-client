#!/usr/bin/env bash
# SEO-OPS Docker lab control. Usage: scripts/lab.sh <start|stop|reload|reset|logs|backup|restore|migrate|artisan|status> [args]
# Only touches the compose project named in env/lab.env (must start with "seo-ops-lab").
set -euo pipefail
export MSYS_NO_PATHCONV=1   # Git Bash: keep container paths like /srv/... untouched
HERE="$(cd "$(dirname "$0")/.." && (pwd -W 2>/dev/null || pwd))"   # Windows path under Git Bash
ENV_FILE="${LAB_ENV_FILE:-$HERE/env/lab.env}"
COMPOSE=(docker compose --project-directory "$HERE" -f "$HERE/docker-compose.yml" --env-file "$ENV_FILE")
# Public hostname via a host-run Cloudflare Tunnel: opt in by creating env/public.env.
PUBLIC_ENV_FILE="${LAB_PUBLIC_ENV_FILE:-$HERE/env/public.env}"
if [[ -f "$PUBLIC_ENV_FILE" ]]; then
  COMPOSE=(docker compose --project-directory "$HERE" -f "$HERE/docker-compose.yml" -f "$HERE/docker-compose.public.yml" --env-file "$ENV_FILE" --env-file "$PUBLIC_ENV_FILE")
fi

rand() { python -c "import secrets;print(secrets.token_urlsafe(${1:-24}))"; }

ensure_env() {
  if [[ ! -f "$ENV_FILE" ]]; then
    echo "Generating $ENV_FILE with random local-only secrets (git-ignored)."
    local key; key="base64:$(python -c 'import secrets,base64;print(base64.b64encode(secrets.token_bytes(32)).decode())')"
    sed -e "s|^APP_KEY=.*|APP_KEY=$key|" "$HERE/env/lab.env.example" > "$ENV_FILE.tmp"
    while grep -q '__generated__' "$ENV_FILE.tmp"; do
      sed -i "0,/__generated__/s//$(rand)/" "$ENV_FILE.tmp"
    done
    mv "$ENV_FILE.tmp" "$ENV_FILE"
  fi
  set -a; . "$ENV_FILE"; set +a
  [[ "${COMPOSE_PROJECT_NAME:-}" == seo-ops-lab* ]] || { echo "Refusing: COMPOSE_PROJECT_NAME must start with seo-ops-lab" >&2; exit 2; }
}

seed_models() {
  local vol="${COMPOSE_PROJECT_NAME}_lab_model_cache" src="${SEMANTIC_MODEL_SEED_DIR:-}"
  if docker run --rm -v "$vol:/to" --entrypoint sh seo-ops-semantic-semantic-api:latest -c 'test -n "$(ls -A /to 2>/dev/null)"'; then return; fi
  if [[ -n "$src" ]]; then
    docker run --rm --user root -v "$src:/from:ro" -v "$vol:/to" --entrypoint sh seo-ops-semantic-semantic-api:latest -c 'cp -a /from/. /to/ && chown -R 10001:10001 /to'
  elif docker volume inspect seo-ops-semantic_model_cache >/dev/null 2>&1; then
    echo "Copying model cache from seo-ops-semantic_model_cache (read-only) into $vol."
    docker run --rm --user root -v seo-ops-semantic_model_cache:/from:ro -v "$vol:/to" --entrypoint sh seo-ops-semantic-semantic-api:latest -c 'cp -a /from/. /to/ && chown -R 10001:10001 /to'
  else
    echo "WARN: no model cache to seed; semantic-api runs offline and embedding calls will fail." >&2
  fi
}

bootstrap_app() {
  "${COMPOSE[@]}" exec -T app sh -c 'mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs'
  "${COMPOSE[@]}" exec -T app sh -c 'test -f vendor/autoload.php && php artisan package:discover -q || composer install --no-interaction --prefer-dist'
  "${COMPOSE[@]}" exec -T app sh -c 'chown -R www-data:www-data storage bootstrap/cache'
  local tables
  tables=$("${COMPOSE[@]}" exec -T postgres psql -U postgres -d seo_ops_lab_seo -tAc "SELECT count(*) FROM information_schema.tables WHERE table_schema='public'")
  if [[ "$tables" == "0" ]]; then
    "${COMPOSE[@]}" exec -T app php artisan seo-ops:pg-baseline-load
    # Fresh databases hold no data yet: bring them to the current schema right away.
    "${COMPOSE[@]}" exec -T -u www-data app php artisan seo-ops:pg-migrate
  fi
  # Installer post-migration steps (service catalog, service DB handoff, system user/settings). Idempotent.
  "${COMPOSE[@]}" exec -T -u www-data app php scripts/dev/lab-app-init.php
  if [[ "$tables" != "0" ]]; then
    "${COMPOSE[@]}" exec -T -u www-data app php artisan seo-ops:pg-migrate --status || true
  fi
  warm_app
}

# Code is a Windows bind mount (9p, slow and latency-spiky): serve config/routes/events/views and
# Filament/icon discovery from bootstrap/cache (ext4 volume), then reload php-fpm, whose opcache
# does not re-check files (php/lab.ini). Run after every code or env change: scripts/lab.sh reload
warm_app() {
  local c
  for c in config:cache event:cache route:cache view:cache icons:cache filament:cache-components; do
    "${COMPOSE[@]}" exec -T -u www-data app php artisan "$c" >/dev/null || { echo "lab: php artisan $c failed" >&2; return 1; }
  done
  "${COMPOSE[@]}" exec -T app sh -c 'kill -USR2 1'   # php-fpm graceful reload: fresh opcache
  "${COMPOSE[@]}" exec -T -u www-data app php artisan queue:restart >/dev/null
  echo "lab: caches rebuilt, php-fpm reloaded, worker restart signalled"
}

backup_lab() {
  out="$HERE/backups/$(date +%Y%m%d-%H%M%S)"; mkdir -p "$out"
  for db in seo_ops_lab_core seo_ops_lab_seo seo_ops_lab_seeding seo_ops_lab_social seo_ops_lab_semantic; do
    "${COMPOSE[@]}" exec -T postgres pg_dump -U postgres -Fc "$db" > "$out/$db.dump"
  done
  "${COMPOSE[@]}" exec -T app tar -C /srv/seo-ops-lab -czf - storage/app > "$out/storage-app.tgz"
  echo "Backup written to $out"
}

cmd="${1:-}"; shift || true
case "$cmd" in
  start)
    ensure_env
    "${COMPOSE[@]}" build app semantic-api
    "${COMPOSE[@]}" up -d postgres
    seed_models
    "${COMPOSE[@]}" up -d app
    bootstrap_app
    "${COMPOSE[@]}" up -d --wait
    "${COMPOSE[@]}" ps
    echo "Lab web: http://127.0.0.1:${LAB_WEB_PORT:-8090}" ;;
  reload)  ensure_env; warm_app ;;
  stop)    ensure_env; "${COMPOSE[@]}" stop ;;
  status)  ensure_env; "${COMPOSE[@]}" ps ;;
  logs)    ensure_env; "${COMPOSE[@]}" logs --tail=200 "$@" ;;
  artisan) ensure_env; "${COMPOSE[@]}" exec app php artisan "$@" ;;
  reset)
    ensure_env
    [[ "${1:-}" == "--yes" ]] || { echo "This deletes ALL volumes of compose project ${COMPOSE_PROJECT_NAME} (lab data, storage). Re-run with --yes." >&2; exit 2; }
    "${COMPOSE[@]}" down -v --remove-orphans ;;
  backup)  ensure_env; backup_lab ;;
  migrate)
    # Post-baseline migrations on existing lab data: backup, dry run + MySQL-only scan, apply.
    ensure_env
    backup_lab
    "${COMPOSE[@]}" exec -T -u www-data app php artisan seo-ops:pg-migrate --pretend
    "${COMPOSE[@]}" exec -T -u www-data app php artisan seo-ops:pg-migrate
    warm_app ;;
  restore)
    ensure_env
    src="${1:?usage: restore <backup-dir> --yes}"; [[ "${2:-}" == "--yes" ]] || { echo "Restore overwrites lab databases and storage. Re-run with --yes." >&2; exit 2; }
    "${COMPOSE[@]}" stop worker
    for db in seo_ops_lab_core seo_ops_lab_seo seo_ops_lab_seeding seo_ops_lab_social seo_ops_lab_semantic; do
      [[ -f "$src/$db.dump" ]] || { echo "missing $src/$db.dump" >&2; exit 1; }
      "${COMPOSE[@]}" exec -T postgres pg_restore -U postgres --clean --if-exists --no-owner --single-transaction --role="$db" -d "$db" < "$src/$db.dump"
    done
    [[ -f "$src/storage-app.tgz" ]] && "${COMPOSE[@]}" exec -T app sh -c 'rm -rf storage/app && tar -C /srv/seo-ops-lab -xzf - && chown -R www-data:www-data storage' < "$src/storage-app.tgz"
    "${COMPOSE[@]}" start worker
    echo "Restored from $src" ;;
  *) echo "usage: $0 <start|stop|status|logs|artisan|reset --yes|backup|restore <dir> --yes>" >&2; exit 2 ;;
esac
