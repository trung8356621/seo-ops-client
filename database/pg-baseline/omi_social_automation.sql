-- SEO-OPS PostgreSQL baseline for connection [omi_social_automation]
-- Generated from a MySQL schema built by the project's migrations (not production).
-- Regenerate: scripts/maintenance/pg-baseline/generate_pg_baseline.py. Do not hand-edit.
-- note: seed rows: sa_actions = 3
-- note: seed rows: sa_cms_path_templates = 2
-- note: seed rows: sa_cms_types = 1
-- note: seed rows: sa_paths = 4
-- note: seed rows: sa_sites = 3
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
CREATE TABLE "sa_account_action_tags" (
    "id" bigserial NOT NULL,
    "account_id" bigint NOT NULL,
    "action_tag_id" bigint NOT NULL,
    "granted_by_user_id" bigint,
    "granted_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_account_device_affinities" (
    "id" bigserial NOT NULL,
    "account_id" bigint NOT NULL,
    "agent_id" bigint NOT NULL,
    "last_used_at" timestamp(0) without time zone NOT NULL,
    "affinity_until" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_account_execution_leases" (
    "id" bigserial NOT NULL,
    "account_id" bigint NOT NULL,
    "agent_id" bigint NOT NULL,
    "browser_session_id" bigint NOT NULL,
    "job_id" bigint NOT NULL,
    "lease_token" varchar(64),
    "attempt_id" bigint,
    "fencing_generation" integer DEFAULT 0 NOT NULL,
    "status" varchar(24) DEFAULT 'active' NOT NULL,
    "acquired_at" timestamp(0) without time zone NOT NULL,
    "heartbeat_at" timestamp(0) without time zone NOT NULL,
    "expires_at" timestamp(0) without time zone NOT NULL,
    "released_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_accounts" (
    "id" bigserial NOT NULL,
    "account_uuid" char(36) NOT NULL,
    "installation_id" varchar(128),
    "platform" varchar(64) NOT NULL,
    "name" varchar(255),
    "username" varchar(255),
    "email" varchar(255),
    "site_url" varchar(500),
    "encrypted_password" text,
    "note" text,
    "created_by" bigint,
    "domain" varchar(255),
    "label" varchar(255),
    "declared_username" varchar(255),
    "declared_email" varchar(255),
    "platform_account_id" varchar(191),
    "identity_source" varchar(32) DEFAULT 'declared' NOT NULL,
    "verified" boolean DEFAULT false NOT NULL,
    "last_confirmed_at" timestamp(0) without time zone,
    "last_interaction_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_action_tag_scripts" (
    "id" bigserial NOT NULL,
    "action_tag_id" bigint NOT NULL,
    "action_tag_key" varchar(128) NOT NULL,
    "package_id" bigint,
    "release_id" bigint,
    "script_id" varchar(128) NOT NULL,
    "script_version" varchar(64),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_action_tags" (
    "id" bigserial NOT NULL,
    "tag_key" varchar(128) NOT NULL,
    "site_id" bigint,
    "site_key" varchar(64),
    "path_id" bigint,
    "path_key" varchar(64),
    "action_id" bigint,
    "action_key" varchar(64),
    "platform" varchar(64) NOT NULL,
    "target" varchar(64) NOT NULL,
    "action" varchar(64) NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" text,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "auth_script_id" bigint,
    "auth_release_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_actions" (
    "id" bigserial NOT NULL,
    "key" varchar(64) NOT NULL,
    "name" varchar(128) NOT NULL,
    "description" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_agents" (
    "id" bigserial NOT NULL,
    "agent_uuid" char(36) NOT NULL,
    "device_id" varchar(128) NOT NULL,
    "installation_id" varchar(128),
    "agent_kind" varchar(16) DEFAULT 'runner' NOT NULL,
    "display_name" varchar(255),
    "os_family" varchar(16),
    "os_label" varchar(64),
    "app_version" varchar(64),
    "runtime_version" varchar(64),
    "capabilities" json,
    "availability" varchar(32) DEFAULT 'available' NOT NULL,
    "max_concurrency" smallint DEFAULT 1 NOT NULL,
    "active_jobs" integer DEFAULT 0 NOT NULL,
    "last_heartbeat_at" timestamp(0) without time zone,
    "last_error_code" varchar(64),
    "last_error_message" text,
    "credential_id" bigint,
    "client_api_key_id" bigint,
    "connection_token" varchar(64),
    "connection_lease_expires_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_articles" (
    "id" bigserial NOT NULL,
    "article_uuid" char(36) NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "title" varchar(255) NOT NULL,
    "external_ref" varchar(191),
    "action_tag_id" bigint NOT NULL,
    "action_tag_key" varchar(191) NOT NULL,
    "site_id" bigint,
    "site_key" varchar(128),
    "status" varchar(32) DEFAULT 'ready' NOT NULL,
    "source_format" varchar(32) DEFAULT 'legacy_input' NOT NULL,
    "raw_source" text,
    "input" json,
    "shortcode_mapping" json,
    "mapping_version" integer DEFAULT 0 NOT NULL,
    "created_by_user_id" bigint,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_artifacts" (
    "id" bigserial NOT NULL,
    "artifact_uuid" char(36) NOT NULL,
    "job_id" bigint NOT NULL,
    "attempt_id" bigint,
    "kind" varchar(32) NOT NULL,
    "mime" varchar(128) NOT NULL,
    "size_bytes" bigint DEFAULT 0 NOT NULL,
    "storage_disk" varchar(64) DEFAULT 'local' NOT NULL,
    "storage_path" varchar(512) NOT NULL,
    "checksum_sha256" varchar(64),
    "metadata" json,
    "retain_until" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_audit_logs" (
    "id" bigserial NOT NULL,
    "actor_type" varchar(32) NOT NULL,
    "actor_id" varchar(64),
    "action" varchar(64) NOT NULL,
    "subject_type" varchar(64),
    "subject_id" varchar(64),
    "context" json,
    "occurred_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_browser_sessions" (
    "id" bigserial NOT NULL,
    "session_uuid" char(36) NOT NULL,
    "agent_id" bigint NOT NULL,
    "account_id" bigint,
    "platform" varchar(64),
    "domain" varchar(255),
    "ready_status" varchar(32) DEFAULT 'pending' NOT NULL,
    "session_state" varchar(24) DEFAULT 'candidate' NOT NULL,
    "dispatch_enabled" boolean DEFAULT true NOT NULL,
    "dispatch_pause_reason" varchar(64),
    "last_confirmed_at" timestamp(0) without time zone,
    "capabilities" json,
    "locked_job_id" bigint,
    "locked_at" timestamp(0) without time zone,
    "lock_expires_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "last_task_at" timestamp(0) without time zone
);
CREATE TABLE "sa_campaign_account_assignments" (
    "id" bigserial NOT NULL,
    "campaign_id" bigint NOT NULL,
    "account_id" bigint NOT NULL,
    "content_id" bigint NOT NULL,
    "reason" varchar(64) DEFAULT 'dispatch' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_campaign_action_tags" (
    "id" bigserial NOT NULL,
    "plan_tag_uuid" char(36) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "action_tag_id" bigint NOT NULL,
    "action_tag_key" varchar(191) NOT NULL,
    "site_id" bigint,
    "site_key" varchar(128) NOT NULL,
    "cms_type" varchar(64),
    "platform" varchar(64),
    "package_id" bigint NOT NULL,
    "script_id" varchar(128) NOT NULL,
    "script_name" varchar(255),
    "release_id" bigint NOT NULL,
    "variant_group_id" bigint,
    "variant_group_uuid" char(36),
    "script_version" varchar(64) NOT NULL,
    "script_content_digest" varchar(64),
    "script_execution_digest" varchar(64),
    "resolution_source" varchar(32) NOT NULL,
    "source_action_tag_key" varchar(191),
    "cms_scope" json,
    "manifest_snapshot" json,
    "pinned_variants" json,
    "shortcode_mapping" json,
    "shortcode_mapping_version" integer DEFAULT 0 NOT NULL,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "sort_order" integer DEFAULT 0 NOT NULL,
    "interval_minutes" integer DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_campaign_content_assignments" (
    "id" bigserial NOT NULL,
    "assignment_uuid" char(36) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "campaign_content_id" bigint NOT NULL,
    "campaign_action_tag_id" bigint NOT NULL,
    "package_id" bigint NOT NULL,
    "release_id" bigint NOT NULL,
    "script_id" varchar(128) NOT NULL,
    "script_version" varchar(64) NOT NULL,
    "source_format" varchar(32) DEFAULT 'shortcode' NOT NULL,
    "shortcode_mapping" json,
    "mapping_version" integer DEFAULT 0 NOT NULL,
    "input" json,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_campaign_contents" (
    "id" bigserial NOT NULL,
    "content_uuid" char(36) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "article_id" bigint,
    "article_uuid" char(36),
    "external_ref" varchar(191),
    "sort_order" integer DEFAULT 0 NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "input" json,
    "source_format" varchar(32) DEFAULT 'legacy_input' NOT NULL,
    "raw_source" text,
    "mapping_version" integer,
    "snapshot_at" timestamp(0) without time zone,
    "snapshot_payload" json,
    "assigned_account_id" bigint,
    "current_job_id" bigint,
    "last_error_code" varchar(64),
    "last_error_message" text,
    "last_error_meta" json,
    "admin_action_idempotency" varchar(64),
    "admin_action_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_campaigns" (
    "id" bigserial NOT NULL,
    "campaign_uuid" char(36) NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "name" varchar(255) NOT NULL,
    "platform" varchar(64) NOT NULL,
    "execution_mode" varchar(32) NOT NULL,
    "run_mode" varchar(16) DEFAULT 'live' NOT NULL,
    "status" varchar(32) DEFAULT 'draft' NOT NULL,
    "plan_version" smallint DEFAULT 1 NOT NULL,
    "script_id" varchar(128) NOT NULL,
    "script_version" varchar(64) NOT NULL,
    "script_content_digest" varchar(64),
    "resource_recheck_seconds" integer DEFAULT 3600 NOT NULL,
    "next_recheck_at" timestamp(0) without time zone,
    "started_at" timestamp(0) without time zone,
    "paused_at" timestamp(0) without time zone,
    "cancelled_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone,
    "deleted_by_user_id" bigint,
    "created_by_user_id" bigint,
    "meta" json,
    "shortcode_mapping" json,
    "shortcode_mapping_version" integer DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_client_api_keys" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "name" varchar(255) NOT NULL,
    "key_prefix" varchar(32) NOT NULL,
    "key_hash" varchar(64) NOT NULL,
    "encrypted_key" text,
    "created_by" bigint,
    "issued_by" bigint,
    "last_used_at" timestamp(0) without time zone,
    "revoked_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_client_notifications" (
    "id" bigserial NOT NULL,
    "notification_uuid" char(36) NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "agent_id" bigint NOT NULL,
    "browser_session_id" bigint,
    "account_id" bigint,
    "job_id" bigint,
    "type" varchar(32) NOT NULL,
    "message" text NOT NULL,
    "idempotency_key" varchar(128) NOT NULL,
    "status" varchar(24) DEFAULT 'pending' NOT NULL,
    "created_by_user_id" bigint,
    "delivered_at" timestamp(0) without time zone,
    "acked_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_cms_path_templates" (
    "id" bigserial NOT NULL,
    "cms_type_id" bigint NOT NULL,
    "cms_type_key" varchar(64) NOT NULL,
    "key" varchar(64) NOT NULL,
    "name" varchar(128) NOT NULL,
    "url_pattern" varchar(255) NOT NULL,
    "path_inputs" json,
    "is_authentication" boolean DEFAULT false NOT NULL,
    "description" text,
    "version" integer DEFAULT 1 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_cms_types" (
    "id" bigserial NOT NULL,
    "key" varchar(64) NOT NULL,
    "name" varchar(128) NOT NULL,
    "description" text,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_job_attempts" (
    "id" bigserial NOT NULL,
    "attempt_uuid" char(36) NOT NULL,
    "lease_token" varchar(64),
    "job_id" bigint NOT NULL,
    "agent_id" bigint,
    "browser_session_id" bigint,
    "account_id" bigint,
    "attempt_no" integer DEFAULT 1 NOT NULL,
    "fencing_generation" integer DEFAULT 0 NOT NULL,
    "status" varchar(32) DEFAULT 'started' NOT NULL,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "lease_expires_at" timestamp(0) without time zone,
    "result" json,
    "progress" json,
    "error_code" varchar(64),
    "error_message" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_job_events" (
    "id" bigserial NOT NULL,
    "job_id" bigint NOT NULL,
    "attempt_id" bigint,
    "event_type" varchar(64) NOT NULL,
    "from_status" varchar(32),
    "to_status" varchar(32),
    "payload" json,
    "occurred_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_jobs" (
    "id" bigserial NOT NULL,
    "job_uuid" char(36) NOT NULL,
    "task_id" bigint,
    "campaign_id" bigint,
    "campaign_content_id" bigint,
    "schedule_trigger_id" bigint,
    "agent_id" bigint,
    "browser_session_id" bigint,
    "account_id" bigint,
    "package_key" varchar(128) NOT NULL,
    "package_version" varchar(64) NOT NULL,
    "content_digest" varchar(64),
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "idempotency_key" varchar(64) NOT NULL,
    "lease_token" varchar(64),
    "fencing_generation" integer DEFAULT 0 NOT NULL,
    "payload" json,
    "result" json,
    "error_code" varchar(64),
    "error_message" text,
    "reserved_at" timestamp(0) without time zone,
    "claimed_at" timestamp(0) without time zone,
    "lease_expires_at" timestamp(0) without time zone,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "duration_ms" integer,
    "dispatch_source" varchar(32) DEFAULT 'scheduler' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_artifact_acks" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "node_id" varchar(128) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "campaign_uuid" char(36) NOT NULL,
    "job_id" varchar(64) NOT NULL,
    "attempt" integer,
    "artifact_id" bigint,
    "artifact_uuid" char(36),
    "storage_key" varchar(512) NOT NULL,
    "sha256" varchar(64) NOT NULL,
    "acked_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_campaign_assignments" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "keepalive_node_id" bigint NOT NULL,
    "node_id" varchar(128) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "campaign_uuid" char(36) NOT NULL,
    "version" integer DEFAULT 1 NOT NULL,
    "assigned_at" timestamp(0) without time zone,
    "assigned_by_user_id" bigint,
    "revoked_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_campaign_events" (
    "id" bigserial NOT NULL,
    "event_id" char(36) NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "campaign_uuid" char(36) NOT NULL,
    "job_id" varchar(64),
    "attempt" integer,
    "fencing_generation" integer DEFAULT 0 NOT NULL,
    "event_sequence" bigint NOT NULL,
    "occurred_at" timestamp(0) without time zone NOT NULL,
    "payload_version" integer DEFAULT 2 NOT NULL,
    "event_type" varchar(64) NOT NULL,
    "source_kind" varchar(32) NOT NULL,
    "source_id" bigint NOT NULL,
    "payload" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_campaign_sequences" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "campaign_uuid" char(36) NOT NULL,
    "last_sequence" bigint DEFAULT 0 NOT NULL,
    "snapshot_version" bigint DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_event_ack_cursors" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "node_id" varchar(128) NOT NULL,
    "campaign_id" bigint NOT NULL,
    "campaign_uuid" char(36) NOT NULL,
    "acked_through_sequence" bigint DEFAULT 0 NOT NULL,
    "acked_event_count" integer DEFAULT 0 NOT NULL,
    "last_acked_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_nodes" (
    "id" bigserial NOT NULL,
    "node_id" varchar(128) NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "agent_id" bigint,
    "agent_uuid" varchar(64) NOT NULL,
    "client_api_key_id" bigint NOT NULL,
    "protocol_version" varchar(32) NOT NULL,
    "schema_version" integer DEFAULT 2 NOT NULL,
    "capabilities" json,
    "assignment_generation" integer DEFAULT 0 NOT NULL,
    "registered_at" timestamp(0) without time zone,
    "last_seen_at" timestamp(0) without time zone,
    "revoked_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_notify_outbox" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "campaign_uuid" varchar(64) NOT NULL,
    "event_type" varchar(64) NOT NULL,
    "coalesce_key" varchar(191) NOT NULL,
    "seq_hint" integer,
    "route_generation" integer,
    "assignment_generation" integer,
    "rooms" json NOT NULL,
    "payload" json,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "attempts" smallint DEFAULT 0 NOT NULL,
    "available_at" timestamp(0) without time zone,
    "published_at" timestamp(0) without time zone,
    "last_error" varchar(255),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_route_states" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "subject_type" varchar(32) NOT NULL,
    "subject_key" varchar(128) NOT NULL,
    "route_generation" integer DEFAULT 0 NOT NULL,
    "revoked_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_keepalive_socket_ticket_jtis" (
    "id" bigserial NOT NULL,
    "jti" varchar(64) NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "client_api_key_id" bigint,
    "role" varchar(32) NOT NULL,
    "expires_at" timestamp(0) without time zone NOT NULL,
    "consumed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_package_dependencies" (
    "id" bigserial NOT NULL,
    "release_id" bigint NOT NULL,
    "dependency_package_key" varchar(128) NOT NULL,
    "dependency_version" varchar(64) NOT NULL,
    "dependency_digest" varchar(64) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_package_releases" (
    "id" bigserial NOT NULL,
    "package_id" bigint NOT NULL,
    "version" varchar(64) NOT NULL,
    "content_digest" varchar(64) NOT NULL,
    "execution_digest" varchar(64),
    "schema_version" integer DEFAULT 1 NOT NULL,
    "runtime_compatibility" json,
    "manifest" json NOT NULL,
    "status" varchar(32) DEFAULT 'published' NOT NULL,
    "published_at" timestamp(0) without time zone,
    "created_by_user_id" bigint,
    "sync_source" varchar(32),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_packages" (
    "id" bigserial NOT NULL,
    "package_key" varchar(128) NOT NULL,
    "kind" varchar(32) NOT NULL,
    "name" varchar(255) NOT NULL,
    "language_label" varchar(32),
    "description" text,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "is_primary" boolean DEFAULT false NOT NULL,
    "is_authentication" boolean DEFAULT false NOT NULL,
    "sharing_mode" varchar(32) DEFAULT 'site_specific' NOT NULL,
    "global_cms_type" varchar(64),
    "global_cms_template_id" bigint,
    "global_cms_path_key" varchar(64),
    "global_scope_key" varchar(191),
    "disabled_reason" varchar(64),
    "disabled_meta" json,
    "created_by_user_id" bigint,
    "updated_by_user_id" bigint,
    "sync_source" varchar(32),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_paths" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "site_key" varchar(64) NOT NULL,
    "cms_template_id" bigint,
    "key" varchar(64) NOT NULL,
    "name" varchar(128) NOT NULL,
    "url_pattern" varchar(255) NOT NULL,
    "path_inputs" json,
    "description" text,
    "is_authentication" boolean DEFAULT false NOT NULL,
    "is_override" boolean DEFAULT false NOT NULL,
    "template_version" integer,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_recovery_error_tags" (
    "id" bigserial NOT NULL,
    "error_tag_uuid" char(36) NOT NULL,
    "owner_user_id" bigint NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" text,
    "platform" varchar(64) NOT NULL,
    "site_scope" varchar(255),
    "is_enabled" boolean DEFAULT true NOT NULL,
    "handler_package_id" bigint,
    "handler_release_id" bigint,
    "recovery_policy" json NOT NULL,
    "max_attempts_per_step" smallint DEFAULT 1 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_recovery_handler_requests" (
    "id" bigserial NOT NULL,
    "request_uuid" char(36) NOT NULL,
    "error_tag_id" bigint NOT NULL,
    "owner_user_id" bigint NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "notes" text,
    "claimed_by_user_id" bigint,
    "claimed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_recovery_results" (
    "id" bigserial NOT NULL,
    "recovery_uuid" char(36) NOT NULL,
    "attempt_id" bigint NOT NULL,
    "error_tag_id" bigint NOT NULL,
    "visual_template_id" bigint NOT NULL,
    "handler_release_id" bigint NOT NULL,
    "failed_step_id" varchar(128) NOT NULL,
    "recovery_attempt_no" smallint NOT NULL,
    "match_confidence" numeric(5, 4) NOT NULL,
    "source_artifact_id" bigint,
    "runtime_input" json NOT NULL,
    "handler_started_at" timestamp(0) without time zone,
    "handler_finished_at" timestamp(0) without time zone,
    "verification_outcome" varchar(32) NOT NULL,
    "final_job_outcome" varchar(32),
    "idempotency_key" varchar(128) NOT NULL,
    "evidence" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_recovery_visual_templates" (
    "id" bigserial NOT NULL,
    "template_uuid" char(36) NOT NULL,
    "error_tag_id" bigint NOT NULL,
    "source_attempt_id" bigint NOT NULL,
    "source_artifact_id" bigint NOT NULL,
    "modal_roi" json NOT NULL,
    "ocr_anchors" json,
    "target_roi" json,
    "recognition_config" json NOT NULL,
    "match_threshold" numeric(5, 4) DEFAULT 0.8500 NOT NULL,
    "version" integer DEFAULT 1 NOT NULL,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_rpa_admin_backups" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "draft_revision" bigint NOT NULL,
    "storage_disk" varchar(64) DEFAULT 'local' NOT NULL,
    "storage_path" varchar(512) NOT NULL,
    "checksum_sha256" varchar(64) NOT NULL,
    "size_bytes" bigint NOT NULL,
    "summary" json NOT NULL,
    "backed_up_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_rpa_admin_sessions" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "token_hash" varchar(64) NOT NULL,
    "token_hint" varchar(12),
    "expires_at" timestamp(0) without time zone NOT NULL,
    "last_seen_at" timestamp(0) without time zone,
    "revoked_at" timestamp(0) without time zone,
    "client_label" varchar(128),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_rpa_execution_reports" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "script_id" varchar(128) NOT NULL,
    "script_version" varchar(64) NOT NULL,
    "step_id" varchar(128),
    "step_version" integer,
    "run_id" varchar(128) NOT NULL,
    "occurred_at" timestamp(0) without time zone NOT NULL,
    "status" varchar(32) NOT NULL,
    "error_category" varchar(64),
    "details" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_schedule_triggers" (
    "id" bigserial NOT NULL,
    "trigger_uuid" char(36) NOT NULL,
    "schedule_id" bigint NOT NULL,
    "task_id" bigint NOT NULL,
    "idempotency_key" varchar(64) NOT NULL,
    "fired_at" timestamp(0) without time zone NOT NULL,
    "outcome" varchar(64) DEFAULT 'pending' NOT NULL,
    "target_count" integer DEFAULT 0 NOT NULL,
    "dispatched_count" integer DEFAULT 0 NOT NULL,
    "shortfall" integer DEFAULT 0 NOT NULL,
    "skip_reason" varchar(64),
    "summary" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_schedules" (
    "id" bigserial NOT NULL,
    "schedule_uuid" char(36) NOT NULL,
    "task_id" bigint NOT NULL,
    "cron_expression" varchar(64) NOT NULL,
    "timezone" varchar(64) DEFAULT 'UTC' NOT NULL,
    "enabled" boolean DEFAULT true NOT NULL,
    "target_account_count" integer,
    "execution_policy" json,
    "input_source" json,
    "package_version_pin" varchar(64),
    "last_fired_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_script_release_assets" (
    "id" bigserial NOT NULL,
    "release_id" bigint NOT NULL,
    "asset_path" varchar(512) NOT NULL,
    "checksum_sha256" varchar(64) NOT NULL,
    "mime" varchar(128) NOT NULL,
    "storage_path" varchar(512) NOT NULL,
    "size_bytes" bigint NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_script_release_media" (
    "id" bigserial NOT NULL,
    "release_id" bigint NOT NULL,
    "kind" varchar(32) NOT NULL,
    "storage_disk" varchar(64) DEFAULT 'local' NOT NULL,
    "storage_path" varchar(512) NOT NULL,
    "mime" varchar(128) NOT NULL,
    "size_bytes" bigint DEFAULT 0 NOT NULL,
    "checksum_sha256" varchar(64),
    "status" varchar(32) DEFAULT 'ready' NOT NULL,
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_script_requests" (
    "id" bigserial NOT NULL,
    "request_id" varchar(64) NOT NULL,
    "action_tag_id" bigint NOT NULL,
    "action_tag_key" varchar(128) NOT NULL,
    "site_key" varchar(64),
    "site_base_url" varchar(255),
    "path_key" varchar(64),
    "url_pattern" varchar(255),
    "path_inputs" json,
    "action_key" varchar(64),
    "request_type" varchar(32) NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "script_id" varchar(128),
    "script_version" varchar(64),
    "error_reason" text,
    "metadata" json,
    "created_by_user_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_script_tombstones" (
    "id" bigserial NOT NULL,
    "script_id" varchar(128) NOT NULL,
    "source" varchar(32) NOT NULL,
    "package_key" varchar(128),
    "content_digest" varchar(64),
    "removed_by_user_id" bigint,
    "removed_at" timestamp(0) without time zone NOT NULL,
    "restored_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_script_variant_group_items" (
    "id" bigserial NOT NULL,
    "variant_uuid" char(36) NOT NULL,
    "group_id" bigint NOT NULL,
    "package_id" bigint NOT NULL,
    "package_key" varchar(191) NOT NULL,
    "release_id" bigint NOT NULL,
    "script_version" varchar(64) NOT NULL,
    "content_digest" varchar(64),
    "execution_digest" varchar(64),
    "language_label" varchar(32) NOT NULL,
    "priority" integer DEFAULT 1 NOT NULL,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_script_variant_groups" (
    "id" bigserial NOT NULL,
    "group_uuid" char(36) NOT NULL,
    "name" varchar(191) NOT NULL,
    "scope_type" varchar(32) DEFAULT 'cms_global' NOT NULL,
    "cms_type" varchar(64),
    "cms_template_id" bigint,
    "cms_path_key" varchar(128),
    "global_scope_key" varchar(191),
    "action_tag_key" varchar(191),
    "is_enabled" boolean DEFAULT true NOT NULL,
    "created_by_user_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_session_accounts" (
    "id" bigserial NOT NULL,
    "browser_session_id" bigint NOT NULL,
    "account_id" bigint NOT NULL,
    "domain" varchar(255) NOT NULL,
    "is_active" boolean DEFAULT false NOT NULL,
    "bound_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_settings" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "setting_key" varchar(128) NOT NULL,
    "value_json" json,
    "updated_by_user_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_sites" (
    "id" bigserial NOT NULL,
    "key" varchar(64) NOT NULL,
    "name" varchar(128) NOT NULL,
    "base_url_mode" varchar(16) DEFAULT 'fixed' NOT NULL,
    "cms_type" varchar(32),
    "base_url" varchar(255),
    "test_base_url" varchar(255),
    "description" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sa_tasks" (
    "id" bigserial NOT NULL,
    "task_uuid" char(36) NOT NULL,
    "name" varchar(255) NOT NULL,
    "status" varchar(32) DEFAULT 'draft' NOT NULL,
    "package_key" varchar(128) NOT NULL,
    "package_version" varchar(64) NOT NULL,
    "package_kind" varchar(32) NOT NULL,
    "content_digest" varchar(64),
    "inputs" json,
    "target_account_count" integer DEFAULT 1 NOT NULL,
    "eligibility" json,
    "execution_policy" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);

INSERT INTO "sa_actions" ("id", "key", "name", "description", "created_at", "updated_at") VALUES (1, 'post', 'Post', 'Publish posts or status updates', '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_actions" ("id", "key", "name", "description", "created_at", "updated_at") VALUES (2, 'comment', 'Comment', 'Publish comments on items', '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_actions" ("id", "key", "name", "description", "created_at", "updated_at") VALUES (3, 'collect', 'Collect', 'Collect posts, comments or data', '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_cms_path_templates" ("id", "cms_type_id", "cms_type_key", "key", "name", "url_pattern", "path_inputs", "is_authentication", "description", "version", "created_at", "updated_at") VALUES (1, 1, 'wordpress', 'create_post', 'Create Post', '/wp-admin/post-new.php', '[]', false, 'WordPress Create Post', 1, '2026-12-02 20:59:23.000000', '2026-12-02 20:59:23.000000');
INSERT INTO "sa_cms_path_templates" ("id", "cms_type_id", "cms_type_key", "key", "name", "url_pattern", "path_inputs", "is_authentication", "description", "version", "created_at", "updated_at") VALUES (2, 1, 'wordpress', 'login', 'Login', '/wp-login.php', '[]', true, 'WordPress Login (Authentication)', 1, '2026-12-02 20:59:23.000000', '2026-12-02 20:59:23.000000');
INSERT INTO "sa_cms_types" ("id", "key", "name", "description", "is_enabled", "created_at", "updated_at") VALUES (1, 'wordpress', 'WordPress', 'WordPress CMS', true, '2026-12-02 20:59:23.000000', '2026-12-02 20:59:23.000000');
INSERT INTO "sa_paths" ("id", "site_id", "site_key", "cms_template_id", "key", "name", "url_pattern", "path_inputs", "description", "is_authentication", "is_override", "template_version", "created_at", "updated_at") VALUES (1, 1, 'facebook', NULL, 'normal', 'Normal', '/', '[]', NULL, false, false, NULL, '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_paths" ("id", "site_id", "site_key", "cms_template_id", "key", "name", "url_pattern", "path_inputs", "description", "is_authentication", "is_override", "template_version", "created_at", "updated_at") VALUES (2, 1, 'facebook', NULL, 'group', 'Group', '/groups/{group_id}', '[{"key":"group_id","type":"string","required":true}]', NULL, false, false, NULL, '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_paths" ("id", "site_id", "site_key", "cms_template_id", "key", "name", "url_pattern", "path_inputs", "description", "is_authentication", "is_override", "template_version", "created_at", "updated_at") VALUES (3, 1, 'facebook', NULL, 'group_post_detail', 'Group Post Detail', '/groups/{group_id}/posts/{post_id}', '[{"key":"group_id","type":"string","required":true},{"key":"post_id","type":"string","required":true}]', NULL, false, false, NULL, '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_paths" ("id", "site_id", "site_key", "cms_template_id", "key", "name", "url_pattern", "path_inputs", "description", "is_authentication", "is_override", "template_version", "created_at", "updated_at") VALUES (4, 2, 'x', NULL, 'profile', 'Profile', '/{username}', '[{"key":"username","type":"string","required":true}]', NULL, false, false, NULL, '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_sites" ("id", "key", "name", "base_url_mode", "cms_type", "base_url", "test_base_url", "description", "created_at", "updated_at") VALUES (1, 'facebook', 'Facebook', 'fixed', NULL, 'https://www.facebook.com', NULL, 'Facebook social network', '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_sites" ("id", "key", "name", "base_url_mode", "cms_type", "base_url", "test_base_url", "description", "created_at", "updated_at") VALUES (2, 'x', 'X / Twitter', 'fixed', NULL, 'https://twitter.com', NULL, 'X (formerly Twitter)', '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');
INSERT INTO "sa_sites" ("id", "key", "name", "base_url_mode", "cms_type", "base_url", "test_base_url", "description", "created_at", "updated_at") VALUES (3, 'reddit', 'Reddit', 'fixed', NULL, 'https://www.reddit.com', NULL, 'Reddit communities and discussions', '2026-12-02 20:55:15.000000', '2026-12-02 20:55:15.000000');

ALTER TABLE "migrations" ADD PRIMARY KEY ("id");
ALTER TABLE "sa_account_action_tags" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_account_action_tags_action_tag_id_index" ON "sa_account_action_tags" ("action_tag_id");
CREATE UNIQUE INDEX "sa_account_action_tags_unique" ON "sa_account_action_tags" ("account_id", "action_tag_id");
ALTER TABLE "sa_account_device_affinities" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_account_device_affinities_account_id_unique" ON "sa_account_device_affinities" ("account_id");
CREATE INDEX "sa_account_device_affinities_affinity_until_index" ON "sa_account_device_affinities" ("affinity_until");
CREATE INDEX "sa_account_device_affinities_agent_id_foreign" ON "sa_account_device_affinities" ("agent_id");
ALTER TABLE "sa_account_execution_leases" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_account_execution_leases_account_id_status_index" ON "sa_account_execution_leases" ("account_id", "status");
CREATE INDEX "sa_account_execution_leases_agent_id_foreign" ON "sa_account_execution_leases" ("agent_id");
CREATE INDEX "sa_account_execution_leases_attempt_id_index" ON "sa_account_execution_leases" ("attempt_id");
CREATE INDEX "sa_account_execution_leases_browser_session_id_foreign" ON "sa_account_execution_leases" ("browser_session_id");
CREATE INDEX "sa_account_execution_leases_expires_at_index" ON "sa_account_execution_leases" ("expires_at");
CREATE UNIQUE INDEX "sa_account_execution_leases_job_id_unique" ON "sa_account_execution_leases" ("job_id");
ALTER TABLE "sa_accounts" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_accounts_account_uuid_unique" ON "sa_accounts" ("account_uuid");
CREATE INDEX "sa_accounts_created_by_index" ON "sa_accounts" ("created_by");
CREATE INDEX "sa_accounts_installation_id_index" ON "sa_accounts" ("installation_id");
CREATE INDEX "sa_accounts_last_interaction_at_index" ON "sa_accounts" ("last_interaction_at");
CREATE INDEX "sa_accounts_platform_platform_account_id_index" ON "sa_accounts" ("platform", "platform_account_id");
CREATE INDEX "sa_accounts_verified_index" ON "sa_accounts" ("verified");
ALTER TABLE "sa_action_tag_scripts" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_action_tag_scripts_action_tag_key_index" ON "sa_action_tag_scripts" ("action_tag_key");
CREATE INDEX "sa_action_tag_scripts_script_id_index" ON "sa_action_tag_scripts" ("script_id");
CREATE UNIQUE INDEX "sa_tag_scripts_unique" ON "sa_action_tag_scripts" ("action_tag_id", "script_id", "script_version");
ALTER TABLE "sa_action_tags" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_action_tags_auth_release_id_index" ON "sa_action_tags" ("auth_release_id");
CREATE INDEX "sa_action_tags_auth_script_id_index" ON "sa_action_tags" ("auth_script_id");
CREATE INDEX "sa_action_tags_is_enabled_index" ON "sa_action_tags" ("is_enabled");
CREATE INDEX "sa_action_tags_platform_target_action_index" ON "sa_action_tags" ("platform", "target", "action");
CREATE UNIQUE INDEX "sa_action_tags_tag_key_unique" ON "sa_action_tags" ("tag_key");
ALTER TABLE "sa_actions" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_actions_key_unique" ON "sa_actions" ("key");
ALTER TABLE "sa_agents" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_agents_agent_kind_index" ON "sa_agents" ("agent_kind");
CREATE UNIQUE INDEX "sa_agents_agent_uuid_unique" ON "sa_agents" ("agent_uuid");
CREATE INDEX "sa_agents_availability_index" ON "sa_agents" ("availability");
CREATE INDEX "sa_agents_client_api_key_id_index" ON "sa_agents" ("client_api_key_id");
CREATE UNIQUE INDEX "sa_agents_client_api_key_unique" ON "sa_agents" ("client_api_key_id");
CREATE INDEX "sa_agents_connection_lease_expires_at_index" ON "sa_agents" ("connection_lease_expires_at");
CREATE INDEX "sa_agents_credential_id_index" ON "sa_agents" ("credential_id");
CREATE UNIQUE INDEX "sa_agents_installation_device_unique" ON "sa_agents" ("installation_id", "device_id");
CREATE INDEX "sa_agents_installation_id_index" ON "sa_agents" ("installation_id");
CREATE INDEX "sa_agents_last_heartbeat_at_index" ON "sa_agents" ("last_heartbeat_at");
ALTER TABLE "sa_articles" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_articles_action_tag_id_index" ON "sa_articles" ("action_tag_id");
CREATE INDEX "sa_articles_action_tag_key_index" ON "sa_articles" ("action_tag_key");
CREATE UNIQUE INDEX "sa_articles_article_uuid_unique" ON "sa_articles" ("article_uuid");
CREATE INDEX "sa_articles_inst_extref_idx" ON "sa_articles" ("installation_id", "external_ref");
CREATE INDEX "sa_articles_inst_site_idx" ON "sa_articles" ("installation_id", "site_key");
CREATE INDEX "sa_articles_inst_status_idx" ON "sa_articles" ("installation_id", "status");
CREATE INDEX "sa_articles_inst_tag_idx" ON "sa_articles" ("installation_id", "action_tag_id");
CREATE INDEX "sa_articles_installation_id_index" ON "sa_articles" ("installation_id");
CREATE INDEX "sa_articles_site_id_index" ON "sa_articles" ("site_id");
CREATE INDEX "sa_articles_site_key_index" ON "sa_articles" ("site_key");
CREATE INDEX "sa_articles_status_index" ON "sa_articles" ("status");
ALTER TABLE "sa_artifacts" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_artifacts_artifact_uuid_unique" ON "sa_artifacts" ("artifact_uuid");
CREATE INDEX "sa_artifacts_attempt_id_foreign" ON "sa_artifacts" ("attempt_id");
CREATE INDEX "sa_artifacts_job_id_kind_index" ON "sa_artifacts" ("job_id", "kind");
CREATE INDEX "sa_artifacts_retain_until_index" ON "sa_artifacts" ("retain_until");
ALTER TABLE "sa_audit_logs" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_audit_logs_action_occurred_at_index" ON "sa_audit_logs" ("action", "occurred_at");
CREATE INDEX "sa_audit_logs_subject_type_subject_id_index" ON "sa_audit_logs" ("subject_type", "subject_id");
ALTER TABLE "sa_browser_sessions" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_browser_agent_account_unique" ON "sa_browser_sessions" ("agent_id", "account_id");
CREATE INDEX "sa_browser_dispatch_state_index" ON "sa_browser_sessions" ("dispatch_enabled", "session_state");
CREATE INDEX "sa_browser_sessions_account_id_foreign" ON "sa_browser_sessions" ("account_id");
CREATE INDEX "sa_browser_sessions_agent_id_ready_status_index" ON "sa_browser_sessions" ("agent_id", "ready_status");
CREATE INDEX "sa_browser_sessions_last_task_at_index" ON "sa_browser_sessions" ("last_task_at");
CREATE INDEX "sa_browser_sessions_lock_expires_at_index" ON "sa_browser_sessions" ("lock_expires_at");
CREATE INDEX "sa_browser_sessions_locked_job_id_index" ON "sa_browser_sessions" ("locked_job_id");
CREATE INDEX "sa_browser_sessions_platform_domain_index" ON "sa_browser_sessions" ("platform", "domain");
CREATE UNIQUE INDEX "sa_browser_sessions_session_uuid_unique" ON "sa_browser_sessions" ("session_uuid");
ALTER TABLE "sa_campaign_account_assignments" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_campaign_account_assignments_account_id_foreign" ON "sa_campaign_account_assignments" ("account_id");
CREATE INDEX "sa_campaign_account_assignments_campaign_id_content_id_index" ON "sa_campaign_account_assignments" ("campaign_id", "content_id");
CREATE INDEX "sa_campaign_account_assignments_content_id_foreign" ON "sa_campaign_account_assignments" ("content_id");
CREATE UNIQUE INDEX "sa_campaign_account_unique" ON "sa_campaign_account_assignments" ("campaign_id", "account_id");
ALTER TABLE "sa_campaign_action_tags" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_campaign_action_tags_action_tag_id_index" ON "sa_campaign_action_tags" ("action_tag_id");
CREATE UNIQUE INDEX "sa_campaign_action_tags_campaign_tag_id_unique" ON "sa_campaign_action_tags" ("campaign_id", "action_tag_id");
CREATE UNIQUE INDEX "sa_campaign_action_tags_campaign_tag_key_unique" ON "sa_campaign_action_tags" ("campaign_id", "action_tag_key");
CREATE INDEX "sa_campaign_action_tags_package_id_index" ON "sa_campaign_action_tags" ("package_id");
CREATE UNIQUE INDEX "sa_campaign_action_tags_plan_tag_uuid_unique" ON "sa_campaign_action_tags" ("plan_tag_uuid");
CREATE INDEX "sa_campaign_action_tags_release_id_index" ON "sa_campaign_action_tags" ("release_id");
CREATE INDEX "sa_campaign_action_tags_site_id_index" ON "sa_campaign_action_tags" ("site_id");
CREATE INDEX "sa_campaign_action_tags_variant_group_id_index" ON "sa_campaign_action_tags" ("variant_group_id");
CREATE INDEX "sa_campaign_action_tags_variant_group_uuid_index" ON "sa_campaign_action_tags" ("variant_group_uuid");
ALTER TABLE "sa_campaign_content_assignments" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_campaign_content_assignments_assignment_uuid_unique" ON "sa_campaign_content_assignments" ("assignment_uuid");
CREATE INDEX "sa_campaign_content_assignments_campaign_action_tag_id_foreign" ON "sa_campaign_content_assignments" ("campaign_action_tag_id");
CREATE INDEX "sa_campaign_content_assignments_status_index" ON "sa_campaign_content_assignments" ("status");
CREATE INDEX "sa_cc_assign_campaign_tag_idx" ON "sa_campaign_content_assignments" ("campaign_id", "campaign_action_tag_id");
CREATE UNIQUE INDEX "sa_cc_assign_content_tag_unique" ON "sa_campaign_content_assignments" ("campaign_content_id", "campaign_action_tag_id");
ALTER TABLE "sa_campaign_contents" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_campaign_contents_article_id_index" ON "sa_campaign_contents" ("article_id");
CREATE INDEX "sa_campaign_contents_article_uuid_index" ON "sa_campaign_contents" ("article_uuid");
CREATE INDEX "sa_campaign_contents_assigned_account_id_foreign" ON "sa_campaign_contents" ("assigned_account_id");
CREATE UNIQUE INDEX "sa_campaign_contents_campaign_external_unique" ON "sa_campaign_contents" ("campaign_id", "external_ref");
CREATE INDEX "sa_campaign_contents_campaign_id_status_index" ON "sa_campaign_contents" ("campaign_id", "status");
CREATE UNIQUE INDEX "sa_campaign_contents_content_uuid_unique" ON "sa_campaign_contents" ("content_uuid");
CREATE INDEX "sa_campaign_contents_status_index" ON "sa_campaign_contents" ("status");
CREATE UNIQUE INDEX "sa_cc_campaign_article_unique" ON "sa_campaign_contents" ("campaign_id", "article_id");
ALTER TABLE "sa_campaigns" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_campaigns_campaign_uuid_unique" ON "sa_campaigns" ("campaign_uuid");
CREATE INDEX "sa_campaigns_deleted_at_index" ON "sa_campaigns" ("deleted_at");
CREATE INDEX "sa_campaigns_install_deleted_idx" ON "sa_campaigns" ("installation_id", "deleted_at");
CREATE INDEX "sa_campaigns_installation_id_index" ON "sa_campaigns" ("installation_id");
CREATE INDEX "sa_campaigns_installation_id_status_index" ON "sa_campaigns" ("installation_id", "status");
CREATE INDEX "sa_campaigns_next_recheck_at_index" ON "sa_campaigns" ("next_recheck_at");
CREATE INDEX "sa_campaigns_plan_version_index" ON "sa_campaigns" ("plan_version");
CREATE INDEX "sa_campaigns_platform_index" ON "sa_campaigns" ("platform");
CREATE INDEX "sa_campaigns_run_mode_status_index" ON "sa_campaigns" ("run_mode", "status");
CREATE INDEX "sa_campaigns_script_id_script_version_index" ON "sa_campaigns" ("script_id", "script_version");
CREATE INDEX "sa_campaigns_status_index" ON "sa_campaigns" ("status");
ALTER TABLE "sa_client_api_keys" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_client_api_keys_created_by_index" ON "sa_client_api_keys" ("created_by");
CREATE INDEX "sa_client_api_keys_installation_id_index" ON "sa_client_api_keys" ("installation_id");
CREATE INDEX "sa_client_api_keys_installation_id_revoked_at_index" ON "sa_client_api_keys" ("installation_id", "revoked_at");
CREATE INDEX "sa_client_api_keys_issued_by_index" ON "sa_client_api_keys" ("issued_by");
CREATE UNIQUE INDEX "sa_client_api_keys_key_hash_unique" ON "sa_client_api_keys" ("key_hash");
CREATE INDEX "sa_client_api_keys_key_prefix_index" ON "sa_client_api_keys" ("key_prefix");
CREATE INDEX "sa_client_api_keys_key_prefix_revoked_at_index" ON "sa_client_api_keys" ("key_prefix", "revoked_at");
CREATE INDEX "sa_client_api_keys_last_used_at_index" ON "sa_client_api_keys" ("last_used_at");
CREATE INDEX "sa_client_api_keys_revoked_at_index" ON "sa_client_api_keys" ("revoked_at");
ALTER TABLE "sa_client_notifications" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_client_notifications_account_id_foreign" ON "sa_client_notifications" ("account_id");
CREATE INDEX "sa_client_notifications_agent_id_status_index" ON "sa_client_notifications" ("agent_id", "status");
CREATE INDEX "sa_client_notifications_browser_session_id_foreign" ON "sa_client_notifications" ("browser_session_id");
CREATE INDEX "sa_client_notifications_installation_id_index" ON "sa_client_notifications" ("installation_id");
CREATE INDEX "sa_client_notifications_job_id_foreign" ON "sa_client_notifications" ("job_id");
CREATE UNIQUE INDEX "sa_client_notifications_notification_uuid_unique" ON "sa_client_notifications" ("notification_uuid");
CREATE UNIQUE INDEX "sa_notification_installation_idempotency" ON "sa_client_notifications" ("installation_id", "idempotency_key");
ALTER TABLE "sa_cms_path_templates" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_cms_path_templates_cms_key_unique" ON "sa_cms_path_templates" ("cms_type_id", "key");
CREATE INDEX "sa_cms_path_templates_cms_type_key_index" ON "sa_cms_path_templates" ("cms_type_key");
ALTER TABLE "sa_cms_types" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_cms_types_is_enabled_index" ON "sa_cms_types" ("is_enabled");
CREATE UNIQUE INDEX "sa_cms_types_key_unique" ON "sa_cms_types" ("key");
ALTER TABLE "sa_job_attempts" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_job_attempts_account_id_index" ON "sa_job_attempts" ("account_id");
CREATE INDEX "sa_job_attempts_agent_id_index" ON "sa_job_attempts" ("agent_id");
CREATE UNIQUE INDEX "sa_job_attempts_attempt_uuid_unique" ON "sa_job_attempts" ("attempt_uuid");
CREATE INDEX "sa_job_attempts_browser_session_id_index" ON "sa_job_attempts" ("browser_session_id");
CREATE UNIQUE INDEX "sa_job_attempts_job_id_attempt_no_unique" ON "sa_job_attempts" ("job_id", "attempt_no");
ALTER TABLE "sa_job_events" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_job_events_attempt_id_foreign" ON "sa_job_events" ("attempt_id");
CREATE INDEX "sa_job_events_event_type_index" ON "sa_job_events" ("event_type");
CREATE INDEX "sa_job_events_job_id_occurred_at_index" ON "sa_job_events" ("job_id", "occurred_at");
ALTER TABLE "sa_jobs" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_jobs_account_id_foreign" ON "sa_jobs" ("account_id");
CREATE INDEX "sa_jobs_agent_id_status_index" ON "sa_jobs" ("agent_id", "status");
CREATE INDEX "sa_jobs_browser_session_id_status_index" ON "sa_jobs" ("browser_session_id", "status");
CREATE INDEX "sa_jobs_campaign_content_id_index" ON "sa_jobs" ("campaign_content_id");
CREATE INDEX "sa_jobs_campaign_id_index" ON "sa_jobs" ("campaign_id");
CREATE UNIQUE INDEX "sa_jobs_idempotency_key_unique" ON "sa_jobs" ("idempotency_key");
CREATE UNIQUE INDEX "sa_jobs_job_uuid_unique" ON "sa_jobs" ("job_uuid");
CREATE INDEX "sa_jobs_lease_expires_at_index" ON "sa_jobs" ("lease_expires_at");
CREATE INDEX "sa_jobs_schedule_trigger_id_foreign" ON "sa_jobs" ("schedule_trigger_id");
CREATE INDEX "sa_jobs_status_lease_expires_at_index" ON "sa_jobs" ("status", "lease_expires_at");
CREATE INDEX "sa_jobs_task_id_index" ON "sa_jobs" ("task_id");
ALTER TABLE "sa_keepalive_artifact_acks" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_keepalive_artifact_ack_node_job_idx" ON "sa_keepalive_artifact_acks" ("installation_id", "node_id", "job_id");
CREATE UNIQUE INDEX "sa_keepalive_artifact_ack_unique" ON "sa_keepalive_artifact_acks" ("installation_id", "node_id", "campaign_id", "job_id", "attempt", "artifact_id");
CREATE INDEX "sa_keepalive_artifact_acks_artifact_id_index" ON "sa_keepalive_artifact_acks" ("artifact_id");
CREATE INDEX "sa_keepalive_artifact_acks_campaign_id_foreign" ON "sa_keepalive_artifact_acks" ("campaign_id");
CREATE INDEX "sa_keepalive_artifact_acks_installation_id_index" ON "sa_keepalive_artifact_acks" ("installation_id");
CREATE INDEX "sa_keepalive_artifact_acks_job_id_index" ON "sa_keepalive_artifact_acks" ("job_id");
ALTER TABLE "sa_keepalive_campaign_assignments" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_keepalive_assign_campaign_node_idx" ON "sa_keepalive_campaign_assignments" ("campaign_id", "node_id");
CREATE INDEX "sa_keepalive_assign_tenant_node_idx" ON "sa_keepalive_campaign_assignments" ("installation_id", "node_id");
CREATE INDEX "sa_keepalive_campaign_assignments_installation_id_index" ON "sa_keepalive_campaign_assignments" ("installation_id");
CREATE INDEX "sa_keepalive_campaign_assignments_revoked_at_index" ON "sa_keepalive_campaign_assignments" ("revoked_at");
CREATE UNIQUE INDEX "sa_keepalive_node_campaign_unique" ON "sa_keepalive_campaign_assignments" ("keepalive_node_id", "campaign_id");
ALTER TABLE "sa_keepalive_campaign_events" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_keepalive_campaign_events_event_id_unique" ON "sa_keepalive_campaign_events" ("event_id");
CREATE INDEX "sa_keepalive_campaign_events_event_type_index" ON "sa_keepalive_campaign_events" ("event_type");
CREATE INDEX "sa_keepalive_campaign_events_installation_id_index" ON "sa_keepalive_campaign_events" ("installation_id");
CREATE INDEX "sa_keepalive_campaign_events_job_id_index" ON "sa_keepalive_campaign_events" ("job_id");
CREATE INDEX "sa_keepalive_campaign_events_occurred_at_index" ON "sa_keepalive_campaign_events" ("occurred_at");
CREATE UNIQUE INDEX "sa_keepalive_events_campaign_seq_unique" ON "sa_keepalive_campaign_events" ("campaign_id", "event_sequence");
CREATE INDEX "sa_keepalive_events_feed_idx" ON "sa_keepalive_campaign_events" ("campaign_id", "event_sequence");
CREATE UNIQUE INDEX "sa_keepalive_events_source_unique" ON "sa_keepalive_campaign_events" ("source_kind", "source_id");
CREATE INDEX "sa_keepalive_events_tenant_feed_idx" ON "sa_keepalive_campaign_events" ("installation_id", "campaign_uuid", "event_sequence");
ALTER TABLE "sa_keepalive_campaign_sequences" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_keepalive_campaign_seq_tenant_idx" ON "sa_keepalive_campaign_sequences" ("installation_id", "campaign_uuid");
CREATE UNIQUE INDEX "sa_keepalive_campaign_seq_unique" ON "sa_keepalive_campaign_sequences" ("campaign_id");
CREATE INDEX "sa_keepalive_campaign_sequences_installation_id_index" ON "sa_keepalive_campaign_sequences" ("installation_id");
ALTER TABLE "sa_keepalive_event_ack_cursors" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_keepalive_event_ack_cursors_campaign_id_foreign" ON "sa_keepalive_event_ack_cursors" ("campaign_id");
CREATE INDEX "sa_keepalive_event_ack_cursors_installation_id_index" ON "sa_keepalive_event_ack_cursors" ("installation_id");
CREATE UNIQUE INDEX "sa_keepalive_event_ack_node_campaign_unique" ON "sa_keepalive_event_ack_cursors" ("installation_id", "node_id", "campaign_id");
CREATE INDEX "sa_keepalive_event_ack_tenant_idx" ON "sa_keepalive_event_ack_cursors" ("installation_id", "campaign_uuid", "node_id");
ALTER TABLE "sa_keepalive_nodes" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_keepalive_nodes_agent_id_index" ON "sa_keepalive_nodes" ("agent_id");
CREATE INDEX "sa_keepalive_nodes_agent_uuid_index" ON "sa_keepalive_nodes" ("agent_uuid");
CREATE INDEX "sa_keepalive_nodes_client_api_key_id_index" ON "sa_keepalive_nodes" ("client_api_key_id");
CREATE INDEX "sa_keepalive_nodes_installation_id_index" ON "sa_keepalive_nodes" ("installation_id");
CREATE INDEX "sa_keepalive_nodes_last_seen_at_index" ON "sa_keepalive_nodes" ("last_seen_at");
CREATE INDEX "sa_keepalive_nodes_tenant_key_idx" ON "sa_keepalive_nodes" ("installation_id", "client_api_key_id");
CREATE UNIQUE INDEX "sa_keepalive_nodes_tenant_node_unique" ON "sa_keepalive_nodes" ("installation_id", "node_id");
ALTER TABLE "sa_keepalive_notify_outbox" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_ka_outbox_coalesce_idx" ON "sa_keepalive_notify_outbox" ("coalesce_key", "status");
CREATE INDEX "sa_ka_outbox_flush_idx" ON "sa_keepalive_notify_outbox" ("status", "available_at");
CREATE INDEX "sa_keepalive_notify_outbox_available_at_index" ON "sa_keepalive_notify_outbox" ("available_at");
CREATE INDEX "sa_keepalive_notify_outbox_campaign_uuid_index" ON "sa_keepalive_notify_outbox" ("campaign_uuid");
CREATE INDEX "sa_keepalive_notify_outbox_installation_id_index" ON "sa_keepalive_notify_outbox" ("installation_id");
CREATE INDEX "sa_keepalive_notify_outbox_status_index" ON "sa_keepalive_notify_outbox" ("status");
ALTER TABLE "sa_keepalive_route_states" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_keepalive_route_states_installation_id_index" ON "sa_keepalive_route_states" ("installation_id");
CREATE UNIQUE INDEX "sa_keepalive_route_subject_unique" ON "sa_keepalive_route_states" ("installation_id", "subject_type", "subject_key");
ALTER TABLE "sa_keepalive_socket_ticket_jtis" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_keepalive_jti_consume_idx" ON "sa_keepalive_socket_ticket_jtis" ("expires_at", "consumed_at");
CREATE INDEX "sa_keepalive_socket_ticket_jtis_client_api_key_id_index" ON "sa_keepalive_socket_ticket_jtis" ("client_api_key_id");
CREATE INDEX "sa_keepalive_socket_ticket_jtis_expires_at_index" ON "sa_keepalive_socket_ticket_jtis" ("expires_at");
CREATE INDEX "sa_keepalive_socket_ticket_jtis_installation_id_index" ON "sa_keepalive_socket_ticket_jtis" ("installation_id");
CREATE UNIQUE INDEX "sa_keepalive_socket_ticket_jtis_jti_unique" ON "sa_keepalive_socket_ticket_jtis" ("jti");
ALTER TABLE "sa_package_dependencies" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_package_dependencies_dependency_package_key_index" ON "sa_package_dependencies" ("dependency_package_key");
CREATE UNIQUE INDEX "sa_pkg_deps_release_key_unique" ON "sa_package_dependencies" ("release_id", "dependency_package_key");
ALTER TABLE "sa_package_releases" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_package_releases_content_digest_index" ON "sa_package_releases" ("content_digest");
CREATE INDEX "sa_package_releases_execution_digest_index" ON "sa_package_releases" ("execution_digest");
CREATE UNIQUE INDEX "sa_package_releases_package_id_version_unique" ON "sa_package_releases" ("package_id", "version");
CREATE INDEX "sa_package_releases_status_index" ON "sa_package_releases" ("status");
ALTER TABLE "sa_packages" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_packages_global_scope_unique" ON "sa_packages" ("global_scope_key");
CREATE INDEX "sa_packages_is_authentication_index" ON "sa_packages" ("is_authentication");
CREATE INDEX "sa_packages_is_primary_index" ON "sa_packages" ("is_primary");
CREATE INDEX "sa_packages_kind_index" ON "sa_packages" ("kind");
CREATE INDEX "sa_packages_language_label_index" ON "sa_packages" ("language_label");
CREATE UNIQUE INDEX "sa_packages_package_key_unique" ON "sa_packages" ("package_key");
CREATE INDEX "sa_packages_sharing_mode_idx" ON "sa_packages" ("sharing_mode");
ALTER TABLE "sa_paths" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_paths_cms_template_id_index" ON "sa_paths" ("cms_template_id");
CREATE INDEX "sa_paths_is_authentication_index" ON "sa_paths" ("is_authentication");
CREATE INDEX "sa_paths_site_key_index" ON "sa_paths" ("site_key");
CREATE UNIQUE INDEX "sa_paths_site_key_unique" ON "sa_paths" ("site_id", "key");
ALTER TABLE "sa_recovery_error_tags" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_recovery_error_tags_error_tag_uuid_unique" ON "sa_recovery_error_tags" ("error_tag_uuid");
CREATE INDEX "sa_recovery_error_tags_handler_package_id_index" ON "sa_recovery_error_tags" ("handler_package_id");
CREATE INDEX "sa_recovery_error_tags_handler_release_id_index" ON "sa_recovery_error_tags" ("handler_release_id");
CREATE INDEX "sa_recovery_error_tags_installation_id_index" ON "sa_recovery_error_tags" ("installation_id");
CREATE INDEX "sa_recovery_error_tags_is_enabled_index" ON "sa_recovery_error_tags" ("is_enabled");
CREATE INDEX "sa_recovery_error_tags_owner_user_id_index" ON "sa_recovery_error_tags" ("owner_user_id");
CREATE INDEX "sa_recovery_tags_owner_platform_enabled" ON "sa_recovery_error_tags" ("owner_user_id", "platform", "is_enabled");
ALTER TABLE "sa_recovery_handler_requests" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_recovery_handler_requests_error_tag_id_status_index" ON "sa_recovery_handler_requests" ("error_tag_id", "status");
CREATE INDEX "sa_recovery_handler_requests_owner_user_id_index" ON "sa_recovery_handler_requests" ("owner_user_id");
CREATE UNIQUE INDEX "sa_recovery_handler_requests_request_uuid_unique" ON "sa_recovery_handler_requests" ("request_uuid");
CREATE INDEX "sa_recovery_handler_requests_status_index" ON "sa_recovery_handler_requests" ("status");
ALTER TABLE "sa_recovery_results" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_recovery_result_attempt_step_no" ON "sa_recovery_results" ("attempt_id", "failed_step_id", "recovery_attempt_no");
CREATE INDEX "sa_recovery_results_attempt_id_created_at_index" ON "sa_recovery_results" ("attempt_id", "created_at");
CREATE INDEX "sa_recovery_results_error_tag_id_foreign" ON "sa_recovery_results" ("error_tag_id");
CREATE UNIQUE INDEX "sa_recovery_results_idempotency_key_unique" ON "sa_recovery_results" ("idempotency_key");
CREATE UNIQUE INDEX "sa_recovery_results_recovery_uuid_unique" ON "sa_recovery_results" ("recovery_uuid");
CREATE INDEX "sa_recovery_results_visual_template_id_foreign" ON "sa_recovery_results" ("visual_template_id");
ALTER TABLE "sa_recovery_visual_templates" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_recovery_tpl_source" ON "sa_recovery_visual_templates" ("source_attempt_id", "source_artifact_id");
CREATE INDEX "sa_recovery_visual_templates_error_tag_id_is_enabled_index" ON "sa_recovery_visual_templates" ("error_tag_id", "is_enabled");
CREATE UNIQUE INDEX "sa_recovery_visual_templates_error_tag_id_template_uuid_unique" ON "sa_recovery_visual_templates" ("error_tag_id", "template_uuid");
CREATE UNIQUE INDEX "sa_recovery_visual_templates_template_uuid_unique" ON "sa_recovery_visual_templates" ("template_uuid");
ALTER TABLE "sa_rpa_admin_backups" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_rpa_admin_backup_owner_unique" ON "sa_rpa_admin_backups" ("user_id", "installation_id");
ALTER TABLE "sa_rpa_admin_sessions" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_rpa_admin_sessions_expires_at_index" ON "sa_rpa_admin_sessions" ("expires_at");
CREATE UNIQUE INDEX "sa_rpa_admin_sessions_token_hash_unique" ON "sa_rpa_admin_sessions" ("token_hash");
CREATE INDEX "sa_rpa_admin_sessions_user_id_revoked_at_index" ON "sa_rpa_admin_sessions" ("user_id", "revoked_at");
ALTER TABLE "sa_rpa_execution_reports" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_rpa_execution_reports_id_occurred_at_index" ON "sa_rpa_execution_reports" ("id", "occurred_at");
CREATE INDEX "sa_rpa_execution_reports_script_id_script_version_index" ON "sa_rpa_execution_reports" ("script_id", "script_version");
CREATE UNIQUE INDEX "sa_rpa_report_dedupe" ON "sa_rpa_execution_reports" ("installation_id", "run_id", "step_id", "step_version");
ALTER TABLE "sa_schedule_triggers" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_schedule_triggers_idempotency_key_unique" ON "sa_schedule_triggers" ("idempotency_key");
CREATE INDEX "sa_schedule_triggers_outcome_index" ON "sa_schedule_triggers" ("outcome");
CREATE INDEX "sa_schedule_triggers_schedule_id_fired_at_index" ON "sa_schedule_triggers" ("schedule_id", "fired_at");
CREATE INDEX "sa_schedule_triggers_task_id_foreign" ON "sa_schedule_triggers" ("task_id");
CREATE UNIQUE INDEX "sa_schedule_triggers_trigger_uuid_unique" ON "sa_schedule_triggers" ("trigger_uuid");
ALTER TABLE "sa_schedules" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_schedules_enabled_last_fired_at_index" ON "sa_schedules" ("enabled", "last_fired_at");
CREATE UNIQUE INDEX "sa_schedules_schedule_uuid_unique" ON "sa_schedules" ("schedule_uuid");
CREATE INDEX "sa_schedules_task_id_foreign" ON "sa_schedules" ("task_id");
ALTER TABLE "sa_script_release_assets" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_script_release_asset_unique" ON "sa_script_release_assets" ("release_id", "asset_path");
ALTER TABLE "sa_script_release_media" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_script_release_media_release_id_index" ON "sa_script_release_media" ("release_id");
CREATE UNIQUE INDEX "sa_script_release_media_release_kind_unique" ON "sa_script_release_media" ("release_id", "kind");
ALTER TABLE "sa_script_requests" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_script_requests_action_tag_key_index" ON "sa_script_requests" ("action_tag_key");
CREATE UNIQUE INDEX "sa_script_requests_request_id_unique" ON "sa_script_requests" ("request_id");
CREATE INDEX "sa_script_requests_script_id_index" ON "sa_script_requests" ("script_id");
CREATE INDEX "sa_script_requests_status_index" ON "sa_script_requests" ("status");
ALTER TABLE "sa_script_tombstones" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_script_tombstones_id_source_unique" ON "sa_script_tombstones" ("script_id", "source");
CREATE INDEX "sa_script_tombstones_source_restored_at_index" ON "sa_script_tombstones" ("source", "restored_at");
ALTER TABLE "sa_script_variant_group_items" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_script_variant_group_items_package_id_index" ON "sa_script_variant_group_items" ("package_id");
CREATE INDEX "sa_script_variant_group_items_package_key_index" ON "sa_script_variant_group_items" ("package_key");
CREATE INDEX "sa_script_variant_group_items_release_id_index" ON "sa_script_variant_group_items" ("release_id");
CREATE UNIQUE INDEX "sa_script_variant_group_items_variant_uuid_unique" ON "sa_script_variant_group_items" ("variant_uuid");
CREATE UNIQUE INDEX "sa_svg_items_group_lang_unique" ON "sa_script_variant_group_items" ("group_id", "language_label");
CREATE UNIQUE INDEX "sa_svg_items_group_pkg_unique" ON "sa_script_variant_group_items" ("group_id", "package_id");
CREATE INDEX "sa_svg_items_group_priority_idx" ON "sa_script_variant_group_items" ("group_id", "priority");
ALTER TABLE "sa_script_variant_groups" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_script_variant_groups_action_tag_key_index" ON "sa_script_variant_groups" ("action_tag_key");
CREATE INDEX "sa_script_variant_groups_cms_path_key_index" ON "sa_script_variant_groups" ("cms_path_key");
CREATE INDEX "sa_script_variant_groups_cms_template_id_index" ON "sa_script_variant_groups" ("cms_template_id");
CREATE INDEX "sa_script_variant_groups_cms_type_index" ON "sa_script_variant_groups" ("cms_type");
CREATE UNIQUE INDEX "sa_script_variant_groups_global_scope_key_unique" ON "sa_script_variant_groups" ("global_scope_key");
CREATE UNIQUE INDEX "sa_script_variant_groups_group_uuid_unique" ON "sa_script_variant_groups" ("group_uuid");
CREATE INDEX "sa_script_variant_groups_is_enabled_index" ON "sa_script_variant_groups" ("is_enabled");
CREATE INDEX "sa_script_variant_groups_scope_type_index" ON "sa_script_variant_groups" ("scope_type");
ALTER TABLE "sa_session_accounts" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_session_accounts_account_id_foreign" ON "sa_session_accounts" ("account_id");
CREATE INDEX "sa_session_accounts_browser_session_id_domain_is_active_index" ON "sa_session_accounts" ("browser_session_id", "domain", "is_active");
CREATE UNIQUE INDEX "sa_session_accounts_unique_bind" ON "sa_session_accounts" ("browser_session_id", "domain", "account_id");
ALTER TABLE "sa_settings" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sa_settings_inst_key_unique" ON "sa_settings" ("installation_id", "setting_key");
CREATE INDEX "sa_settings_installation_id_index" ON "sa_settings" ("installation_id");
ALTER TABLE "sa_sites" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_sites_cms_type_index" ON "sa_sites" ("cms_type");
CREATE UNIQUE INDEX "sa_sites_key_unique" ON "sa_sites" ("key");
ALTER TABLE "sa_tasks" ADD PRIMARY KEY ("id");
CREATE INDEX "sa_tasks_package_key_package_version_index" ON "sa_tasks" ("package_key", "package_version");
CREATE INDEX "sa_tasks_status_index" ON "sa_tasks" ("status");
CREATE UNIQUE INDEX "sa_tasks_task_uuid_unique" ON "sa_tasks" ("task_uuid");

ALTER TABLE "sa_account_action_tags" ADD CONSTRAINT "sa_account_action_tags_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_account_action_tags" ADD CONSTRAINT "sa_account_action_tags_action_tag_id_foreign" FOREIGN KEY ("action_tag_id") REFERENCES "sa_action_tags" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_account_device_affinities" ADD CONSTRAINT "sa_account_device_affinities_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_account_device_affinities" ADD CONSTRAINT "sa_account_device_affinities_agent_id_foreign" FOREIGN KEY ("agent_id") REFERENCES "sa_agents" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_account_execution_leases" ADD CONSTRAINT "sa_account_execution_leases_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_account_execution_leases" ADD CONSTRAINT "sa_account_execution_leases_agent_id_foreign" FOREIGN KEY ("agent_id") REFERENCES "sa_agents" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_account_execution_leases" ADD CONSTRAINT "sa_account_execution_leases_browser_session_id_foreign" FOREIGN KEY ("browser_session_id") REFERENCES "sa_browser_sessions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_account_execution_leases" ADD CONSTRAINT "sa_account_execution_leases_job_id_foreign" FOREIGN KEY ("job_id") REFERENCES "sa_jobs" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_artifacts" ADD CONSTRAINT "sa_artifacts_attempt_id_foreign" FOREIGN KEY ("attempt_id") REFERENCES "sa_job_attempts" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_artifacts" ADD CONSTRAINT "sa_artifacts_job_id_foreign" FOREIGN KEY ("job_id") REFERENCES "sa_jobs" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_browser_sessions" ADD CONSTRAINT "sa_browser_sessions_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_browser_sessions" ADD CONSTRAINT "sa_browser_sessions_agent_id_foreign" FOREIGN KEY ("agent_id") REFERENCES "sa_agents" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_account_assignments" ADD CONSTRAINT "sa_campaign_account_assignments_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_account_assignments" ADD CONSTRAINT "sa_campaign_account_assignments_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_account_assignments" ADD CONSTRAINT "sa_campaign_account_assignments_content_id_foreign" FOREIGN KEY ("content_id") REFERENCES "sa_campaign_contents" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_action_tags" ADD CONSTRAINT "sa_campaign_action_tags_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_content_assignments" ADD CONSTRAINT "sa_campaign_content_assignments_campaign_action_tag_id_foreign" FOREIGN KEY ("campaign_action_tag_id") REFERENCES "sa_campaign_action_tags" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_content_assignments" ADD CONSTRAINT "sa_campaign_content_assignments_campaign_content_id_foreign" FOREIGN KEY ("campaign_content_id") REFERENCES "sa_campaign_contents" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_content_assignments" ADD CONSTRAINT "sa_campaign_content_assignments_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_campaign_contents" ADD CONSTRAINT "sa_campaign_contents_assigned_account_id_foreign" FOREIGN KEY ("assigned_account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_campaign_contents" ADD CONSTRAINT "sa_campaign_contents_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_client_notifications" ADD CONSTRAINT "sa_client_notifications_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_client_notifications" ADD CONSTRAINT "sa_client_notifications_agent_id_foreign" FOREIGN KEY ("agent_id") REFERENCES "sa_agents" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_client_notifications" ADD CONSTRAINT "sa_client_notifications_browser_session_id_foreign" FOREIGN KEY ("browser_session_id") REFERENCES "sa_browser_sessions" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_client_notifications" ADD CONSTRAINT "sa_client_notifications_job_id_foreign" FOREIGN KEY ("job_id") REFERENCES "sa_jobs" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_job_attempts" ADD CONSTRAINT "sa_job_attempts_job_id_foreign" FOREIGN KEY ("job_id") REFERENCES "sa_jobs" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_job_events" ADD CONSTRAINT "sa_job_events_attempt_id_foreign" FOREIGN KEY ("attempt_id") REFERENCES "sa_job_attempts" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_job_events" ADD CONSTRAINT "sa_job_events_job_id_foreign" FOREIGN KEY ("job_id") REFERENCES "sa_jobs" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_jobs" ADD CONSTRAINT "sa_jobs_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_jobs" ADD CONSTRAINT "sa_jobs_agent_id_foreign" FOREIGN KEY ("agent_id") REFERENCES "sa_agents" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_jobs" ADD CONSTRAINT "sa_jobs_browser_session_id_foreign" FOREIGN KEY ("browser_session_id") REFERENCES "sa_browser_sessions" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_jobs" ADD CONSTRAINT "sa_jobs_schedule_trigger_id_foreign" FOREIGN KEY ("schedule_trigger_id") REFERENCES "sa_schedule_triggers" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sa_jobs" ADD CONSTRAINT "sa_jobs_task_id_foreign" FOREIGN KEY ("task_id") REFERENCES "sa_tasks" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_keepalive_artifact_acks" ADD CONSTRAINT "sa_keepalive_artifact_acks_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_keepalive_campaign_assignments" ADD CONSTRAINT "sa_keepalive_campaign_assignments_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_keepalive_campaign_assignments" ADD CONSTRAINT "sa_keepalive_campaign_assignments_keepalive_node_id_foreign" FOREIGN KEY ("keepalive_node_id") REFERENCES "sa_keepalive_nodes" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_keepalive_campaign_events" ADD CONSTRAINT "sa_keepalive_campaign_events_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_keepalive_campaign_sequences" ADD CONSTRAINT "sa_keepalive_campaign_sequences_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_keepalive_event_ack_cursors" ADD CONSTRAINT "sa_keepalive_event_ack_cursors_campaign_id_foreign" FOREIGN KEY ("campaign_id") REFERENCES "sa_campaigns" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_recovery_handler_requests" ADD CONSTRAINT "sa_recovery_handler_requests_error_tag_id_foreign" FOREIGN KEY ("error_tag_id") REFERENCES "sa_recovery_error_tags" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_recovery_results" ADD CONSTRAINT "sa_recovery_results_attempt_id_foreign" FOREIGN KEY ("attempt_id") REFERENCES "sa_job_attempts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_recovery_results" ADD CONSTRAINT "sa_recovery_results_error_tag_id_foreign" FOREIGN KEY ("error_tag_id") REFERENCES "sa_recovery_error_tags" ("id") ON UPDATE NO ACTION ON DELETE RESTRICT;
ALTER TABLE "sa_recovery_results" ADD CONSTRAINT "sa_recovery_results_visual_template_id_foreign" FOREIGN KEY ("visual_template_id") REFERENCES "sa_recovery_visual_templates" ("id") ON UPDATE NO ACTION ON DELETE RESTRICT;
ALTER TABLE "sa_recovery_visual_templates" ADD CONSTRAINT "sa_recovery_visual_templates_error_tag_id_foreign" FOREIGN KEY ("error_tag_id") REFERENCES "sa_recovery_error_tags" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_schedule_triggers" ADD CONSTRAINT "sa_schedule_triggers_schedule_id_foreign" FOREIGN KEY ("schedule_id") REFERENCES "sa_schedules" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_schedule_triggers" ADD CONSTRAINT "sa_schedule_triggers_task_id_foreign" FOREIGN KEY ("task_id") REFERENCES "sa_tasks" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_schedules" ADD CONSTRAINT "sa_schedules_task_id_foreign" FOREIGN KEY ("task_id") REFERENCES "sa_tasks" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_script_variant_group_items" ADD CONSTRAINT "sa_script_variant_group_items_group_id_foreign" FOREIGN KEY ("group_id") REFERENCES "sa_script_variant_groups" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_session_accounts" ADD CONSTRAINT "sa_session_accounts_account_id_foreign" FOREIGN KEY ("account_id") REFERENCES "sa_accounts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "sa_session_accounts" ADD CONSTRAINT "sa_session_accounts_browser_session_id_foreign" FOREIGN KEY ("browser_session_id") REFERENCES "sa_browser_sessions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;

INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_100000_create_sa_package_registry_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_110000_create_sa_agent_session_account_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_120000_create_sa_task_job_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_130000_create_sa_artifact_audit_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_22_140000_sa_rpa_admin_sync_and_widget_flags', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_22_160000_sa_script_tombstones_and_release_media', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_24_180000_sa_rpa_admin_backups_and_execution_reports', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_25_190000_create_sa_action_tags_and_script_requests_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_26_100000_create_sa_sites_paths_actions_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_26_110000_create_sa_client_api_keys_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_26_120000_add_encrypted_key_to_sa_client_api_keys_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_26_130000_add_inventory_fields_to_sa_accounts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_26_140000_add_last_interaction_at_to_sa_accounts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_26_150000_add_base_url_mode_to_sa_sites_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_26_160000_add_site_url_to_sa_accounts_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_27_100000_add_client_session_coordination', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_27_110000_backfill_client_coordination_links', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_28_100000_add_os_metadata_to_sa_agents_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_28_120000_client_api_key_identity_and_connection_lease', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_28_140000_auth_script_pin_and_account_tag_entitlement', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_02_150000_create_sa_campaign_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_19_100000_add_is_authentication_to_sa_paths', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_20_100000_add_campaign_shortcode_v2_columns', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_20_140000_create_sa_keepalive_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_20_150000_create_sa_keepalive_feed_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_20_160000_create_sa_keepalive_ack_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_20_170000_create_sa_keepalive_socket_route_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_20_180000_create_sa_keepalive_notify_outbox', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_21_100000_add_cms_type_to_sa_sites_and_is_enabled_to_sa_action_tags', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_21_110000_create_cms_registry_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_21_120000_add_global_script_sharing_to_sa_packages', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_21_140000_create_sa_campaign_v2_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_22_100000_create_sa_settings_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_23_000000_create_sa_article_library_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_23_010000_create_sa_script_variant_groups_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_23_020000_add_script_operational_config_columns', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_23_030000_add_soft_delete_to_sa_campaigns', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_23_040000_add_interval_minutes_to_sa_campaign_action_tags', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_25_130000_add_issued_by_to_sa_client_api_keys_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_27_100000_create_sa_recovery_registry_tables', 1);

SELECT setval(pg_get_serial_sequence('"migrations"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "migrations"), 0), 1), (SELECT MAX("id") FROM "migrations") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_account_action_tags"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_account_action_tags"), 0), 1), (SELECT MAX("id") FROM "sa_account_action_tags") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_account_device_affinities"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_account_device_affinities"), 0), 1), (SELECT MAX("id") FROM "sa_account_device_affinities") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_account_execution_leases"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_account_execution_leases"), 0), 1), (SELECT MAX("id") FROM "sa_account_execution_leases") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_accounts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_accounts"), 0), 1), (SELECT MAX("id") FROM "sa_accounts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_action_tag_scripts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_action_tag_scripts"), 0), 1), (SELECT MAX("id") FROM "sa_action_tag_scripts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_action_tags"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_action_tags"), 0), 1), (SELECT MAX("id") FROM "sa_action_tags") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_actions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_actions"), 0), 1), (SELECT MAX("id") FROM "sa_actions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_agents"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_agents"), 0), 1), (SELECT MAX("id") FROM "sa_agents") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_articles"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_articles"), 0), 1), (SELECT MAX("id") FROM "sa_articles") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_artifacts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_artifacts"), 0), 1), (SELECT MAX("id") FROM "sa_artifacts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_audit_logs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_audit_logs"), 0), 1), (SELECT MAX("id") FROM "sa_audit_logs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_browser_sessions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_browser_sessions"), 0), 1), (SELECT MAX("id") FROM "sa_browser_sessions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_campaign_account_assignments"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_campaign_account_assignments"), 0), 1), (SELECT MAX("id") FROM "sa_campaign_account_assignments") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_campaign_action_tags"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_campaign_action_tags"), 0), 1), (SELECT MAX("id") FROM "sa_campaign_action_tags") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_campaign_content_assignments"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_campaign_content_assignments"), 0), 1), (SELECT MAX("id") FROM "sa_campaign_content_assignments") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_campaign_contents"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_campaign_contents"), 0), 1), (SELECT MAX("id") FROM "sa_campaign_contents") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_campaigns"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_campaigns"), 0), 1), (SELECT MAX("id") FROM "sa_campaigns") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_client_api_keys"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_client_api_keys"), 0), 1), (SELECT MAX("id") FROM "sa_client_api_keys") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_client_notifications"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_client_notifications"), 0), 1), (SELECT MAX("id") FROM "sa_client_notifications") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_cms_path_templates"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_cms_path_templates"), 0), 1), (SELECT MAX("id") FROM "sa_cms_path_templates") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_cms_types"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_cms_types"), 0), 1), (SELECT MAX("id") FROM "sa_cms_types") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_job_attempts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_job_attempts"), 0), 1), (SELECT MAX("id") FROM "sa_job_attempts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_job_events"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_job_events"), 0), 1), (SELECT MAX("id") FROM "sa_job_events") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_jobs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_jobs"), 0), 1), (SELECT MAX("id") FROM "sa_jobs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_artifact_acks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_artifact_acks"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_artifact_acks") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_campaign_assignments"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_campaign_assignments"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_campaign_assignments") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_campaign_events"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_campaign_events"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_campaign_events") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_campaign_sequences"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_campaign_sequences"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_campaign_sequences") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_event_ack_cursors"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_event_ack_cursors"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_event_ack_cursors") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_nodes"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_nodes"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_nodes") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_notify_outbox"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_notify_outbox"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_notify_outbox") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_route_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_route_states"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_route_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_keepalive_socket_ticket_jtis"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_keepalive_socket_ticket_jtis"), 0), 1), (SELECT MAX("id") FROM "sa_keepalive_socket_ticket_jtis") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_package_dependencies"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_package_dependencies"), 0), 1), (SELECT MAX("id") FROM "sa_package_dependencies") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_package_releases"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_package_releases"), 0), 1), (SELECT MAX("id") FROM "sa_package_releases") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_packages"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_packages"), 0), 1), (SELECT MAX("id") FROM "sa_packages") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_paths"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_paths"), 0), 1), (SELECT MAX("id") FROM "sa_paths") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_recovery_error_tags"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_recovery_error_tags"), 0), 1), (SELECT MAX("id") FROM "sa_recovery_error_tags") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_recovery_handler_requests"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_recovery_handler_requests"), 0), 1), (SELECT MAX("id") FROM "sa_recovery_handler_requests") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_recovery_results"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_recovery_results"), 0), 1), (SELECT MAX("id") FROM "sa_recovery_results") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_recovery_visual_templates"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_recovery_visual_templates"), 0), 1), (SELECT MAX("id") FROM "sa_recovery_visual_templates") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_rpa_admin_backups"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_rpa_admin_backups"), 0), 1), (SELECT MAX("id") FROM "sa_rpa_admin_backups") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_rpa_admin_sessions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_rpa_admin_sessions"), 0), 1), (SELECT MAX("id") FROM "sa_rpa_admin_sessions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_rpa_execution_reports"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_rpa_execution_reports"), 0), 1), (SELECT MAX("id") FROM "sa_rpa_execution_reports") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_schedule_triggers"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_schedule_triggers"), 0), 1), (SELECT MAX("id") FROM "sa_schedule_triggers") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_schedules"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_schedules"), 0), 1), (SELECT MAX("id") FROM "sa_schedules") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_script_release_assets"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_script_release_assets"), 0), 1), (SELECT MAX("id") FROM "sa_script_release_assets") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_script_release_media"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_script_release_media"), 0), 1), (SELECT MAX("id") FROM "sa_script_release_media") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_script_requests"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_script_requests"), 0), 1), (SELECT MAX("id") FROM "sa_script_requests") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_script_tombstones"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_script_tombstones"), 0), 1), (SELECT MAX("id") FROM "sa_script_tombstones") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_script_variant_group_items"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_script_variant_group_items"), 0), 1), (SELECT MAX("id") FROM "sa_script_variant_group_items") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_script_variant_groups"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_script_variant_groups"), 0), 1), (SELECT MAX("id") FROM "sa_script_variant_groups") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_session_accounts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_session_accounts"), 0), 1), (SELECT MAX("id") FROM "sa_session_accounts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_settings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_settings"), 0), 1), (SELECT MAX("id") FROM "sa_settings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_sites"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_sites"), 0), 1), (SELECT MAX("id") FROM "sa_sites") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sa_tasks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sa_tasks"), 0), 1), (SELECT MAX("id") FROM "sa_tasks") IS NOT NULL);
