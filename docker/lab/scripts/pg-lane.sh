#!/usr/bin/env bash
# Runs the real-PostgreSQL PHPUnit lane (group "pgsql") in throwaway containers.
set -euo pipefail
export MSYS_NO_PATHCONV=1   # Git Bash: keep container paths like /srv/... untouched
HERE="$(cd "$(dirname "$0")/.." && (pwd -W 2>/dev/null || pwd))"   # Windows path under Git Bash
C=(docker compose --project-directory "$HERE" -f "$HERE/docker-compose.pglane.yml")
trap '"${C[@]}" down -v --remove-orphans >/dev/null 2>&1 || true' EXIT

docker image inspect seo-ops-lab-php:dev >/dev/null 2>&1 || docker compose --project-directory "$HERE" -f "$HERE/docker-compose.yml" --env-file "$HERE/env/lab.env.example" build app
"${C[@]}" up -d --wait pg
"${C[@]}" exec -T pg psql -U lane -d lane_core_test -v ON_ERROR_STOP=1 -c "CREATE DATABASE lane_seo_test" >/dev/null
"${C[@]}" run --rm -T runner sh -ec '
  mkdir -p storage/framework/views storage/framework/cache storage/framework/sessions storage/logs storage/app/public
  test -f vendor/composer/installed.json && php artisan package:discover -q || composer install --no-interaction --prefer-dist
  psql -h pg -U lane -d lane_core_test -v ON_ERROR_STOP=1 -q -o /dev/null -f database/pg-baseline/mysql.sql
  psql -h pg -U lane -d lane_seo_test  -v ON_ERROR_STOP=1 -q -o /dev/null -f database/pg-baseline/omi_seo_ai.sql
  php vendor/bin/phpunit --group pgsql --display-skipped "$@"
' sh "$@"
