#!/usr/bin/env bash
# Runs the real-MySQL PHPUnit lane (group "mysql-lane") in throwaway containers.
# Pair with scripts/pg-lane.sh: both lanes share the parity cases in tests/Support.
set -euo pipefail
export MSYS_NO_PATHCONV=1   # Git Bash: keep container paths like /srv/... untouched
HERE="$(cd "$(dirname "$0")/.." && (pwd -W 2>/dev/null || pwd))"   # Windows path under Git Bash
C=(docker compose --project-directory "$HERE" -f "$HERE/docker-compose.mysqllane.yml")
trap '"${C[@]}" down -v --remove-orphans >/dev/null 2>&1 || true' EXIT

docker image inspect seo-ops-lab-php:dev >/dev/null 2>&1 || docker compose --project-directory "$HERE" -f "$HERE/docker-compose.yml" --env-file "$HERE/env/lab.env.example" build app
"${C[@]}" up -d --wait mysql
"${C[@]}" exec -T mysql mysql -uroot -plane_throwaway -e "CREATE DATABASE lane_seo_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" 2>/dev/null
"${C[@]}" run --rm -T runner sh -ec '
  php -m | grep -qi pdo_mysql || docker-php-ext-install pdo_mysql >/dev/null 2>&1
  mkdir -p storage/framework/views storage/framework/cache storage/framework/sessions storage/logs storage/app/public
  test -f vendor/composer/installed.json && php artisan package:discover -q || composer install --no-interaction --prefer-dist
  php vendor/bin/phpunit --group mysql-lane --display-skipped "$@"
' sh "$@"
