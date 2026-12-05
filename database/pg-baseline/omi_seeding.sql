-- SEO-OPS PostgreSQL baseline for connection [omi_seeding]
-- Generated from a MySQL schema built by the project's migrations (not production).
-- Regenerate: scripts/maintenance/pg-baseline/generate_pg_baseline.py. Do not hand-edit.
-- note: seed rows: seeding_comment_generate_log_meta = 1
-- note: seed rows: seeding_comment_prompt_settings = 1
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;

CREATE OR REPLACE FUNCTION seo_phrase_key(p text) RETURNS text
    LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
    AS $$ SELECT regexp_replace(normalize(lower(p), NFD), '[̀-ͯ]', '', 'g') $$;

CREATE TABLE "migrations" (
    "id" serial NOT NULL,
    "migration" varchar(255) NOT NULL,
    "batch" integer NOT NULL
);
CREATE TABLE "seeding_comment_generate_log_meta" (
    "id" bigserial NOT NULL,
    "next_sequence" bigint DEFAULT 0 NOT NULL
);
CREATE TABLE "seeding_comment_generate_logs" (
    "slot" smallint NOT NULL,
    "sequence" bigint NOT NULL,
    "topic_id" bigint,
    "social" varchar(64),
    "quantity" smallint DEFAULT 1 NOT NULL,
    "mcp_context" text NOT NULL,
    "final_prompt" text NOT NULL,
    "ai_output" text,
    "provider" varchar(128),
    "model" varchar(191),
    "status" varchar(32) NOT NULL,
    "error_message" text,
    "generated_at" timestamp(0) without time zone NOT NULL
);
CREATE TABLE "seeding_comment_prompt_settings" (
    "id" bigserial NOT NULL,
    "prompt_body" text NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seeding_link_assignments" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(64) NOT NULL,
    "owner_user_id" bigint NOT NULL,
    "title" varchar(255),
    "url" text NOT NULL,
    "target_per_day" integer DEFAULT 5 NOT NULL,
    "is_active" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seeding_reports" (
    "id" bigserial NOT NULL,
    "topic_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "user_display_name" varchar(191),
    "comment_text" text NOT NULL,
    "seed_link_id" varchar(64),
    "seed_url" text,
    "proof_path" varchar(512),
    "proof_mime" varchar(128),
    "proof_meta" json,
    "reported_at" timestamp(0) without time zone NOT NULL,
    "approved_at" timestamp(0) without time zone,
    "approved_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seeding_social_accounts" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(64) NOT NULL,
    "site_id" bigint,
    "domain" varchar(255) NOT NULL,
    "platform" varchar(32) NOT NULL,
    "label" varchar(255),
    "username_encrypted" text,
    "password_encrypted" text,
    "status" varchar(16) DEFAULT 'active' NOT NULL,
    "meta_json" json,
    "created_by" bigint,
    "updated_by" bigint,
    "credential_updated_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seeding_topics" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(64) NOT NULL,
    "share_idempotency_key" varchar(128),
    "created_by" bigint NOT NULL,
    "created_by_display_name" varchar(191),
    "title" varchar(255),
    "full_text" text NOT NULL,
    "source_html" text,
    "social_url" text,
    "social_platform" varchar(32),
    "links_json" json,
    "status" varchar(16) DEFAULT 'shared' NOT NULL,
    "source_type" varchar(32) DEFAULT 'manual' NOT NULL,
    "max_comments_target" integer DEFAULT 20 NOT NULL,
    "member_count_at_share" integer DEFAULT 1 NOT NULL,
    "required_comments_per_user" integer DEFAULT 1 NOT NULL,
    "completed_comments" integer DEFAULT 0 NOT NULL,
    "shared_at" timestamp(0) without time zone,
    "archived_at" timestamp(0) without time zone,
    "paused_at" timestamp(0) without time zone,
    "cancelled_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "website_share_jobs" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(64) NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "index_generation" varchar(64) NOT NULL,
    "source_type" varchar(32) DEFAULT 'seo_index' NOT NULL,
    "status" varchar(32) DEFAULT 'scheduled' NOT NULL,
    "title" varchar(512),
    "article_url" text,
    "domain" varchar(255),
    "thumbnail_url" text,
    "indexed_at" timestamp(0) without time zone,
    "eligible_at" timestamp(0) without time zone,
    "share_content" text,
    "content_generated_at" timestamp(0) without time zone,
    "cancelled_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "website_share_reports" (
    "id" bigserial NOT NULL,
    "job_id" bigint NOT NULL,
    "target_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "user_display_name" varchar(191),
    "social" varchar(32) NOT NULL,
    "share_text" text,
    "proof_path" varchar(512),
    "proof_mime" varchar(128),
    "proof_meta" json,
    "reported_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "website_share_targets" (
    "id" bigserial NOT NULL,
    "job_id" bigint NOT NULL,
    "social" varchar(32) NOT NULL,
    "target_count" integer DEFAULT 1 NOT NULL,
    "completed_count" integer DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "share_content" text,
    "content_generated_at" timestamp(0) without time zone
);

INSERT INTO "seeding_comment_generate_log_meta" ("id", "next_sequence") VALUES (1, 0);
INSERT INTO "seeding_comment_prompt_settings" ("id", "prompt_body", "created_at", "updated_at") VALUES (1, 'You generate short, natural Vietnamese social comments based only on the supplied text context.

Requirements:
- Write in Vietnamese.
- Match the supplied context.
- Adapt naturally to the supplied social platform.
- Do not invent unsupported facts.
- Use varied wording and sentence structure.
- Avoid obvious repeated patterns.
- Avoid sounding like spam or forced advertising.
- Keep each comment concise.
- Each comment must be under 300 words.

{{mcp_context}}', '2026-12-02 20:52:32.000000', '2026-12-02 20:52:32.000000');

ALTER TABLE "migrations" ADD PRIMARY KEY ("id");
ALTER TABLE "seeding_comment_generate_log_meta" ADD PRIMARY KEY ("id");
ALTER TABLE "seeding_comment_generate_logs" ADD PRIMARY KEY ("slot");
CREATE INDEX "seeding_comment_generate_logs_generated_at_index" ON "seeding_comment_generate_logs" ("generated_at");
CREATE INDEX "seeding_comment_generate_logs_sequence_index" ON "seeding_comment_generate_logs" ("sequence");
CREATE INDEX "seeding_comment_generate_logs_topic_id_index" ON "seeding_comment_generate_logs" ("topic_id");
ALTER TABLE "seeding_comment_prompt_settings" ADD PRIMARY KEY ("id");
ALTER TABLE "seeding_link_assignments" ADD PRIMARY KEY ("id");
CREATE INDEX "seeding_link_assign_owner_active_idx" ON "seeding_link_assignments" ("installation_id", "owner_user_id", "is_active");
CREATE INDEX "seeding_link_assignments_installation_id_index" ON "seeding_link_assignments" ("installation_id");
CREATE INDEX "seeding_link_assignments_is_active_index" ON "seeding_link_assignments" ("is_active");
CREATE INDEX "seeding_link_assignments_owner_user_id_index" ON "seeding_link_assignments" ("owner_user_id");
ALTER TABLE "seeding_reports" ADD PRIMARY KEY ("id");
CREATE INDEX "seeding_reports_approved_at_index" ON "seeding_reports" ("approved_at");
CREATE INDEX "seeding_reports_approved_by_index" ON "seeding_reports" ("approved_by");
CREATE INDEX "seeding_reports_reported_at_index" ON "seeding_reports" ("reported_at");
CREATE INDEX "seeding_reports_seed_link_id_index" ON "seeding_reports" ("seed_link_id");
CREATE INDEX "seeding_reports_topic_id_index" ON "seeding_reports" ("topic_id");
CREATE INDEX "seeding_reports_topic_id_user_id_index" ON "seeding_reports" ("topic_id", "user_id");
CREATE INDEX "seeding_reports_user_id_index" ON "seeding_reports" ("user_id");
CREATE INDEX "seeding_reports_user_id_seed_link_id_reported_at_index" ON "seeding_reports" ("user_id", "seed_link_id", "reported_at");
ALTER TABLE "seeding_social_accounts" ADD PRIMARY KEY ("id");
CREATE INDEX "seeding_social_accounts_installation_id_index" ON "seeding_social_accounts" ("installation_id");
CREATE INDEX "seeding_social_accounts_site_id_index" ON "seeding_social_accounts" ("site_id");
CREATE INDEX "seeding_social_accounts_status_index" ON "seeding_social_accounts" ("status");
CREATE INDEX "seeding_social_acct_inst_domain_idx" ON "seeding_social_accounts" ("installation_id", "domain");
CREATE INDEX "seeding_social_acct_inst_site_plat_idx" ON "seeding_social_accounts" ("installation_id", "site_id", "platform");
CREATE INDEX "seeding_social_acct_inst_status_idx" ON "seeding_social_accounts" ("installation_id", "status");
ALTER TABLE "seeding_topics" ADD PRIMARY KEY ("id");
CREATE INDEX "seeding_topics_archived_at_index" ON "seeding_topics" ("archived_at");
CREATE INDEX "seeding_topics_created_by_index" ON "seeding_topics" ("created_by");
CREATE UNIQUE INDEX "seeding_topics_install_share_idem_platform_uq" ON "seeding_topics" ("installation_id", "share_idempotency_key", "social_platform");
CREATE INDEX "seeding_topics_installation_id_index" ON "seeding_topics" ("installation_id");
CREATE INDEX "seeding_topics_installation_id_status_shared_at_index" ON "seeding_topics" ("installation_id", "status", "shared_at");
CREATE INDEX "seeding_topics_shared_at_index" ON "seeding_topics" ("shared_at");
CREATE INDEX "seeding_topics_source_type_index" ON "seeding_topics" ("source_type");
CREATE INDEX "seeding_topics_status_index" ON "seeding_topics" ("status");
ALTER TABLE "website_share_jobs" ADD PRIMARY KEY ("id");
CREATE INDEX "website_share_jobs_article_id_index" ON "website_share_jobs" ("article_id");
CREATE INDEX "website_share_jobs_eligible_at_index" ON "website_share_jobs" ("eligible_at");
CREATE INDEX "website_share_jobs_index_generation_index" ON "website_share_jobs" ("index_generation");
CREATE INDEX "website_share_jobs_indexed_at_index" ON "website_share_jobs" ("indexed_at");
CREATE INDEX "website_share_jobs_installation_id_index" ON "website_share_jobs" ("installation_id");
CREATE INDEX "website_share_jobs_site_id_index" ON "website_share_jobs" ("site_id");
CREATE INDEX "website_share_jobs_status_index" ON "website_share_jobs" ("status");
CREATE UNIQUE INDEX "wsj_install_article_gen_uq" ON "website_share_jobs" ("installation_id", "article_id", "index_generation");
CREATE INDEX "wsj_install_status_eligible_idx" ON "website_share_jobs" ("installation_id", "status", "eligible_at");
ALTER TABLE "website_share_reports" ADD PRIMARY KEY ("id");
CREATE INDEX "website_share_reports_job_id_index" ON "website_share_reports" ("job_id");
CREATE INDEX "website_share_reports_job_id_user_id_social_index" ON "website_share_reports" ("job_id", "user_id", "social");
CREATE INDEX "website_share_reports_reported_at_index" ON "website_share_reports" ("reported_at");
CREATE INDEX "website_share_reports_social_index" ON "website_share_reports" ("social");
CREATE INDEX "website_share_reports_target_id_index" ON "website_share_reports" ("target_id");
CREATE INDEX "website_share_reports_user_id_index" ON "website_share_reports" ("user_id");
ALTER TABLE "website_share_targets" ADD PRIMARY KEY ("id");
CREATE INDEX "website_share_targets_job_id_index" ON "website_share_targets" ("job_id");
CREATE INDEX "website_share_targets_social_index" ON "website_share_targets" ("social");
CREATE UNIQUE INDEX "wst_job_social_uq" ON "website_share_targets" ("job_id", "social");


INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_09_100000_create_seeding_topics_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_09_100100_create_seeding_reports_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_12_100000_add_v2_execution_fields_to_seeding_topics', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_12_100100_create_website_share_jobs_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_14_100000_create_seeding_comment_prompt_and_history_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_151000_add_share_idempotency_key_to_seeding_topics', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_24_120000_create_seeding_link_assignments_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_25_100000_add_approval_to_seeding_reports', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_25_110000_create_seeding_social_accounts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_25_130000_add_content_to_website_share_targets', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_26_170100_normalize_seeding_v1_source_type_to_other', 1);

SELECT setval(pg_get_serial_sequence('"migrations"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "migrations"), 0), 1), (SELECT MAX("id") FROM "migrations") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seeding_comment_generate_log_meta"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seeding_comment_generate_log_meta"), 0), 1), (SELECT MAX("id") FROM "seeding_comment_generate_log_meta") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seeding_comment_prompt_settings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seeding_comment_prompt_settings"), 0), 1), (SELECT MAX("id") FROM "seeding_comment_prompt_settings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seeding_link_assignments"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seeding_link_assignments"), 0), 1), (SELECT MAX("id") FROM "seeding_link_assignments") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seeding_reports"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seeding_reports"), 0), 1), (SELECT MAX("id") FROM "seeding_reports") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seeding_social_accounts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seeding_social_accounts"), 0), 1), (SELECT MAX("id") FROM "seeding_social_accounts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seeding_topics"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seeding_topics"), 0), 1), (SELECT MAX("id") FROM "seeding_topics") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"website_share_jobs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "website_share_jobs"), 0), 1), (SELECT MAX("id") FROM "website_share_jobs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"website_share_reports"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "website_share_reports"), 0), 1), (SELECT MAX("id") FROM "website_share_reports") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"website_share_targets"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "website_share_targets"), 0), 1), (SELECT MAX("id") FROM "website_share_targets") IS NOT NULL);
