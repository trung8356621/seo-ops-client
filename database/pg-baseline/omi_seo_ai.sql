-- SEO-OPS PostgreSQL baseline for connection [omi_seo_ai]
-- Generated from a MySQL schema built by the project's migrations (not production).
-- Regenerate: scripts/maintenance/pg-baseline/generate_pg_baseline.py. Do not hand-edit.
-- note: keyword identity: keywords.keywords_phrase_unique -> UNIQUE (seo_phrase_key(phrase))
-- note: skipped FULLTEXT index seo_article_headings.seo_article_headings_heading_text_fulltext (no runtime caller requires it on PG; see PG audit P3)
-- note: prefix index seo_links.seo_links_site_id_url_index(url(255)) -> full column
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;

CREATE OR REPLACE FUNCTION seo_phrase_key(p text) RETURNS text
    LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
    AS $$ SELECT regexp_replace(normalize(lower(p), NFD), '[̀-ͯ]', '', 'g') $$;

CREATE TABLE "article_editor_sessions" (
    "id" char(36) NOT NULL,
    "article_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "site_id" bigint,
    "status" varchar(32) NOT NULL,
    "client_instance_id" char(36),
    "acquired_at" timestamp(0) without time zone NOT NULL,
    "heartbeat_at" timestamp(0) without time zone NOT NULL,
    "expires_at" timestamp(0) without time zone NOT NULL,
    "released_at" timestamp(0) without time zone,
    "revoked_at" timestamp(0) without time zone,
    "takeover_by_user_id" bigint,
    "user_agent" varchar(255),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "article_media_states" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "media_id" bigint,
    "role" varchar(32) DEFAULT 'featured' NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    "source" varchar(64),
    "status" varchar(16),
    "display_url" varchar(2048),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "article_meta" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "meta_key" varchar(191) NOT NULL,
    "meta_value" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "article_product_reviews" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "connection_id" bigint NOT NULL,
    "wp_post_id" bigint,
    "wp_comment_id" bigint,
    "author_name" varchar(191) NOT NULL,
    "author_email" varchar(191),
    "content" text NOT NULL,
    "rating" smallint,
    "review_date" timestamp(0) without time zone,
    "source" varchar(64) DEFAULT 'ai_generated' NOT NULL,
    "status" varchar(32) DEFAULT 'draft' NOT NULL,
    "publish_attempts" integer DEFAULT 0 NOT NULL,
    "retry_count" integer DEFAULT 0 NOT NULL,
    "last_error_code" varchar(64),
    "last_error_message" text,
    "content_hash" varchar(64) NOT NULL,
    "idempotency_key" varchar(128) NOT NULL,
    "generation_batch_id" varchar(64),
    "published_at" timestamp(0) without time zone,
    "synced_at" timestamp(0) without time zone,
    "scheduled_at" timestamp(0) without time zone,
    "publishing_started_at" timestamp(0) without time zone,
    "next_retry_at" timestamp(0) without time zone,
    "selected_delay_seconds" integer,
    "configured_max_delay_minutes" integer,
    "publish_execution_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "article_wp_content_cache" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "wp_post_id" bigint,
    "rendered_html" text NOT NULL,
    "raw_content_json" json,
    "wp_modified_gmt" varchar(32),
    "wp_content_hash" varchar(64),
    "wp_revision_id" bigint,
    "fetched_at" timestamp(0) without time zone NOT NULL,
    "expires_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "articles" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "site_id" bigint NOT NULL,
    "parent_id" bigint,
    "title" varchar(255) NOT NULL,
    "slug" varchar(255),
    "excerpt" text,
    "body" text,
    "editor_document" json,
    "editor_document_schema_version" integer DEFAULT 1 NOT NULL,
    "editor_document_hash" varchar(64),
    "editor_document_status" varchar(32),
    "editor_document_updated_at" timestamp(0) without time zone,
    "blocks" json,
    "language" varchar(16) DEFAULT 'vi' NOT NULL,
    "translation_group_id" bigint,
    "status" varchar(32) DEFAULT 'draft' NOT NULL,
    "reviewed_at" timestamp(0) without time zone,
    "review_status" varchar(32) DEFAULT 'draft' NOT NULL,
    "last_manual_saved_at" timestamp(0) without time zone,
    "last_ai_content_at" timestamp(0) without time zone,
    "document_version" bigint DEFAULT 1 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone
);
CREATE TABLE "client_transfer_ledger" (
    "id" bigserial NOT NULL,
    "run_id" varchar(64) NOT NULL,
    "dataset" varchar(64) NOT NULL,
    "source_ref" varchar(191) NOT NULL,
    "target_id" bigint,
    "created_at" timestamp(0) without time zone
);
CREATE TABLE "keyword_group_metric_snapshots" (
    "id" bigserial NOT NULL,
    "rank_group_id" bigint NOT NULL,
    "rank_group_item_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "metric_type" varchar(32) NOT NULL,
    "provider" varchar(64),
    "source" varchar(64),
    "value_int" bigint,
    "status" varchar(32) NOT NULL,
    "error_message" text,
    "checked_at" timestamp(0) without time zone,
    "run_id" bigint,
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "keyword_meta" (
    "id" bigserial NOT NULL,
    "keyword_id" bigint NOT NULL,
    "meta_key" varchar(191) NOT NULL,
    "meta_value" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "keyword_rank_check_runs" (
    "id" bigserial NOT NULL,
    "site_id" bigint,
    "rank_group_id" bigint,
    "connection_hash" varchar(64),
    "user_id" bigint,
    "status" varchar(255) DEFAULT 'pending' NOT NULL,
    "run_type" varchar(32) DEFAULT 'batch' NOT NULL,
    "comparison_batch_id" varchar(64),
    "total_keywords" integer DEFAULT 0 NOT NULL,
    "processed_keywords" integer DEFAULT 0 NOT NULL,
    "failed_keywords" integer DEFAULT 0 NOT NULL,
    "provider" varchar(255) DEFAULT 'dataforseo' NOT NULL,
    "connection_id" bigint,
    "location" varchar(255),
    "language" varchar(255),
    "country" varchar(8),
    "device" varchar(255),
    "metadata" json,
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "last_error" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "keyword_rank_snapshots" (
    "id" bigserial NOT NULL,
    "site_id" bigint,
    "rank_group_id" bigint,
    "rank_group_item_id" bigint,
    "keyword_id" bigint NOT NULL,
    "provider" varchar(255) DEFAULT 'dataforseo' NOT NULL,
    "connection_id" bigint,
    "location" varchar(255),
    "language" varchar(255),
    "country" varchar(8),
    "device" varchar(255),
    "position" numeric(8, 2),
    "ranking_url" varchar(2048),
    "search_volume" integer,
    "allintitle" integer,
    "checked_at" timestamp(0) without time zone,
    "run_id" bigint,
    "metadata" json,
    "request_status" varchar(64),
    "duration_ms" integer,
    "error_message" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "keyword_review_histories" (
    "id" bigserial NOT NULL,
    "keyword_id" bigint NOT NULL,
    "article_id" bigint,
    "from_status" varchar(16) NOT NULL,
    "to_status" varchar(16) NOT NULL,
    "reason_id" bigint,
    "severity" varchar(16) NOT NULL,
    "note" text,
    "source" varchar(32) NOT NULL,
    "reviewed_by" bigint NOT NULL,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "keyword_review_reasons" (
    "id" bigserial NOT NULL,
    "workspace_id" bigint NOT NULL,
    "name" varchar(255) NOT NULL,
    "default_severity" varchar(16) NOT NULL,
    "description" text,
    "is_active" boolean DEFAULT true NOT NULL,
    "sort_order" integer DEFAULT 0 NOT NULL,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "keywords" (
    "id" bigserial NOT NULL,
    "review_status" varchar(16) DEFAULT 'active' NOT NULL,
    "review_reason_id" bigint,
    "review_note" text,
    "reviewed_by" bigint,
    "reviewed_at" timestamp(0) without time zone,
    "phrase" varchar(255) NOT NULL,
    "type" varchar(50) DEFAULT 'normal' NOT NULL,
    "source" varchar(32),
    "source_locked" boolean DEFAULT false NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "migrations" (
    "id" serial NOT NULL,
    "migration" varchar(255) NOT NULL,
    "batch" integer NOT NULL
);
CREATE TABLE "prompt_parts" (
    "id" bigserial NOT NULL,
    "prompt_id" bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    "role" varchar(32) DEFAULT 'user' NOT NULL,
    "name" varchar(255),
    "content" text NOT NULL,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "prompt_result_routing_attempts" (
    "id" bigserial NOT NULL,
    "prompt_result_id" bigint,
    "sequence" integer DEFAULT 1 NOT NULL,
    "logical_model" varchar(191),
    "physical_route" varchar(191),
    "provider" varchar(64),
    "connection_id" bigint,
    "connection_name" varchar(191),
    "provider_model" varchar(191),
    "cost_class" varchar(32),
    "state" varchar(32),
    "attempted" boolean DEFAULT false NOT NULL,
    "skip_reason" varchar(191),
    "http_status" smallint,
    "failure_category" varchar(64),
    "failure_code" varchar(128),
    "failure_scope" varchar(64),
    "health_mutation" varchar(64),
    "duration_ms" integer,
    "token_usage" json,
    "raw" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "addon" varchar(32),
    "module" varchar(64),
    "action" varchar(64),
    "input_tokens" integer,
    "output_tokens" integer,
    "total_tokens" integer
);
CREATE TABLE "prompt_results" (
    "id" bigserial NOT NULL,
    "prompt_id" bigint NOT NULL,
    "prompt_version_id" bigint,
    "user_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "input_snapshot" json,
    "output_text" text,
    "token_usage" json,
    "error_message" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "canonical_prompt_key" varchar(191),
    "stage" varchar(191),
    "compiled_prompt_hash" char(64),
    "content_project_id" bigint,
    "project_item_id" bigint,
    "run_id" bigint,
    "node_id" varchar(120),
    "retry_attempt" integer,
    "correlation_id" varchar(191),
    "failure_category" varchar(64),
    "failure_code" varchar(128)
);
CREATE TABLE "prompt_versions" (
    "id" bigserial NOT NULL,
    "prompt_id" bigint NOT NULL,
    "version_label" varchar(32) NOT NULL,
    "sequence" integer DEFAULT 1 NOT NULL,
    "markdown_content" text,
    "hook_key" varchar(255),
    "hook_version" varchar(255),
    "hook_settings" json,
    "settings" json,
    "tools" varchar(64),
    "variables" json,
    "content_fingerprint" char(64) NOT NULL,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone
);
CREATE TABLE "prompts" (
    "id" bigserial NOT NULL,
    "current_prompt_version_id" bigint,
    "user_id" bigint NOT NULL,
    "ai_connection_id" bigint,
    "routing_mode" varchar(16) DEFAULT 'auto' NOT NULL,
    "routing_profile_key" varchar(64),
    "routing_policy" varchar(32),
    "model_category" varchar(50),
    "name" varchar(255),
    "title" varchar(255) NOT NULL,
    "description" text,
    "status" varchar(32) DEFAULT 'draft' NOT NULL,
    "ai_model" varchar(64),
    "settings" json,
    "prompt_data" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone,
    "tools" varchar(32),
    "hook_key" varchar(128),
    "hook_version" varchar(32),
    "hook_settings" json,
    "markdown_content" text,
    "variables" json,
    "is_active" boolean DEFAULT true NOT NULL,
    "is_flow_prompt" boolean DEFAULT false NOT NULL,
    "portable_uuid" char(36)
);
CREATE TABLE "publishing_article_states" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "platform" varchar(32) DEFAULT 'primary' NOT NULL,
    "publication_status" varchar(32),
    "published_at" timestamp(0) without time zone,
    "last_attempt_at" timestamp(0) without time zone,
    "last_attempt_ref" varchar(191),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_ai_history_applies" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "artifact_ref" varchar(120) NOT NULL,
    "prompt_result_id" bigint,
    "artifact_type" varchar(40) NOT NULL,
    "run_id" bigint,
    "run_item_id" bigint,
    "attempt" integer,
    "applied_by" bigint,
    "applied_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "target" varchar(20) NOT NULL,
    "apply_mode" varchar(40) DEFAULT 'manual_debug_apply' NOT NULL,
    "committed" smallint DEFAULT 0 NOT NULL,
    "provenance" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_ai_history_tombstones" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "artifact_ref" varchar(120) NOT NULL,
    "prompt_result_id" bigint,
    "artifact_type" varchar(40),
    "run_id" bigint,
    "run_item_id" bigint,
    "attempt" integer,
    "deleted_by" bigint,
    "deleted_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "deletion_reason" text,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_cta_runs" (
    "id" char(36) NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint,
    "mode" varchar(32) NOT NULL,
    "status" varchar(32) NOT NULL,
    "error_code" varchar(80),
    "source_fingerprint" varchar(64) NOT NULL,
    "idempotency_key" varchar(80),
    "generation_started_at" timestamp(0) without time zone,
    "generation_completed_at" timestamp(0) without time zone,
    "applied_at" timestamp(0) without time zone,
    "plan" json,
    "changes" json,
    "review" json,
    "summary" json,
    "selections" json,
    "prompt_hook" varchar(128),
    "prompt_version" varchar(32),
    "connection_id" bigint,
    "provider" varchar(64),
    "model" varchar(160),
    "execution_id" varchar(80),
    "prompt_result_id" bigint,
    "input_tokens" integer,
    "output_tokens" integer,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_headings" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "heading_text" varchar(255) NOT NULL,
    "heading_slug" varchar(255) NOT NULL,
    "level" smallint NOT NULL,
    "sort_order" integer DEFAULT 0 NOT NULL,
    "parent_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_index_checks" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "article_id" bigint NOT NULL,
    "url" varchar(2048) NOT NULL,
    "status" varchar(32) NOT NULL,
    "effective_health" varchar(32) NOT NULL,
    "checked_at" timestamp(0) without time zone NOT NULL,
    "checked_by" bigint,
    "source" varchar(32) DEFAULT 'manual' NOT NULL,
    "notes" text,
    "diagnostics" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_index_health" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "canonical_url" varchar(2048),
    "current_status" varchar(32) NOT NULL,
    "previous_status" varchar(32),
    "last_checked_at" timestamp(0) without time zone,
    "last_indexed_at" timestamp(0) without time zone,
    "last_not_indexed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_language_issues" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint,
    "target_language" varchar(16) NOT NULL,
    "routing_owner_type" varchar(32) DEFAULT 'site' NOT NULL,
    "routing_owner_id" bigint,
    "security_scope" varchar(64) DEFAULT 'default' NOT NULL,
    "block_type" varchar(24) NOT NULL,
    "block_locator" varchar(255) NOT NULL,
    "source_text" text NOT NULL,
    "detected_scripts" json NOT NULL,
    "foreign_tokens" json NOT NULL,
    "confidence" varchar(16) DEFAULT 'high' NOT NULL,
    "content_fingerprint" char(64) NOT NULL,
    "issue_fingerprint" char(64) NOT NULL,
    "last_scan_uuid" char(36) NOT NULL,
    "generation_run_id" bigint,
    "prompt_result_id" bigint,
    "repair_batch_id" bigint,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "repair_output" text,
    "attempt_count" integer DEFAULT 0 NOT NULL,
    "lock_version" integer DEFAULT 0 NOT NULL,
    "last_detected_at" timestamp(0) without time zone NOT NULL,
    "resolved_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_language_repair_batches" (
    "id" bigserial NOT NULL,
    "target_language" varchar(16) NOT NULL,
    "routing_owner_type" varchar(32) DEFAULT 'site' NOT NULL,
    "routing_owner_id" bigint,
    "security_scope" varchar(64) DEFAULT 'default' NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "issue_count" integer DEFAULT 0 NOT NULL,
    "forced" boolean DEFAULT false NOT NULL,
    "prompt_result_id" bigint,
    "lock_version" integer DEFAULT 0 NOT NULL,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "failure_message" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_profiles" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "seo_score" numeric(5, 2),
    "seo_title" varchar(255),
    "skip_seo_score" boolean DEFAULT false NOT NULL,
    "internal_link_count" integer DEFAULT 0 NOT NULL,
    "external_link_count" integer DEFAULT 0 NOT NULL,
    "indexed_at" timestamp(0) without time zone,
    "previous_indexed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "meta_description" text,
    "focus_keyword" varchar(191),
    "canonical_url" varchar(500),
    "is_indexable" boolean,
    "is_followable" boolean,
    "schema_type" varchar(64),
    "source_plugin" varchar(32),
    "meta_hash" varchar(64),
    "content_hash" varchar(64),
    "raw_meta" json,
    "synced_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_remote_snapshots" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "article_id" bigint,
    "wordpress_id" bigint NOT NULL,
    "content_hash" varchar(64),
    "remote_change_available" boolean DEFAULT false NOT NULL,
    "payload" json,
    "remote_modified_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_reviews" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "action_type" varchar(32) NOT NULL,
    "from_status" varchar(32),
    "to_status" varchar(32) NOT NULL,
    "reviewer_id" bigint NOT NULL,
    "reviewer_role" varchar(64),
    "note" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_revisions" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "user_id" bigint,
    "title" varchar(500),
    "content" text,
    "seo_meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_score_sources" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "article_id" bigint,
    "wordpress_id" bigint,
    "source" varchar(64) NOT NULL,
    "score" numeric(8, 2),
    "raw" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_article_wp_sync_jobs" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint,
    "status" varchar(32) NOT NULL,
    "idempotency_key" varchar(191) NOT NULL,
    "mode" varchar(32) DEFAULT 'sync' NOT NULL,
    "source" varchar(64),
    "initiated_by" bigint,
    "request_id" varchar(64),
    "correlation_id" varchar(64),
    "worker_id" varchar(64),
    "attempts" integer DEFAULT 0 NOT NULL,
    "queued_at" timestamp(0) without time zone,
    "started_at" timestamp(0) without time zone,
    "heartbeat_at" timestamp(0) without time zone,
    "locked_until" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "error_message" text,
    "wp_post_id" bigint,
    "wordpress_permalink" varchar(2048),
    "stage" varchar(64),
    "settings" json,
    "audit_meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_archive_items" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "article_id" bigint NOT NULL,
    "task_id" bigint,
    "from_project_id" bigint,
    "archived_by" bigint,
    "connected_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "archived_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "note" varchar(500),
    "source_content" varchar(500),
    "task_type" varchar(32),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_generation_locks" (
    "id" bigserial NOT NULL,
    "slot" varchar(32) DEFAULT 'global' NOT NULL,
    "owner_type" varchar(32) NOT NULL,
    "owner_id" bigint NOT NULL,
    "owner_token" varchar(64) NOT NULL,
    "acquired_at" timestamp(0) without time zone NOT NULL,
    "heartbeat_at" timestamp(0) without time zone NOT NULL,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_global_batch_items" (
    "id" bigserial NOT NULL,
    "batch_id" bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    "project_id" bigint NOT NULL,
    "task_id" bigint NOT NULL,
    "item_type" varchar(32),
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "current_strategy" varchar(32),
    "skip_reason" varchar(191),
    "project_run_id" bigint,
    "run_item_id" bigint,
    "attempt_count" integer DEFAULT 0 NOT NULL,
    "retry_count" integer DEFAULT 0 NOT NULL,
    "next_retry_at" timestamp(0) without time zone,
    "free_attempted" boolean DEFAULT false NOT NULL,
    "paid_attempted" boolean DEFAULT false NOT NULL,
    "error_message" text,
    "last_error_category" varchar(64),
    "attempt_meta" json,
    "succeeded_via" varchar(32),
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_global_batches" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "planning_month" date NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "total_items" integer DEFAULT 0 NOT NULL,
    "succeeded" integer DEFAULT 0 NOT NULL,
    "failed" integer DEFAULT 0 NOT NULL,
    "skipped" integer DEFAULT 0 NOT NULL,
    "pending" integer DEFAULT 0 NOT NULL,
    "current_project_id" bigint,
    "current_project_run_id" bigint,
    "current_batch_item_id" bigint,
    "stop_requested_at" timestamp(0) without time zone,
    "stop_requested_by" bigint,
    "ai_cost_policy" varchar(32) NOT NULL,
    "project_order" json,
    "settings" json,
    "lock_owner_token" varchar(64),
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_agent_approvals" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "plan_ref" varchar(64) NOT NULL,
    "step_ref" varchar(64),
    "tenant_id" bigint NOT NULL,
    "site_id" bigint,
    "actor_ref" varchar(128) NOT NULL,
    "action" varchar(128) NOT NULL,
    "summary" text,
    "risk_level" varchar(32) DEFAULT 'write' NOT NULL,
    "preview_payload" json,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "state_fingerprint" varchar(64) NOT NULL,
    "expires_at" timestamp(0) without time zone,
    "approved_at" timestamp(0) without time zone,
    "rejected_at" timestamp(0) without time zone,
    "approved_by_ref" varchar(128),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_agent_plan_steps" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "plan_id" bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    "capability" varchar(128),
    "intent" varchar(255),
    "input_payload" json,
    "resolved_input" json,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "operation_ref" varchar(64),
    "confirmation_token_ref" varchar(128),
    "result_code" varchar(64),
    "result_summary" text,
    "error_summary" text,
    "attempt_count" integer DEFAULT 0 NOT NULL,
    "max_attempts" integer DEFAULT 4 NOT NULL,
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "failed_at" timestamp(0) without time zone,
    "depends_on_step_refs" json,
    "condition_payload" json,
    "step_type" varchar(32) DEFAULT 'capability' NOT NULL,
    "idempotency_key" varchar(128),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_agent_plans" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint NOT NULL,
    "site_id" bigint,
    "session_ref" varchar(64),
    "name" varchar(255),
    "objective" text,
    "status" varchar(32) DEFAULT 'draft' NOT NULL,
    "trigger_type" varchar(32) DEFAULT 'manual' NOT NULL,
    "policy_ref" varchar(64),
    "project_ref" varchar(64),
    "current_step_index" integer DEFAULT 0 NOT NULL,
    "total_steps" integer DEFAULT 0 NOT NULL,
    "input_payload" json,
    "resolved_context" json,
    "summary" json,
    "requires_user_confirmation" boolean DEFAULT false NOT NULL,
    "confirmation_status" varchar(32),
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "failed_at" timestamp(0) without time zone,
    "cancelled_at" timestamp(0) without time zone,
    "expires_at" timestamp(0) without time zone,
    "created_by_type" varchar(32),
    "created_by_ref" varchar(128),
    "plan_version" integer DEFAULT 1 NOT NULL,
    "previous_plan_ref" varchar(64),
    "replan_reason" text,
    "replan_count" integer DEFAULT 0 NOT NULL,
    "automation_level" varchar(32),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_agent_sessions" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "actor_ref" varchar(128) NOT NULL,
    "status" varchar(32) DEFAULT 'active' NOT NULL,
    "started_at" timestamp(0) without time zone,
    "last_activity_at" timestamp(0) without time zone,
    "expires_at" timestamp(0) without time zone,
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_automation_policies" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint NOT NULL,
    "site_id" bigint,
    "project_type" varchar(64),
    "pipeline" varchar(64),
    "name" varchar(255) NOT NULL,
    "enabled" boolean DEFAULT true NOT NULL,
    "automation_level" varchar(32) DEFAULT 'manual' NOT NULL,
    "allowed_capabilities" json,
    "blocked_capabilities" json,
    "auto_generate" boolean DEFAULT false NOT NULL,
    "auto_review" boolean DEFAULT false NOT NULL,
    "auto_approve" boolean DEFAULT false NOT NULL,
    "auto_schedule" boolean DEFAULT false NOT NULL,
    "auto_publish" boolean DEFAULT false NOT NULL,
    "require_confirmation_for" json,
    "max_items_per_plan" integer,
    "max_plans_per_day" integer,
    "allowed_publish_windows" json,
    "timezone" varchar(64) DEFAULT 'Asia/Ho_Chi_Minh' NOT NULL,
    "auto_retry_transient" boolean DEFAULT true NOT NULL,
    "auto_retry_max" integer DEFAULT 4 NOT NULL,
    "pause_on_failure" boolean DEFAULT true NOT NULL,
    "pause_on_approval_reject" boolean DEFAULT true NOT NULL,
    "daily_action_budget" integer,
    "daily_item_budget" integer,
    "daily_cost_budget_cents" integer,
    "created_by" bigint,
    "updated_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_business_audits" (
    "id" bigserial NOT NULL,
    "actor_type" varchar(32) NOT NULL,
    "actor_id" bigint,
    "action" varchar(96) NOT NULL,
    "project_ref" varchar(64),
    "item_ref" varchar(64),
    "result" varchar(32) NOT NULL,
    "result_code" varchar(96),
    "metadata" json,
    "occurred_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "project_id" bigint,
    "article_id" bigint
);
CREATE TABLE "seo_content_project_consumed_ideas" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "source_type" varchar(64) NOT NULL,
    "source_ref" varchar(64) NOT NULL,
    "source_keyword_id" bigint,
    "phrase_snapshot" varchar(500),
    "source_article_id" bigint,
    "vocabulary_group" varchar(64),
    "project_task_id" bigint,
    "consumed_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_idea_groups" (
    "id" bigserial NOT NULL,
    "owner_user_id" bigint NOT NULL,
    "name" varchar(120) NOT NULL,
    "is_system" boolean DEFAULT false NOT NULL,
    "sort_order" smallint DEFAULT 1 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_idea_workspaces" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "note_items" json NOT NULL,
    "revision" bigint DEFAULT 1 NOT NULL,
    "content_hash" char(64) NOT NULL,
    "updated_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_idempotency_keys" (
    "id" bigserial NOT NULL,
    "tenant_key" varchar(64) NOT NULL,
    "action" varchar(96) NOT NULL,
    "idempotency_key" varchar(128) NOT NULL,
    "status" varchar(32) DEFAULT 'processing' NOT NULL,
    "result_payload" json,
    "expires_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_item_generation_read_states" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "project_id" bigint NOT NULL,
    "project_item_id" bigint NOT NULL,
    "viewed_generation_completed_at" timestamp(0) without time zone NOT NULL,
    "viewed_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_item_origins" (
    "id" bigserial NOT NULL,
    "project_id" bigint NOT NULL,
    "planner_run_id" bigint,
    "project_task_id" bigint NOT NULL,
    "source_type" varchar(64) NOT NULL,
    "source_article_id" bigint,
    "source_finding_ids" json,
    "reason_codes" json,
    "source_fingerprint" varchar(64),
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "seo_content_project_operations" (
    "id" bigserial NOT NULL,
    "operation_id" varchar(64) NOT NULL,
    "request_id" varchar(64),
    "command" varchar(96) NOT NULL,
    "actor_type" varchar(32) NOT NULL,
    "actor_id" bigint,
    "tenant_ref" varchar(64),
    "project_ref" varchar(64),
    "item_ref" varchar(64),
    "article_ref" varchar(64),
    "result_code" varchar(96),
    "status" varchar(32) DEFAULT 'finished' NOT NULL,
    "success" boolean DEFAULT false NOT NULL,
    "duration_ms" integer,
    "idempotency_key_hash" varchar(64),
    "metadata" json,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_ops_metrics" (
    "id" bigserial NOT NULL,
    "metric_key" varchar(96) NOT NULL,
    "bucket_date" date NOT NULL,
    "site_id" bigint DEFAULT 0 NOT NULL,
    "project_id" bigint DEFAULT 0 NOT NULL,
    "value" bigint DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_planner_runs" (
    "id" bigserial NOT NULL,
    "project_id" bigint NOT NULL,
    "site_id" bigint,
    "source_type" varchar(64) NOT NULL,
    "requested_quantity" integer DEFAULT 0 NOT NULL,
    "configuration_snapshot" json,
    "result_summary" json,
    "prompt_result_id" bigint,
    "execution_ref" varchar(191),
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_publish_attempts" (
    "id" bigserial NOT NULL,
    "attempt_ref" varchar(64) NOT NULL,
    "project_id" bigint NOT NULL,
    "task_id" bigint NOT NULL,
    "article_id" bigint NOT NULL,
    "external_reference" varchar(128),
    "wp_post_id" bigint,
    "status" varchar(32) DEFAULT 'requested' NOT NULL,
    "idempotency_key" varchar(128),
    "last_error" text,
    "requested_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_suggestion_decisions" (
    "id" bigserial NOT NULL,
    "project_id" bigint NOT NULL,
    "site_id" bigint,
    "source_type" varchar(64) NOT NULL,
    "source_key" varchar(191) NOT NULL,
    "decision" varchar(32) NOT NULL,
    "article_id" bigint,
    "meta" json,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_task_planning_attributions" (
    "id" bigserial NOT NULL,
    "project_task_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "planner_run_id" bigint,
    "planning_month" varchar(7) NOT NULL,
    "source_type" varchar(64),
    "source_keyword_id" bigint,
    "cluster_ref" varchar(191),
    "cluster_name_snapshot" varchar(255),
    "dna_phrases" json,
    "attribution_status" varchar(32) DEFAULT 'unattributed' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_content_project_topic_histories" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "planning_month" date NOT NULL,
    "topic_ref" varchar(191),
    "topic_name" varchar(500) NOT NULL,
    "planned_article_count" integer NOT NULL,
    "planner_run_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_faqs" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "question" varchar(500) NOT NULL,
    "answer" text NOT NULL,
    "more" text,
    "sort_order" integer DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_findings" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "type" varchar(64) NOT NULL,
    "severity" varchar(16) NOT NULL,
    "entity_type" varchar(32),
    "entity_id" varchar(64),
    "fingerprint" varchar(64) NOT NULL,
    "title" varchar(255) NOT NULL,
    "evidence" json,
    "recommendation" varchar(500),
    "source" varchar(64),
    "snapshot_hash" varchar(64),
    "status" varchar(16) DEFAULT 'open' NOT NULL,
    "detected_at" timestamp(0) without time zone,
    "resolved_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_daily_metrics" (
    "id" bigserial NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "property_id" bigint NOT NULL,
    "metric_date" date NOT NULL,
    "search_type" varchar(32) DEFAULT 'web' NOT NULL,
    "query" varchar(500),
    "normalized_query" varchar(500),
    "normalized_query_hash" char(64),
    "page" varchar(2048),
    "normalized_page" varchar(2048),
    "normalized_page_hash" char(64),
    "country" varchar(10),
    "device" varchar(16),
    "search_appearance" varchar(64),
    "clicks" integer DEFAULT 0 NOT NULL,
    "impressions" integer DEFAULT 0 NOT NULL,
    "ctr" numeric(8, 6),
    "position" numeric(8, 3),
    "source" varchar(32) DEFAULT 'google_search_console' NOT NULL,
    "source_ref" varchar(128),
    "data_hash" char(64) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_opportunities" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "property_id" bigint NOT NULL,
    "opportunity_type" varchar(64) NOT NULL,
    "scope_type" varchar(32) NOT NULL,
    "scope_ref" varchar(64),
    "query_mapping_ref" varchar(64),
    "page_mapping_ref" varchar(64),
    "risk_level" varchar(16),
    "priority_score" numeric(5, 2),
    "confidence" numeric(5, 2),
    "date_from" date NOT NULL,
    "date_to" date NOT NULL,
    "comparison_date_from" date,
    "comparison_date_to" date,
    "evidence" json NOT NULL,
    "reason_codes" json,
    "recommended_action" varchar(64),
    "status" varchar(32) DEFAULT 'open' NOT NULL,
    "reviewed_by" bigint,
    "reviewed_at" timestamp(0) without time zone,
    "resolved_at" timestamp(0) without time zone,
    "resolution_code" varchar(64),
    "fingerprint" char(64) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_page_mappings" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "property_id" bigint NOT NULL,
    "page" varchar(2048) NOT NULL,
    "normalized_page" varchar(2048) NOT NULL,
    "identity_hash" char(64) NOT NULL,
    "article_ref" varchar(64),
    "content_project_ref" varchar(64),
    "project_item_ref" varchar(64),
    "mapping_type" varchar(32) DEFAULT 'unmapped' NOT NULL,
    "confidence" numeric(5, 2),
    "source" varchar(32),
    "status" varchar(32) DEFAULT 'candidate' NOT NULL,
    "reason_codes" json,
    "metadata" json,
    "reviewed_by" bigint,
    "reviewed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_performance_aggregates" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "property_id" bigint NOT NULL,
    "scope_type" varchar(32) NOT NULL,
    "scope_ref" varchar(64),
    "period_type" varchar(32) NOT NULL,
    "date_from" date NOT NULL,
    "date_to" date NOT NULL,
    "comparison_date_from" date,
    "comparison_date_to" date,
    "clicks" integer DEFAULT 0 NOT NULL,
    "impressions" integer DEFAULT 0 NOT NULL,
    "ctr" numeric(8, 6),
    "position" numeric(8, 3),
    "clicks_delta" integer,
    "impressions_delta" integer,
    "ctr_delta" numeric(8, 6),
    "position_delta" numeric(8, 3),
    "query_count" integer DEFAULT 0 NOT NULL,
    "page_count" integer DEFAULT 0 NOT NULL,
    "summary" json,
    "calculated_at" timestamp(0) without time zone,
    "algorithm_version" varchar(32),
    "data_hash" char(64) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_properties" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "provider_key" varchar(64) NOT NULL,
    "property_uri" varchar(2048) NOT NULL,
    "identity_hash" char(64) NOT NULL,
    "property_type" varchar(32) DEFAULT 'url_prefix' NOT NULL,
    "display_name" varchar(255),
    "status" varchar(32) DEFAULT 'active' NOT NULL,
    "sync_enabled" boolean DEFAULT true NOT NULL,
    "default_country" varchar(10),
    "default_search_type" varchar(32) DEFAULT 'web' NOT NULL,
    "timezone" varchar(64) DEFAULT 'UTC' NOT NULL,
    "last_synced_at" timestamp(0) without time zone,
    "last_complete_date" date,
    "last_error_code" varchar(96),
    "last_error_message" text,
    "settings" json,
    "metadata" json,
    "legacy_mapping_id" bigint,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "archived_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_query_mappings" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "property_id" bigint NOT NULL,
    "normalized_query" varchar(500) NOT NULL,
    "identity_hash" char(64) NOT NULL,
    "sample_query" varchar(500),
    "keyword_id" bigint,
    "mapping_type" varchar(32) DEFAULT 'unmapped' NOT NULL,
    "confidence" numeric(5, 2),
    "source" varchar(32),
    "status" varchar(32) DEFAULT 'candidate' NOT NULL,
    "reason_codes" json,
    "metadata" json,
    "reviewed_by" bigint,
    "reviewed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_sync_runs" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "property_id" bigint NOT NULL,
    "provider_key" varchar(64) NOT NULL,
    "operation_ref" varchar(64),
    "date_from" date NOT NULL,
    "date_to" date NOT NULL,
    "search_type" varchar(32) DEFAULT 'web' NOT NULL,
    "dimensions" json NOT NULL,
    "filters" json,
    "status" varchar(32) DEFAULT 'accepted' NOT NULL,
    "requested_rows" integer DEFAULT 0 NOT NULL,
    "received_rows" integer DEFAULT 0 NOT NULL,
    "persisted_rows" integer DEFAULT 0 NOT NULL,
    "skipped_rows" integer DEFAULT 0 NOT NULL,
    "failed_rows" integer DEFAULT 0 NOT NULL,
    "provider_request_count" integer DEFAULT 0 NOT NULL,
    "provider_cost" numeric(12, 4),
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "result_code" varchar(96),
    "warnings" json,
    "error_code" varchar(96),
    "error_message" text,
    "idempotency_hash" char(64) NOT NULL,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_url_inspection_run_items" (
    "id" bigserial NOT NULL,
    "run_id" bigint NOT NULL,
    "article_id" bigint NOT NULL,
    "url" varchar(2048),
    "status" varchar(32) NOT NULL,
    "check_status" varchar(32),
    "error_code" varchar(64),
    "error_message" varchar(500),
    "check_id" bigint,
    "diagnostics" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_url_inspection_runs" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "site_id" bigint NOT NULL,
    "property_uri" varchar(2048) NOT NULL,
    "status" varchar(32) NOT NULL,
    "requested" integer DEFAULT 0 NOT NULL,
    "inspected" integer DEFAULT 0 NOT NULL,
    "indexed" integer DEFAULT 0 NOT NULL,
    "not_indexed" integer DEFAULT 0 NOT NULL,
    "unknown" integer DEFAULT 0 NOT NULL,
    "failed" integer DEFAULT 0 NOT NULL,
    "error_code" varchar(64),
    "error_message" varchar(500),
    "created_by" bigint,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_image_optimization_settings" (
    "id" bigserial NOT NULL,
    "site_id" bigint,
    "auto_convert_webp" boolean DEFAULT true NOT NULL,
    "quality" smallint DEFAULT 80 NOT NULL,
    "limit_dimensions" boolean DEFAULT true NOT NULL,
    "max_width" integer DEFAULT 1200 NOT NULL,
    "max_height" integer DEFAULT 1200 NOT NULL,
    "clean_filename" boolean DEFAULT true NOT NULL,
    "auto_alt_tag" boolean DEFAULT true NOT NULL,
    "alt_tag_pattern" varchar(255) DEFAULT '{post_title} - {focus_keyword}' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_group_analysis_runs" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "run_id" varchar(64) NOT NULL,
    "language" varchar(32),
    "dataset_revision" integer NOT NULL,
    "dataset_hash" varchar(64) NOT NULL,
    "fingerprint" varchar(64) NOT NULL,
    "algorithm" varchar(64) NOT NULL,
    "phase" varchar(32) NOT NULL,
    "group_count" integer DEFAULT 0 NOT NULL,
    "member_count" integer DEFAULT 0 NOT NULL,
    "last_error" varchar(255),
    "finalized_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_group_keywords" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "group_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "source" varchar(32) NOT NULL,
    "similarity_score" numeric(8, 4),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "is_topic_candidate" boolean DEFAULT true NOT NULL,
    "topic_candidate_override" boolean,
    "language" varchar(32) DEFAULT '' NOT NULL
);
CREATE TABLE "seo_keyword_group_semantic_states" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "phase" varchar(16) NOT NULL,
    "ready_at" timestamp(0) without time zone,
    "invalidated_at" timestamp(0) without time zone,
    "last_error" varchar(255),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_groups" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "name" varchar(255) NOT NULL,
    "source" varchar(32) NOT NULL,
    "representative_keyword_id" bigint,
    "semantic_group_ref" varchar(128),
    "algorithm" varchar(64),
    "input_hash" varchar(64),
    "is_locked" boolean DEFAULT false NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_quality_policies" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "code" varchar(32) NOT NULL,
    "exclude_from_topic" boolean DEFAULT false NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_quality_scans" (
    "site_id" bigint NOT NULL,
    "status" varchar(16) NOT NULL,
    "total" integer DEFAULT 0 NOT NULL,
    "processed" integer DEFAULT 0 NOT NULL,
    "last_error" varchar(255),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_quality_seen" (
    "site_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "classifier_version" smallint NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_quality_suppressions" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "code" varchar(32) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_quality_tags" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "code" varchar(32) NOT NULL,
    "origin" varchar(16) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_keyword_workspace_metrics" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "language_code" varchar(32) DEFAULT '*' NOT NULL,
    "namespace" varchar(32) NOT NULL,
    "metric_key" varchar(64) NOT NULL,
    "value" bigint DEFAULT 0 NOT NULL,
    "generated_at" timestamp(0) without time zone NOT NULL,
    "expires_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_link_analysis_runs" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "status" varchar(32) NOT NULL,
    "cursor" integer DEFAULT 0 NOT NULL,
    "processed_posts" integer DEFAULT 0 NOT NULL,
    "total_posts" integer,
    "opportunities" integer DEFAULT 0 NOT NULL,
    "orphan_pages" integer DEFAULT 0 NOT NULL,
    "internal_links" integer DEFAULT 0 NOT NULL,
    "summary" json,
    "error_message" varchar(500),
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_link_audits" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "target_url_hash" char(64) NOT NULL,
    "target_url" text NOT NULL,
    "status" varchar(255) DEFAULT 'active' NOT NULL,
    "last_http_status" smallint,
    "last_audited_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "seo_link_audits_status_check" CHECK ("status"::text IN ('active', 'needs_audit', 'ignored', 'broken'))
);
CREATE TABLE "seo_link_health_runs" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "status" varchar(32) DEFAULT 'queued' NOT NULL,
    "cursor" integer DEFAULT 0 NOT NULL,
    "posts_processed" integer DEFAULT 0 NOT NULL,
    "links_checked" integer DEFAULT 0 NOT NULL,
    "broken_candidates" integer DEFAULT 0 NOT NULL,
    "total_posts" integer,
    "summary" json,
    "error_message" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_link_maps" (
    "id" bigserial NOT NULL,
    "keyword_id" bigint,
    "source_article_id" bigint NOT NULL,
    "target_article_id" bigint,
    "target_external_url" varchar(2048),
    "anchor_text" text NOT NULL,
    "context_before" text,
    "context_after" text,
    "link_type" varchar(255) DEFAULT 'internal' NOT NULL,
    "destination_kind" varchar(255),
    "target_site_id" bigint,
    "is_semantic_eligible" boolean DEFAULT true NOT NULL,
    "status" varchar(255) DEFAULT 'active' NOT NULL,
    "last_http_status" smallint,
    "last_audited_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "seo_link_maps_link_type_check" CHECK ("link_type"::text IN ('internal', 'external', 'wiki_trust', 'managed_cross_site', 'social', 'contact', 'needs_review')),
    CONSTRAINT "seo_link_maps_status_check" CHECK ("status"::text IN ('active', 'needs_audit', 'ignored', 'broken'))
);
CREATE TABLE "seo_links" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "url" text NOT NULL,
    "type" varchar(255) NOT NULL,
    "article_id" bigint,
    "source_article_id" bigint,
    "is_nofollow" boolean DEFAULT false NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "seo_links_type_check" CHECK ("type"::text IN ('internal', 'external'))
);
CREATE TABLE "seo_match_consumer_policies" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "policy_key" varchar(191) NOT NULL,
    "resource_keys" json NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_match_research_custom_concepts" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "resource_key" varchar(191) NOT NULL,
    "source_locale" varchar(16) NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" text,
    "positive_examples" json,
    "negative_examples" json,
    "enabled" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_match_research_locale_overlays" (
    "id" bigserial NOT NULL,
    "site_id" bigint DEFAULT 0 NOT NULL,
    "resource_key" varchar(191) NOT NULL,
    "locale" varchar(16) NOT NULL,
    "payload" json NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_media" (
    "id" bigserial NOT NULL,
    "filename" varchar(255) NOT NULL,
    "slug" varchar(255) NOT NULL,
    "path" varchar(255) NOT NULL,
    "url" varchar(255) NOT NULL,
    "source" varchar(50) DEFAULT 'clipboard' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_media_meta" (
    "id" bigserial NOT NULL,
    "media_id" bigint NOT NULL,
    "meta_key" varchar(191) NOT NULL,
    "meta_value" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_media_processing_histories" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "source" varchar(20) NOT NULL,
    "media_ref_id" bigint NOT NULL,
    "backup_path" varchar(255),
    "original_url" varchar(2048),
    "mime_type" varchar(100),
    "is_watermarked" boolean DEFAULT false NOT NULL,
    "is_optimized" boolean DEFAULT false NOT NULL,
    "watermarked_at" timestamp(0) without time zone,
    "optimized_at" timestamp(0) without time zone,
    "restored_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_pending_internal_links" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "source_article_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "anchor_phrase" varchar(500) NOT NULL,
    "placeholder_hash" varchar(16) NOT NULL,
    "status" varchar(255) DEFAULT 'pending' NOT NULL,
    "resolved_target_url" varchar(2048),
    "resolved_target_article_id" bigint,
    "resolved_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "seo_pending_internal_links_status_check" CHECK ("status"::text IN ('pending', 'resolved'))
);
CREATE TABLE "seo_product_gallery_child_attempts" (
    "id" bigserial NOT NULL,
    "execution_id" varchar(64) NOT NULL,
    "parent_execution_id" bigint NOT NULL,
    "parent_media_id" bigint,
    "slot_index" integer NOT NULL,
    "shot_key" varchar(64) NOT NULL,
    "shot_definition_snapshot" json,
    "attempt" integer DEFAULT 1 NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "generated_media_id" bigint,
    "failure_reason" varchar(500),
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_product_gallery_executions" (
    "id" bigserial NOT NULL,
    "execution_id" varchar(64) NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint,
    "generation_mode" varchar(32) DEFAULT 'parent_child' NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "parent_media_id" bigint,
    "planner_snapshot" json,
    "global_context_snapshot" json,
    "provider_snapshot" json,
    "original_media_snapshot_ids" json,
    "selection_snapshot" json,
    "failure_reason" varchar(500),
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_project_archive_items" (
    "id" bigserial NOT NULL,
    "seo_project_archive_id" bigint NOT NULL,
    "article_id" bigint NOT NULL,
    "task_id" bigint,
    "position" integer,
    "article_snapshot" json,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_project_archives" (
    "id" bigserial NOT NULL,
    "project_id" bigint NOT NULL,
    "site_id" bigint,
    "owner_id" bigint,
    "project_name" varchar(255),
    "project_month" smallint,
    "project_year" smallint,
    "archived_by" bigint NOT NULL,
    "note" varchar(500),
    "archived_at" timestamp(0) without time zone,
    "restored_by" bigint,
    "restored_at" timestamp(0) without time zone,
    "articles_count" integer DEFAULT 0 NOT NULL,
    "total_articles" integer DEFAULT 0 NOT NULL,
    "completed_articles" integer DEFAULT 0 NOT NULL,
    "approved_articles" integer DEFAULT 0 NOT NULL,
    "synced_articles" integer DEFAULT 0 NOT NULL,
    "average_seo_score" numeric(5, 2),
    "summary_snapshot" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_project_run_items" (
    "id" bigserial NOT NULL,
    "run_id" bigint NOT NULL,
    "task_id" bigint,
    "article_id" bigint,
    "action" varchar(64) NOT NULL,
    "status" varchar(32) NOT NULL,
    "attempt" integer DEFAULT 1 NOT NULL,
    "idempotency_key" char(64),
    "message" text,
    "error_code" varchar(64),
    "error_message" text,
    "input_snapshot" json,
    "output_snapshot" json,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_project_runs" (
    "id" bigserial NOT NULL,
    "project_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "mode" varchar(20) DEFAULT 'full' NOT NULL,
    "status" varchar(30) DEFAULT 'completed' NOT NULL,
    "total" integer DEFAULT 0 NOT NULL,
    "succeeded" integer DEFAULT 0 NOT NULL,
    "failed" integer DEFAULT 0 NOT NULL,
    "consolidated_into_run_id" bigint,
    "consolidated_at" timestamp(0) without time zone,
    "items" json,
    "settings" json,
    "error_message" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_project_task_events" (
    "id" bigserial NOT NULL,
    "task_id" bigint,
    "run_id" bigint,
    "event" varchar(64) NOT NULL,
    "from_status" varchar(50),
    "to_status" varchar(50),
    "payload" json,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "seo_project_tasks" (
    "id" bigserial NOT NULL,
    "project_id" bigint NOT NULL,
    "site_id" bigint,
    "article_id" bigint,
    "type" varchar(255) NOT NULL,
    "post_type" varchar(50),
    "loai_san_pham" varchar(500),
    "source_content" varchar(500) NOT NULL,
    "keyword" varchar(500),
    "generation_keyword_override" varchar(500),
    "title" varchar(500),
    "source_key" char(64),
    "rewrite_mode" varchar(32) DEFAULT 'keyword' NOT NULL,
    "rewrite_notes" text,
    "description" text,
    "secondary_description" text,
    "target_date" date NOT NULL,
    "planning_month" date,
    "scheduled_publish_at" timestamp(0) without time zone,
    "publish_queue_status" varchar(32) DEFAULT 'none' NOT NULL,
    "publish_retry_count" smallint DEFAULT 0 NOT NULL,
    "publish_attempt_count" smallint DEFAULT 0 NOT NULL,
    "dispatch_count" integer DEFAULT 0 NOT NULL,
    "last_publish_attempt_at" timestamp(0) without time zone,
    "publishing_started_at" timestamp(0) without time zone,
    "delivery_dispatched_at" timestamp(0) without time zone,
    "publisher_started_at" timestamp(0) without time zone,
    "publish_lease_expires_at" timestamp(0) without time zone,
    "next_publish_retry_at" timestamp(0) without time zone,
    "last_publish_error" text,
    "last_publish_error_code" varchar(64),
    "last_publish_error_message" text,
    "last_publish_http_status" smallint,
    "last_publish_failed_at" timestamp(0) without time zone,
    "publish_operation_key" varchar(191),
    "publish_attempt_token" varchar(64),
    "publish_published_at" timestamp(0) without time zone,
    "publishing_queued_at" timestamp(0) without time zone,
    "publishing_queued_by" integer,
    "generation_blocked_at" timestamp(0) without time zone,
    "generation_blocked_by" integer,
    "generation_block_reason" varchar(255),
    "status" varchar(50) DEFAULT 'pending' NOT NULL,
    "connected_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "content_manager_reviewed_at" timestamp(0) without time zone,
    "content_manager_reviewed_by" bigint,
    "planning_reviewed_at" timestamp(0) without time zone,
    "planning_reviewed_by" bigint,
    "archived_from_project_id" bigint,
    "archived_at" timestamp(0) without time zone,
    "status_before_archive" varchar(50),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone,
    "tone_override" varchar(100),
    "resolved_tone" varchar(100),
    "content_length_override" varchar(32),
    "content_length_target_words" integer,
    "generation_mode_override" varchar(32),
    "generation_strategy_override" varchar(32),
    "model_override_id" bigint,
    "model_override_mode" varchar(16),
    "title_protection" varchar(16),
    "review_checkpoint_enabled" boolean DEFAULT false NOT NULL,
    "generation_paused_at" timestamp(0) without time zone,
    "generation_pause_reason" varchar(64),
    CONSTRAINT "seo_project_tasks_type_check" CHECK ("type"::text IN ('create', 'rewrite', 'improve'))
);
CREATE TABLE "seo_projects" (
    "id" bigserial NOT NULL,
    "name" varchar(255) NOT NULL,
    "user_id" bigint,
    "source_draft_project_id" bigint,
    "site_id" bigint,
    "month" date NOT NULL,
    "status" varchar(50) DEFAULT 'running' NOT NULL,
    "kind" varchar(32) DEFAULT 'monthly' NOT NULL,
    "total_tasks" integer DEFAULT 0 NOT NULL,
    "description" text,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "archived_at" timestamp(0) without time zone,
    "archived_by" bigint
);
CREATE TABLE "seo_prompt_result_links" (
    "id" bigserial NOT NULL,
    "prompt_result_id" bigint NOT NULL,
    "article_id" bigint,
    "project_run_id" bigint,
    "project_task_id" bigint,
    "user_id" bigint,
    "source" varchar(60) DEFAULT 'unknown' NOT NULL,
    "workflow_node_id" varchar(120),
    "workflow_step_title" varchar(255),
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_prompt_resultables" (
    "id" bigserial NOT NULL,
    "prompt_result_id" bigint NOT NULL,
    "prompt_resultable_type" varchar(255) NOT NULL,
    "prompt_resultable_id" bigint NOT NULL,
    "type" varchar(50) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_rank_keyword_group_items" (
    "id" bigserial NOT NULL,
    "group_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_rank_keyword_groups" (
    "id" bigserial NOT NULL,
    "created_by" bigint NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" text,
    "country_code" varchar(8) DEFAULT 'vn' NOT NULL,
    "language_code" varchar(16) DEFAULT 'vi' NOT NULL,
    "location" varchar(255),
    "device" varchar(16) DEFAULT 'desktop' NOT NULL,
    "target_domain" varchar(255),
    "is_active" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone
);
CREATE TABLE "seo_semantic_tag_keywords" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "tag_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "source" varchar(16) DEFAULT 'discovered' NOT NULL,
    "first_article_id" bigint,
    "last_confirmed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_semantic_tags" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "language" varchar(16) DEFAULT '' NOT NULL,
    "label" varchar(191) NOT NULL,
    "label_key" varchar(191) NOT NULL,
    "label_keyword_id" bigint,
    "source" varchar(16) DEFAULT 'confirmed' NOT NULL,
    "created_by" bigint,
    "last_confirmed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_serp_content_gaps" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "keyword_id" bigint,
    "snapshot_id" bigint,
    "gap_type" varchar(32) NOT NULL,
    "scope" varchar(32),
    "entity" varchar(255),
    "topic" varchar(255),
    "heading" varchar(500),
    "question" text,
    "schema_type" varchar(128),
    "importance_score" numeric(5, 2),
    "confidence" numeric(5, 2),
    "evidence_result_refs" json,
    "evidence_urls" json,
    "recommended_action" varchar(64),
    "status" varchar(32) DEFAULT 'open' NOT NULL,
    "metadata" json,
    "detected_at" timestamp(0) without time zone,
    "reviewed_at" timestamp(0) without time zone,
    "resolved_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_serp_features" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "snapshot_id" bigint NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "feature_type" varchar(32) NOT NULL,
    "position" smallint,
    "title" varchar(500),
    "text" text,
    "source_url" varchar(2048),
    "source_domain" varchar(255),
    "question" text,
    "answer_excerpt" text,
    "metadata" json,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "seo_serp_page_evidence" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "snapshot_id" bigint NOT NULL,
    "serp_result_id" bigint,
    "url" varchar(2048) NOT NULL,
    "normalized_url" varchar(2048) NOT NULL,
    "domain" varchar(255),
    "fetch_status" varchar(32) DEFAULT 'pending' NOT NULL,
    "http_status" smallint,
    "page_type" varchar(32),
    "content_type" varchar(128),
    "search_intent" varchar(32),
    "title" varchar(500),
    "meta_description" text,
    "canonical_url" varchar(2048),
    "headings" json,
    "entities" json,
    "schema_types" json,
    "content_summary" text,
    "word_count" integer,
    "media_count" integer,
    "table_count" integer,
    "faq_count" integer,
    "freshness_date" date,
    "content_hash" varchar(64),
    "analyzed_at" timestamp(0) without time zone,
    "confidence" numeric(5, 2),
    "source" varchar(32),
    "error_code" varchar(96),
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_serp_queries" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "keyword_id" bigint,
    "query" varchar(500) NOT NULL,
    "normalized_query" varchar(500) NOT NULL,
    "identity_hash" char(64) NOT NULL,
    "language" varchar(10) DEFAULT '' NOT NULL,
    "country" varchar(10) DEFAULT '' NOT NULL,
    "location" varchar(255) DEFAULT '' NOT NULL,
    "device" varchar(16) DEFAULT 'desktop' NOT NULL,
    "search_engine" varchar(32) DEFAULT 'google' NOT NULL,
    "provider_key" varchar(64) NOT NULL,
    "status" varchar(32) DEFAULT 'active' NOT NULL,
    "latest_snapshot_ref" varchar(64),
    "settings" json,
    "metadata" json,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "archived_at" timestamp(0) without time zone
);
CREATE TABLE "seo_serp_results" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "snapshot_id" bigint NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "position" smallint DEFAULT 0 NOT NULL,
    "result_type" varchar(32) DEFAULT 'organic' NOT NULL,
    "url" varchar(2048) NOT NULL,
    "normalized_url" varchar(2048) NOT NULL,
    "domain" varchar(255),
    "normalized_domain" varchar(255),
    "title" varchar(500),
    "snippet" text,
    "display_url" varchar(500),
    "page_type" varchar(32),
    "search_intent" varchar(32),
    "is_own_domain" boolean DEFAULT false NOT NULL,
    "is_competitor" boolean DEFAULT false NOT NULL,
    "is_featured" boolean DEFAULT false NOT NULL,
    "is_sponsored" boolean DEFAULT false NOT NULL,
    "published_at" timestamp(0) without time zone,
    "detected_language" varchar(10),
    "content_fingerprint" varchar(64),
    "metadata" json,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "seo_serp_snapshots" (
    "id" bigserial NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "tenant_id" bigint,
    "site_id" bigint NOT NULL,
    "serp_query_id" bigint NOT NULL,
    "provider_key" varchar(64) NOT NULL,
    "provider_request_ref" varchar(128),
    "captured_at" timestamp(0) without time zone NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "result_count" integer DEFAULT 0 NOT NULL,
    "organic_result_count" integer DEFAULT 0 NOT NULL,
    "feature_count" integer DEFAULT 0 NOT NULL,
    "locale" varchar(16),
    "location" varchar(255),
    "device" varchar(16) DEFAULT 'desktop' NOT NULL,
    "search_engine" varchar(32) DEFAULT 'google' NOT NULL,
    "raw_checksum" varchar(64),
    "normalized_checksum" varchar(64),
    "summary" json,
    "analysis_summary" json,
    "error_code" varchar(96),
    "error_message" text,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "completed_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_capabilities" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "schema_version" varchar(32) DEFAULT 'site_sync.v1' NOT NULL,
    "bridge_version" varchar(32),
    "site_url" varchar(512),
    "manifest" json NOT NULL,
    "detected_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_health_incidents" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "status" varchar(24) NOT NULL,
    "severity" varchar(16) NOT NULL,
    "error_code" varchar(64) NOT NULL,
    "reason" text,
    "technical_error" text,
    "diagnostic_stages" json,
    "detected_at" timestamp(0) without time zone NOT NULL,
    "last_occurred_at" timestamp(0) without time zone NOT NULL,
    "resolved_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_health_states" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "active_incident_id" bigint,
    "status" varchar(24) DEFAULT 'healthy' NOT NULL,
    "severity" varchar(16),
    "error_code" varchar(64),
    "reason" text,
    "technical_error" text,
    "diagnostic_stages" json,
    "consecutive_failures" integer DEFAULT 0 NOT NULL,
    "first_failure_at" timestamp(0) without time zone,
    "last_checked_at" timestamp(0) without time zone,
    "last_success_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_keywords" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "phrase_kind" varchar(32),
    "seo_intent" varchar(32),
    "is_seo_keyword" boolean DEFAULT false NOT NULL,
    "is_anchor_candidate" boolean DEFAULT false NOT NULL,
    "is_ambiguous" boolean DEFAULT false NOT NULL,
    "keyword_score" numeric(8, 4),
    "confidence" numeric(5, 2),
    "review_state" varchar(32),
    "source" varchar(32),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_link_catalog" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "wordpress_id" bigint,
    "url" varchar(2048) NOT NULL,
    "url_hash" varchar(64) NOT NULL,
    "canonical" varchar(2048),
    "slug" varchar(255),
    "title" varchar(512),
    "status" varchar(32) DEFAULT 'publish' NOT NULL,
    "type" varchar(64) DEFAULT 'article' NOT NULL,
    "content_hash" varchar(64),
    "source" varchar(32) DEFAULT 'wordpress' NOT NULL,
    "updated_at_wp" timestamp(0) without time zone,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone,
    "inactive_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_link_exclusions" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "url" varchar(2048),
    "url_hash" varchar(64),
    "wordpress_id" bigint,
    "reason" varchar(255),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_manual_links" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "keyword" varchar(255),
    "url" varchar(2048) NOT NULL,
    "url_hash" varchar(64) NOT NULL,
    "is_locked" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_batches" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "run_id" bigint,
    "checksum" varchar(64) NOT NULL,
    "mode" varchar(16) DEFAULT 'delta' NOT NULL,
    "cursor" varchar(255),
    "has_more" boolean DEFAULT false NOT NULL,
    "payload_json" text NOT NULL,
    "applied_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_checkpoints" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "purpose" varchar(64) NOT NULL,
    "from_mode" varchar(32),
    "to_mode" varchar(32),
    "actor_type" varchar(32),
    "actor_id" bigint,
    "reason" varchar(500),
    "snapshot" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_comparison_diffs" (
    "id" bigserial NOT NULL,
    "run_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "group_key" varchar(32) NOT NULL,
    "entity_key" varchar(191),
    "classification" varchar(64) NOT NULL,
    "reason_code" varchar(64) NOT NULL,
    "message" varchar(500),
    "legacy_value" json,
    "v2_value" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_comparison_runs" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "public_ref" varchar(40) NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "scope" varchar(32) DEFAULT 'summary' NOT NULL,
    "blocking_count" integer DEFAULT 0 NOT NULL,
    "needs_review_count" integer DEFAULT 0 NOT NULL,
    "expected_count" integer DEFAULT 0 NOT NULL,
    "summary" json,
    "export_path" varchar(500),
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_cutover_states" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "mode" varchar(32) DEFAULT 'legacy_active' NOT NULL,
    "previous_mode" varchar(32),
    "checkpoint_id" bigint,
    "shadow_started_at" timestamp(0) without time zone,
    "activated_at" timestamp(0) without time zone,
    "rolled_back_at" timestamp(0) without time zone,
    "metrics" json,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_heartbeats" (
    "id" bigserial NOT NULL,
    "channel" varchar(64) NOT NULL,
    "last_seen_at" timestamp(0) without time zone,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_inbound_events" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "event_id" varchar(128),
    "idempotency_key" varchar(128) NOT NULL,
    "operation_id" varchar(64),
    "event_type" varchar(64) NOT NULL,
    "wordpress_id" bigint,
    "status" varchar(32) DEFAULT 'received' NOT NULL,
    "schema_version" varchar(32) DEFAULT 'site_sync.v1' NOT NULL,
    "attempts" integer DEFAULT 0 NOT NULL,
    "last_error_code" varchar(64),
    "last_error_message" text,
    "retry_after" timestamp(0) without time zone,
    "hashes" json,
    "payload" json,
    "meta" json,
    "occurred_at" timestamp(0) without time zone,
    "received_at" timestamp(0) without time zone,
    "processed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_locks" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "owner_token" varchar(64) NOT NULL,
    "lock_type" varchar(32) DEFAULT 'sync' NOT NULL,
    "expires_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_provider_timeline" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "provider" varchar(64) NOT NULL,
    "provider_version" varchar(64),
    "edition" varchar(64),
    "started_at" timestamp(0) without time zone,
    "ended_at" timestamp(0) without time zone,
    "reason" varchar(191),
    "manifest_snippet" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_repair_plans" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "public_ref" varchar(40) NOT NULL,
    "status" varchar(32) DEFAULT 'preview' NOT NULL,
    "dry_run" boolean DEFAULT true NOT NULL,
    "items" json,
    "result" json,
    "actor_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_run_steps" (
    "id" bigserial NOT NULL,
    "run_id" bigint NOT NULL,
    "step_key" varchar(64) NOT NULL,
    "step_order" smallint DEFAULT 0 NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "attempt_count" integer DEFAULT 0 NOT NULL,
    "last_error_code" varchar(64),
    "metrics" json,
    "checkpoint" json,
    "error_message" text,
    "retry_after" timestamp(0) without time zone,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_runs" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "public_ref" varchar(64) NOT NULL,
    "mode" varchar(16) DEFAULT 'delta' NOT NULL,
    "protocol_version" varchar(8) DEFAULT '2' NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "current_step" varchar(64),
    "cursor" varchar(255),
    "run_token" varchar(64),
    "resumable" boolean DEFAULT true NOT NULL,
    "triggered_by" bigint,
    "trigger_source" varchar(32) DEFAULT 'ui' NOT NULL,
    "counters" json,
    "warnings" json,
    "meta" json,
    "error_message" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_site_sync_v3_receipts" (
    "id" bigserial NOT NULL,
    "run_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "resource" varchar(64) NOT NULL,
    "processing_job_number" integer DEFAULT 0 NOT NULL,
    "cursor_before" json,
    "cursor_after" json,
    "item_count" integer DEFAULT 0 NOT NULL,
    "upsert_count" integer DEFAULT 0 NOT NULL,
    "delete_count" integer DEFAULT 0 NOT NULL,
    "checksum" varchar(64),
    "wp_request_ms" integer DEFAULT 0 NOT NULL,
    "decode_ms" integer DEFAULT 0 NOT NULL,
    "db_ms" integer DEFAULT 0 NOT NULL,
    "total_ms" integer DEFAULT 0 NOT NULL,
    "query_count" integer DEFAULT 0 NOT NULL,
    "status" varchar(32) DEFAULT 'ok' NOT NULL,
    "error_code" varchar(64),
    "error_message" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_tasks" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" text,
    "flow_data" json,
    "output_type" varchar(16) DEFAULT 'text' NOT NULL,
    "is_active" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_topic_grouping_runs" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "provider" varchar(64) NOT NULL,
    "rebuild_mode" varchar(32) DEFAULT 'preserve_existing' NOT NULL,
    "external_analysis_id" varchar(64),
    "input_hash" varchar(64) NOT NULL,
    "plan_hash" varchar(64),
    "status" varchar(32) NOT NULL,
    "keyword_count" integer DEFAULT 0 NOT NULL,
    "group_count" integer DEFAULT 0 NOT NULL,
    "unassigned_count" integer DEFAULT 0 NOT NULL,
    "low_confidence_count" integer DEFAULT 0 NOT NULL,
    "model" varchar(255),
    "model_version" varchar(128),
    "algorithm" varchar(128),
    "proposal_payload" json,
    "diagnostics" json,
    "apply_plan_payload" json,
    "error_code" varchar(64),
    "error_message" text,
    "apply_error_code" varchar(64),
    "apply_error_message" text,
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "applied_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_topic_keyword_dna" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "topic_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "value" varchar(120) NOT NULL,
    "facet_type" varchar(32),
    "placement" varchar(16),
    "confidence" varchar(20),
    "source" varchar(32),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_topic_keywords" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "topic_id" bigint NOT NULL,
    "keyword_id" bigint NOT NULL,
    "source" varchar(32) DEFAULT 'recluster' NOT NULL,
    "is_seed" boolean DEFAULT false NOT NULL,
    "is_locked" boolean DEFAULT false NOT NULL,
    "confidence" numeric(5, 2),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_topic_tag_assignments" (
    "topic_id" bigint NOT NULL,
    "tag_id" bigint NOT NULL,
    "source" varchar(16) DEFAULT 'manual' NOT NULL,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "seo_topic_tags" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "name" varchar(255) NOT NULL,
    "slug" varchar(255) NOT NULL,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "seo_topics" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "name" varchar(255) NOT NULL,
    "source" varchar(16) DEFAULT 'auto' NOT NULL,
    "status" varchar(32) DEFAULT 'active' NOT NULL,
    "is_locked" boolean DEFAULT false NOT NULL,
    "mcp_excluded" boolean DEFAULT false NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "keyword_group_id" bigint
);
CREATE TABLE "seo_watermark_settings" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "type" varchar(16) DEFAULT 'none' NOT NULL,
    "auto_watermark" boolean DEFAULT false NOT NULL,
    "text_content" varchar(255),
    "text_color" varchar(7) DEFAULT '#ffffff' NOT NULL,
    "text_size" integer DEFAULT 20 NOT NULL,
    "logo_path" varchar(255),
    "logo_width_pct" smallint DEFAULT 20 NOT NULL,
    "position" varchar(20) DEFAULT 'bottom-right' NOT NULL,
    "opacity" numeric(2, 1) DEFAULT 0.7 NOT NULL,
    "design_config" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_wp_media_backups" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "wp_attachment_id" bigint NOT NULL,
    "backup_path" varchar(255) NOT NULL,
    "original_url" varchar(2048),
    "mime_type" varchar(100),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_wp_media_edited_pending" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "wp_attachment_id" bigint NOT NULL,
    "seo_media_id" bigint NOT NULL,
    "path" varchar(255) NOT NULL,
    "original_wp_url" varchar(2048),
    "edited_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "task_test_results" (
    "id" bigserial NOT NULL,
    "task_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "status" varchar(32) DEFAULT 'completed' NOT NULL,
    "input_snapshot" json,
    "resolved_context" json,
    "step_results" json,
    "error_message" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "wordpress_article_links" (
    "id" bigserial NOT NULL,
    "article_id" bigint NOT NULL,
    "site_id" bigint,
    "wp_post_id" bigint,
    "sync_status" varchar(32) DEFAULT 'idle' NOT NULL,
    "sync_job_id" bigint,
    "last_synced_at" timestamp(0) without time zone,
    "external_modified_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "observed_post_status" varchar(32),
    "observed_permalink" varchar(500),
    "observed_modified_at" timestamp(0) without time zone,
    "observed_at" timestamp(0) without time zone,
    "reconcile_status" varchar(32),
    "last_seen_sync_generation" bigint
);
CREATE TABLE "wordpress_side_effect_attempts" (
    "id" bigserial NOT NULL,
    "operation" varchar(64) NOT NULL,
    "origin" varchar(32) NOT NULL,
    "correlation_id" varchar(64) NOT NULL,
    "automation_execution_id" bigint,
    "automation_node_execution_id" bigint,
    "user_id" bigint,
    "article_id" bigint,
    "site_id" bigint,
    "idempotency_key" varchar(128),
    "status" varchar(32) NOT NULL,
    "blocked_reason" varchar(500),
    "remote_post_id" bigint,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "completed_at" timestamp(0) without time zone
);


ALTER TABLE "article_editor_sessions" ADD PRIMARY KEY ("id");
CREATE INDEX "article_editor_sessions_active_idx" ON "article_editor_sessions" ("article_id", "status", "expires_at");
CREATE INDEX "article_editor_sessions_article_id_index" ON "article_editor_sessions" ("article_id");
CREATE INDEX "article_editor_sessions_client_instance_id_index" ON "article_editor_sessions" ("client_instance_id");
CREATE INDEX "article_editor_sessions_expires_at_index" ON "article_editor_sessions" ("expires_at");
CREATE INDEX "article_editor_sessions_site_id_index" ON "article_editor_sessions" ("site_id");
CREATE INDEX "article_editor_sessions_status_index" ON "article_editor_sessions" ("status");
CREATE INDEX "article_editor_sessions_takeover_by_user_id_index" ON "article_editor_sessions" ("takeover_by_user_id");
CREATE INDEX "article_editor_sessions_user_id_index" ON "article_editor_sessions" ("user_id");
ALTER TABLE "article_media_states" ADD PRIMARY KEY ("id");
CREATE INDEX "article_media_states_article_id_index" ON "article_media_states" ("article_id");
CREATE UNIQUE INDEX "article_media_states_article_role_unique" ON "article_media_states" ("article_id", "role");
CREATE INDEX "article_media_states_media_id_index" ON "article_media_states" ("media_id");
CREATE INDEX "article_media_states_role_index" ON "article_media_states" ("role");
CREATE INDEX "article_media_states_status_index" ON "article_media_states" ("status");
ALTER TABLE "article_meta" ADD PRIMARY KEY ("id");
CREATE INDEX "article_meta_article_id_meta_key_index" ON "article_meta" ("article_id", "meta_key");
ALTER TABLE "article_product_reviews" ADD PRIMARY KEY ("id");
CREATE INDEX "apr_article_status_index" ON "article_product_reviews" ("article_id", "status");
CREATE UNIQUE INDEX "apr_connection_idempotency_unique" ON "article_product_reviews" ("connection_id", "idempotency_key");
CREATE INDEX "article_product_reviews_article_id_index" ON "article_product_reviews" ("article_id");
CREATE INDEX "article_product_reviews_connection_id_index" ON "article_product_reviews" ("connection_id");
CREATE INDEX "article_product_reviews_content_hash_index" ON "article_product_reviews" ("content_hash");
CREATE INDEX "article_product_reviews_generation_batch_id_index" ON "article_product_reviews" ("generation_batch_id");
CREATE INDEX "article_product_reviews_publish_execution_id_index" ON "article_product_reviews" ("publish_execution_id");
CREATE INDEX "article_product_reviews_site_id_index" ON "article_product_reviews" ("site_id");
CREATE INDEX "article_product_reviews_status_index" ON "article_product_reviews" ("status");
CREATE INDEX "article_product_reviews_wp_comment_id_index" ON "article_product_reviews" ("wp_comment_id");
CREATE INDEX "article_product_reviews_wp_post_id_index" ON "article_product_reviews" ("wp_post_id");
ALTER TABLE "article_wp_content_cache" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "article_wp_content_cache_article_id_unique" ON "article_wp_content_cache" ("article_id");
CREATE INDEX "article_wp_content_cache_expires_at_index" ON "article_wp_content_cache" ("expires_at");
CREATE INDEX "article_wp_content_cache_wp_content_hash_index" ON "article_wp_content_cache" ("wp_content_hash");
CREATE INDEX "article_wp_content_cache_wp_post_id_index" ON "article_wp_content_cache" ("wp_post_id");
ALTER TABLE "articles" ADD PRIMARY KEY ("id");
CREATE INDEX "articles_last_ai_content_at_index" ON "articles" ("last_ai_content_at");
CREATE INDEX "articles_last_manual_saved_at_index" ON "articles" ("last_manual_saved_at");
CREATE INDEX "articles_parent_id_index" ON "articles" ("parent_id");
CREATE INDEX "articles_review_status_index" ON "articles" ("review_status");
CREATE INDEX "articles_site_id_index" ON "articles" ("site_id");
CREATE INDEX "articles_site_id_status_type_index" ON "articles" ("site_id", "status");
CREATE INDEX "articles_slug_index" ON "articles" ("slug");
CREATE INDEX "articles_translation_group_id_index" ON "articles" ("translation_group_id");
CREATE INDEX "articles_user_id_index" ON "articles" ("user_id");
ALTER TABLE "client_transfer_ledger" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "client_transfer_ledger_run_ref_unique" ON "client_transfer_ledger" ("run_id", "source_ref");
ALTER TABLE "keyword_group_metric_snapshots" ADD PRIMARY KEY ("id");
CREATE INDEX "keyword_group_metric_snapshots_checked_at_index" ON "keyword_group_metric_snapshots" ("checked_at");
CREATE INDEX "keyword_group_metric_snapshots_keyword_id_index" ON "keyword_group_metric_snapshots" ("keyword_id");
CREATE INDEX "keyword_group_metric_snapshots_rank_group_id_index" ON "keyword_group_metric_snapshots" ("rank_group_id");
CREATE INDEX "keyword_group_metric_snapshots_rank_group_item_id_index" ON "keyword_group_metric_snapshots" ("rank_group_item_id");
CREATE INDEX "keyword_group_metric_snapshots_run_id_index" ON "keyword_group_metric_snapshots" ("run_id");
CREATE INDEX "kgms_group_item_metric_checked" ON "keyword_group_metric_snapshots" ("rank_group_id", "rank_group_item_id", "metric_type", "checked_at");
ALTER TABLE "keyword_meta" ADD PRIMARY KEY ("id");
CREATE INDEX "keyword_meta_keyword_id_index" ON "keyword_meta" ("keyword_id");
CREATE UNIQUE INDEX "keyword_meta_keyword_key_unique" ON "keyword_meta" ("keyword_id", "meta_key");
ALTER TABLE "keyword_rank_check_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "keyword_rank_check_runs_comparison_batch_id_index" ON "keyword_rank_check_runs" ("comparison_batch_id");
CREATE INDEX "keyword_rank_check_runs_rank_group_id_index" ON "keyword_rank_check_runs" ("rank_group_id");
CREATE INDEX "keyword_rank_check_runs_site_id_index" ON "keyword_rank_check_runs" ("site_id");
CREATE INDEX "keyword_rank_check_runs_user_id_index" ON "keyword_rank_check_runs" ("user_id");
ALTER TABLE "keyword_rank_snapshots" ADD PRIMARY KEY ("id");
CREATE INDEX "keyword_rank_snapshots_checked_at_index" ON "keyword_rank_snapshots" ("checked_at");
CREATE INDEX "keyword_rank_snapshots_connection_id_index" ON "keyword_rank_snapshots" ("connection_id");
CREATE INDEX "keyword_rank_snapshots_keyword_id_index" ON "keyword_rank_snapshots" ("keyword_id");
CREATE INDEX "keyword_rank_snapshots_rank_group_id_index" ON "keyword_rank_snapshots" ("rank_group_id");
CREATE INDEX "keyword_rank_snapshots_rank_group_item_id_index" ON "keyword_rank_snapshots" ("rank_group_item_id");
CREATE INDEX "keyword_rank_snapshots_run_id_index" ON "keyword_rank_snapshots" ("run_id");
CREATE INDEX "keyword_rank_snapshots_site_id_index" ON "keyword_rank_snapshots" ("site_id");
CREATE INDEX "keyword_rank_snapshots_site_id_keyword_id_checked_at_index" ON "keyword_rank_snapshots" ("site_id", "keyword_id", "checked_at");
CREATE INDEX "krs_site_provider_kw_checked" ON "keyword_rank_snapshots" ("site_id", "provider", "keyword_id", "checked_at");
ALTER TABLE "keyword_review_histories" ADD PRIMARY KEY ("id");
CREATE INDEX "keyword_review_histories_article_id_index" ON "keyword_review_histories" ("article_id");
CREATE INDEX "keyword_review_histories_keyword_id_created_at_index" ON "keyword_review_histories" ("keyword_id", "created_at");
CREATE INDEX "keyword_review_histories_keyword_id_index" ON "keyword_review_histories" ("keyword_id");
CREATE INDEX "keyword_review_histories_reason_id_index" ON "keyword_review_histories" ("reason_id");
ALTER TABLE "keyword_review_reasons" ADD PRIMARY KEY ("id");
CREATE INDEX "keyword_review_reasons_workspace_id_index" ON "keyword_review_reasons" ("workspace_id");
CREATE INDEX "keyword_review_reasons_workspace_id_is_active_sort_order_index" ON "keyword_review_reasons" ("workspace_id", "is_active", "sort_order");
ALTER TABLE "keywords" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "keywords_phrase_unique" ON "keywords" (seo_phrase_key("phrase"));
CREATE INDEX "keywords_review_status_index" ON "keywords" ("review_status");
CREATE INDEX "keywords_review_status_reviewed_at_index" ON "keywords" ("review_status", "reviewed_at");
CREATE INDEX "keywords_source_idx" ON "keywords" ("source");
CREATE INDEX "keywords_source_index" ON "keywords" ("source");
ALTER TABLE "migrations" ADD PRIMARY KEY ("id");
ALTER TABLE "prompt_parts" ADD PRIMARY KEY ("id");
CREATE INDEX "prompt_parts_prompt_id_foreign" ON "prompt_parts" ("prompt_id");
ALTER TABLE "prompt_result_routing_attempts" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "pr_routing_attempts_result_seq_unique" ON "prompt_result_routing_attempts" ("prompt_result_id", "sequence");
CREATE INDEX "pr_routing_attempts_time_addon_module_idx" ON "prompt_result_routing_attempts" ("created_at", "addon", "module");
CREATE INDEX "prompt_result_routing_attempts_action_index" ON "prompt_result_routing_attempts" ("action");
CREATE INDEX "prompt_result_routing_attempts_addon_index" ON "prompt_result_routing_attempts" ("addon");
CREATE INDEX "prompt_result_routing_attempts_connection_id_index" ON "prompt_result_routing_attempts" ("connection_id");
CREATE INDEX "prompt_result_routing_attempts_module_index" ON "prompt_result_routing_attempts" ("module");
CREATE INDEX "prompt_result_routing_attempts_prompt_result_id_index" ON "prompt_result_routing_attempts" ("prompt_result_id");
ALTER TABLE "prompt_results" ADD PRIMARY KEY ("id");
CREATE INDEX "prompt_results_canonical_prompt_key_index" ON "prompt_results" ("canonical_prompt_key");
CREATE INDEX "prompt_results_content_project_id_index" ON "prompt_results" ("content_project_id");
CREATE INDEX "prompt_results_correlation_id_index" ON "prompt_results" ("correlation_id");
CREATE INDEX "prompt_results_failure_category_index" ON "prompt_results" ("failure_category");
CREATE INDEX "prompt_results_project_item_id_index" ON "prompt_results" ("project_item_id");
CREATE INDEX "prompt_results_prompt_id_foreign" ON "prompt_results" ("prompt_id");
CREATE INDEX "prompt_results_prompt_version_id_index" ON "prompt_results" ("prompt_version_id");
CREATE INDEX "prompt_results_run_id_index" ON "prompt_results" ("run_id");
CREATE INDEX "prompt_results_site_id_index" ON "prompt_results" ("site_id");
CREATE INDEX "prompt_results_user_id_index" ON "prompt_results" ("user_id");
ALTER TABLE "prompt_versions" ADD PRIMARY KEY ("id");
CREATE INDEX "prompt_versions_content_fingerprint_index" ON "prompt_versions" ("content_fingerprint");
CREATE INDEX "prompt_versions_created_by_index" ON "prompt_versions" ("created_by");
CREATE INDEX "prompt_versions_prompt_id_index" ON "prompt_versions" ("prompt_id");
CREATE INDEX "prompt_versions_prompt_label_idx" ON "prompt_versions" ("prompt_id", "version_label");
CREATE UNIQUE INDEX "prompt_versions_prompt_sequence_unique" ON "prompt_versions" ("prompt_id", "sequence");
ALTER TABLE "prompts" ADD PRIMARY KEY ("id");
CREATE INDEX "prompts_ai_connection_id_index" ON "prompts" ("ai_connection_id");
CREATE INDEX "prompts_current_prompt_version_id_index" ON "prompts" ("current_prompt_version_id");
CREATE INDEX "prompts_hook_key_index" ON "prompts" ("hook_key");
CREATE UNIQUE INDEX "prompts_portable_uuid_unique" ON "prompts" ("portable_uuid");
CREATE INDEX "prompts_user_id_index" ON "prompts" ("user_id");
ALTER TABLE "publishing_article_states" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "publishing_article_states_article_id_unique" ON "publishing_article_states" ("article_id");
CREATE INDEX "publishing_article_states_platform_index" ON "publishing_article_states" ("platform");
CREATE INDEX "publishing_article_states_publication_status_index" ON "publishing_article_states" ("publication_status");
CREATE INDEX "publishing_article_states_published_at_index" ON "publishing_article_states" ("published_at");
ALTER TABLE "seo_article_ai_history_applies" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_ai_history_applies_article_id_index" ON "seo_article_ai_history_applies" ("article_id");
CREATE INDEX "seo_article_ai_history_applies_article_ref_idx" ON "seo_article_ai_history_applies" ("article_id", "artifact_ref");
CREATE INDEX "seo_article_ai_history_applies_artifact_ref_index" ON "seo_article_ai_history_applies" ("artifact_ref");
ALTER TABLE "seo_article_ai_history_tombstones" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_ai_history_tombstones_article_id_index" ON "seo_article_ai_history_tombstones" ("article_id");
CREATE INDEX "seo_article_ai_history_tombstones_article_ref_idx" ON "seo_article_ai_history_tombstones" ("article_id", "artifact_ref");
ALTER TABLE "seo_article_cta_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_cta_runs_article_id_created_at_index" ON "seo_article_cta_runs" ("article_id", "created_at");
CREATE UNIQUE INDEX "seo_article_cta_runs_article_id_idempotency_key_unique" ON "seo_article_cta_runs" ("article_id", "idempotency_key");
ALTER TABLE "seo_article_headings" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_headings_article_id_foreign" ON "seo_article_headings" ("article_id");
CREATE INDEX "seo_article_headings_heading_slug_index" ON "seo_article_headings" ("heading_slug");
CREATE INDEX "seo_article_headings_parent_id_foreign" ON "seo_article_headings" ("parent_id");
ALTER TABLE "seo_article_index_checks" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_index_checks_article_id_checked_at_index" ON "seo_article_index_checks" ("article_id", "checked_at");
CREATE INDEX "seo_article_index_checks_article_id_index" ON "seo_article_index_checks" ("article_id");
CREATE INDEX "seo_article_index_checks_checked_at_index" ON "seo_article_index_checks" ("checked_at");
CREATE INDEX "seo_article_index_checks_checked_by_index" ON "seo_article_index_checks" ("checked_by");
CREATE INDEX "seo_article_index_checks_effective_health_index" ON "seo_article_index_checks" ("effective_health");
CREATE INDEX "seo_article_index_checks_site_id_checked_at_index" ON "seo_article_index_checks" ("site_id", "checked_at");
CREATE INDEX "seo_article_index_checks_site_id_index" ON "seo_article_index_checks" ("site_id");
CREATE INDEX "seo_article_index_checks_source_index" ON "seo_article_index_checks" ("source");
CREATE INDEX "seo_article_index_checks_status_index" ON "seo_article_index_checks" ("status");
ALTER TABLE "seo_article_index_health" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_article_index_health_article_id_unique" ON "seo_article_index_health" ("article_id");
CREATE INDEX "seo_article_index_health_current_status_index" ON "seo_article_index_health" ("current_status");
CREATE INDEX "seo_article_index_health_last_checked_at_index" ON "seo_article_index_health" ("last_checked_at");
CREATE INDEX "seo_article_index_health_site_id_current_status_index" ON "seo_article_index_health" ("site_id", "current_status");
CREATE INDEX "seo_article_index_health_site_id_index" ON "seo_article_index_health" ("site_id");
CREATE INDEX "seo_article_index_health_site_id_last_checked_at_index" ON "seo_article_index_health" ("site_id", "last_checked_at");
ALTER TABLE "seo_article_language_issues" ADD PRIMARY KEY ("id");
CREATE INDEX "language_issues_article_status_index" ON "seo_article_language_issues" ("article_id", "status");
CREATE INDEX "language_issues_generation_index" ON "seo_article_language_issues" ("generation_run_id", "prompt_result_id");
CREATE INDEX "language_issues_pending_group_index" ON "seo_article_language_issues" ("status", "target_language", "site_id");
CREATE UNIQUE INDEX "seo_article_language_issues_issue_fingerprint_unique" ON "seo_article_language_issues" ("issue_fingerprint");
CREATE INDEX "seo_article_language_issues_repair_batch_id_foreign" ON "seo_article_language_issues" ("repair_batch_id");
ALTER TABLE "seo_article_language_repair_batches" ADD PRIMARY KEY ("id");
CREATE INDEX "language_repair_batches_pending_group_index" ON "seo_article_language_repair_batches" ("status", "target_language", "routing_owner_type", "routing_owner_id");
ALTER TABLE "seo_article_profiles" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_article_profiles_article_id_unique" ON "seo_article_profiles" ("article_id");
CREATE INDEX "seo_article_profiles_content_hash_index" ON "seo_article_profiles" ("content_hash");
CREATE INDEX "seo_article_profiles_focus_keyword_index" ON "seo_article_profiles" ("focus_keyword");
CREATE INDEX "seo_article_profiles_indexed_at_index" ON "seo_article_profiles" ("indexed_at");
CREATE INDEX "seo_article_profiles_meta_hash_index" ON "seo_article_profiles" ("meta_hash");
CREATE INDEX "seo_article_profiles_synced_at_index" ON "seo_article_profiles" ("synced_at");
ALTER TABLE "seo_article_remote_snapshots" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_remote_snapshots_article_id_index" ON "seo_article_remote_snapshots" ("article_id");
CREATE INDEX "seo_article_remote_snapshots_content_hash_index" ON "seo_article_remote_snapshots" ("content_hash");
CREATE INDEX "seo_article_remote_snapshots_remote_change_available_index" ON "seo_article_remote_snapshots" ("remote_change_available");
CREATE INDEX "seo_article_remote_snapshots_site_id_index" ON "seo_article_remote_snapshots" ("site_id");
CREATE UNIQUE INDEX "seo_article_remote_snapshots_site_id_wordpress_id_unique" ON "seo_article_remote_snapshots" ("site_id", "wordpress_id");
CREATE INDEX "seo_article_remote_snapshots_wordpress_id_index" ON "seo_article_remote_snapshots" ("wordpress_id");
ALTER TABLE "seo_article_reviews" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_reviews_action_type_index" ON "seo_article_reviews" ("action_type");
CREATE INDEX "seo_article_reviews_article_id_index" ON "seo_article_reviews" ("article_id");
CREATE INDEX "seo_article_reviews_created_at_index" ON "seo_article_reviews" ("created_at");
CREATE INDEX "seo_article_reviews_reviewer_id_index" ON "seo_article_reviews" ("reviewer_id");
CREATE INDEX "seo_article_reviews_to_status_index" ON "seo_article_reviews" ("to_status");
ALTER TABLE "seo_article_revisions" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_revisions_article_id_created_at_index" ON "seo_article_revisions" ("article_id", "created_at");
CREATE INDEX "seo_article_revisions_user_id_index" ON "seo_article_revisions" ("user_id");
ALTER TABLE "seo_article_score_sources" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_score_sources_article_id_index" ON "seo_article_score_sources" ("article_id");
CREATE INDEX "seo_article_score_sources_site_id_index" ON "seo_article_score_sources" ("site_id");
CREATE UNIQUE INDEX "seo_article_score_sources_site_id_wordpress_id_source_unique" ON "seo_article_score_sources" ("site_id", "wordpress_id", "source");
CREATE INDEX "seo_article_score_sources_source_index" ON "seo_article_score_sources" ("source");
CREATE INDEX "seo_article_score_sources_wordpress_id_index" ON "seo_article_score_sources" ("wordpress_id");
ALTER TABLE "seo_article_wp_sync_jobs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_article_wp_sync_jobs_article_id_index" ON "seo_article_wp_sync_jobs" ("article_id");
CREATE INDEX "seo_article_wp_sync_jobs_article_id_status_index" ON "seo_article_wp_sync_jobs" ("article_id", "status");
CREATE INDEX "seo_article_wp_sync_jobs_idempotency_key_index" ON "seo_article_wp_sync_jobs" ("idempotency_key");
CREATE INDEX "seo_article_wp_sync_jobs_locked_until_index" ON "seo_article_wp_sync_jobs" ("locked_until");
CREATE INDEX "seo_article_wp_sync_jobs_request_id_index" ON "seo_article_wp_sync_jobs" ("request_id");
CREATE INDEX "seo_article_wp_sync_jobs_site_id_index" ON "seo_article_wp_sync_jobs" ("site_id");
CREATE INDEX "seo_article_wp_sync_jobs_status_index" ON "seo_article_wp_sync_jobs" ("status");
CREATE INDEX "seo_article_wp_sync_jobs_status_locked_until_index" ON "seo_article_wp_sync_jobs" ("status", "locked_until");
CREATE INDEX "seo_article_wp_sync_jobs_worker_id_index" ON "seo_article_wp_sync_jobs" ("worker_id");
ALTER TABLE "seo_content_archive_items" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_content_archive_items_archived_at_index" ON "seo_content_archive_items" ("archived_at");
CREATE INDEX "seo_content_archive_items_archived_by_index" ON "seo_content_archive_items" ("archived_by");
CREATE UNIQUE INDEX "seo_content_archive_items_article_id_unique" ON "seo_content_archive_items" ("article_id");
CREATE INDEX "seo_content_archive_items_completed_at_index" ON "seo_content_archive_items" ("completed_at");
CREATE INDEX "seo_content_archive_items_connected_at_index" ON "seo_content_archive_items" ("connected_at");
CREATE INDEX "seo_content_archive_items_from_project_id_index" ON "seo_content_archive_items" ("from_project_id");
CREATE INDEX "seo_content_archive_items_site_id_archived_at_index" ON "seo_content_archive_items" ("site_id", "archived_at");
CREATE INDEX "seo_content_archive_items_site_id_completed_at_index" ON "seo_content_archive_items" ("site_id", "completed_at");
CREATE INDEX "seo_content_archive_items_site_id_index" ON "seo_content_archive_items" ("site_id");
CREATE INDEX "seo_content_archive_items_task_id_index" ON "seo_content_archive_items" ("task_id");
ALTER TABLE "seo_content_generation_locks" ADD PRIMARY KEY ("id");
CREATE INDEX "scgl_owner_idx" ON "seo_content_generation_locks" ("owner_type", "owner_id");
CREATE UNIQUE INDEX "seo_content_generation_locks_slot_unique" ON "seo_content_generation_locks" ("slot");
ALTER TABLE "seo_content_global_batch_items" ADD PRIMARY KEY ("id");
CREATE INDEX "scgbi_batch_position_idx" ON "seo_content_global_batch_items" ("batch_id", "position");
CREATE INDEX "scgbi_batch_project_status_idx" ON "seo_content_global_batch_items" ("batch_id", "project_id", "status");
CREATE UNIQUE INDEX "scgbi_batch_task_unique" ON "seo_content_global_batch_items" ("batch_id", "task_id");
CREATE INDEX "seo_content_global_batch_items_batch_id_index" ON "seo_content_global_batch_items" ("batch_id");
CREATE INDEX "seo_content_global_batch_items_next_retry_at_index" ON "seo_content_global_batch_items" ("next_retry_at");
CREATE INDEX "seo_content_global_batch_items_project_id_index" ON "seo_content_global_batch_items" ("project_id");
CREATE INDEX "seo_content_global_batch_items_project_run_id_index" ON "seo_content_global_batch_items" ("project_run_id");
CREATE INDEX "seo_content_global_batch_items_status_index" ON "seo_content_global_batch_items" ("status");
ALTER TABLE "seo_content_global_batches" ADD PRIMARY KEY ("id");
CREATE INDEX "scgb_month_status_idx" ON "seo_content_global_batches" ("planning_month", "status");
CREATE INDEX "seo_content_global_batches_current_project_id_index" ON "seo_content_global_batches" ("current_project_id");
CREATE INDEX "seo_content_global_batches_current_project_run_id_index" ON "seo_content_global_batches" ("current_project_run_id");
CREATE INDEX "seo_content_global_batches_planning_month_index" ON "seo_content_global_batches" ("planning_month");
CREATE INDEX "seo_content_global_batches_status_index" ON "seo_content_global_batches" ("status");
CREATE INDEX "seo_content_global_batches_user_id_index" ON "seo_content_global_batches" ("user_id");
ALTER TABLE "seo_content_project_agent_approvals" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_content_project_agent_approvals_expires_at_index" ON "seo_content_project_agent_approvals" ("expires_at");
CREATE INDEX "seo_content_project_agent_approvals_plan_ref_index" ON "seo_content_project_agent_approvals" ("plan_ref");
CREATE UNIQUE INDEX "seo_content_project_agent_approvals_public_ref_unique" ON "seo_content_project_agent_approvals" ("public_ref");
CREATE INDEX "seo_content_project_agent_approvals_site_id_index" ON "seo_content_project_agent_approvals" ("site_id");
CREATE INDEX "seo_content_project_agent_approvals_status_index" ON "seo_content_project_agent_approvals" ("status");
CREATE INDEX "seo_content_project_agent_approvals_step_ref_index" ON "seo_content_project_agent_approvals" ("step_ref");
CREATE INDEX "seo_content_project_agent_approvals_tenant_id_index" ON "seo_content_project_agent_approvals" ("tenant_id");
ALTER TABLE "seo_content_project_agent_plan_steps" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_content_project_agent_plan_steps_idempotency_key_unique" ON "seo_content_project_agent_plan_steps" ("idempotency_key");
CREATE INDEX "seo_content_project_agent_plan_steps_plan_id_index" ON "seo_content_project_agent_plan_steps" ("plan_id");
CREATE UNIQUE INDEX "seo_content_project_agent_plan_steps_public_ref_unique" ON "seo_content_project_agent_plan_steps" ("public_ref");
CREATE INDEX "seo_content_project_agent_plan_steps_status_index" ON "seo_content_project_agent_plan_steps" ("status");
ALTER TABLE "seo_content_project_agent_plans" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_content_project_agent_plans_expires_at_index" ON "seo_content_project_agent_plans" ("expires_at");
CREATE INDEX "seo_content_project_agent_plans_policy_ref_index" ON "seo_content_project_agent_plans" ("policy_ref");
CREATE INDEX "seo_content_project_agent_plans_project_ref_index" ON "seo_content_project_agent_plans" ("project_ref");
CREATE UNIQUE INDEX "seo_content_project_agent_plans_public_ref_unique" ON "seo_content_project_agent_plans" ("public_ref");
CREATE INDEX "seo_content_project_agent_plans_session_ref_index" ON "seo_content_project_agent_plans" ("session_ref");
CREATE INDEX "seo_content_project_agent_plans_site_id_index" ON "seo_content_project_agent_plans" ("site_id");
CREATE INDEX "seo_content_project_agent_plans_status_index" ON "seo_content_project_agent_plans" ("status");
CREATE INDEX "seo_content_project_agent_plans_tenant_id_index" ON "seo_content_project_agent_plans" ("tenant_id");
CREATE INDEX "seo_content_project_agent_plans_trigger_type_index" ON "seo_content_project_agent_plans" ("trigger_type");
ALTER TABLE "seo_content_project_agent_sessions" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_content_project_agent_sessions_expires_at_index" ON "seo_content_project_agent_sessions" ("expires_at");
CREATE INDEX "seo_content_project_agent_sessions_last_activity_at_index" ON "seo_content_project_agent_sessions" ("last_activity_at");
CREATE UNIQUE INDEX "seo_content_project_agent_sessions_public_ref_unique" ON "seo_content_project_agent_sessions" ("public_ref");
CREATE INDEX "seo_content_project_agent_sessions_site_id_index" ON "seo_content_project_agent_sessions" ("site_id");
CREATE INDEX "seo_content_project_agent_sessions_status_index" ON "seo_content_project_agent_sessions" ("status");
CREATE INDEX "seo_content_project_agent_sessions_tenant_id_index" ON "seo_content_project_agent_sessions" ("tenant_id");
ALTER TABLE "seo_content_project_automation_policies" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_content_project_automation_policies_enabled_index" ON "seo_content_project_automation_policies" ("enabled");
CREATE UNIQUE INDEX "seo_content_project_automation_policies_public_ref_unique" ON "seo_content_project_automation_policies" ("public_ref");
CREATE INDEX "seo_content_project_automation_policies_site_id_index" ON "seo_content_project_automation_policies" ("site_id");
CREATE INDEX "seo_content_project_automation_policies_tenant_id_index" ON "seo_content_project_automation_policies" ("tenant_id");
ALTER TABLE "seo_content_project_business_audits" ADD PRIMARY KEY ("id");
CREATE INDEX "cp_biz_audits_article_id_idx" ON "seo_content_project_business_audits" ("article_id");
CREATE INDEX "cp_biz_audits_article_project_idx" ON "seo_content_project_business_audits" ("article_id", "project_id");
CREATE INDEX "cp_biz_audits_project_id_idx" ON "seo_content_project_business_audits" ("project_id");
CREATE INDEX "seo_content_project_business_audits_action_index" ON "seo_content_project_business_audits" ("action");
CREATE INDEX "seo_content_project_business_audits_actor_id_index" ON "seo_content_project_business_audits" ("actor_id");
CREATE INDEX "seo_content_project_business_audits_actor_type_index" ON "seo_content_project_business_audits" ("actor_type");
CREATE INDEX "seo_content_project_business_audits_item_ref_index" ON "seo_content_project_business_audits" ("item_ref");
CREATE INDEX "seo_content_project_business_audits_occurred_at_index" ON "seo_content_project_business_audits" ("occurred_at");
CREATE INDEX "seo_content_project_business_audits_project_ref_index" ON "seo_content_project_business_audits" ("project_ref");
CREATE INDEX "seo_content_project_business_audits_result_index" ON "seo_content_project_business_audits" ("result");
ALTER TABLE "seo_content_project_consumed_ideas" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "scp_consumed_ideas_identity_unique" ON "seo_content_project_consumed_ideas" ("site_id", "source_type", "source_ref");
CREATE INDEX "scp_consumed_ideas_site_source_kw_idx" ON "seo_content_project_consumed_ideas" ("site_id", "source_type", "source_keyword_id");
CREATE INDEX "seo_content_project_consumed_ideas_project_task_id_index" ON "seo_content_project_consumed_ideas" ("project_task_id");
CREATE INDEX "seo_content_project_consumed_ideas_site_id_index" ON "seo_content_project_consumed_ideas" ("site_id");
CREATE INDEX "seo_content_project_consumed_ideas_source_article_id_index" ON "seo_content_project_consumed_ideas" ("source_article_id");
CREATE INDEX "seo_content_project_consumed_ideas_source_keyword_id_index" ON "seo_content_project_consumed_ideas" ("source_keyword_id");
ALTER TABLE "seo_content_project_idea_groups" ADD PRIMARY KEY ("id");
CREATE INDEX "scp_idea_groups_owner_sort_idx" ON "seo_content_project_idea_groups" ("owner_user_id", "sort_order");
ALTER TABLE "seo_content_project_idea_workspaces" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "scp_idea_workspaces_site_unique" ON "seo_content_project_idea_workspaces" ("site_id");
ALTER TABLE "seo_content_project_idempotency_keys" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "cp_idem_unique" ON "seo_content_project_idempotency_keys" ("tenant_key", "action", "idempotency_key");
CREATE INDEX "seo_content_project_idempotency_keys_action_index" ON "seo_content_project_idempotency_keys" ("action");
CREATE INDEX "seo_content_project_idempotency_keys_expires_at_index" ON "seo_content_project_idempotency_keys" ("expires_at");
CREATE INDEX "seo_content_project_idempotency_keys_status_index" ON "seo_content_project_idempotency_keys" ("status");
CREATE INDEX "seo_content_project_idempotency_keys_tenant_key_index" ON "seo_content_project_idempotency_keys" ("tenant_key");
ALTER TABLE "seo_content_project_item_generation_read_states" ADD PRIMARY KEY ("id");
CREATE INDEX "cp_item_gen_read_item_idx" ON "seo_content_project_item_generation_read_states" ("project_item_id");
CREATE INDEX "cp_item_gen_read_project_idx" ON "seo_content_project_item_generation_read_states" ("project_id");
CREATE INDEX "cp_item_gen_read_user_idx" ON "seo_content_project_item_generation_read_states" ("user_id");
CREATE UNIQUE INDEX "cp_item_gen_read_user_item_uidx" ON "seo_content_project_item_generation_read_states" ("user_id", "project_item_id");
CREATE INDEX "cp_item_gen_read_user_project_idx" ON "seo_content_project_item_generation_read_states" ("user_id", "project_id");
ALTER TABLE "seo_content_project_item_origins" ADD PRIMARY KEY ("id");
CREATE INDEX "scp_item_origins_project_source_idx" ON "seo_content_project_item_origins" ("project_id", "source_type", "source_article_id");
CREATE UNIQUE INDEX "scp_item_origins_task_unique" ON "seo_content_project_item_origins" ("project_task_id");
CREATE INDEX "seo_content_project_item_origins_planner_run_id_index" ON "seo_content_project_item_origins" ("planner_run_id");
CREATE INDEX "seo_content_project_item_origins_project_id_index" ON "seo_content_project_item_origins" ("project_id");
CREATE INDEX "seo_content_project_item_origins_project_task_id_index" ON "seo_content_project_item_origins" ("project_task_id");
CREATE INDEX "seo_content_project_item_origins_source_article_id_index" ON "seo_content_project_item_origins" ("source_article_id");
CREATE INDEX "seo_content_project_item_origins_source_fingerprint_index" ON "seo_content_project_item_origins" ("source_fingerprint");
ALTER TABLE "seo_content_project_operations" ADD PRIMARY KEY ("id");
CREATE INDEX "cp_ops_cmd_finished_idx" ON "seo_content_project_operations" ("command", "finished_at");
CREATE INDEX "cp_ops_result_finished_idx" ON "seo_content_project_operations" ("result_code", "finished_at");
CREATE INDEX "seo_content_project_operations_actor_type_index" ON "seo_content_project_operations" ("actor_type");
CREATE INDEX "seo_content_project_operations_command_index" ON "seo_content_project_operations" ("command");
CREATE INDEX "seo_content_project_operations_finished_at_index" ON "seo_content_project_operations" ("finished_at");
CREATE INDEX "seo_content_project_operations_item_ref_index" ON "seo_content_project_operations" ("item_ref");
CREATE UNIQUE INDEX "seo_content_project_operations_operation_id_unique" ON "seo_content_project_operations" ("operation_id");
CREATE INDEX "seo_content_project_operations_project_ref_index" ON "seo_content_project_operations" ("project_ref");
CREATE INDEX "seo_content_project_operations_request_id_index" ON "seo_content_project_operations" ("request_id");
CREATE INDEX "seo_content_project_operations_result_code_index" ON "seo_content_project_operations" ("result_code");
CREATE INDEX "seo_content_project_operations_status_index" ON "seo_content_project_operations" ("status");
CREATE INDEX "seo_content_project_operations_tenant_ref_index" ON "seo_content_project_operations" ("tenant_ref");
ALTER TABLE "seo_content_project_ops_metrics" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "cp_ops_metrics_unique" ON "seo_content_project_ops_metrics" ("metric_key", "bucket_date", "site_id", "project_id");
CREATE INDEX "seo_content_project_ops_metrics_bucket_date_index" ON "seo_content_project_ops_metrics" ("bucket_date");
CREATE INDEX "seo_content_project_ops_metrics_metric_key_index" ON "seo_content_project_ops_metrics" ("metric_key");
CREATE INDEX "seo_content_project_ops_metrics_project_id_index" ON "seo_content_project_ops_metrics" ("project_id");
CREATE INDEX "seo_content_project_ops_metrics_site_id_index" ON "seo_content_project_ops_metrics" ("site_id");
ALTER TABLE "seo_content_project_planner_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "scp_planner_runs_project_source_created_idx" ON "seo_content_project_planner_runs" ("project_id", "source_type", "created_at");
CREATE INDEX "seo_content_project_planner_runs_project_id_index" ON "seo_content_project_planner_runs" ("project_id");
CREATE INDEX "seo_content_project_planner_runs_prompt_result_id_index" ON "seo_content_project_planner_runs" ("prompt_result_id");
CREATE INDEX "seo_content_project_planner_runs_site_id_index" ON "seo_content_project_planner_runs" ("site_id");
ALTER TABLE "seo_content_project_publish_attempts" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_content_project_publish_attempts_article_id_index" ON "seo_content_project_publish_attempts" ("article_id");
CREATE UNIQUE INDEX "seo_content_project_publish_attempts_attempt_ref_unique" ON "seo_content_project_publish_attempts" ("attempt_ref");
CREATE INDEX "seo_content_project_publish_attempts_external_reference_index" ON "seo_content_project_publish_attempts" ("external_reference");
CREATE INDEX "seo_content_project_publish_attempts_idempotency_key_index" ON "seo_content_project_publish_attempts" ("idempotency_key");
CREATE INDEX "seo_content_project_publish_attempts_project_id_index" ON "seo_content_project_publish_attempts" ("project_id");
CREATE INDEX "seo_content_project_publish_attempts_status_index" ON "seo_content_project_publish_attempts" ("status");
CREATE INDEX "seo_content_project_publish_attempts_task_id_index" ON "seo_content_project_publish_attempts" ("task_id");
CREATE INDEX "seo_content_project_publish_attempts_wp_post_id_index" ON "seo_content_project_publish_attempts" ("wp_post_id");
ALTER TABLE "seo_content_project_suggestion_decisions" ADD PRIMARY KEY ("id");
CREATE INDEX "scp_suggestion_decisions_project_decision_idx" ON "seo_content_project_suggestion_decisions" ("project_id", "decision");
CREATE UNIQUE INDEX "scp_suggestion_decisions_project_source_unique" ON "seo_content_project_suggestion_decisions" ("project_id", "source_type", "source_key");
CREATE INDEX "seo_content_project_suggestion_decisions_article_id_index" ON "seo_content_project_suggestion_decisions" ("article_id");
CREATE INDEX "seo_content_project_suggestion_decisions_site_id_index" ON "seo_content_project_suggestion_decisions" ("site_id");
ALTER TABLE "seo_content_project_task_planning_attributions" ADD PRIMARY KEY ("id");
CREATE INDEX "scp_tpa_cluster_idx" ON "seo_content_project_task_planning_attributions" ("cluster_ref");
CREATE INDEX "scp_tpa_month_idx" ON "seo_content_project_task_planning_attributions" ("planning_month");
CREATE INDEX "scp_tpa_run_idx" ON "seo_content_project_task_planning_attributions" ("planner_run_id");
CREATE INDEX "scp_tpa_site_idx" ON "seo_content_project_task_planning_attributions" ("site_id");
CREATE INDEX "scp_tpa_site_month_cluster_idx" ON "seo_content_project_task_planning_attributions" ("site_id", "planning_month", "cluster_ref");
CREATE INDEX "scp_tpa_site_month_idx" ON "seo_content_project_task_planning_attributions" ("site_id", "planning_month");
CREATE INDEX "scp_tpa_src_kw_idx" ON "seo_content_project_task_planning_attributions" ("source_keyword_id");
CREATE INDEX "scp_tpa_status_idx" ON "seo_content_project_task_planning_attributions" ("attribution_status");
CREATE UNIQUE INDEX "scp_tpa_task_unique" ON "seo_content_project_task_planning_attributions" ("project_task_id");
ALTER TABLE "seo_content_project_topic_histories" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "scp_topic_hist_run_topic_unique" ON "seo_content_project_topic_histories" ("planner_run_id", "topic_ref");
CREATE INDEX "scp_topic_hist_site_month_idx" ON "seo_content_project_topic_histories" ("site_id", "planning_month");
CREATE INDEX "seo_content_project_topic_histories_planner_run_id_index" ON "seo_content_project_topic_histories" ("planner_run_id");
CREATE INDEX "seo_content_project_topic_histories_planning_month_index" ON "seo_content_project_topic_histories" ("planning_month");
CREATE INDEX "seo_content_project_topic_histories_site_id_index" ON "seo_content_project_topic_histories" ("site_id");
ALTER TABLE "seo_faqs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_faqs_article_id_index" ON "seo_faqs" ("article_id");
ALTER TABLE "seo_findings" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_findings_fingerprint_index" ON "seo_findings" ("fingerprint");
CREATE INDEX "seo_findings_severity_index" ON "seo_findings" ("severity");
CREATE UNIQUE INDEX "seo_findings_site_id_fingerprint_unique" ON "seo_findings" ("site_id", "fingerprint");
CREATE INDEX "seo_findings_site_id_index" ON "seo_findings" ("site_id");
CREATE INDEX "seo_findings_status_index" ON "seo_findings" ("status");
CREATE INDEX "seo_findings_type_index" ON "seo_findings" ("type");
ALTER TABLE "seo_gsc_daily_metrics" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_gsc_daily_metrics_property_date_idx" ON "seo_gsc_daily_metrics" ("property_id", "metric_date");
CREATE UNIQUE INDEX "seo_gsc_daily_metrics_property_hash_unique" ON "seo_gsc_daily_metrics" ("property_id", "data_hash");
CREATE INDEX "seo_gsc_daily_metrics_property_id_index" ON "seo_gsc_daily_metrics" ("property_id");
CREATE INDEX "seo_gsc_daily_metrics_property_page_hash_idx" ON "seo_gsc_daily_metrics" ("property_id", "normalized_page_hash");
CREATE INDEX "seo_gsc_daily_metrics_property_query_hash_idx" ON "seo_gsc_daily_metrics" ("property_id", "normalized_query_hash");
CREATE INDEX "seo_gsc_daily_metrics_site_id_index" ON "seo_gsc_daily_metrics" ("site_id");
CREATE INDEX "seo_gsc_daily_metrics_tenant_id_index" ON "seo_gsc_daily_metrics" ("tenant_id");
ALTER TABLE "seo_gsc_opportunities" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_gsc_opportunities_opportunity_type_index" ON "seo_gsc_opportunities" ("opportunity_type");
CREATE INDEX "seo_gsc_opportunities_page_mapping_ref_index" ON "seo_gsc_opportunities" ("page_mapping_ref");
CREATE UNIQUE INDEX "seo_gsc_opportunities_property_fingerprint_unique" ON "seo_gsc_opportunities" ("property_id", "fingerprint");
CREATE INDEX "seo_gsc_opportunities_property_id_index" ON "seo_gsc_opportunities" ("property_id");
CREATE UNIQUE INDEX "seo_gsc_opportunities_public_ref_unique" ON "seo_gsc_opportunities" ("public_ref");
CREATE INDEX "seo_gsc_opportunities_query_mapping_ref_index" ON "seo_gsc_opportunities" ("query_mapping_ref");
CREATE INDEX "seo_gsc_opportunities_risk_level_index" ON "seo_gsc_opportunities" ("risk_level");
CREATE INDEX "seo_gsc_opportunities_scope_ref_index" ON "seo_gsc_opportunities" ("scope_ref");
CREATE INDEX "seo_gsc_opportunities_scope_type_index" ON "seo_gsc_opportunities" ("scope_type");
CREATE INDEX "seo_gsc_opportunities_site_id_index" ON "seo_gsc_opportunities" ("site_id");
CREATE INDEX "seo_gsc_opportunities_status_index" ON "seo_gsc_opportunities" ("status");
CREATE INDEX "seo_gsc_opportunities_tenant_id_index" ON "seo_gsc_opportunities" ("tenant_id");
ALTER TABLE "seo_gsc_page_mappings" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_gsc_page_mappings_article_ref_index" ON "seo_gsc_page_mappings" ("article_ref");
CREATE INDEX "seo_gsc_page_mappings_content_project_ref_index" ON "seo_gsc_page_mappings" ("content_project_ref");
CREATE INDEX "seo_gsc_page_mappings_mapping_type_index" ON "seo_gsc_page_mappings" ("mapping_type");
CREATE INDEX "seo_gsc_page_mappings_project_item_ref_index" ON "seo_gsc_page_mappings" ("project_item_ref");
CREATE INDEX "seo_gsc_page_mappings_property_id_index" ON "seo_gsc_page_mappings" ("property_id");
CREATE UNIQUE INDEX "seo_gsc_page_mappings_property_identity_unique" ON "seo_gsc_page_mappings" ("property_id", "identity_hash");
CREATE UNIQUE INDEX "seo_gsc_page_mappings_public_ref_unique" ON "seo_gsc_page_mappings" ("public_ref");
CREATE INDEX "seo_gsc_page_mappings_site_id_index" ON "seo_gsc_page_mappings" ("site_id");
CREATE INDEX "seo_gsc_page_mappings_status_index" ON "seo_gsc_page_mappings" ("status");
CREATE INDEX "seo_gsc_page_mappings_tenant_id_index" ON "seo_gsc_page_mappings" ("tenant_id");
ALTER TABLE "seo_gsc_performance_aggregates" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_gsc_performance_aggregates_period_type_index" ON "seo_gsc_performance_aggregates" ("period_type");
CREATE UNIQUE INDEX "seo_gsc_performance_aggregates_property_hash_unique" ON "seo_gsc_performance_aggregates" ("property_id", "data_hash");
CREATE INDEX "seo_gsc_performance_aggregates_property_id_index" ON "seo_gsc_performance_aggregates" ("property_id");
CREATE UNIQUE INDEX "seo_gsc_performance_aggregates_public_ref_unique" ON "seo_gsc_performance_aggregates" ("public_ref");
CREATE INDEX "seo_gsc_performance_aggregates_scope_period_idx" ON "seo_gsc_performance_aggregates" ("property_id", "scope_type", "period_type", "date_from", "date_to");
CREATE INDEX "seo_gsc_performance_aggregates_scope_ref_index" ON "seo_gsc_performance_aggregates" ("scope_ref");
CREATE INDEX "seo_gsc_performance_aggregates_scope_type_index" ON "seo_gsc_performance_aggregates" ("scope_type");
CREATE INDEX "seo_gsc_performance_aggregates_site_id_index" ON "seo_gsc_performance_aggregates" ("site_id");
CREATE INDEX "seo_gsc_performance_aggregates_tenant_id_index" ON "seo_gsc_performance_aggregates" ("tenant_id");
ALTER TABLE "seo_gsc_properties" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_gsc_properties_identity_unique" ON "seo_gsc_properties" ("tenant_id", "site_id", "identity_hash");
CREATE INDEX "seo_gsc_properties_legacy_mapping_id_index" ON "seo_gsc_properties" ("legacy_mapping_id");
CREATE INDEX "seo_gsc_properties_property_type_index" ON "seo_gsc_properties" ("property_type");
CREATE INDEX "seo_gsc_properties_provider_key_index" ON "seo_gsc_properties" ("provider_key");
CREATE UNIQUE INDEX "seo_gsc_properties_public_ref_unique" ON "seo_gsc_properties" ("public_ref");
CREATE INDEX "seo_gsc_properties_site_id_index" ON "seo_gsc_properties" ("site_id");
CREATE INDEX "seo_gsc_properties_status_index" ON "seo_gsc_properties" ("status");
CREATE INDEX "seo_gsc_properties_tenant_id_index" ON "seo_gsc_properties" ("tenant_id");
ALTER TABLE "seo_gsc_query_mappings" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_gsc_query_mappings_keyword_id_index" ON "seo_gsc_query_mappings" ("keyword_id");
CREATE INDEX "seo_gsc_query_mappings_mapping_type_index" ON "seo_gsc_query_mappings" ("mapping_type");
CREATE INDEX "seo_gsc_query_mappings_property_id_index" ON "seo_gsc_query_mappings" ("property_id");
CREATE UNIQUE INDEX "seo_gsc_query_mappings_property_identity_unique" ON "seo_gsc_query_mappings" ("property_id", "identity_hash");
CREATE UNIQUE INDEX "seo_gsc_query_mappings_public_ref_unique" ON "seo_gsc_query_mappings" ("public_ref");
CREATE INDEX "seo_gsc_query_mappings_site_id_index" ON "seo_gsc_query_mappings" ("site_id");
CREATE INDEX "seo_gsc_query_mappings_status_index" ON "seo_gsc_query_mappings" ("status");
CREATE INDEX "seo_gsc_query_mappings_tenant_id_index" ON "seo_gsc_query_mappings" ("tenant_id");
ALTER TABLE "seo_gsc_sync_runs" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_gsc_sync_runs_idempotency_unique" ON "seo_gsc_sync_runs" ("property_id", "idempotency_hash");
CREATE INDEX "seo_gsc_sync_runs_operation_ref_index" ON "seo_gsc_sync_runs" ("operation_ref");
CREATE INDEX "seo_gsc_sync_runs_property_id_index" ON "seo_gsc_sync_runs" ("property_id");
CREATE INDEX "seo_gsc_sync_runs_property_range_idx" ON "seo_gsc_sync_runs" ("property_id", "date_from", "date_to");
CREATE INDEX "seo_gsc_sync_runs_provider_key_index" ON "seo_gsc_sync_runs" ("provider_key");
CREATE UNIQUE INDEX "seo_gsc_sync_runs_public_ref_unique" ON "seo_gsc_sync_runs" ("public_ref");
CREATE INDEX "seo_gsc_sync_runs_site_id_index" ON "seo_gsc_sync_runs" ("site_id");
CREATE INDEX "seo_gsc_sync_runs_status_index" ON "seo_gsc_sync_runs" ("status");
CREATE INDEX "seo_gsc_sync_runs_tenant_id_index" ON "seo_gsc_sync_runs" ("tenant_id");
ALTER TABLE "seo_gsc_url_inspection_run_items" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_gsc_url_insp_run_article_unique" ON "seo_gsc_url_inspection_run_items" ("run_id", "article_id");
CREATE INDEX "seo_gsc_url_inspection_run_items_article_id_index" ON "seo_gsc_url_inspection_run_items" ("article_id");
CREATE INDEX "seo_gsc_url_inspection_run_items_run_id_index" ON "seo_gsc_url_inspection_run_items" ("run_id");
CREATE INDEX "seo_gsc_url_inspection_run_items_status_index" ON "seo_gsc_url_inspection_run_items" ("status");
ALTER TABLE "seo_gsc_url_inspection_runs" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_gsc_url_inspection_runs_public_ref_unique" ON "seo_gsc_url_inspection_runs" ("public_ref");
CREATE INDEX "seo_gsc_url_inspection_runs_site_id_index" ON "seo_gsc_url_inspection_runs" ("site_id");
CREATE INDEX "seo_gsc_url_inspection_runs_site_id_status_index" ON "seo_gsc_url_inspection_runs" ("site_id", "status");
CREATE INDEX "seo_gsc_url_inspection_runs_status_index" ON "seo_gsc_url_inspection_runs" ("status");
ALTER TABLE "seo_image_optimization_settings" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_image_optimization_settings_site_id_unique" ON "seo_image_optimization_settings" ("site_id");
ALTER TABLE "seo_keyword_group_analysis_runs" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_kw_group_analysis_run_site_lang_uq" ON "seo_keyword_group_analysis_runs" ("site_id", "language");
ALTER TABLE "seo_keyword_group_keywords" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_kw_group_keywords_group_idx" ON "seo_keyword_group_keywords" ("group_id");
CREATE INDEX "seo_kw_group_keywords_site_group_idx" ON "seo_keyword_group_keywords" ("site_id", "group_id");
CREATE UNIQUE INDEX "seo_kw_group_keywords_site_kw_lang_uq" ON "seo_keyword_group_keywords" ("site_id", "keyword_id", "language");
ALTER TABLE "seo_keyword_group_semantic_states" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_kw_group_semantic_state_site_uq" ON "seo_keyword_group_semantic_states" ("site_id");
ALTER TABLE "seo_keyword_groups" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_keyword_groups_site_idx" ON "seo_keyword_groups" ("site_id");
CREATE INDEX "seo_keyword_groups_site_source_idx" ON "seo_keyword_groups" ("site_id", "source");
ALTER TABLE "seo_keyword_quality_policies" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_kw_quality_policy_uq" ON "seo_keyword_quality_policies" ("site_id", "code");
ALTER TABLE "seo_keyword_quality_scans" ADD PRIMARY KEY ("site_id");
ALTER TABLE "seo_keyword_quality_seen" ADD PRIMARY KEY ("site_id", "keyword_id");
ALTER TABLE "seo_keyword_quality_suppressions" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_kw_quality_suppress_uq" ON "seo_keyword_quality_suppressions" ("site_id", "keyword_id", "code");
ALTER TABLE "seo_keyword_quality_tags" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_kw_quality_tag_code_idx" ON "seo_keyword_quality_tags" ("site_id", "code");
CREATE UNIQUE INDEX "seo_kw_quality_tag_uq" ON "seo_keyword_quality_tags" ("site_id", "keyword_id", "code");
ALTER TABLE "seo_keyword_workspace_metrics" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_keyword_workspace_metrics_site_id_index" ON "seo_keyword_workspace_metrics" ("site_id");
CREATE UNIQUE INDEX "seo_keyword_workspace_metrics_unique" ON "seo_keyword_workspace_metrics" ("site_id", "language_code", "namespace", "metric_key");
ALTER TABLE "seo_link_analysis_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_link_analysis_runs_site_id_index" ON "seo_link_analysis_runs" ("site_id");
CREATE INDEX "seo_link_analysis_runs_status_index" ON "seo_link_analysis_runs" ("status");
ALTER TABLE "seo_link_audits" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_link_audits_site_id_index" ON "seo_link_audits" ("site_id");
CREATE UNIQUE INDEX "seo_link_audits_site_url_unique" ON "seo_link_audits" ("site_id", "target_url_hash");
ALTER TABLE "seo_link_health_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_link_health_runs_site_id_index" ON "seo_link_health_runs" ("site_id");
CREATE INDEX "seo_link_health_runs_site_id_status_index" ON "seo_link_health_runs" ("site_id", "status");
CREATE INDEX "seo_link_health_runs_status_index" ON "seo_link_health_runs" ("status");
ALTER TABLE "seo_link_maps" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_link_maps_keyword_id_foreign" ON "seo_link_maps" ("keyword_id");
CREATE INDEX "seo_link_maps_link_type_index" ON "seo_link_maps" ("link_type");
CREATE INDEX "seo_link_maps_source_article_id_index" ON "seo_link_maps" ("source_article_id");
CREATE INDEX "seo_link_maps_source_keyword_index" ON "seo_link_maps" ("source_article_id", "keyword_id");
CREATE INDEX "seo_link_maps_status_index" ON "seo_link_maps" ("status");
CREATE INDEX "seo_link_maps_target_article_id_index" ON "seo_link_maps" ("target_article_id");
CREATE INDEX "seo_link_maps_target_site_id_index" ON "seo_link_maps" ("target_site_id");
ALTER TABLE "seo_links" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_links_article_id_index" ON "seo_links" ("article_id");
CREATE INDEX "seo_links_site_id_index" ON "seo_links" ("site_id");
CREATE INDEX "seo_links_site_id_url_index" ON "seo_links" ("site_id", "url");
CREATE INDEX "seo_links_site_source_type_index" ON "seo_links" ("site_id", "source_article_id", "type");
CREATE INDEX "seo_links_source_article_id_index" ON "seo_links" ("source_article_id");
CREATE INDEX "seo_links_type_index" ON "seo_links" ("type");
ALTER TABLE "seo_match_consumer_policies" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "match_research_consumer_policy_uq" ON "seo_match_consumer_policies" ("site_id", "policy_key");
CREATE INDEX "seo_match_consumer_policies_site_id_index" ON "seo_match_consumer_policies" ("site_id");
ALTER TABLE "seo_match_research_custom_concepts" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "match_research_custom_site_key_uq" ON "seo_match_research_custom_concepts" ("site_id", "resource_key");
CREATE INDEX "seo_match_research_custom_concepts_site_id_index" ON "seo_match_research_custom_concepts" ("site_id");
ALTER TABLE "seo_match_research_locale_overlays" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "match_research_locale_site_key_locale_uq" ON "seo_match_research_locale_overlays" ("site_id", "resource_key", "locale");
CREATE INDEX "seo_match_research_locale_overlays_site_id_index" ON "seo_match_research_locale_overlays" ("site_id");
ALTER TABLE "seo_media" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_media_slug_index" ON "seo_media" ("slug");
ALTER TABLE "seo_media_meta" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_media_meta_media_id_meta_key_unique" ON "seo_media_meta" ("media_id", "meta_key");
CREATE INDEX "seo_media_meta_meta_key_media_id_index" ON "seo_media_meta" ("meta_key", "media_id");
ALTER TABLE "seo_media_processing_histories" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_media_proc_hist_unique" ON "seo_media_processing_histories" ("site_id", "source", "media_ref_id");
CREATE INDEX "seo_media_processing_histories_site_id_index" ON "seo_media_processing_histories" ("site_id");
ALTER TABLE "seo_pending_internal_links" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_pending_internal_links_keyword_id_index" ON "seo_pending_internal_links" ("keyword_id");
CREATE INDEX "seo_pending_internal_links_keyword_status_idx" ON "seo_pending_internal_links" ("keyword_id", "status");
CREATE UNIQUE INDEX "seo_pending_internal_links_placeholder_hash_unique" ON "seo_pending_internal_links" ("placeholder_hash");
CREATE INDEX "seo_pending_internal_links_site_id_index" ON "seo_pending_internal_links" ("site_id");
CREATE INDEX "seo_pending_internal_links_source_article_id_index" ON "seo_pending_internal_links" ("source_article_id");
CREATE INDEX "seo_pending_internal_links_status_index" ON "seo_pending_internal_links" ("status");
ALTER TABLE "seo_product_gallery_child_attempts" ADD PRIMARY KEY ("id");
CREATE INDEX "pg_child_exec_slot_attempt_idx" ON "seo_product_gallery_child_attempts" ("execution_id", "slot_index", "attempt");
CREATE INDEX "seo_product_gallery_child_attempts_execution_id_index" ON "seo_product_gallery_child_attempts" ("execution_id");
CREATE INDEX "seo_product_gallery_child_attempts_generated_media_id_index" ON "seo_product_gallery_child_attempts" ("generated_media_id");
CREATE INDEX "seo_product_gallery_child_attempts_parent_execution_id_index" ON "seo_product_gallery_child_attempts" ("parent_execution_id");
CREATE INDEX "seo_product_gallery_child_attempts_parent_media_id_index" ON "seo_product_gallery_child_attempts" ("parent_media_id");
CREATE INDEX "seo_product_gallery_child_attempts_status_index" ON "seo_product_gallery_child_attempts" ("status");
ALTER TABLE "seo_product_gallery_executions" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_product_gallery_executions_article_id_index" ON "seo_product_gallery_executions" ("article_id");
CREATE UNIQUE INDEX "seo_product_gallery_executions_execution_id_unique" ON "seo_product_gallery_executions" ("execution_id");
CREATE INDEX "seo_product_gallery_executions_parent_media_id_index" ON "seo_product_gallery_executions" ("parent_media_id");
CREATE INDEX "seo_product_gallery_executions_site_id_index" ON "seo_product_gallery_executions" ("site_id");
CREATE INDEX "seo_product_gallery_executions_status_index" ON "seo_product_gallery_executions" ("status");
ALTER TABLE "seo_project_archive_items" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_project_archive_items_article_id_index" ON "seo_project_archive_items" ("article_id");
CREATE INDEX "seo_project_archive_items_task_id_index" ON "seo_project_archive_items" ("task_id");
CREATE UNIQUE INDEX "seo_project_archive_items_unique" ON "seo_project_archive_items" ("seo_project_archive_id", "article_id");
ALTER TABLE "seo_project_archives" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_project_archives_archived_at_index" ON "seo_project_archives" ("archived_at");
CREATE INDEX "seo_project_archives_archived_by_index" ON "seo_project_archives" ("archived_by");
CREATE INDEX "seo_project_archives_owner_id_index" ON "seo_project_archives" ("owner_id");
CREATE INDEX "seo_project_archives_project_id_created_at_index" ON "seo_project_archives" ("project_id", "created_at");
CREATE INDEX "seo_project_archives_restored_at_index" ON "seo_project_archives" ("restored_at");
CREATE INDEX "seo_project_archives_restored_by_index" ON "seo_project_archives" ("restored_by");
CREATE INDEX "seo_project_archives_site_id_index" ON "seo_project_archives" ("site_id");
ALTER TABLE "seo_project_run_items" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_project_run_items_action_index" ON "seo_project_run_items" ("action");
CREATE INDEX "seo_project_run_items_article_id_index" ON "seo_project_run_items" ("article_id");
CREATE UNIQUE INDEX "seo_project_run_items_idempotency_key_unique" ON "seo_project_run_items" ("idempotency_key");
CREATE INDEX "seo_project_run_items_run_id_status_index" ON "seo_project_run_items" ("run_id", "status");
CREATE UNIQUE INDEX "seo_project_run_items_run_task_action_unique" ON "seo_project_run_items" ("run_id", "task_id", "action");
CREATE INDEX "seo_project_run_items_task_id_index" ON "seo_project_run_items" ("task_id");
ALTER TABLE "seo_project_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_project_runs_consolidated_into_run_id_index" ON "seo_project_runs" ("consolidated_into_run_id");
CREATE INDEX "seo_project_runs_project_id_created_at_index" ON "seo_project_runs" ("project_id", "created_at");
CREATE INDEX "seo_project_runs_user_id_index" ON "seo_project_runs" ("user_id");
ALTER TABLE "seo_project_task_events" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_project_task_events_created_by_index" ON "seo_project_task_events" ("created_by");
CREATE INDEX "seo_project_task_events_event_index" ON "seo_project_task_events" ("event");
CREATE INDEX "seo_project_task_events_run_id_index" ON "seo_project_task_events" ("run_id");
CREATE INDEX "seo_project_task_events_task_id_created_at_index" ON "seo_project_task_events" ("task_id", "created_at");
ALTER TABLE "seo_project_tasks" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_project_tasks_archived_from_project_id_index" ON "seo_project_tasks" ("archived_from_project_id");
CREATE UNIQUE INDEX "seo_project_tasks_article_id_unique" ON "seo_project_tasks" ("article_id");
CREATE INDEX "seo_project_tasks_completed_at_index" ON "seo_project_tasks" ("completed_at");
CREATE INDEX "seo_project_tasks_connected_at_index" ON "seo_project_tasks" ("connected_at");
CREATE INDEX "seo_project_tasks_deleted_at_index" ON "seo_project_tasks" ("deleted_at");
CREATE INDEX "seo_project_tasks_delivery_dispatched_at_index" ON "seo_project_tasks" ("delivery_dispatched_at");
CREATE INDEX "seo_project_tasks_generation_blocked_at_index" ON "seo_project_tasks" ("generation_blocked_at");
CREATE INDEX "seo_project_tasks_next_publish_retry_at_index" ON "seo_project_tasks" ("next_publish_retry_at");
CREATE INDEX "seo_project_tasks_planning_month_index" ON "seo_project_tasks" ("planning_month");
CREATE INDEX "seo_project_tasks_project_cm_reviewed_at_index" ON "seo_project_tasks" ("project_id", "content_manager_reviewed_at");
CREATE INDEX "seo_project_tasks_project_id_archived_at_index" ON "seo_project_tasks" ("project_id", "archived_at");
CREATE INDEX "seo_project_tasks_project_id_source_key_index" ON "seo_project_tasks" ("project_id", "source_key");
CREATE UNIQUE INDEX "seo_project_tasks_project_id_source_key_unique" ON "seo_project_tasks" ("project_id", "source_key");
CREATE INDEX "seo_project_tasks_project_id_target_date_index" ON "seo_project_tasks" ("project_id", "target_date");
CREATE INDEX "seo_project_tasks_publish_attempt_token_index" ON "seo_project_tasks" ("publish_attempt_token");
CREATE INDEX "seo_project_tasks_publish_lease_expires_at_index" ON "seo_project_tasks" ("publish_lease_expires_at");
CREATE INDEX "seo_project_tasks_publish_operation_key_index" ON "seo_project_tasks" ("publish_operation_key");
CREATE INDEX "seo_project_tasks_publish_published_at_index" ON "seo_project_tasks" ("publish_published_at");
CREATE INDEX "seo_project_tasks_publish_queue_status_index" ON "seo_project_tasks" ("publish_queue_status");
CREATE INDEX "seo_project_tasks_publisher_started_at_index" ON "seo_project_tasks" ("publisher_started_at");
CREATE INDEX "seo_project_tasks_publishing_queued_at_index" ON "seo_project_tasks" ("publishing_queued_at");
CREATE INDEX "seo_project_tasks_scheduled_publish_at_index" ON "seo_project_tasks" ("scheduled_publish_at");
CREATE INDEX "seo_project_tasks_site_id_index" ON "seo_project_tasks" ("site_id");
CREATE INDEX "seo_project_tasks_status_index" ON "seo_project_tasks" ("status");
CREATE INDEX "seo_project_tasks_target_date_status_index" ON "seo_project_tasks" ("target_date", "status");
ALTER TABLE "seo_projects" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_projects_archived_at_index" ON "seo_projects" ("archived_at");
CREATE INDEX "seo_projects_archived_by_index" ON "seo_projects" ("archived_by");
CREATE INDEX "seo_projects_kind_index" ON "seo_projects" ("kind");
CREATE INDEX "seo_projects_month_status_index" ON "seo_projects" ("month", "status");
CREATE INDEX "seo_projects_site_id_index" ON "seo_projects" ("site_id");
CREATE INDEX "seo_projects_source_draft_project_id_index" ON "seo_projects" ("source_draft_project_id");
CREATE INDEX "seo_projects_user_id_index" ON "seo_projects" ("user_id");
ALTER TABLE "seo_prompt_result_links" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_prompt_result_links_article_id_foreign" ON "seo_prompt_result_links" ("article_id");
CREATE INDEX "seo_prompt_result_links_project_run_id_foreign" ON "seo_prompt_result_links" ("project_run_id");
CREATE INDEX "seo_prompt_result_links_project_task_id_foreign" ON "seo_prompt_result_links" ("project_task_id");
CREATE INDEX "seo_prompt_result_links_source_index" ON "seo_prompt_result_links" ("source");
CREATE UNIQUE INDEX "seo_prompt_result_links_unique" ON "seo_prompt_result_links" ("prompt_result_id", "source", "project_run_id", "project_task_id", "workflow_node_id");
CREATE INDEX "seo_prompt_result_links_user_id_index" ON "seo_prompt_result_links" ("user_id");
ALTER TABLE "seo_prompt_resultables" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_pr_entity_type_unique" ON "seo_prompt_resultables" ("prompt_resultable_type", "prompt_resultable_id", "type");
CREATE INDEX "seo_pr_resultable_morph_idx" ON "seo_prompt_resultables" ("prompt_resultable_type", "prompt_resultable_id");
CREATE INDEX "seo_pr_resultable_type_idx" ON "seo_prompt_resultables" ("type");
CREATE INDEX "seo_prompt_resultables_prompt_result_id_foreign" ON "seo_prompt_resultables" ("prompt_result_id");
ALTER TABLE "seo_rank_keyword_group_items" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_rank_keyword_group_items_group_id_index" ON "seo_rank_keyword_group_items" ("group_id");
CREATE INDEX "seo_rank_keyword_group_items_keyword_id_index" ON "seo_rank_keyword_group_items" ("keyword_id");
CREATE UNIQUE INDEX "srkgi_group_keyword_unique" ON "seo_rank_keyword_group_items" ("group_id", "keyword_id");
ALTER TABLE "seo_rank_keyword_groups" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_rank_keyword_groups_created_by_index" ON "seo_rank_keyword_groups" ("created_by");
CREATE INDEX "seo_rank_keyword_groups_created_by_is_active_index" ON "seo_rank_keyword_groups" ("created_by", "is_active");
ALTER TABLE "seo_semantic_tag_keywords" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_semantic_tag_keywords_kw_fk" ON "seo_semantic_tag_keywords" ("keyword_id");
CREATE INDEX "seo_semantic_tag_keywords_site_kw_idx" ON "seo_semantic_tag_keywords" ("site_id", "keyword_id");
CREATE UNIQUE INDEX "seo_semantic_tag_keywords_tag_kw_uq" ON "seo_semantic_tag_keywords" ("tag_id", "keyword_id");
ALTER TABLE "seo_semantic_tags" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_semantic_tags_label_kw_idx" ON "seo_semantic_tags" ("label_keyword_id");
CREATE UNIQUE INDEX "seo_semantic_tags_site_lang_label_uq" ON "seo_semantic_tags" ("site_id", "language", "label_key");
ALTER TABLE "seo_serp_content_gaps" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_serp_content_gaps_gap_type_index" ON "seo_serp_content_gaps" ("gap_type");
CREATE INDEX "seo_serp_content_gaps_keyword_id_index" ON "seo_serp_content_gaps" ("keyword_id");
CREATE UNIQUE INDEX "seo_serp_content_gaps_public_ref_unique" ON "seo_serp_content_gaps" ("public_ref");
CREATE INDEX "seo_serp_content_gaps_site_id_index" ON "seo_serp_content_gaps" ("site_id");
CREATE INDEX "seo_serp_content_gaps_snapshot_id_index" ON "seo_serp_content_gaps" ("snapshot_id");
CREATE INDEX "seo_serp_content_gaps_status_index" ON "seo_serp_content_gaps" ("status");
CREATE INDEX "seo_serp_content_gaps_tenant_id_index" ON "seo_serp_content_gaps" ("tenant_id");
ALTER TABLE "seo_serp_features" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_serp_features_feature_type_index" ON "seo_serp_features" ("feature_type");
CREATE UNIQUE INDEX "seo_serp_features_public_ref_unique" ON "seo_serp_features" ("public_ref");
CREATE INDEX "seo_serp_features_site_id_index" ON "seo_serp_features" ("site_id");
CREATE INDEX "seo_serp_features_snapshot_id_index" ON "seo_serp_features" ("snapshot_id");
CREATE INDEX "seo_serp_features_tenant_id_index" ON "seo_serp_features" ("tenant_id");
ALTER TABLE "seo_serp_page_evidence" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_serp_page_evidence_domain_index" ON "seo_serp_page_evidence" ("domain");
CREATE INDEX "seo_serp_page_evidence_fetch_status_index" ON "seo_serp_page_evidence" ("fetch_status");
CREATE INDEX "seo_serp_page_evidence_page_type_index" ON "seo_serp_page_evidence" ("page_type");
CREATE UNIQUE INDEX "seo_serp_page_evidence_public_ref_unique" ON "seo_serp_page_evidence" ("public_ref");
CREATE INDEX "seo_serp_page_evidence_serp_result_id_index" ON "seo_serp_page_evidence" ("serp_result_id");
CREATE INDEX "seo_serp_page_evidence_site_id_index" ON "seo_serp_page_evidence" ("site_id");
CREATE INDEX "seo_serp_page_evidence_snapshot_id_index" ON "seo_serp_page_evidence" ("snapshot_id");
CREATE INDEX "seo_serp_page_evidence_tenant_id_index" ON "seo_serp_page_evidence" ("tenant_id");
ALTER TABLE "seo_serp_queries" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_serp_queries_device_index" ON "seo_serp_queries" ("device");
CREATE UNIQUE INDEX "seo_serp_queries_identity_unique" ON "seo_serp_queries" ("tenant_id", "site_id", "identity_hash");
CREATE INDEX "seo_serp_queries_keyword_id_index" ON "seo_serp_queries" ("keyword_id");
CREATE INDEX "seo_serp_queries_latest_snapshot_ref_index" ON "seo_serp_queries" ("latest_snapshot_ref");
CREATE INDEX "seo_serp_queries_normalized_query_idx" ON "seo_serp_queries" ("normalized_query");
CREATE INDEX "seo_serp_queries_provider_key_index" ON "seo_serp_queries" ("provider_key");
CREATE UNIQUE INDEX "seo_serp_queries_public_ref_unique" ON "seo_serp_queries" ("public_ref");
CREATE INDEX "seo_serp_queries_site_id_index" ON "seo_serp_queries" ("site_id");
CREATE INDEX "seo_serp_queries_status_index" ON "seo_serp_queries" ("status");
CREATE INDEX "seo_serp_queries_tenant_id_index" ON "seo_serp_queries" ("tenant_id");
ALTER TABLE "seo_serp_results" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_serp_results_domain_index" ON "seo_serp_results" ("domain");
CREATE INDEX "seo_serp_results_normalized_domain_index" ON "seo_serp_results" ("normalized_domain");
CREATE INDEX "seo_serp_results_page_type_index" ON "seo_serp_results" ("page_type");
CREATE INDEX "seo_serp_results_position_index" ON "seo_serp_results" ("position");
CREATE UNIQUE INDEX "seo_serp_results_public_ref_unique" ON "seo_serp_results" ("public_ref");
CREATE INDEX "seo_serp_results_result_type_index" ON "seo_serp_results" ("result_type");
CREATE INDEX "seo_serp_results_search_intent_index" ON "seo_serp_results" ("search_intent");
CREATE INDEX "seo_serp_results_site_id_index" ON "seo_serp_results" ("site_id");
CREATE INDEX "seo_serp_results_snapshot_id_index" ON "seo_serp_results" ("snapshot_id");
CREATE INDEX "seo_serp_results_tenant_id_index" ON "seo_serp_results" ("tenant_id");
ALTER TABLE "seo_serp_snapshots" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_serp_snapshots_captured_at_index" ON "seo_serp_snapshots" ("captured_at");
CREATE INDEX "seo_serp_snapshots_provider_key_index" ON "seo_serp_snapshots" ("provider_key");
CREATE UNIQUE INDEX "seo_serp_snapshots_public_ref_unique" ON "seo_serp_snapshots" ("public_ref");
CREATE INDEX "seo_serp_snapshots_query_captured_idx" ON "seo_serp_snapshots" ("serp_query_id", "captured_at");
CREATE INDEX "seo_serp_snapshots_query_checksum_idx" ON "seo_serp_snapshots" ("serp_query_id", "normalized_checksum");
CREATE INDEX "seo_serp_snapshots_serp_query_id_index" ON "seo_serp_snapshots" ("serp_query_id");
CREATE INDEX "seo_serp_snapshots_site_id_index" ON "seo_serp_snapshots" ("site_id");
CREATE INDEX "seo_serp_snapshots_status_index" ON "seo_serp_snapshots" ("status");
CREATE INDEX "seo_serp_snapshots_tenant_id_index" ON "seo_serp_snapshots" ("tenant_id");
ALTER TABLE "seo_site_capabilities" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_site_capabilities_site_id_unique" ON "seo_site_capabilities" ("site_id");
ALTER TABLE "seo_site_health_incidents" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_health_incidents_error_code_index" ON "seo_site_health_incidents" ("error_code");
CREATE INDEX "seo_site_health_incidents_resolved_at_index" ON "seo_site_health_incidents" ("resolved_at");
CREATE INDEX "seo_site_health_incidents_severity_index" ON "seo_site_health_incidents" ("severity");
CREATE INDEX "seo_site_health_incidents_site_id_index" ON "seo_site_health_incidents" ("site_id");
CREATE INDEX "seo_site_health_incidents_site_id_resolved_at_index" ON "seo_site_health_incidents" ("site_id", "resolved_at");
CREATE INDEX "seo_site_health_incidents_status_index" ON "seo_site_health_incidents" ("status");
ALTER TABLE "seo_site_health_states" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_health_states_active_incident_id_index" ON "seo_site_health_states" ("active_incident_id");
CREATE UNIQUE INDEX "seo_site_health_states_site_id_unique" ON "seo_site_health_states" ("site_id");
CREATE INDEX "seo_site_health_states_status_index" ON "seo_site_health_states" ("status");
ALTER TABLE "seo_site_keywords" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_keywords_site_kw_idx" ON "seo_site_keywords" ("site_id", "keyword_id");
CREATE UNIQUE INDEX "seo_site_keywords_site_kw_uq" ON "seo_site_keywords" ("site_id", "keyword_id");
CREATE INDEX "seo_site_keywords_site_seo_idx" ON "seo_site_keywords" ("site_id", "is_seo_keyword");
ALTER TABLE "seo_site_link_catalog" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_link_catalog_site_source_idx" ON "seo_site_link_catalog" ("site_id", "source");
CREATE INDEX "seo_site_link_catalog_content_hash_index" ON "seo_site_link_catalog" ("content_hash");
CREATE INDEX "seo_site_link_catalog_inactive_at_index" ON "seo_site_link_catalog" ("inactive_at");
CREATE INDEX "seo_site_link_catalog_site_id_index" ON "seo_site_link_catalog" ("site_id");
CREATE UNIQUE INDEX "seo_site_link_catalog_site_id_url_hash_source_unique" ON "seo_site_link_catalog" ("site_id", "url_hash", "source");
CREATE INDEX "seo_site_link_catalog_site_id_wordpress_id_source_index" ON "seo_site_link_catalog" ("site_id", "wordpress_id", "source");
CREATE INDEX "seo_site_link_catalog_source_index" ON "seo_site_link_catalog" ("source");
CREATE INDEX "seo_site_link_catalog_status_index" ON "seo_site_link_catalog" ("status");
CREATE INDEX "seo_site_link_catalog_type_index" ON "seo_site_link_catalog" ("type");
CREATE INDEX "seo_site_link_catalog_url_hash_index" ON "seo_site_link_catalog" ("url_hash");
CREATE INDEX "seo_site_link_catalog_wordpress_id_index" ON "seo_site_link_catalog" ("wordpress_id");
ALTER TABLE "seo_site_link_exclusions" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_link_exclusions_site_id_index" ON "seo_site_link_exclusions" ("site_id");
CREATE INDEX "seo_site_link_exclusions_site_id_wordpress_id_index" ON "seo_site_link_exclusions" ("site_id", "wordpress_id");
CREATE INDEX "seo_site_link_exclusions_url_hash_index" ON "seo_site_link_exclusions" ("url_hash");
CREATE INDEX "seo_site_link_exclusions_wordpress_id_index" ON "seo_site_link_exclusions" ("wordpress_id");
ALTER TABLE "seo_site_manual_links" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_manual_links_site_id_index" ON "seo_site_manual_links" ("site_id");
CREATE UNIQUE INDEX "seo_site_manual_links_site_id_url_hash_unique" ON "seo_site_manual_links" ("site_id", "url_hash");
CREATE INDEX "seo_site_manual_links_url_hash_index" ON "seo_site_manual_links" ("url_hash");
ALTER TABLE "seo_site_sync_batches" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_batches_applied_at_index" ON "seo_site_sync_batches" ("applied_at");
CREATE INDEX "seo_site_sync_batches_checksum_index" ON "seo_site_sync_batches" ("checksum");
CREATE INDEX "seo_site_sync_batches_run_id_index" ON "seo_site_sync_batches" ("run_id");
CREATE UNIQUE INDEX "seo_site_sync_batches_site_id_checksum_unique" ON "seo_site_sync_batches" ("site_id", "checksum");
CREATE INDEX "seo_site_sync_batches_site_id_index" ON "seo_site_sync_batches" ("site_id");
ALTER TABLE "seo_site_sync_checkpoints" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_checkpoints_purpose_index" ON "seo_site_sync_checkpoints" ("purpose");
CREATE INDEX "seo_site_sync_checkpoints_site_id_created_at_index" ON "seo_site_sync_checkpoints" ("site_id", "created_at");
CREATE INDEX "seo_site_sync_checkpoints_site_id_index" ON "seo_site_sync_checkpoints" ("site_id");
ALTER TABLE "seo_site_sync_comparison_diffs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_comparison_diffs_classification_index" ON "seo_site_sync_comparison_diffs" ("classification");
CREATE INDEX "seo_site_sync_comparison_diffs_entity_key_index" ON "seo_site_sync_comparison_diffs" ("entity_key");
CREATE INDEX "seo_site_sync_comparison_diffs_group_key_index" ON "seo_site_sync_comparison_diffs" ("group_key");
CREATE INDEX "seo_site_sync_comparison_diffs_reason_code_index" ON "seo_site_sync_comparison_diffs" ("reason_code");
CREATE INDEX "seo_site_sync_comparison_diffs_run_id_index" ON "seo_site_sync_comparison_diffs" ("run_id");
CREATE INDEX "seo_site_sync_comparison_diffs_site_id_classification_index" ON "seo_site_sync_comparison_diffs" ("site_id", "classification");
CREATE INDEX "seo_site_sync_comparison_diffs_site_id_index" ON "seo_site_sync_comparison_diffs" ("site_id");
ALTER TABLE "seo_site_sync_comparison_runs" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_site_sync_comparison_runs_public_ref_unique" ON "seo_site_sync_comparison_runs" ("public_ref");
CREATE INDEX "seo_site_sync_comparison_runs_site_id_index" ON "seo_site_sync_comparison_runs" ("site_id");
CREATE INDEX "seo_site_sync_comparison_runs_site_id_status_index" ON "seo_site_sync_comparison_runs" ("site_id", "status");
CREATE INDEX "seo_site_sync_comparison_runs_status_index" ON "seo_site_sync_comparison_runs" ("status");
ALTER TABLE "seo_site_sync_cutover_states" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_cutover_states_checkpoint_id_index" ON "seo_site_sync_cutover_states" ("checkpoint_id");
CREATE INDEX "seo_site_sync_cutover_states_mode_index" ON "seo_site_sync_cutover_states" ("mode");
CREATE INDEX "seo_site_sync_cutover_states_site_id_mode_index" ON "seo_site_sync_cutover_states" ("site_id", "mode");
CREATE UNIQUE INDEX "seo_site_sync_cutover_states_site_id_unique" ON "seo_site_sync_cutover_states" ("site_id");
ALTER TABLE "seo_site_sync_heartbeats" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_site_sync_heartbeats_channel_unique" ON "seo_site_sync_heartbeats" ("channel");
ALTER TABLE "seo_site_sync_inbound_events" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_inbound_site_status_idx" ON "seo_site_sync_inbound_events" ("site_id", "status");
CREATE INDEX "seo_site_sync_inbound_events_event_id_index" ON "seo_site_sync_inbound_events" ("event_id");
CREATE INDEX "seo_site_sync_inbound_events_event_type_index" ON "seo_site_sync_inbound_events" ("event_type");
CREATE INDEX "seo_site_sync_inbound_events_idempotency_key_index" ON "seo_site_sync_inbound_events" ("idempotency_key");
CREATE INDEX "seo_site_sync_inbound_events_operation_id_index" ON "seo_site_sync_inbound_events" ("operation_id");
CREATE UNIQUE INDEX "seo_site_sync_inbound_events_site_id_idempotency_key_unique" ON "seo_site_sync_inbound_events" ("site_id", "idempotency_key");
CREATE INDEX "seo_site_sync_inbound_events_site_id_index" ON "seo_site_sync_inbound_events" ("site_id");
CREATE INDEX "seo_site_sync_inbound_events_status_index" ON "seo_site_sync_inbound_events" ("status");
CREATE INDEX "seo_site_sync_inbound_events_wordpress_id_index" ON "seo_site_sync_inbound_events" ("wordpress_id");
ALTER TABLE "seo_site_sync_locks" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_locks_expires_at_index" ON "seo_site_sync_locks" ("expires_at");
CREATE UNIQUE INDEX "seo_site_sync_locks_site_id_unique" ON "seo_site_sync_locks" ("site_id");
ALTER TABLE "seo_site_sync_provider_timeline" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_provider_timeline_provider_index" ON "seo_site_sync_provider_timeline" ("provider");
CREATE INDEX "seo_site_sync_provider_timeline_site_id_index" ON "seo_site_sync_provider_timeline" ("site_id");
CREATE INDEX "seo_site_sync_provider_timeline_site_id_started_at_index" ON "seo_site_sync_provider_timeline" ("site_id", "started_at");
ALTER TABLE "seo_site_sync_repair_plans" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_site_sync_repair_plans_public_ref_unique" ON "seo_site_sync_repair_plans" ("public_ref");
CREATE INDEX "seo_site_sync_repair_plans_site_id_index" ON "seo_site_sync_repair_plans" ("site_id");
CREATE INDEX "seo_site_sync_repair_plans_site_id_status_index" ON "seo_site_sync_repair_plans" ("site_id", "status");
CREATE INDEX "seo_site_sync_repair_plans_status_index" ON "seo_site_sync_repair_plans" ("status");
ALTER TABLE "seo_site_sync_run_steps" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_run_steps_run_id_index" ON "seo_site_sync_run_steps" ("run_id");
CREATE UNIQUE INDEX "seo_site_sync_run_steps_run_id_step_key_unique" ON "seo_site_sync_run_steps" ("run_id", "step_key");
CREATE INDEX "seo_site_sync_run_steps_status_index" ON "seo_site_sync_run_steps" ("status");
CREATE INDEX "seo_site_sync_run_steps_step_key_index" ON "seo_site_sync_run_steps" ("step_key");
ALTER TABLE "seo_site_sync_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_runs_current_step_index" ON "seo_site_sync_runs" ("current_step");
CREATE INDEX "seo_site_sync_runs_mode_index" ON "seo_site_sync_runs" ("mode");
CREATE INDEX "seo_site_sync_runs_protocol_version_index" ON "seo_site_sync_runs" ("protocol_version");
CREATE UNIQUE INDEX "seo_site_sync_runs_public_ref_unique" ON "seo_site_sync_runs" ("public_ref");
CREATE INDEX "seo_site_sync_runs_run_token_index" ON "seo_site_sync_runs" ("run_token");
CREATE INDEX "seo_site_sync_runs_site_id_index" ON "seo_site_sync_runs" ("site_id");
CREATE INDEX "seo_site_sync_runs_site_id_status_index" ON "seo_site_sync_runs" ("site_id", "status");
CREATE INDEX "seo_site_sync_runs_site_status_idx" ON "seo_site_sync_runs" ("site_id", "status");
CREATE INDEX "seo_site_sync_runs_status_index" ON "seo_site_sync_runs" ("status");
CREATE INDEX "seo_site_sync_runs_trigger_source_index" ON "seo_site_sync_runs" ("trigger_source");
CREATE INDEX "seo_site_sync_runs_triggered_by_index" ON "seo_site_sync_runs" ("triggered_by");
ALTER TABLE "seo_site_sync_v3_receipts" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_site_sync_v3_receipts_created_at_index" ON "seo_site_sync_v3_receipts" ("created_at");
CREATE INDEX "seo_site_sync_v3_receipts_run_id_index" ON "seo_site_sync_v3_receipts" ("run_id");
CREATE INDEX "seo_site_sync_v3_receipts_site_id_index" ON "seo_site_sync_v3_receipts" ("site_id");
ALTER TABLE "seo_tasks" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_tasks_user_id_index" ON "seo_tasks" ("user_id");
ALTER TABLE "seo_topic_grouping_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_topic_grouping_runs_input_hash_idx" ON "seo_topic_grouping_runs" ("input_hash");
CREATE INDEX "seo_topic_grouping_runs_site_created_idx" ON "seo_topic_grouping_runs" ("site_id", "created_at");
CREATE INDEX "seo_topic_grouping_runs_site_status_idx" ON "seo_topic_grouping_runs" ("site_id", "status");
ALTER TABLE "seo_topic_keyword_dna" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_topic_kw_dna_site_kw_idx" ON "seo_topic_keyword_dna" ("site_id", "keyword_id");
CREATE INDEX "seo_topic_kw_dna_site_topic_idx" ON "seo_topic_keyword_dna" ("site_id", "topic_id");
CREATE INDEX "seo_topic_kw_dna_topic_kw_idx" ON "seo_topic_keyword_dna" ("topic_id", "keyword_id");
ALTER TABLE "seo_topic_keywords" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "seo_topic_keywords_site_kw_uq" ON "seo_topic_keywords" ("site_id", "keyword_id");
CREATE INDEX "seo_topic_keywords_site_topic_idx" ON "seo_topic_keywords" ("site_id", "topic_id");
CREATE INDEX "seo_topic_keywords_topic_kw_idx" ON "seo_topic_keywords" ("topic_id", "keyword_id");
ALTER TABLE "seo_topic_tag_assignments" ADD PRIMARY KEY ("topic_id", "tag_id");
CREATE INDEX "seo_topic_tag_assignments_source_idx" ON "seo_topic_tag_assignments" ("source");
CREATE INDEX "seo_topic_tag_assignments_tag_idx" ON "seo_topic_tag_assignments" ("tag_id");
ALTER TABLE "seo_topic_tags" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_topic_tags_site_name_idx" ON "seo_topic_tags" ("site_id", "name");
CREATE UNIQUE INDEX "seo_topic_tags_site_slug_uq" ON "seo_topic_tags" ("site_id", "slug");
ALTER TABLE "seo_topics" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_topics_keyword_group_idx" ON "seo_topics" ("keyword_group_id");
CREATE INDEX "seo_topics_site_idx" ON "seo_topics" ("site_id");
CREATE INDEX "seo_topics_site_mcp_excluded_idx" ON "seo_topics" ("site_id", "mcp_excluded");
CREATE INDEX "seo_topics_site_source_idx" ON "seo_topics" ("site_id", "source");
CREATE INDEX "seo_topics_site_status_idx" ON "seo_topics" ("site_id", "status");
ALTER TABLE "seo_watermark_settings" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_watermark_settings_site_id_index" ON "seo_watermark_settings" ("site_id");
CREATE UNIQUE INDEX "seo_watermark_settings_site_id_unique" ON "seo_watermark_settings" ("site_id");
ALTER TABLE "seo_wp_media_backups" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_wp_media_backups_site_id_index" ON "seo_wp_media_backups" ("site_id");
CREATE UNIQUE INDEX "seo_wp_media_backups_site_id_wp_attachment_id_unique" ON "seo_wp_media_backups" ("site_id", "wp_attachment_id");
CREATE INDEX "seo_wp_media_backups_wp_attachment_id_index" ON "seo_wp_media_backups" ("wp_attachment_id");
ALTER TABLE "seo_wp_media_edited_pending" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_wp_media_edited_pending_seo_media_id_index" ON "seo_wp_media_edited_pending" ("seo_media_id");
CREATE INDEX "seo_wp_media_edited_pending_site_id_index" ON "seo_wp_media_edited_pending" ("site_id");
CREATE UNIQUE INDEX "seo_wp_media_edited_pending_unique" ON "seo_wp_media_edited_pending" ("site_id", "wp_attachment_id");
ALTER TABLE "task_test_results" ADD PRIMARY KEY ("id");
CREATE INDEX "task_test_results_task_id_foreign" ON "task_test_results" ("task_id");
CREATE INDEX "task_test_results_user_id_index" ON "task_test_results" ("user_id");
ALTER TABLE "wordpress_article_links" ADD PRIMARY KEY ("id");
CREATE INDEX "wal_site_wp_post_idx" ON "wordpress_article_links" ("site_id", "wp_post_id");
CREATE UNIQUE INDEX "wordpress_article_links_article_id_unique" ON "wordpress_article_links" ("article_id");
CREATE INDEX "wordpress_article_links_last_seen_sync_generation_index" ON "wordpress_article_links" ("last_seen_sync_generation");
CREATE INDEX "wordpress_article_links_last_synced_at_index" ON "wordpress_article_links" ("last_synced_at");
CREATE INDEX "wordpress_article_links_observed_at_index" ON "wordpress_article_links" ("observed_at");
CREATE INDEX "wordpress_article_links_observed_post_status_index" ON "wordpress_article_links" ("observed_post_status");
CREATE INDEX "wordpress_article_links_reconcile_status_index" ON "wordpress_article_links" ("reconcile_status");
CREATE INDEX "wordpress_article_links_site_id_index" ON "wordpress_article_links" ("site_id");
CREATE INDEX "wordpress_article_links_sync_job_id_index" ON "wordpress_article_links" ("sync_job_id");
CREATE INDEX "wordpress_article_links_sync_status_index" ON "wordpress_article_links" ("sync_status");
CREATE INDEX "wordpress_article_links_wp_post_id_index" ON "wordpress_article_links" ("wp_post_id");
ALTER TABLE "wordpress_side_effect_attempts" ADD PRIMARY KEY ("id");
CREATE INDEX "wordpress_side_effect_attempts_article_id_index" ON "wordpress_side_effect_attempts" ("article_id");
CREATE INDEX "wordpress_side_effect_attempts_automation_execution_id_index" ON "wordpress_side_effect_attempts" ("automation_execution_id");
CREATE INDEX "wordpress_side_effect_attempts_idempotency_key_index" ON "wordpress_side_effect_attempts" ("idempotency_key");
CREATE INDEX "wordpress_side_effect_attempts_site_id_index" ON "wordpress_side_effect_attempts" ("site_id");
CREATE INDEX "wordpress_side_effect_attempts_user_id_index" ON "wordpress_side_effect_attempts" ("user_id");
CREATE INDEX "wp_side_fx_auto_node_exec_idx" ON "wordpress_side_effect_attempts" ("automation_node_execution_id");

ALTER TABLE "article_media_states" ADD CONSTRAINT "article_media_states_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "article_meta" ADD CONSTRAINT "article_meta_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "keyword_meta" ADD CONSTRAINT "keyword_meta_keyword_id_foreign" FOREIGN KEY ("keyword_id") REFERENCES "keywords" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "prompt_parts" ADD CONSTRAINT "prompt_parts_prompt_id_foreign" FOREIGN KEY ("prompt_id") REFERENCES "prompts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "prompt_result_routing_attempts" ADD CONSTRAINT "pr_routing_attempts_result_fk" FOREIGN KEY ("prompt_result_id") REFERENCES "prompt_results" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "prompt_results" ADD CONSTRAINT "prompt_results_prompt_id_foreign" FOREIGN KEY ("prompt_id") REFERENCES "prompts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "publishing_article_states" ADD CONSTRAINT "publishing_article_states_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_article_headings" ADD CONSTRAINT "seo_article_headings_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_article_headings" ADD CONSTRAINT "seo_article_headings_parent_id_foreign" FOREIGN KEY ("parent_id") REFERENCES "seo_article_headings" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_article_language_issues" ADD CONSTRAINT "seo_article_language_issues_repair_batch_id_foreign" FOREIGN KEY ("repair_batch_id") REFERENCES "seo_article_language_repair_batches" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_article_profiles" ADD CONSTRAINT "seo_article_profiles_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_article_revisions" ADD CONSTRAINT "seo_article_revisions_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_faqs" ADD CONSTRAINT "seo_faqs_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_link_maps" ADD CONSTRAINT "seo_link_maps_keyword_id_foreign" FOREIGN KEY ("keyword_id") REFERENCES "keywords" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_media_meta" ADD CONSTRAINT "seo_media_meta_media_id_foreign" FOREIGN KEY ("media_id") REFERENCES "seo_media" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_project_archive_items" ADD CONSTRAINT "seo_project_archive_items_seo_project_archive_id_foreign" FOREIGN KEY ("seo_project_archive_id") REFERENCES "seo_project_archives" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_project_archives" ADD CONSTRAINT "seo_project_archives_project_id_foreign" FOREIGN KEY ("project_id") REFERENCES "seo_projects" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_project_run_items" ADD CONSTRAINT "seo_project_run_items_run_id_foreign" FOREIGN KEY ("run_id") REFERENCES "seo_project_runs" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_project_run_items" ADD CONSTRAINT "seo_project_run_items_task_id_foreign" FOREIGN KEY ("task_id") REFERENCES "seo_project_tasks" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_project_runs" ADD CONSTRAINT "seo_project_runs_project_id_foreign" FOREIGN KEY ("project_id") REFERENCES "seo_projects" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_project_task_events" ADD CONSTRAINT "seo_project_task_events_run_id_foreign" FOREIGN KEY ("run_id") REFERENCES "seo_project_runs" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_project_task_events" ADD CONSTRAINT "seo_project_task_events_task_id_foreign" FOREIGN KEY ("task_id") REFERENCES "seo_project_tasks" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_project_tasks" ADD CONSTRAINT "seo_project_tasks_project_id_foreign" FOREIGN KEY ("project_id") REFERENCES "seo_projects" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_prompt_result_links" ADD CONSTRAINT "seo_prompt_result_links_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_prompt_result_links" ADD CONSTRAINT "seo_prompt_result_links_project_run_id_foreign" FOREIGN KEY ("project_run_id") REFERENCES "seo_project_runs" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_prompt_result_links" ADD CONSTRAINT "seo_prompt_result_links_project_task_id_foreign" FOREIGN KEY ("project_task_id") REFERENCES "seo_project_tasks" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "seo_prompt_result_links" ADD CONSTRAINT "seo_prompt_result_links_prompt_result_id_foreign" FOREIGN KEY ("prompt_result_id") REFERENCES "prompt_results" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_prompt_resultables" ADD CONSTRAINT "seo_prompt_resultables_prompt_result_id_foreign" FOREIGN KEY ("prompt_result_id") REFERENCES "prompt_results" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_semantic_tag_keywords" ADD CONSTRAINT "seo_semantic_tag_keywords_kw_fk" FOREIGN KEY ("keyword_id") REFERENCES "keywords" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_semantic_tag_keywords" ADD CONSTRAINT "seo_semantic_tag_keywords_tag_fk" FOREIGN KEY ("tag_id") REFERENCES "seo_semantic_tags" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "task_test_results" ADD CONSTRAINT "task_test_results_task_id_foreign" FOREIGN KEY ("task_id") REFERENCES "seo_tasks" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "wordpress_article_links" ADD CONSTRAINT "wordpress_article_links_article_id_foreign" FOREIGN KEY ("article_id") REFERENCES "articles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;

INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_16_100000_create_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_16_100002_create_prompt_parts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_16_100003_create_keywords_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_16_100004_create_prompt_results_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_16_100005_create_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_16_100007_create_article_meta_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_17_120000_add_type_to_seo_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_18_100000_make_articles_user_id_nullable', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_18_120001_add_name_type_is_active_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_18_140000_add_prompt_builder_columns_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_19_100000_add_variables_and_part_name_columns', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_19_120000_replace_site_id_with_ai_connection_on_prompts', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_20_100000_create_seo_tasks_and_drop_prompt_type', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_20_140000_create_task_test_results_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_20_150000_add_parent_id_to_keywords_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_20_160000_create_seo_article_links_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_20_160001_add_link_counts_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_20_170000_create_seo_faqs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_21_1350000_create_seo_prompt_resultables_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_21_150000_add_more_to_seo_faqs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_22_120000_create_seo_media_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_23_100000_create_seo_watermark_settings_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_24_100000_create_seo_image_optimization_settings_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_24_100100_add_alt_text_to_seo_media_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_25_100000_add_watermark_design_columns', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_26_100000_create_seo_wp_media_backups_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_27_100000_create_seo_media_processing_histories_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_27_110000_add_status_to_seo_media_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_27_120000_add_ai_job_fields_to_seo_media_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_28_100000_add_keyword_type_and_link_keyword_id', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_28_110000_remove_link_like_internal_keywords', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_29_100000_add_wp_attachment_to_seo_media', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_30_100000_create_seo_wp_media_edited_pending_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_31_100000_create_seo_projects_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_31_110000_add_description_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_31_120000_add_site_id_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_01_110000_add_default_model_category_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_01_130000_merge_generated_images_into_seo_media', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_01_140000_add_markdown_content_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_03_090000_add_review_fields_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_03_120000_add_skip_seo_score_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_03_140000_add_site_id_to_seo_projects_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_04_100000_create_seo_media_meta_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_04_110000_drop_auxiliary_columns_from_seo_media_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_04_120000_move_site_and_article_into_seo_media_meta', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_05_100000_add_post_type_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_05_110000_create_seo_project_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_08_100100_add_article_id_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_08_100200_enforce_unique_article_per_project_task', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_10_094500_create_seo_prompt_result_links_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_11_090000_create_seo_article_headings_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_11_160000_add_loai_san_pham_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_12_100000_add_rewrite_mode_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_12_120000_create_tags_and_keyword_tag_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_12_130000_refactor_keywords_to_keyword_meta', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_12_150000_create_seo_article_revisions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_13_100000_normalize_keywords_seo_links_nxn', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_14_100000_merge_keyword_types_to_normal', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_16_120000_add_translation_group_id_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_18_100000_add_improve_type_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_18_100000_dedupe_tags_and_add_unique_site_name', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_18_100000_reform_keywords_to_seo_link_maps', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_18_110000_tags_global_unique_name', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_18_120000_add_broken_status_to_seo_link_maps', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_18_120000_remove_site_id_from_tags', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_18_130000_add_http_audit_columns_to_seo_link_maps', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_22_100000_create_keyword_site_meta_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_23_100000_reform_keyword_meta_eav', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_23_110000_create_seo_link_audits_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_24_110000_add_new_title_type_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_01_120000_create_seo_pending_internal_links_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_11_100000_create_seo_external_api_connections_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_11_100100_create_keyword_rank_snapshots_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_11_110000_add_oauth_app_credentials_to_seo_gsc_master_connections', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_11_120000_create_seo_serp_provider_connections_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_11_120100_extend_keyword_rank_snapshots_for_serp_providers', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_12_100000_create_seo_rank_keyword_groups_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_12_100100_extend_rank_snapshots_for_keyword_groups', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_12_110000_create_keyword_group_metric_snapshots_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_13_100000_create_seo_project_archives_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_13_120000_add_seo_audit_query_indexes', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_13_140000_add_keyword_review_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_16_120000_add_archive_project_kind_and_task_timestamps', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_16_140000_create_seo_content_archive_items_and_article_flag', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_18_100000_add_hook_columns_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_18_140000_change_prompt_hook_version_to_string', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_18_160000_add_lifecycle_columns_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_18_160100_create_seo_project_run_items_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_18_160200_create_seo_project_task_events_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_19_180000_add_task_id_to_seo_content_archive_items_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_19_200000_add_consolidation_columns_to_seo_project_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_19_201000_add_unique_project_source_key_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_20_200000_create_wordpress_side_effect_attempts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_20_240000_create_article_product_reviews_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_21_100000_article_product_reviews_schedule_columns', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_21_120000_product_review_lifecycle_and_rule_visibility', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_21_140000_article_product_reviews_generation_batch', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_21_150000_add_settings_to_seo_project_runs', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_21_220000_create_seo_article_wp_sync_jobs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_23_120000_create_seo_article_reviews_and_review_status', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_24_100000_add_last_saved_timestamps_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_24_140000_extend_seo_project_archives_for_project_unit', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_24_160000_normalize_seo_project_task_actions', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_25_120000_install_default_comment_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_26_140000_install_default_improve_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_26_160000_add_last_ai_content_at_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_26_220000_create_product_gallery_parent_child_executions_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_100000_add_scheduled_publish_at_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_110000_add_publish_queue_fields_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_120000_create_content_project_application_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_130000_create_content_project_operations_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_140000_create_content_project_agent_sessions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_150000_create_content_project_agent_planner_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_160000_create_seo_extension_states_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_170000_create_keyword_intelligence_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_27_171000_enrich_keyword_intelligence_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_120000_phase2_keyword_analysis_engine', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_140000_phase3_topical_map_conversion', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_160000_create_serp_intelligence_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_180000_create_gsc_intelligence_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_190000_create_seo_agent_workspace_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_210000_phase2_agent_execution_orchestration', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_220000_phase3_agent_planning_runs', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_230000_phase4_agent_knowledge', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_240000_phase5_agent_automations', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_250000_phase6_agent_observability', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_28_260000_phase7_agent_packs', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_29_100000_create_site_sync_v2_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_29_140000_site_sync_v2_wave2_inbound_and_locks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_29_160000_site_sync_v2_wave3_indexes', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_29_180000_site_sync_v2_wave4_cutover_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_31_120000_cutover_drop_articles_is_reviewed', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_01_100000_create_seo_article_ai_history_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_01_110000_create_seo_content_project_item_generation_read_states_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_01_120000_add_content_manager_review_reporting_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_02_100000_add_publishing_queue_handoff_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_02_140000_add_document_version_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_02_140100_create_article_editor_sessions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_03_000100_add_editor_document_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_04_160000_add_generation_blocked_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_04_160000_add_publishing_lease_and_retry_fields_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_05_100000_add_delivery_dispatch_publisher_markers_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_05_110000_add_featured_image_projection_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_08_120000_add_manual_index_timestamps_to_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_100000_add_keyword_id_to_seo_keywords_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_120000_create_seo_article_profiles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_120100_create_wordpress_article_links_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_120200_create_article_media_states_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_120300_create_publishing_article_states_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_120400_backfill_content_archive_items_from_articles', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_140000_drop_addon_columns_from_articles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_150000_delete_dead_article_meta_keys', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_160000_delete_compat_typed_article_meta_keys', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_14_100000_add_seo_meta_snapshot_to_seo_article_profiles', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_14_100000_create_seo_link_health_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_14_120000_add_observed_state_to_wordpress_article_links', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_14_130000_create_seo_keyword_classifications_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_14_140000_create_seo_link_analysis_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_14_150000_create_seo_findings_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_14_160000_add_keyword_intelligence_columns_to_classifications', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_15_100000_collapse_keyword_review_warning_to_error', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_15_120000_create_keyword_rule_group_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_15_140000_create_seo_mcp_monthly_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_16_120000_add_routing_fields_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_16_160000_create_ai_provider_templates_and_model_hidden', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_16_180000_add_portable_uuid_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_17_110000_install_default_news_thumbnail_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_22_100000_add_generation_keyword_override_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_23_120000_install_split_outline_vocabulary_prompt_bindings', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_24_100000_create_seo_content_project_suggestion_decisions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_24_100100_create_seo_content_project_item_origins_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_24_180000_create_seo_content_project_planner_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_24_180100_add_planner_run_id_to_seo_content_project_item_origins_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_24_210000_add_source_draft_project_id_to_seo_projects_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_24_220000_create_seo_article_index_health_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_25_100000_add_gsc_url_inspection_index_health_support', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_25_100000_add_planning_reviewed_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_25_100000_install_default_keyword_discovery_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_26_100000_create_topic_cluster_canonical_and_keyword_dna_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_26_100000_widen_seo_project_tasks_source_content', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_26_140000_drop_keyword_rule_group_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_27_100000_add_canonical_source_to_topic_cluster_meta', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_27_110000_drop_legacy_keyword_parent_hierarchy', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_27_140000_add_mcp_seo_exclusion_to_topic_cluster_meta', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_27_150000_refresh_vocabulary_prompt_post_title_outline_contract', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_27_160000_create_seo_mcp_topic_group_members_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_27_180000_mcp_groups_mask_name_peer_members', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_28_100000_create_seo_social_profiles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_28_120000_make_seo_projects_user_id_nullable', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_30_210000_backfill_article_content_type_classification', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_30_211000_drop_articles_type_column', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_30_212000_delete_article_meta_wp_entity', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_31_120000_add_item_generation_policy_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_31_120000_delete_article_meta_wp_post_content_keys', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_31_120000_make_seo_link_maps_keyword_id_nullable', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_31_140000_create_article_wp_content_cache_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_31_160000_site_sync_v3_run_state', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_31_161000_add_wal_site_wp_post_composite_index', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_01_130000_create_seo_project_archive_item_social_links_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_01_130100_add_url_hash_to_seo_project_archive_item_social_links_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_01_140000_create_seo_article_social_links_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_01_140100_migrate_archive_social_links_to_article_level', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_03_100000_drop_seo_keyword_cannibalization_issues_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_03_120000_add_placement_to_seo_keyword_dna_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_04_100000_add_meta_to_seo_projects_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_04_120000_refresh_split_outline_vocabulary_input_contract', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_04_140000_refresh_split_outline_vocabulary_markerless_contract', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_07_160000_add_generation_strategy_override_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_08_120000_refresh_outline_target_word_density_contract', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_09_100000_create_prompt_versions_and_execution_refs', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_12_110000_add_taxonomy_and_token_columns_to_prompt_result_routing_attempts', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_12_111000_make_prompt_result_id_nullable_on_routing_attempts', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_16_100000_create_seo_content_project_consumed_ideas_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_16_100100_create_seo_content_project_task_planning_attributions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_16_100200_add_planning_month_to_seo_project_tasks_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_16_100300_backfill_consumed_ideas_and_planning_attribution', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_16_100400_repair_planning_backfill_beyond_5k', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_16_110000_create_seo_content_project_topic_histories_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_17_100000_drop_legacy_keyword_workspace_and_topic_derived_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_17_120000_create_seo_topic_core_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_18_120000_add_source_to_seo_topics', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_18_140000_create_seo_topic_tags_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_18_160000_rebuild_seo_topic_tags_vocabulary', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_18_170000_drop_legacy_keyword_tags_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_21_120000_install_default_seeding_comment_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_21_140000_repair_seeding_comment_prompt_list_ownership', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_100000_drop_retired_seo_extension_states_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_100000_install_default_discover_new_topics_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_140000_install_default_topical_map_audit_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_150000_add_routing_policy_to_prompts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_150000_widen_seo_link_maps_target_external_url', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_160000_add_review_checkpoint_to_seo_project_tasks', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_160000_repair_discover_new_topics_prompt_list_ownership', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_170000_upgrade_discover_new_topics_prompt_to_0_2_0', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_170000_upgrade_topical_map_audit_prompt_to_0_2_0', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_24_100000_add_source_to_seo_topic_tag_assignments', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_24_120000_add_mcp_excluded_to_seo_topics', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_26_100000_retire_legacy_agent_workspace_seo_agent_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_26_160000_drop_monthly_mcp_snapshot_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_26_170000_drop_legacy_seo_social_profiles_and_article_social_links', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_28_000001_add_destination_classification_to_seo_link_maps', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_29_100000_create_site_health_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_30_100000_install_default_industry_context_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_02_150000_install_default_faq_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_03_100000_install_default_agent_runtime_prompt_bindings', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_03_120000_add_flow_prompt_and_task_output_metadata', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_03_130000_repair_flow_prompt_semantics', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_03_140000_add_test_catalog_metadata_to_core_prompt_task_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_03_150000_retire_task_test_results_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_04_100000_create_seo_keyword_workspace_metrics_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_05_100000_reconcile_default_agent_runtime_prompt_bindings', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_05_110000_upgrade_agent_routing_contract_to_v020', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_05_120000_upgrade_agent_response_contract_to_v020', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_07_120000_create_seo_match_research_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_07_120000_create_seo_topic_grouping_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_07_140000_add_apply_columns_to_seo_topic_grouping_runs', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_07_160000_add_rebuild_mode_to_seo_topic_grouping_runs', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_07_180000_create_seo_keyword_groups', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_07_190000_add_is_topic_candidate_to_seo_keyword_group_keywords', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_07_200000_add_topic_candidate_override_to_seo_keyword_group_keywords', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_09_140000_create_seo_article_cta_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_12_100000_install_default_topic_suggestions_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_14_120000_add_article_project_to_content_project_business_audits', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_14_120000_create_seo_keyword_group_semantic_states', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_15_120000_create_seo_keyword_quality_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_15_163000_remove_suspect_proper_name_quality_rows', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_17_120000_create_seo_keyword_group_analysis_runs', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_17_180000_scope_keyword_group_analysis_runs_by_language', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_18_120000_scope_keyword_group_memberships_by_language', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_27_120000_create_seo_content_global_monthly_generator_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_27_180000_add_auto_cost_fields_to_global_batch_items', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_17_100000_install_default_site_cta_templates_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_26_170000_install_default_featured_snippet_optimize_prompt_binding', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_27_100000_create_seo_content_project_idea_workspaces_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_28_100000_create_seo_content_project_idea_groups_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_29_190000_create_seo_article_language_repair_queue_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_03_120000_create_seo_semantic_tags', 1);

SELECT setval(pg_get_serial_sequence('"article_media_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "article_media_states"), 0), 1), (SELECT MAX("id") FROM "article_media_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"article_meta"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "article_meta"), 0), 1), (SELECT MAX("id") FROM "article_meta") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"article_product_reviews"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "article_product_reviews"), 0), 1), (SELECT MAX("id") FROM "article_product_reviews") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"article_wp_content_cache"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "article_wp_content_cache"), 0), 1), (SELECT MAX("id") FROM "article_wp_content_cache") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"articles"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "articles"), 0), 1), (SELECT MAX("id") FROM "articles") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"client_transfer_ledger"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "client_transfer_ledger"), 0), 1), (SELECT MAX("id") FROM "client_transfer_ledger") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"keyword_group_metric_snapshots"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "keyword_group_metric_snapshots"), 0), 1), (SELECT MAX("id") FROM "keyword_group_metric_snapshots") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"keyword_meta"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "keyword_meta"), 0), 1), (SELECT MAX("id") FROM "keyword_meta") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"keyword_rank_check_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "keyword_rank_check_runs"), 0), 1), (SELECT MAX("id") FROM "keyword_rank_check_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"keyword_rank_snapshots"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "keyword_rank_snapshots"), 0), 1), (SELECT MAX("id") FROM "keyword_rank_snapshots") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"keyword_review_histories"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "keyword_review_histories"), 0), 1), (SELECT MAX("id") FROM "keyword_review_histories") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"keyword_review_reasons"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "keyword_review_reasons"), 0), 1), (SELECT MAX("id") FROM "keyword_review_reasons") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"keywords"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "keywords"), 0), 1), (SELECT MAX("id") FROM "keywords") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"migrations"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "migrations"), 0), 1), (SELECT MAX("id") FROM "migrations") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompt_parts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompt_parts"), 0), 1), (SELECT MAX("id") FROM "prompt_parts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompt_result_routing_attempts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompt_result_routing_attempts"), 0), 1), (SELECT MAX("id") FROM "prompt_result_routing_attempts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompt_results"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompt_results"), 0), 1), (SELECT MAX("id") FROM "prompt_results") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompt_versions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompt_versions"), 0), 1), (SELECT MAX("id") FROM "prompt_versions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompts"), 0), 1), (SELECT MAX("id") FROM "prompts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"publishing_article_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "publishing_article_states"), 0), 1), (SELECT MAX("id") FROM "publishing_article_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_ai_history_applies"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_ai_history_applies"), 0), 1), (SELECT MAX("id") FROM "seo_article_ai_history_applies") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_ai_history_tombstones"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_ai_history_tombstones"), 0), 1), (SELECT MAX("id") FROM "seo_article_ai_history_tombstones") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_headings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_headings"), 0), 1), (SELECT MAX("id") FROM "seo_article_headings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_index_checks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_index_checks"), 0), 1), (SELECT MAX("id") FROM "seo_article_index_checks") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_index_health"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_index_health"), 0), 1), (SELECT MAX("id") FROM "seo_article_index_health") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_language_issues"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_language_issues"), 0), 1), (SELECT MAX("id") FROM "seo_article_language_issues") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_language_repair_batches"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_language_repair_batches"), 0), 1), (SELECT MAX("id") FROM "seo_article_language_repair_batches") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_profiles"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_profiles"), 0), 1), (SELECT MAX("id") FROM "seo_article_profiles") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_remote_snapshots"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_remote_snapshots"), 0), 1), (SELECT MAX("id") FROM "seo_article_remote_snapshots") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_reviews"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_reviews"), 0), 1), (SELECT MAX("id") FROM "seo_article_reviews") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_revisions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_revisions"), 0), 1), (SELECT MAX("id") FROM "seo_article_revisions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_score_sources"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_score_sources"), 0), 1), (SELECT MAX("id") FROM "seo_article_score_sources") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_article_wp_sync_jobs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_article_wp_sync_jobs"), 0), 1), (SELECT MAX("id") FROM "seo_article_wp_sync_jobs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_archive_items"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_archive_items"), 0), 1), (SELECT MAX("id") FROM "seo_content_archive_items") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_generation_locks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_generation_locks"), 0), 1), (SELECT MAX("id") FROM "seo_content_generation_locks") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_global_batch_items"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_global_batch_items"), 0), 1), (SELECT MAX("id") FROM "seo_content_global_batch_items") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_global_batches"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_global_batches"), 0), 1), (SELECT MAX("id") FROM "seo_content_global_batches") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_agent_approvals"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_agent_approvals"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_agent_approvals") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_agent_plan_steps"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_agent_plan_steps"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_agent_plan_steps") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_agent_plans"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_agent_plans"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_agent_plans") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_agent_sessions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_agent_sessions"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_agent_sessions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_automation_policies"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_automation_policies"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_automation_policies") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_business_audits"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_business_audits"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_business_audits") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_consumed_ideas"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_consumed_ideas"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_consumed_ideas") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_idea_groups"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_idea_groups"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_idea_groups") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_idea_workspaces"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_idea_workspaces"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_idea_workspaces") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_idempotency_keys"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_idempotency_keys"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_idempotency_keys") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_item_generation_read_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_item_generation_read_states"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_item_generation_read_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_item_origins"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_item_origins"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_item_origins") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_operations"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_operations"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_operations") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_ops_metrics"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_ops_metrics"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_ops_metrics") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_planner_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_planner_runs"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_planner_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_publish_attempts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_publish_attempts"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_publish_attempts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_suggestion_decisions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_suggestion_decisions"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_suggestion_decisions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_task_planning_attributions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_task_planning_attributions"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_task_planning_attributions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_content_project_topic_histories"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_content_project_topic_histories"), 0), 1), (SELECT MAX("id") FROM "seo_content_project_topic_histories") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_faqs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_faqs"), 0), 1), (SELECT MAX("id") FROM "seo_faqs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_findings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_findings"), 0), 1), (SELECT MAX("id") FROM "seo_findings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_daily_metrics"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_daily_metrics"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_daily_metrics") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_opportunities"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_opportunities"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_opportunities") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_page_mappings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_page_mappings"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_page_mappings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_performance_aggregates"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_performance_aggregates"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_performance_aggregates") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_properties"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_properties"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_properties") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_query_mappings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_query_mappings"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_query_mappings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_sync_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_sync_runs"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_sync_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_url_inspection_run_items"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_url_inspection_run_items"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_url_inspection_run_items") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_url_inspection_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_url_inspection_runs"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_url_inspection_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_image_optimization_settings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_image_optimization_settings"), 0), 1), (SELECT MAX("id") FROM "seo_image_optimization_settings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_group_analysis_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_group_analysis_runs"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_group_analysis_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_group_keywords"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_group_keywords"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_group_keywords") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_group_semantic_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_group_semantic_states"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_group_semantic_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_groups"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_groups"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_groups") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_quality_policies"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_quality_policies"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_quality_policies") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_quality_suppressions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_quality_suppressions"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_quality_suppressions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_quality_tags"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_quality_tags"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_quality_tags") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_keyword_workspace_metrics"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_keyword_workspace_metrics"), 0), 1), (SELECT MAX("id") FROM "seo_keyword_workspace_metrics") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_link_analysis_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_link_analysis_runs"), 0), 1), (SELECT MAX("id") FROM "seo_link_analysis_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_link_audits"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_link_audits"), 0), 1), (SELECT MAX("id") FROM "seo_link_audits") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_link_health_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_link_health_runs"), 0), 1), (SELECT MAX("id") FROM "seo_link_health_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_link_maps"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_link_maps"), 0), 1), (SELECT MAX("id") FROM "seo_link_maps") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_links"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_links"), 0), 1), (SELECT MAX("id") FROM "seo_links") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_match_consumer_policies"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_match_consumer_policies"), 0), 1), (SELECT MAX("id") FROM "seo_match_consumer_policies") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_match_research_custom_concepts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_match_research_custom_concepts"), 0), 1), (SELECT MAX("id") FROM "seo_match_research_custom_concepts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_match_research_locale_overlays"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_match_research_locale_overlays"), 0), 1), (SELECT MAX("id") FROM "seo_match_research_locale_overlays") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_media"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_media"), 0), 1), (SELECT MAX("id") FROM "seo_media") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_media_meta"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_media_meta"), 0), 1), (SELECT MAX("id") FROM "seo_media_meta") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_media_processing_histories"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_media_processing_histories"), 0), 1), (SELECT MAX("id") FROM "seo_media_processing_histories") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_pending_internal_links"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_pending_internal_links"), 0), 1), (SELECT MAX("id") FROM "seo_pending_internal_links") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_product_gallery_child_attempts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_product_gallery_child_attempts"), 0), 1), (SELECT MAX("id") FROM "seo_product_gallery_child_attempts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_product_gallery_executions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_product_gallery_executions"), 0), 1), (SELECT MAX("id") FROM "seo_product_gallery_executions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_project_archive_items"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_project_archive_items"), 0), 1), (SELECT MAX("id") FROM "seo_project_archive_items") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_project_archives"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_project_archives"), 0), 1), (SELECT MAX("id") FROM "seo_project_archives") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_project_run_items"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_project_run_items"), 0), 1), (SELECT MAX("id") FROM "seo_project_run_items") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_project_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_project_runs"), 0), 1), (SELECT MAX("id") FROM "seo_project_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_project_task_events"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_project_task_events"), 0), 1), (SELECT MAX("id") FROM "seo_project_task_events") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_project_tasks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_project_tasks"), 0), 1), (SELECT MAX("id") FROM "seo_project_tasks") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_projects"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_projects"), 0), 1), (SELECT MAX("id") FROM "seo_projects") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_prompt_result_links"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_prompt_result_links"), 0), 1), (SELECT MAX("id") FROM "seo_prompt_result_links") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_prompt_resultables"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_prompt_resultables"), 0), 1), (SELECT MAX("id") FROM "seo_prompt_resultables") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_rank_keyword_group_items"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_rank_keyword_group_items"), 0), 1), (SELECT MAX("id") FROM "seo_rank_keyword_group_items") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_rank_keyword_groups"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_rank_keyword_groups"), 0), 1), (SELECT MAX("id") FROM "seo_rank_keyword_groups") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_semantic_tag_keywords"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_semantic_tag_keywords"), 0), 1), (SELECT MAX("id") FROM "seo_semantic_tag_keywords") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_semantic_tags"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_semantic_tags"), 0), 1), (SELECT MAX("id") FROM "seo_semantic_tags") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_serp_content_gaps"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_serp_content_gaps"), 0), 1), (SELECT MAX("id") FROM "seo_serp_content_gaps") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_serp_features"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_serp_features"), 0), 1), (SELECT MAX("id") FROM "seo_serp_features") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_serp_page_evidence"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_serp_page_evidence"), 0), 1), (SELECT MAX("id") FROM "seo_serp_page_evidence") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_serp_queries"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_serp_queries"), 0), 1), (SELECT MAX("id") FROM "seo_serp_queries") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_serp_results"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_serp_results"), 0), 1), (SELECT MAX("id") FROM "seo_serp_results") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_serp_snapshots"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_serp_snapshots"), 0), 1), (SELECT MAX("id") FROM "seo_serp_snapshots") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_capabilities"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_capabilities"), 0), 1), (SELECT MAX("id") FROM "seo_site_capabilities") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_health_incidents"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_health_incidents"), 0), 1), (SELECT MAX("id") FROM "seo_site_health_incidents") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_health_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_health_states"), 0), 1), (SELECT MAX("id") FROM "seo_site_health_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_keywords"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_keywords"), 0), 1), (SELECT MAX("id") FROM "seo_site_keywords") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_link_catalog"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_link_catalog"), 0), 1), (SELECT MAX("id") FROM "seo_site_link_catalog") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_link_exclusions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_link_exclusions"), 0), 1), (SELECT MAX("id") FROM "seo_site_link_exclusions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_manual_links"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_manual_links"), 0), 1), (SELECT MAX("id") FROM "seo_site_manual_links") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_batches"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_batches"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_batches") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_checkpoints"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_checkpoints"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_checkpoints") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_comparison_diffs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_comparison_diffs"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_comparison_diffs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_comparison_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_comparison_runs"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_comparison_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_cutover_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_cutover_states"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_cutover_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_heartbeats"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_heartbeats"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_heartbeats") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_inbound_events"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_inbound_events"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_inbound_events") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_locks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_locks"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_locks") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_provider_timeline"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_provider_timeline"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_provider_timeline") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_repair_plans"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_repair_plans"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_repair_plans") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_run_steps"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_run_steps"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_run_steps") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_runs"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_site_sync_v3_receipts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_site_sync_v3_receipts"), 0), 1), (SELECT MAX("id") FROM "seo_site_sync_v3_receipts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_tasks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_tasks"), 0), 1), (SELECT MAX("id") FROM "seo_tasks") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_topic_grouping_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_topic_grouping_runs"), 0), 1), (SELECT MAX("id") FROM "seo_topic_grouping_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_topic_keyword_dna"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_topic_keyword_dna"), 0), 1), (SELECT MAX("id") FROM "seo_topic_keyword_dna") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_topic_keywords"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_topic_keywords"), 0), 1), (SELECT MAX("id") FROM "seo_topic_keywords") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_topic_tags"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_topic_tags"), 0), 1), (SELECT MAX("id") FROM "seo_topic_tags") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_topics"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_topics"), 0), 1), (SELECT MAX("id") FROM "seo_topics") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_watermark_settings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_watermark_settings"), 0), 1), (SELECT MAX("id") FROM "seo_watermark_settings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_wp_media_backups"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_wp_media_backups"), 0), 1), (SELECT MAX("id") FROM "seo_wp_media_backups") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_wp_media_edited_pending"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_wp_media_edited_pending"), 0), 1), (SELECT MAX("id") FROM "seo_wp_media_edited_pending") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"task_test_results"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "task_test_results"), 0), 1), (SELECT MAX("id") FROM "task_test_results") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"wordpress_article_links"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "wordpress_article_links"), 0), 1), (SELECT MAX("id") FROM "wordpress_article_links") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"wordpress_side_effect_attempts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "wordpress_side_effect_attempts"), 0), 1), (SELECT MAX("id") FROM "wordpress_side_effect_attempts") IS NOT NULL);
