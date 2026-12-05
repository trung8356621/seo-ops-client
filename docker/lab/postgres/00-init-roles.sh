#!/bin/bash
# First-boot only (docker-entrypoint-initdb.d). One role + one database per Laravel
# connection and one for Semantic; PUBLIC cannot connect anywhere, so each role sees
# only its own database. pgvector is enabled only in the Semantic database.
set -euo pipefail

create() { # role password database
  psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
    --set=role="$1" --set=pw="$2" --set=db="$3" <<'SQL'
SELECT format('CREATE ROLE %I LOGIN PASSWORD %L', :'role', :'pw') \gexec
SELECT format('CREATE DATABASE %I OWNER %I ENCODING ''UTF8'' TEMPLATE template0', :'db', :'role') \gexec
SELECT format('REVOKE ALL ON DATABASE %I FROM PUBLIC', :'db') \gexec
SQL
}

: "${LAB_CORE_DB_PASSWORD:?}" "${LAB_SEO_DB_PASSWORD:?}" "${LAB_SEEDING_DB_PASSWORD:?}" "${LAB_SOCIAL_DB_PASSWORD:?}" "${LAB_SEMANTIC_DB_PASSWORD:?}"

create seo_ops_lab_core     "$LAB_CORE_DB_PASSWORD"     seo_ops_lab_core
create seo_ops_lab_seo      "$LAB_SEO_DB_PASSWORD"      seo_ops_lab_seo
create seo_ops_lab_seeding  "$LAB_SEEDING_DB_PASSWORD"  seo_ops_lab_seeding
create seo_ops_lab_social   "$LAB_SOCIAL_DB_PASSWORD"   seo_ops_lab_social
create seo_ops_lab_semantic "$LAB_SEMANTIC_DB_PASSWORD" seo_ops_lab_semantic

for db in seo_ops_lab_core seo_ops_lab_seo seo_ops_lab_seeding seo_ops_lab_social seo_ops_lab_semantic; do
  psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$db" -c "REVOKE ALL ON SCHEMA public FROM PUBLIC; ALTER SCHEMA public OWNER TO ${db};"
done
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname seo_ops_lab_semantic -c "CREATE EXTENSION IF NOT EXISTS vector;"
