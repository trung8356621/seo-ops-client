#!/usr/bin/env bash
# Idempotent: ensure native Ubuntu /etc/cron.d/seo-ops has a dedicated seo-content-run worker.
# Safe for fresh install and post-deploy. Does not touch Publishing Queue workers.
set -euo pipefail

CRON_FILE="${SEO_OPS_CRON_PATH:-/etc/cron.d/seo-ops}"
APP_ROOT="${SEO_OPS_APP_ROOT:-/www/wwwroot/seo-ops-client}"
PHP_BIN="${SEO_OPS_PHP_BIN:-/usr/bin/php}"
LOCK_FILE="${SEO_OPS_CONTENT_RUN_LOCK:-/tmp/seo-ops-content-run.lock}"
LOG_REL="${SEO_OPS_CONTENT_RUN_LOG:-storage/logs/content-run-queue-cron.log}"
RUN_QUEUE="${CONTENT_PROJECT_RUN_QUEUE:-seo-content-run}"

LINE="* * * * * www-data cd ${APP_ROOT} && /usr/bin/flock -n ${LOCK_FILE} ${PHP_BIN} artisan queue:work --queue=${RUN_QUEUE} --stop-when-empty --max-jobs=1 --max-time=920 --timeout=900 --memory=512 --tries=1 --sleep=1 >> ${LOG_REL} 2>&1"

if [[ ! -f "${CRON_FILE}" ]]; then
  echo "ERROR: cron file missing: ${CRON_FILE}" >&2
  echo "Create the base seo-ops cron (scheduler + shared workers) before running this script." >&2
  exit 1
fi

# Fail closed if run queue is mixed into a multi-queue --queue= list.
while IFS= read -r qline; do
  [[ -z "${qline}" ]] && continue
  if echo "${qline}" | grep -Eq -- "--queue=[^[:space:]]*,"; then
    if echo "${qline}" | grep -Fq -- "${RUN_QUEUE}"; then
      echo "ERROR: ${RUN_QUEUE} appears in a multi-queue worker line in ${CRON_FILE}" >&2
      echo "Remove it from shared workers; dedicated consumer must be sole --queue=${RUN_QUEUE}." >&2
      exit 2
    fi
  fi
done < <(grep -E 'queue:work' "${CRON_FILE}" || true)

if grep -Eq -- "queue:work.*--queue=${RUN_QUEUE}([[:space:]]|$)" "${CRON_FILE}"; then
  echo "OK dedicated consumer already present for ${RUN_QUEUE} in ${CRON_FILE}"
else
  cp -a "${CRON_FILE}" "${CRON_FILE}.bak.$(date +%Y%m%d%H%M%S)"
  {
    echo ""
    echo "# Dedicated Content Project generation worker (${RUN_QUEUE} only)."
    echo "# Managed by scripts/ops/ensure-seo-content-run-cron.sh — do not merge into shared workers."
    echo "${LINE}"
  } >> "${CRON_FILE}"
  echo "APPENDED dedicated ${RUN_QUEUE} worker to ${CRON_FILE}"
fi

mkdir -p "${APP_ROOT}/storage/logs"
touch "${APP_ROOT}/${LOG_REL}"
chown www-data:www-data "${APP_ROOT}/${LOG_REL}" 2>/dev/null || true

if [[ -x "${PHP_BIN}" ]]; then
  (cd "${APP_ROOT}" && "${PHP_BIN}" artisan seo:queue-runtime-check --cron="${CRON_FILE}")
fi
