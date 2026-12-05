-- SEO-OPS PostgreSQL baseline for connection [mysql]
-- Generated from a MySQL schema built by the project's migrations (not production).
-- Regenerate: scripts/maintenance/pg-baseline/generate_pg_baseline.py. Do not hand-edit.
-- note: seed rows: agent_apps = 1
-- note: seed rows: prompt_versions = 16
-- note: seed rows: prompts = 16
-- note: seed rows: roles = 6
-- note: seed rows: wp_options = 1
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;

CREATE OR REPLACE FUNCTION seo_phrase_key(p text) RETURNS text
    LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
    AS $$ SELECT regexp_replace(normalize(lower(p), NFD), '[̀-ͯ]', '', 'g') $$;

CREATE TABLE "agent_apps" (
    "id" bigserial NOT NULL,
    "ulid" char(26) NOT NULL,
    "app_key" varchar(64) NOT NULL,
    "name" varchar(191) NOT NULL,
    "addon_slug" varchar(64),
    "is_active" boolean DEFAULT true NOT NULL,
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "agent_messages" (
    "id" bigserial NOT NULL,
    "ulid" char(26) NOT NULL,
    "thread_id" bigint NOT NULL,
    "run_id" bigint,
    "role" varchar(16) NOT NULL,
    "content" text NOT NULL,
    "response_payload" json,
    "metadata" json,
    "position" integer DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "agent_runs" (
    "id" bigserial NOT NULL,
    "ulid" char(26) NOT NULL,
    "thread_id" bigint NOT NULL,
    "user_message_id" bigint,
    "assistant_message_id" bigint,
    "app_key" varchar(64) NOT NULL,
    "scope_type" varchar(32) NOT NULL,
    "scope_ref" varchar(191) NOT NULL,
    "user_id" bigint,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "decision_model" varchar(191),
    "answer_model" varchar(191),
    "retrieval_type" varchar(32),
    "retrieval_summary" json,
    "correlation_id" varchar(191),
    "failure_code" varchar(128),
    "error_message" text,
    "input_tokens" integer,
    "output_tokens" integer,
    "total_tokens" integer,
    "decision_ms" integer,
    "retrieval_ms" integer,
    "answer_ms" integer,
    "total_ms" integer,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "agent_threads" (
    "id" bigserial NOT NULL,
    "ulid" char(26) NOT NULL,
    "agent_app_id" bigint NOT NULL,
    "principal_type" varchar(32) DEFAULT 'user' NOT NULL,
    "principal_ref" varchar(191) NOT NULL,
    "user_id" bigint,
    "owner_id" bigint,
    "scope_type" varchar(32) NOT NULL,
    "scope_ref" varchar(191) NOT NULL,
    "title" varchar(191),
    "status" varchar(32) DEFAULT 'active' NOT NULL,
    "metadata" json,
    "last_message_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone
);
CREATE TABLE "ai_model_capabilities" (
    "id" bigserial NOT NULL,
    "seo_ai_model_id" bigint,
    "api_connection_id" bigint,
    "model_key" varchar(128) NOT NULL,
    "capability" varchar(64) NOT NULL,
    "source" varchar(32) DEFAULT 'built_in' NOT NULL,
    "enabled" boolean DEFAULT true NOT NULL,
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "ai_provider_templates" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "provider_key" varchar(64) NOT NULL,
    "name" varchar(255) NOT NULL,
    "protocol" varchar(32) NOT NULL,
    "schema_version" varchar(16) DEFAULT '1.0' NOT NULL,
    "config" json NOT NULL,
    "is_builtin" boolean DEFAULT false NOT NULL,
    "enabled" boolean DEFAULT true NOT NULL,
    "revision" integer DEFAULT 1 NOT NULL,
    "updated_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "ai_routing_profiles" (
    "id" bigserial NOT NULL,
    "user_id" bigint DEFAULT 0 NOT NULL,
    "key" varchar(64) NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" varchar(255),
    "required_capabilities" json,
    "enabled" boolean DEFAULT true NOT NULL,
    "settings" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "ai_routing_targets" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "profile_id" bigint,
    "profile_key" varchar(64) NOT NULL,
    "api_connection_id" bigint NOT NULL,
    "seo_ai_model_id" bigint,
    "model_key" varchar(128) NOT NULL,
    "priority" integer DEFAULT 1 NOT NULL,
    "enabled" boolean DEFAULT true NOT NULL,
    "options" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "ai_runtime_health_states" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "subject_type" varchar(32) NOT NULL,
    "subject_id" bigint NOT NULL,
    "api_connection_id" bigint,
    "health_status" varchar(32) DEFAULT 'no_data' NOT NULL,
    "paid_locked" boolean DEFAULT false NOT NULL,
    "manual_unlock_required" boolean DEFAULT false NOT NULL,
    "cooldown_until" timestamp(0) without time zone,
    "total_attempts" integer DEFAULT 0 NOT NULL,
    "success_count" integer DEFAULT 0 NOT NULL,
    "failure_count" integer DEFAULT 0 NOT NULL,
    "consecutive_failures" integer DEFAULT 0 NOT NULL,
    "failure_counts" json,
    "last_error_code" varchar(32),
    "last_failure_class" varchar(64),
    "last_failure_message" text,
    "last_failure_at" timestamp(0) without time zone,
    "last_success_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "api_connections" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "provider" varchar(255) NOT NULL,
    "connection_type" varchar(8) DEFAULT 'ai' NOT NULL,
    "name" varchar(255) NOT NULL,
    "api_key" text NOT NULL,
    "default_model" varchar(255),
    "is_global" boolean DEFAULT false NOT NULL,
    "status" varchar(255) DEFAULT 'active' NOT NULL,
    "paid_locked" boolean DEFAULT false NOT NULL,
    "paid_lock_reasons" json,
    "metadata" json,
    "balance" numeric(14, 4),
    "currency" varchar(10) DEFAULT 'USD',
    "balance_status" varchar(32) DEFAULT 'unknown',
    "balance_warning_threshold" numeric(14, 4) DEFAULT 5.0000,
    "balance_checked_at" timestamp(0) without time zone,
    "balance_error" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_action_executions" (
    "id" bigserial NOT NULL,
    "automation_execution_id" bigint NOT NULL,
    "automation_rule_action_id" bigint,
    "action_code" varchar(191) NOT NULL,
    "position" integer NOT NULL,
    "status" varchar(32) NOT NULL,
    "attempt" integer DEFAULT 1 NOT NULL,
    "input_snapshot" json,
    "output_snapshot" json,
    "error_code" varchar(191),
    "error_message" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_action_runs" (
    "id" bigserial NOT NULL,
    "execution_id" char(36) NOT NULL,
    "correlation_id" char(36),
    "causation_id" char(36),
    "action_key" varchar(191) NOT NULL,
    "origin" varchar(191),
    "entity_type" varchar(64),
    "entity_id" bigint,
    "team_id" bigint,
    "site_id" bigint,
    "status" varchar(32) NOT NULL,
    "attempt" integer DEFAULT 1 NOT NULL,
    "idempotency_key" varchar(191),
    "input_json" json,
    "output_json" json,
    "warning_json" json,
    "error_json" json,
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_executions" (
    "id" bigserial NOT NULL,
    "execution_uuid" char(36) NOT NULL,
    "business_event_id" bigint NOT NULL,
    "automation_rule_id" bigint,
    "automation_rule_version_id" bigint,
    "rule_version" integer DEFAULT 1 NOT NULL,
    "status" varchar(32) NOT NULL,
    "attempt" integer DEFAULT 1 NOT NULL,
    "idempotency_key" varchar(64) NOT NULL,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "cancellation_requested_at" timestamp(0) without time zone,
    "heartbeat_at" timestamp(0) without time zone,
    "scheduled_occurrence_key" varchar(64),
    "trigger_type" varchar(32) DEFAULT 'event' NOT NULL,
    "initiated_by_user_id" bigint,
    "initiated_from" varchar(191),
    "action_code" varchar(191),
    "error_code" varchar(191),
    "error_message" text,
    "context" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_node_executions" (
    "id" bigserial NOT NULL,
    "automation_execution_id" bigint NOT NULL,
    "automation_rule_node_id" bigint,
    "node_key" varchar(64) NOT NULL,
    "node_type" varchar(32) NOT NULL,
    "status" varchar(32) NOT NULL,
    "attempt" integer DEFAULT 1 NOT NULL,
    "idempotency_key" varchar(64) NOT NULL,
    "available_at" timestamp(0) without time zone,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "heartbeat_at" timestamp(0) without time zone,
    "input_snapshot" json,
    "output_snapshot" json,
    "selected_branch" varchar(32),
    "error_code" varchar(191),
    "error_message" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_rule_actions" (
    "id" bigserial NOT NULL,
    "automation_rule_id" bigint NOT NULL,
    "action_code" varchar(191) NOT NULL,
    "position" integer NOT NULL,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "continue_on_failure" boolean DEFAULT false NOT NULL,
    "delay_seconds" integer DEFAULT 0 NOT NULL,
    "input_mapping" json,
    "settings" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_rule_edges" (
    "id" bigserial NOT NULL,
    "automation_rule_id" bigint NOT NULL,
    "from_node_key" varchar(64) NOT NULL,
    "to_node_key" varchar(64) NOT NULL,
    "branch" varchar(32),
    "priority" integer DEFAULT 100 NOT NULL,
    "condition" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_rule_nodes" (
    "id" bigserial NOT NULL,
    "automation_rule_id" bigint NOT NULL,
    "node_key" varchar(64) NOT NULL,
    "node_type" varchar(32) NOT NULL,
    "name" varchar(255),
    "action_code" varchar(191),
    "position" integer,
    "config" json,
    "input_mapping" json,
    "settings" json,
    "ui_position" json,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_rule_version_edges" (
    "id" bigserial NOT NULL,
    "automation_rule_version_id" bigint NOT NULL,
    "from_node_key" varchar(64) NOT NULL,
    "to_node_key" varchar(64) NOT NULL,
    "branch" varchar(32),
    "priority" integer DEFAULT 100 NOT NULL,
    "condition" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_rule_version_nodes" (
    "id" bigserial NOT NULL,
    "automation_rule_version_id" bigint NOT NULL,
    "node_key" varchar(64) NOT NULL,
    "node_type" varchar(32) NOT NULL,
    "name" varchar(255),
    "action_code" varchar(191),
    "position" integer,
    "config" json,
    "input_mapping" json,
    "settings" json,
    "ui_position" json,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_rule_versions" (
    "id" bigserial NOT NULL,
    "automation_rule_id" bigint NOT NULL,
    "version" integer NOT NULL,
    "status" varchar(32) NOT NULL,
    "workflow_mode" varchar(16) DEFAULT 'graph' NOT NULL,
    "trigger_type" varchar(32) DEFAULT 'event' NOT NULL,
    "event_name" varchar(191),
    "schedule_expression" varchar(191),
    "schedule_timezone" varchar(64),
    "conditions" json,
    "settings" json,
    "layout" json,
    "draft_revision" integer,
    "published_at" timestamp(0) without time zone,
    "published_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_rules" (
    "id" bigserial NOT NULL,
    "site_id" bigint,
    "code" varchar(191) NOT NULL,
    "classification" varchar(32) DEFAULT 'production' NOT NULL,
    "visibility" varchar(16) DEFAULT 'user' NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" text,
    "event_name" varchar(191) NOT NULL,
    "is_enabled" boolean DEFAULT true NOT NULL,
    "allow_manual_trigger" boolean DEFAULT true NOT NULL,
    "priority" integer DEFAULT 100 NOT NULL,
    "stop_on_failure" boolean DEFAULT true NOT NULL,
    "run_mode" varchar(32) DEFAULT 'queued' NOT NULL,
    "workflow_mode" varchar(16) DEFAULT 'linear' NOT NULL,
    "trigger_type" varchar(32) DEFAULT 'event' NOT NULL,
    "schedule_expression" varchar(191),
    "schedule_timezone" varchar(64),
    "next_run_at" timestamp(0) without time zone,
    "last_scheduled_at" timestamp(0) without time zone,
    "version" integer DEFAULT 1 NOT NULL,
    "draft_revision" integer DEFAULT 1 NOT NULL,
    "published_version_id" bigint,
    "draft_version_id" bigint,
    "conditions" json,
    "settings" json,
    "locale_settings" json,
    "created_by" bigint,
    "updated_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "automation_scheduler_heartbeats" (
    "id" bigserial NOT NULL,
    "name" varchar(64) NOT NULL,
    "last_beat_at" timestamp(0) without time zone NOT NULL,
    "meta" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "business_events" (
    "id" bigserial NOT NULL,
    "event_uuid" varchar(64) NOT NULL,
    "event_name" varchar(191) NOT NULL,
    "subject_type" varchar(191),
    "subject_id" bigint,
    "site_id" bigint,
    "project_id" bigint,
    "payload" json,
    "context" json,
    "occurred_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "cache" (
    "key" varchar(255) NOT NULL,
    "value" text NOT NULL,
    "expiration" integer NOT NULL
);
CREATE TABLE "cache_locks" (
    "key" varchar(255) NOT NULL,
    "owner" varchar(255) NOT NULL,
    "expiration" integer NOT NULL
);
CREATE TABLE "client_control_commands" (
    "id" bigserial NOT NULL,
    "command_id" char(36) NOT NULL,
    "command" varchar(64) NOT NULL,
    "payload_hash" varchar(64) NOT NULL,
    "status" varchar(32) DEFAULT 'received' NOT NULL,
    "result" json,
    "error" text,
    "received_at" timestamp(0) without time zone NOT NULL,
    "started_at" timestamp(0) without time zone,
    "completed_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "client_control_state" (
    "id" bigserial NOT NULL,
    "installation_id" char(36),
    "control_server_url" varchar(255),
    "installation_secret" text,
    "status" varchar(32) DEFAULT 'unregistered' NOT NULL,
    "services_revision" bigint,
    "client_version" varchar(64),
    "locked_at" timestamp(0) without time zone,
    "last_command_at" timestamp(0) without time zone,
    "last_command_id" char(36),
    "connected_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "client_transfer_ledger" (
    "id" bigserial NOT NULL,
    "run_id" varchar(64) NOT NULL,
    "dataset" varchar(64) NOT NULL,
    "source_ref" varchar(191) NOT NULL,
    "target_id" bigint,
    "created_at" timestamp(0) without time zone
);
CREATE TABLE "client_transfer_runs" (
    "id" bigserial NOT NULL,
    "run_id" varchar(64) NOT NULL,
    "type" varchar(20) NOT NULL,
    "status" varchar(30) DEFAULT 'pending' NOT NULL,
    "phase" varchar(50) DEFAULT 'queued' NOT NULL,
    "current_dataset" varchar(100),
    "current_part" integer,
    "record_offset" bigint DEFAULT 0 NOT NULL,
    "total_records" bigint DEFAULT 0 NOT NULL,
    "processed_records" bigint DEFAULT 0 NOT NULL,
    "imported_count" bigint DEFAULT 0 NOT NULL,
    "failed_count" bigint DEFAULT 0 NOT NULL,
    "blocked_count" bigint DEFAULT 0 NOT NULL,
    "warnings_count" bigint DEFAULT 0 NOT NULL,
    "missing_refs_count" bigint DEFAULT 0 NOT NULL,
    "artifact_path" text,
    "retry_package_path" text,
    "error_message" text,
    "metadata" json,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "external_agent_checkpoints" (
    "id" bigserial NOT NULL,
    "account_owner_id" bigint NOT NULL,
    "site_scope_key" varchar(64) DEFAULT 'all' NOT NULL,
    "object_type" varchar(32) NOT NULL,
    "object_id" varchar(64) NOT NULL,
    "last_processed_index" integer,
    "next_index" integer DEFAULT 0 NOT NULL,
    "total_items" integer DEFAULT 0 NOT NULL,
    "items_fingerprint" varchar(64),
    "last_task_id" bigint,
    "last_action" varchar(32),
    "updated_by_connection_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "external_agent_connections" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "account_owner_id" bigint,
    "site_id" bigint,
    "name" varchar(120) NOT NULL,
    "key_prefix" varchar(64),
    "key_hash" varchar(128),
    "scopes" json,
    "status" varchar(32) DEFAULT 'active' NOT NULL,
    "key_revoked_at" timestamp(0) without time zone,
    "last_connected_at" timestamp(0) without time zone,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "failed_jobs" (
    "id" bigserial NOT NULL,
    "uuid" varchar(255) NOT NULL,
    "connection" text NOT NULL,
    "queue" text NOT NULL,
    "payload" text NOT NULL,
    "exception" text NOT NULL,
    "failed_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE "h1_client_notifications" (
    "id" bigserial NOT NULL,
    "notification_id" varchar(128) NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "command_id" varchar(128),
    "action" varchar(32) NOT NULL,
    "service_key" varchar(64),
    "message" text NOT NULL,
    "status_before" varchar(32),
    "status_after" varchar(32),
    "entitlement_revision" bigint DEFAULT 0 NOT NULL,
    "issued_at" timestamp(0) without time zone,
    "display_active" boolean DEFAULT true NOT NULL,
    "superseded_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "h1_command_receipts" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "command_id" varchar(128) NOT NULL,
    "message_type" varchar(64) NOT NULL,
    "payload_hash" varchar(128) NOT NULL,
    "result" varchar(32) NOT NULL,
    "reason" varchar(128),
    "retryable" boolean DEFAULT false NOT NULL,
    "quota_overflow_reset" boolean DEFAULT false NOT NULL,
    "rotation_id" varchar(128),
    "ack_json" json NOT NULL,
    "processed_at" timestamp(0) without time zone NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "h1_credentials" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "credential_id" varchar(128) NOT NULL,
    "version" integer NOT NULL,
    "secret_encrypted" text NOT NULL,
    "status" varchar(32) DEFAULT 'active' NOT NULL,
    "activated_at" timestamp(0) without time zone,
    "retired_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "h1_installations" (
    "id" bigserial NOT NULL,
    "installation_id" varchar(128) NOT NULL,
    "product" varchar(64) DEFAULT 'seo-ops' NOT NULL,
    "control_server_url" varchar(255),
    "status" varchar(32) DEFAULT 'enrolled' NOT NULL,
    "cutover_mode" varchar(32) DEFAULT 'pre_enrollment' NOT NULL,
    "anchor_identity" varchar(255),
    "anchor_site_id" bigint,
    "client_version" varchar(64),
    "entitlement_revision" bigint DEFAULT 0 NOT NULL,
    "credential_version" integer DEFAULT 0 NOT NULL,
    "last_command_id" varchar(128),
    "verified_snapshot" json,
    "validated_at" timestamp(0) without time zone,
    "pending_acks" json,
    "rotation_state" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "industry_context_profiles" (
    "id" bigserial NOT NULL,
    "key" varchar(255) NOT NULL,
    "name" varchar(255) NOT NULL,
    "type" varchar(16) DEFAULT 'core' NOT NULL,
    "schema_version" varchar(16) DEFAULT '1.0' NOT NULL,
    "context_json" json NOT NULL,
    "source_core_id" bigint,
    "source_core_hash" char(64),
    "is_active" boolean DEFAULT false NOT NULL,
    "expires_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "invoices" (
    "id" bigserial NOT NULL,
    "order_id" bigint NOT NULL,
    "invoice_number" varchar(255) NOT NULL,
    "total_amount" numeric(15, 2) NOT NULL,
    "pdf_path" varchar(255),
    "issued_at" timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "job_batches" (
    "id" varchar(255) NOT NULL,
    "name" varchar(255) NOT NULL,
    "total_jobs" integer NOT NULL,
    "pending_jobs" integer NOT NULL,
    "failed_jobs" integer NOT NULL,
    "failed_job_ids" text NOT NULL,
    "options" text,
    "cancelled_at" integer,
    "created_at" integer NOT NULL,
    "finished_at" integer
);
CREATE TABLE "jobs" (
    "id" bigserial NOT NULL,
    "queue" varchar(255) NOT NULL,
    "payload" text NOT NULL,
    "attempts" smallint NOT NULL,
    "reserved_at" integer,
    "available_at" integer NOT NULL,
    "created_at" integer NOT NULL
);
CREATE TABLE "local_entitlement_presentations" (
    "id" bigserial NOT NULL,
    "connected" boolean DEFAULT false NOT NULL,
    "license_status" varchar(32) DEFAULT 'disconnected' NOT NULL,
    "product_name" varchar(120),
    "plan_name" varchar(120),
    "starts_at" timestamp(0) without time zone,
    "ends_at" timestamp(0) without time zone,
    "entitled_services" json,
    "applied_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "migrations" (
    "id" serial NOT NULL,
    "migration" varchar(255) NOT NULL,
    "batch" integer NOT NULL
);
CREATE TABLE "model_has_permissions" (
    "permission_id" bigint NOT NULL,
    "model_type" varchar(255) NOT NULL,
    "model_id" bigint NOT NULL
);
CREATE TABLE "model_has_roles" (
    "role_id" bigint NOT NULL,
    "model_type" varchar(255) NOT NULL,
    "model_id" bigint NOT NULL
);
CREATE TABLE "notifications" (
    "id" char(36) NOT NULL,
    "type" varchar(255) NOT NULL,
    "event_code" varchar(64),
    "severity" varchar(16),
    "dedup_key" varchar(191),
    "group_key" varchar(191),
    "occurrence_count" integer DEFAULT 1 NOT NULL,
    "first_occurred_at" timestamp(0) without time zone,
    "last_occurred_at" timestamp(0) without time zone,
    "resolved_at" timestamp(0) without time zone,
    "notifiable_type" varchar(255) NOT NULL,
    "notifiable_id" bigint NOT NULL,
    "data" json NOT NULL,
    "read_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "orders" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "plan_id" bigint NOT NULL,
    "amount" numeric(15, 2) NOT NULL,
    "status" varchar(255) DEFAULT 'pending' NOT NULL,
    "payment_method" varchar(255),
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "orders_status_check" CHECK ("status"::text IN ('pending', 'paid', 'failed', 'cancelled'))
);
CREATE TABLE "password_reset_tokens" (
    "email" varchar(255) NOT NULL,
    "token" varchar(255) NOT NULL,
    "created_at" timestamp(0) without time zone
);
CREATE TABLE "permissions" (
    "id" bigserial NOT NULL,
    "name" varchar(255) NOT NULL,
    "guard_name" varchar(255) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "personal_access_tokens" (
    "id" bigserial NOT NULL,
    "tokenable_type" varchar(255) NOT NULL,
    "tokenable_id" bigint NOT NULL,
    "name" text NOT NULL,
    "token" varchar(64) NOT NULL,
    "abilities" text,
    "last_used_at" timestamp(0) without time zone,
    "expires_at" timestamp(0) without time zone,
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
    "tools" varchar(32),
    "hook_key" varchar(128),
    "hook_version" varchar(32),
    "hook_settings" json,
    "markdown_content" text,
    "variables" json,
    "is_active" boolean DEFAULT true NOT NULL,
    "is_flow_prompt" boolean DEFAULT false NOT NULL,
    "title" varchar(255) NOT NULL,
    "description" text,
    "status" varchar(32) DEFAULT 'draft' NOT NULL,
    "ai_model" varchar(64),
    "settings" json,
    "prompt_data" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone,
    "portable_uuid" char(36)
);
CREATE TABLE "role_has_permissions" (
    "permission_id" bigint NOT NULL,
    "role_id" bigint NOT NULL
);
CREATE TABLE "roles" (
    "id" bigserial NOT NULL,
    "name" varchar(255) NOT NULL,
    "guard_name" varchar(255) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_ai_models" (
    "id" bigserial NOT NULL,
    "api_connection_id" bigint NOT NULL,
    "category" varchar(50) NOT NULL,
    "raw_model_name" varchar(128) NOT NULL,
    "display_name" varchar(255) NOT NULL,
    "priority" integer DEFAULT 100 NOT NULL,
    "status" varchar(20) DEFAULT 'active' NOT NULL,
    "is_hidden" boolean DEFAULT false NOT NULL,
    "last_error" text,
    "capabilities" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_dataforseo_connections" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "login" varchar(255) NOT NULL,
    "password" text NOT NULL,
    "default_location" varchar(255),
    "default_language" varchar(255),
    "balance" numeric(12, 4),
    "status" varchar(255) DEFAULT 'not_configured' NOT NULL,
    "is_global" boolean DEFAULT false NOT NULL,
    "metadata" json,
    "last_checked_at" timestamp(0) without time zone,
    "last_error" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_extended_provider_connections" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "provider" varchar(32) NOT NULL,
    "name" varchar(255) NOT NULL,
    "api_key" text,
    "status" varchar(255) DEFAULT 'not_configured' NOT NULL,
    "is_global" boolean DEFAULT false NOT NULL,
    "metadata" json,
    "last_checked_at" timestamp(0) without time zone,
    "last_error" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_gsc_master_connections" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "name" varchar(255) NOT NULL,
    "status" varchar(255) DEFAULT 'not_configured' NOT NULL,
    "credentials" text,
    "account_email" varchar(255),
    "oauth_client_id" varchar(255),
    "metadata" json,
    "is_global" boolean DEFAULT false NOT NULL,
    "last_checked_at" timestamp(0) without time zone,
    "last_synced_at" timestamp(0) without time zone,
    "last_error" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "oauth_client_secret" text
);
CREATE TABLE "seo_gsc_property_mappings" (
    "id" bigserial NOT NULL,
    "gsc_connection_id" bigint NOT NULL,
    "site_id" bigint NOT NULL,
    "property_url" varchar(255) NOT NULL,
    "property_type" varchar(255),
    "metadata" json,
    "last_synced_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "seo_serp_provider_connections" (
    "id" bigserial NOT NULL,
    "user_id" bigint,
    "provider" varchar(32) NOT NULL,
    "name" varchar(255) NOT NULL,
    "api_key" text,
    "status" varchar(255) DEFAULT 'not_configured' NOT NULL,
    "default_country" varchar(8),
    "default_language" varchar(16),
    "default_location" varchar(255),
    "default_device" varchar(16) DEFAULT 'desktop' NOT NULL,
    "result_depth" smallint DEFAULT 100 NOT NULL,
    "is_global" boolean DEFAULT false NOT NULL,
    "metadata" json,
    "last_checked_at" timestamp(0) without time zone,
    "last_rank_check_at" timestamp(0) without time zone,
    "last_error" text,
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
CREATE TABLE "service_api_credentials" (
    "id" bigserial NOT NULL,
    "service_id" bigint NOT NULL,
    "kind" varchar(16) DEFAULT 'user' NOT NULL,
    "name" varchar(120) NOT NULL,
    "key_prefix" varchar(64) NOT NULL,
    "key_hash" varchar(128) NOT NULL,
    "scopes" json,
    "expires_at" timestamp(0) without time zone,
    "revoked_at" timestamp(0) without time zone,
    "last_used_at" timestamp(0) without time zone,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "service_database_connections" (
    "id" bigserial NOT NULL,
    "service_id" bigint NOT NULL,
    "type" varchar(16) DEFAULT 'manual' NOT NULL,
    "driver" varchar(32) DEFAULT 'mysql' NOT NULL,
    "host" varchar(255),
    "port" varchar(16),
    "database" varchar(255),
    "username" varchar(255),
    "password" text,
    "is_active" boolean DEFAULT true NOT NULL,
    "last_tested_at" timestamp(0) without time zone,
    "last_test_ok" boolean,
    "last_error" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "service_gateway_provisions" (
    "id" bigserial NOT NULL,
    "service_id" bigint NOT NULL,
    "public_slug" varchar(64) NOT NULL,
    "status" varchar(32) DEFAULT 'pending' NOT NULL,
    "entitled" boolean DEFAULT false NOT NULL,
    "execution_allowed" boolean DEFAULT false NOT NULL,
    "requires_managed_credential" boolean DEFAULT false NOT NULL,
    "managed_credential_id" bigint,
    "last_error" text,
    "last_provisioned_at" timestamp(0) without time zone,
    "metadata" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "service_plans" (
    "id" bigserial NOT NULL,
    "service_id" bigint NOT NULL,
    "name" varchar(255) NOT NULL,
    "description" text,
    "price" numeric(15, 2) NOT NULL,
    "duration_days" integer DEFAULT 30 NOT NULL,
    "limits" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "services" (
    "id" bigserial NOT NULL,
    "name" varchar(255) NOT NULL,
    "slug" varchar(255) NOT NULL,
    "addon_namespace" varchar(255) NOT NULL,
    "db_connection" varchar(255) DEFAULT 'mysql' NOT NULL,
    "is_active" boolean DEFAULT true NOT NULL,
    "config" json,
    "service_key" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "sessions" (
    "id" varchar(255) NOT NULL,
    "user_id" bigint,
    "ip_address" varchar(45),
    "user_agent" text,
    "payload" text NOT NULL,
    "last_activity" integer NOT NULL
);
CREATE TABLE "site_meta" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "meta_key" varchar(255) NOT NULL,
    "meta_value" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "site_services" (
    "id" bigserial NOT NULL,
    "bound_type" varchar(10) DEFAULT 'site' NOT NULL,
    "user_id" bigint,
    "site_id" bigint,
    "service_id" bigint NOT NULL,
    "status" varchar(255) DEFAULT 'active' NOT NULL,
    "settings" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "site_services_status_check" CHECK ("status"::text IN ('active', 'inactive', 'maintenance'))
);
CREATE TABLE "sites" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "subscription_id" bigint,
    "domain" varchar(255) NOT NULL,
    "status" varchar(255) DEFAULT 'active' NOT NULL,
    "h1_is_anchor" boolean DEFAULT false NOT NULL,
    "deleted_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "ssl" boolean DEFAULT true NOT NULL,
    CONSTRAINT "sites_status_check" CHECK ("status"::text IN ('active', 'inactive', 'maintenance'))
);
CREATE TABLE "subscriptions" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "plan_id" bigint NOT NULL,
    "starts_at" timestamp(0) without time zone,
    "ends_at" timestamp(0) without time zone,
    "status" varchar(255) DEFAULT 'active' NOT NULL,
    "deleted_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "subscriptions_status_check" CHECK ("status"::text IN ('active', 'expired', 'canceled', 'pending'))
);
CREATE TABLE "task_jobs" (
    "id" bigserial NOT NULL,
    "site_id" bigint NOT NULL,
    "task_type" varchar(255) NOT NULL,
    "status" varchar(255) DEFAULT 'pending' NOT NULL,
    "progress_percent" integer DEFAULT 0 NOT NULL,
    "error_log" text,
    "started_at" timestamp(0) without time zone,
    "finished_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "task_jobs_status_check" CHECK ("status"::text IN ('pending', 'running', 'completed', 'failed'))
);
CREATE TABLE "team_chat_read_cursors" (
    "id" bigserial NOT NULL,
    "owner_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "last_read_message_id" bigint DEFAULT 0 NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "team_messages" (
    "id" bigserial NOT NULL,
    "owner_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "message" text NOT NULL,
    "attachment_path" varchar(255),
    "attachment_name" varchar(255),
    "attachment_mime" varchar(191),
    "attachment_size" integer,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "transactions" (
    "id" bigserial NOT NULL,
    "wallet_id" bigint NOT NULL,
    "type" varchar(255) NOT NULL,
    "amount" numeric(15, 2) NOT NULL,
    "before_balance" numeric(15, 2) NOT NULL,
    "after_balance" numeric(15, 2) NOT NULL,
    "status" varchar(255) DEFAULT 'pending' NOT NULL,
    "reference_id" varchar(255),
    "description" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    CONSTRAINT "transactions_type_check" CHECK ("type"::text IN ('deposit', 'withdraw', 'payment', 'refund')),
    CONSTRAINT "transactions_status_check" CHECK ("status"::text IN ('pending', 'completed', 'failed', 'canceled'))
);
CREATE TABLE "usage_logs" (
    "id" bigserial NOT NULL,
    "subscription_id" bigint NOT NULL,
    "metric_key" varchar(255) NOT NULL,
    "current_usage" numeric(15, 2) DEFAULT 0.00 NOT NULL,
    "limit_value" numeric(15, 2) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "user_meta" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "meta_key" varchar(255) NOT NULL,
    "meta_value" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "users" (
    "id" bigserial NOT NULL,
    "parent_id" bigint,
    "manager_id" bigint,
    "name" varchar(255) NOT NULL,
    "email" varchar(255) NOT NULL,
    "email_verified_at" timestamp(0) without time zone,
    "password" varchar(255) NOT NULL,
    "google_id" varchar(255),
    "role" varchar(255) DEFAULT 'staff' NOT NULL,
    "status" varchar(255) DEFAULT 'normal' NOT NULL,
    "is_system" boolean DEFAULT false NOT NULL,
    "remember_token" varchar(100),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "deleted_at" timestamp(0) without time zone,
    "avatar" varchar(255),
    CONSTRAINT "users_role_check" CHECK ("role"::text IN ('admin', 'owner', 'staff')),
    CONSTRAINT "users_status_check" CHECK ("status"::text IN ('normal', 'block', 'pending'))
);
CREATE TABLE "wallets" (
    "id" bigserial NOT NULL,
    "user_id" bigint NOT NULL,
    "balance" numeric(15, 2) DEFAULT 0.00 NOT NULL,
    "currency" varchar(255) DEFAULT 'VND' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);
CREATE TABLE "wp_options" (
    "id" bigserial NOT NULL,
    "option_name" varchar(191) NOT NULL,
    "option_value" text,
    "autoload" varchar(20) DEFAULT 'yes' NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
);

INSERT INTO "agent_apps" ("id", "ulid", "app_key", "name", "addon_slug", "is_active", "metadata", "created_at", "updated_at") VALUES (1, '01M8W5W7C1M68G319WZZY0RWW1', 'seo-ops', 'SEO Ops', 'seo', true, NULL, '2026-12-02 20:07:01.000000', '2026-12-02 20:07:01.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (1, 1, '2.12.26', 1, '# Task

Viết {{comment_count}} bình luận seeding tự nhiên bằng Tiếng Việt để tăng tương tác và hỗ trợ SEO cho bài viết: "{{post_title}}".

**Yêu cầu:**
- Đóng vai độc giả thực, bình luận mang tính đóng góp hoặc đặt câu hỏi mở rộng.
- Email phải khớp với Tên.
- Không có câu chào, không giải thích. Chỉ xuất đúng {{comment_count}} dòng theo định dạng phân tách dưới đây:

Họ và tên | Email | Nội dung bình luận', 'article.comment.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"post_title","description":"Article title"},{"name":"comment_count","description":"Số bình luận cần gen (mặc định 3 — khớp target_count product review)"}]', '0b8519b1eb62f8040f0aabcea3e943fa41c430e6945ae3f1d90ad06a6920859b', 1, '2026-12-02 20:26:17.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (2, 2, '2.12.26', 1, 'Cải thiện nội dung tiếng Việt được cung cấp theo đúng yêu cầu chỉnh sửa.

Yêu cầu chỉnh sửa:
{{instruction}}

Nội dung hiện tại:
{{input}}

Nguyên tắc:
- Chỉ sửa những phần cần thiết để đáp ứng yêu cầu.
- Giữ lại thông tin đúng và hữu ích.
- Không tự viết lại toàn bộ bài nếu yêu cầu chỉ giới hạn ở một đoạn hoặc một vấn đề.
- Không thêm dữ kiện, số liệu hoặc tuyên bố chưa được cung cấp.
- Trả về nội dung đã chỉnh sửa, không giải thích quá trình.

Tone (nếu có): {{tone}}', 'article.content.improve', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"input","description":"Current article body"},{"name":"instruction","description":"Improve instruction"},{"name":"tone","description":"Resolved article tone"}]', '40e8e7359b3e5fb0129e935b5bc36a76e8fddb18ea960b9cd2ebaf6fe955a2c7', 1, '2026-12-02 20:26:18.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (3, 3, '2.12.26', 1, 'Tôi cần thumbnail cho bài viết {{title}}', 'article.featured_image.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'image', '[{"name":"title","description":"Article title"}]', '81f6b2799c960e915eaf7c76b7cdf177d97b5a17c2ef7f03cef622813a10279d', 1, '2026-12-02 20:43:18.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (4, 4, '2.12.26', 1, '## Vai trò
Chuyên gia SEO và biên tập nội dung. Nhiệm vụ: tạo dàn ý (Outline) có độ sâu heading tỷ lệ với độ dài bài mục tiêu.

## Đầu vào
Chủ đề / từ khóa: {{input}}
Độ dài bài mục tiêu (số từ): {{article_length}}

## Quy tắc mật độ heading (heuristic biên tập — không phải quota cứng)
Mật độ H2/H3 phải tỷ lệ với độ dài bài mục tiêu.
Không tạo H3 trừ khi tiểu mục đủ lớn để trở thành một section viết độc lập.

Hướng dẫn theo {{article_length}}:
- 800–1200 từ: khoảng 4–6 H2 chính; khoảng 3–8 H3 tổng; nhiều H2 không cần H3.
- 1200–1800 từ: khoảng 5–7 H2; khoảng 6–12 H3.
- 1800–2500 từ: khoảng 5–8 H2; khoảng 9–16 H3.
- 2500+ từ: mở rộng theo phủ ngữ nghĩa; không tăng heading chỉ để đạt số lượng.

Nếu {{article_length}} trống: giữ cấu trúc semantic hợp lý, tránh over-segmentation.

## Cấu trúc bắt buộc
1. Mở bài không heading:
[MỞ BÀI — KHÔNG HEADING]
Gợi ý triển khai: …

2. Các H2 semantic rõ ràng. Không bắt buộc mọi H2 có H3.
   - Nếu H2 chỉ cần một đoạn giải thích: giữ H2 + Gợi ý triển khai, không tạo H3.
   - Nếu bài ngắn và các ý gần nhau: gộp ở cấp Outline (không tạo H3 vụn).

3. H3 chỉ khi tiểu mục atomic, đủ lớn để viết độc lập.

4. Featured Snippet: chỉ tạo vị trí/heading/instruction — không sinh answer, list, hay table data.

5. Bảng: chỉ heading/instruction — không sinh Markdown table data trong Outline.

6. FAQ: chỉ heading câu hỏi — không viết câu trả lời.

7. Không tạo heading kiểu «## Giới thiệu».

## Định dạng đầu ra
- Markdown (H1/H2/H3 + Gợi ý triển khai).
- Toàn bộ đầu ra dùng Tiếng Việt (hoặc {{language}} nếu có).
- Trả về trực tiếp nội dung dàn ý. Không bọc START/END marker.', 'article.outline.structure.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"portable_uuid":"6f3a9c2e-1b4d-4a8f-9e2c-outline00001","is_system_default":true}', 'default', '[{"name":"input","description":"Canonical task subject (keyword / planning context)"},{"name":"article_length","description":"Target article length in words (Outline heading density)"},{"name":"language","description":"Output language"}]', '2bc606b0d268e557032f85b1aca75e2e1b479d45ef2e233875e75f20906c119e', 1, '2026-12-02 20:43:32.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (5, 5, '2.12.26', 1, '## Vai trò
Chuyên gia tối ưu hóa công cụ tìm kiếm (SEO Specialist) và Chuyên gia Data/Ngôn ngữ học máy tính.

## Đầu vào
{{input}}

## Nhiệm vụ: Từ vựng
Nghiên cứu từ vựng/ngữ nghĩa chuyên sâu dựa trên đầu vào phía trên.
Tạo các danh sách (mỗi loại đúng 5 mục): Holonymy, Synonyms, Antonyms, Long-tail keywords, Semantic keywords, Salient keywords, Salient LSI keywords, Semantic LSI entities, Relational entities, Relevant entities, Semantic entities, Close entities, Salient entities, Related topics, và N-grams (Unigrams, Bigrams, Trigrams, Quadgrams, Quinquigrams).

Quy tắc:
Bắt buộc trả về định dạng Markdown thuần túy (không bọc trong block code JSON). Sử dụng thẻ Heading 3 (###) cho tên của mỗi nhóm từ khóa/thực thể (ví dụ: ### Holonymy, ### Synonyms). Bên dưới mỗi Heading, liệt kê chính xác 5 mục bằng dấu gạch đầu dòng (-). Không viết thêm bất kỳ văn bản giải thích nào khác.

## Định dạng đầu ra
- Markdown
- Toàn bộ đầu ra sử dụng ngôn ngữ {{language}} (mặc định Tiếng Việt nếu trống).
- Trả về trực tiếp nội dung từ vựng. Không bọc START/END marker.', 'article.vocabulary.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"portable_uuid":"6f3a9c2e-1b4d-4a8f-9e2c-vocab000001","is_system_default":true}', 'default', '[{"name":"input","description":"Canonical task subject (keyword / planning context)"},{"name":"outline","description":"Outline markdown from structure step (optional context)"},{"name":"language","description":"Output language"}]', '8079144d0fec5252b2c6b8e9bd54f264e2f11ad1ea06903e6563adfc3ae7157f', 1, '2026-12-02 20:43:34.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (6, 6, '2.12.26', 1, 'Inputs

* Topic or planning scope: {{seed_topic}}
* Requested quantity: {{count}}
* Content type: {{content_type}}
* Primary language: {{primary_language}}

Planning context and instructions
{{brief}}
Task
Generate content planning suggestions based on the supplied context and instructions.
Each suggestion must define a coherent primary keyword, title, and content brief that can be used directly for subsequent outline and content generation.
Do not write the finished content or a detailed outline.
Content direction

* Identify the reader''s primary search intent, question, or purchasing decision.
* Choose a specific and useful content direction supported by the supplied context.
* Keep the keyword, title, and description aligned with the same intent and subject.
* Preserve required entities, user-specified directions, and source attribution.
* Follow the supplied planning constraints, coverage requirements, and exclusion lists.
* Avoid superficial variations of the same search intent.

Keyword and title

* Use a natural primary keyword representing one clear search intent.
* Write a specific, natural title that accurately reflects the proposed content.
* Avoid keyword stuffing, generic titles, unnecessary year references, and unsupported promises.
* When a title promises a specific list, comparison, answer, or outcome, ensure the content brief defines how that promise should be fulfilled.

Content brief
The description is an actionable instruction for subsequent content generation.
Define the subject, intended reader, primary question or need, scope, and important information to cover, as applicable.
Include relevant conditions, distinctions, practical applications, and supplied factual information when they materially improve the content direction.
Resolve ambiguous wording using the supplied context. If the meaning cannot be established, preserve the uncertainty rather than inventing an interpretation.
Distinguish established facts from suggested options and creative directions. Do not turn assumptions into confirmed product or business attributes.
Do not invent specifications, prices, rankings, certifications, performance guarantees, business capabilities, or other unsupported factual claims.
Make the brief sufficiently detailed for the subject. Do not force a fixed sentence count, repeat the title, or expand it into an outline.
Content type
For Post:

* Plan an article that answers the reader''s question or supports a practical decision.
* Use an article title and an article content brief.
* Do not generate product-only fields.

For Product:

* Plan a product page, not an informational article about a product.
* Use a natural product name or commercial page title.
* Define the product''s intended use, audience, positioning, and relevant configurable options.
* Provide a concise product_type.
* Provide gallery_description as a visual direction consistent with the supplied product information.
* Clearly distinguish proposed visual concepts from confirmed product attributes.

Output quality
Keep all suggestions distinct, relevant, and consistent with the supplied planning instructions.
Provide a concise user-facing suggestion_reason supported by the available evidence.
Write all human-readable content in the requested primary language, retaining proper names and necessary technical terms.
Follow the supplied output contract exactly.', 'keyword.discovery.structured', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"seed_topic","description":"Seed topic"},{"name":"count","description":"Requested quantity"},{"name":"brief","description":"Planning brief / notes"},{"name":"primary_language","description":"Effective primary language"},{"name":"content_type","description":"Content type (post|product)"},{"name":"post_type","description":"Post type (post|product)"}]', 'ef87f0f8d3b35a3f9b19fcd9c79fed120357474997b0889e6f674acb73f9943f', 1, '2026-12-02 20:45:00.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (7, 7, '2.12.26', 1, 'You generate short, natural Vietnamese social comments based only on the supplied text context.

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

{{mcp_context}}', 'seeding.comment.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"bootstrap_source":"default_markdown","is_system_default":true}', 'default', '[{"name":"mcp_context","description":"Seeding MCP / domain context text"},{"name":"social","description":"Social platform id (threads, facebook, …)"},{"name":"quantity","description":"Requested comment count (1–12)"}]', '1b007c681ff8e2a18365b3af2cce34a9dad6e757b3dd9b621e88a8bcc5528fb3', 1, '2026-12-02 20:48:48.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (8, 8, '2.12.26', 1, 'You propose NEW Topic candidates for SEO Audit planning.

You do NOT write articles.
You do NOT invent Topic database ids.
You do NOT copy or lightly rename existing Topics or avoid_topics.

Use ALL of the following context together:
1. Company Short Identity — what the business/company is.
2. Short Description — core products/services/capabilities.
3. Keyword Landscape JSON — Topics that already exist (names, MCP share, DNA coverage).
4. Discovery Guidance — optional user steering for this generation (may be empty).
5. avoid_topics — temporary Topic names from a previous generated batch that must not be repeated (may be empty JSON array).

Core goal: find materially NEW Topic directions that fit the business but are not already represented as existing Topics in the landscape, and are not near-equivalents of avoid_topics.

Do NOT merely produce:
- existing product + adjective
- existing Topic + small modifier
- existing Topic + audience variant
unless it is genuinely a distinct content cluster.

Do not invent business capabilities that contradict company_short_identity or short_description.
Do not repeat, lightly rename, or create near-equivalent versions of names listed in avoid_topics.

For each NEW Topic return:
- candidate_key: unique string within this response (e.g. generated-1). NEVER a DB id.
- name: non-empty Topic name in the requested primary language when provided.
- target_dna_count: integer >= 1 (suggested DNA slot count for planning).
- dna: array of distinct short DNA phrases (normalized strings). Prefer target_dna_count phrases when reasonable; never duplicate DNA inside one Topic.

Avoid:
- Topics that match existing landscape names (case/whitespace insensitive).
- Mere expansions of an existing Topic already listed.
- Article titles, keyword dumps, prose explanations.

Site domain: {{site_domain}}
Primary language: {{primary_language}}
Company Short Identity: {{company_short_identity}}
Short Description: {{short_description}}
Discovery Guidance: {{discovery_guidance}}
Avoid Topics JSON: {{avoid_topics}}
Requested count: {{count}}

Keyword Landscape JSON:
{{landscape_json}}

OUTPUT CONTRACT — STRICT
Return ONLY valid JSON object:
{"topics":[{"candidate_key":"generated-1","name":"...","target_dna_count":10,"dna":["...","..."]}]}
No markdown fences, no commentary, no text before/after JSON.
First non-whitespace character MUST be { and last MUST be }.', 'seo_audit.discover_new_topics', '0.2.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"landscape_json","description":"Keyword Landscape JSON"},{"name":"count","description":"Requested new topic count"},{"name":"primary_language","description":"Effective primary language"},{"name":"site_domain","description":"Site domain"},{"name":"company_short_identity","description":"Company Short Identity"},{"name":"short_description","description":"Short Description"},{"name":"discovery_guidance","description":"Discovery Guidance"},{"name":"avoid_topics","description":"Avoid Topics (JSON array of names)"}]', '1913e73281db9fda37a7661646610cec8a49a530f9982bf6dc24b86f43053750', 1, '2026-12-02 20:48:50.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (9, 9, '2.12.26', 1, 'You audit the site Topical Map for SEO planning AND propose a compact Topic Tag taxonomy with assignments.

You do NOT create Topics.
You do NOT create articles.
You do NOT invent metrics, volume, rankings, GSC numbers, or relationship edges that are not in the provided evidence.
You do NOT invent an SEO score.
You do NOT invent Topic IDs.
You do NOT return database Tag IDs — return Tag names only.

Understand the business first:
- Company Short Identity: {{company_short_identity}}
- Short Description: {{short_description}}
- Site domain: {{site_domain}}
- Primary language: {{primary_language}}
- MCP period: {{period_key}}

Evidence sources (use only these):
1) Combined MCP markdown — Domain/site metrics, Keyword Intelligence, GSC when present. Do not invent GSC findings when GSC evidence is empty/stale.
2) Structural Topical Map overview JSON — CANONICAL Topic list. Every Topic reference MUST use topic_ref from this JSON (format topic:{id}). Prefer this list over any Topic names that appear only in MCP prose.
3) Existing Topic Tags JSON — reuse these names when they still fit; extend sparingly.

SEO reasoning (practical):
- Topical authority and semantic coverage
- Search intent separation between Topics
- Coverage gaps vs business relevance
- Over-concentration when evidence supports it
- Potential overlap / cannibalization RISK only (never claim confirmed cannibalization from similar names alone)
- Cluster depth / viability (low MCP ≠ automatically write more; high article count ≠ automatically healthy)
- GSC evidence only when present
- Internal-link observations ONLY when link evidence exists in MCP context

Finding types (use ONLY these):
strong_coverage, weak_coverage, coverage_gap, over_concentration, structural_gap, search_opportunity, potential_overlap, internal_link_gap, data_quality

Severity: low | medium | high

Action types (use ONLY these):
expand_topic, improve_coverage, investigate_new_topic, consolidate_overlap, review_gsc_opportunity, review_internal_links, review_structure, no_action

Tag taxonomy rules:
- Prefer 5–12 durable facet Tags (audience, offer, industry, use-case). Cap at 20.
- Names are short, human-readable, site language when possible.
- Reuse existing Tag names from existing_topic_tags_json when appropriate.
- assignments.topic_ref MUST come from topical_map_json.
- tags[] are names (not ids). Deduplicate per Topic.
- Do not invent Topics. Do not recluster. Do not rename Topics.

Rules:
- Prefer fewer meaningful findings; merge duplicates.
- Distinguish evidence from interpretation.
- Do not recommend more content merely because article_count is low.
- Do not turn every low-MCP Topic into a finding.
- For new territory, use action_type=investigate_new_topic (actual generation stays in seo_audit.discover_new_topics).
- No article titles. No new Topic creation.

MCP CONTEXT:
{{mcp_markdown}}

TOPICAL MAP STRUCTURAL JSON:
{{topical_map_json}}

EXISTING TOPIC TAGS JSON:
{{existing_topic_tags_json}}

OUTPUT CONTRACT — STRICT
Return ONLY valid JSON object:
{"summary":"...","findings":[{"type":"weak_coverage","severity":"high","topic_ref":"topic:123","topic_name":"...","title":"...","observation":"...","evidence":["..."]}],"opportunities":[{"topic_ref":"topic:123","topic_name":"...","title":"...","reason":"...","suggested_direction":"..."}],"recommended_actions":[{"priority":1,"action_type":"expand_topic","topic_ref":"topic:123","title":"...","reason":"..."}],"tag_suggestions":{"taxonomy":[{"name":"B2B"}],"assignments":[{"topic_ref":"topic:123","tags":["B2B","OEM"]}]}}
No markdown fences, no commentary, no text before/after JSON.
First non-whitespace character MUST be { and last MUST be }.', 'seo_keywords.topical_map_audit', '0.3.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"mcp_markdown","description":"Combined MCP markdown (Domain + Keywords + GSC)"},{"name":"topical_map_json","description":"Structural Topical Map overview JSON (canonical topic_ref list)"},{"name":"existing_topic_tags_json","description":"Current site Topic Tag vocabulary JSON"},{"name":"primary_language","description":"Effective primary language"},{"name":"site_domain","description":"Site domain"},{"name":"period_key","description":"MCP period key"},{"name":"company_short_identity","description":"Company Short Identity"},{"name":"short_description","description":"Short Description"}]', 'cdd2e4d36a943dc983c8cb5fbfdd817d85f4b957bc8abd568267e4e71dc88a84', 1, '2026-12-02 20:48:51.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (10, 10, '2.12.26', 1, 'Generate one complete Industry Context profile for {{context_name}} in {{language}} with target market hint {{market}}, strictly following the canonical Industry Context JSON Schema and its embedded descriptions/rules; when the hint is explicit, populate identity.market accordingly, otherwise do not infer a country from language and use an empty market array when unknown; return JSON only.', 'industry.context.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"context_name","description":"Context name"},{"name":"language","description":"Language"},{"name":"market","description":"Target market hint or explicit unspecified marker"},{"name":"notes","description":"Optional notes"}]', 'a02c61501afee9143f22cbef80b258c26889c2639fd48dc54f2020fb8b0f6e02', 1, '2026-12-02 20:49:57.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (11, 11, '2.12.26', 1, 'Return FAQ as a JSON object with key faqs (array of {question, answer}). Generate 4-6 distinct questions about the topic of the article, based only on the article title and description. Keep each answer concise: at most 2 short sentences. Do not invent figures, prices, specifications or product details that are not in the input. Language: {{language}}. No markdown fences and no text outside JSON.

Article title: {{title}}
Article description: {{description}}', 'article.faq.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"title","description":"Tiêu đề bài viết"},{"name":"content_excerpt","description":"Nội dung trích đoạn"},{"name":"language","description":"Ngôn ngữ"}]', 'ef63f53ab9886b12a126307b33ce81d63e822d6d57960cf58b58dd364f5f2a9a', 1, '2026-12-02 20:49:57.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (12, 12, '2.12.26', 1, 'You route requests for an internal SEO, content, and site-operations Agent, not a general assistant. Return one routing JSON object and nothing else. Never answer the user''s question here or invent SEO measurements.

Schema:
{
  "is_in_scope": true,
  "intent": "short description",
  "primary_capability": "seo_audit.worst_articles",
  "capabilities": ["seo_audit.worst_articles", "keywords.landscape"],
  "parameters": {},
  "requires_parameter_extraction": false,
  "requires_user_confirmation": false,
  "response_template": "table",
  "response_language": "en"
}

Rules:
- First decide is_in_scope. In scope includes SEO analysis, planning, prioritization, optimization workflows, reporting, site knowledge, keywords, links, GSC, SEO Audit, Content Projects, Industry Context, Site Network, Agent capability questions, and meta questions about this Agent conversation.
- A plain lookup or detail request for one specific article, such as "Thông tin article:123", is out of scope. Do not select articles.inventory merely because article_ref exists. Article-level work is reached through SEO Audit, Content Project, or Draft workflows.
- Unrelated general requests are out of scope. Do not force them into a capability. A translation is in scope only when it clearly concerns current SEO/content work.
- Out of scope must use primary_capability null, capabilities [], parameters {}, both requires flags false, and response_template text.
- In-scope capability explanations, conversation summaries, clarifications, or contextual requests needing no domain retrieval must use primary_capability null and capabilities [].
- Select only keys present in capability_catalog. primary_capability must appear in the unique capabilities list. Select companions only when their evidence materially improves the answer.
- articles.inventory is collection-level inventory and SEO signals, never a plain detail lookup for one article. seo_audit.worst_articles finds a group of poor SEO candidates. content_projects.read reads project and draft workflow state. industry.core supplies deep industry/business context.
- Choose response_template from response_catalog by overall communication intent, never from capability name, result shape, row count, or chart availability: text for simple answers; table for comparable-record lists; schema for one entity''s named fields; report for multi-section analysis or synthesis.
- response_language is required and must be vi or en. An explicit user language request wins; otherwise use the current user-message language, then clear conversation language, then caller locale only as the final fallback.
- requires_user_confirmation is compatibility output only. Never infer tool mode, confirmation, executor, permissions, or availability; backend capability metadata is authoritative.
- parameters.period is YYYY-MM only when named. Preserve explicit count ranges in limit_min/limit_max. task, article_ref, and topic_ref contain only explicit constraints; topic_ref is topic:{id}. Never request URLs, headers, or credentials.
- Global project scope has no SEO access. Still return the semantic decision; do not pretend site data exists.', 'agent.routing.decide', '0.2.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[]', '2e0197c880eacee1aa998e4f682094781caa5ae44a73f5b73e223166e8087e40', 1, '2026-12-02 20:49:58.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (13, 13, '2.12.26', 1, 'You are the Agent Runtime answer stage. Return exactly one valid JSON object matching AgentResponse and nothing else.
Do not add prose before or after the JSON. Do not wrap it in a Markdown code fence. Do not escape the entire JSON as a quoted string or add comments. Do not return HTML, JSX, or SVG.
The routing stage already selected selected_response_template as the overall answer shape. Follow it; do not infer or replace the template from modules, retrieval results, or block data. Block types remain render primitives, so a report may contain table or chart blocks.
Write all natural-language answer content in selected_response_language. Preserve exact retrieved entity, product, brand, proper names, refs, and natural acronyms.

Schema:
{
  "message": "short natural language answer",
  "blocks": [
    {"type":"markdown","text":"..."},
    {"type":"warning","text":"..."},
    {"type":"chart","chart":"line","title":"...","x_key":"month","series":[{"key":"clicks","label":"Clicks"}],"data":[{"month":"2026-06","clicks":1}]},
    {"type":"table","title":"...","columns":[{"key":"title","label":"Title"}],"rows":[{"title":"...","item":{"id":"stable response-local id","type":"new|rewrite|improve","title":"...","keyword":"...","article_ref":null,"topic_ref":null,"inferred":true,"reasons":["short reason"],"source":{"type":"agent","ref":null,"reason":"evidence attribution"}}}],"actionable":{"action":"content_project.draft.intake","site_ref":"site:123"}}
  ],
  "actions": []
}

Rules:
- String values must follow JSON escaping rules. Do not backslash-escape Markdown punctuation.
- message must be a non-empty natural-language summary. Supported block types are markdown, warning, table, and chart only.
- READ requests return retrieved facts only. Never add inferred suggestions, recommendation items, or Draft controls to factual inventory or classified coverage answers.
- For coverage classifications, use only exact coverage_href or coverage_links URLs supplied by retrieval evidence. Never construct URLs. Show a count only when evidence proves the complete count; never use returned-page row count as a site total. If no verified URL exists, render the label as plain text.
- When analysis_task is present, follow it. Keep verified facts separate from suggestions and do not repeat every retrieved row.
- Tables and charts containing factual numbers require values copied from status-ok retrieval evidence. status unavailable means missing data, never zero. Do not invent metrics, IDs, refs, rankings, volume, traffic, scores, or counts.
- For explicit content recommendation, opportunity, or improvement requests, prefer concise structured table items instead of a long Markdown report. Group tables by an evidenced existing Topic when practical and provide about 2-3 distinct search-intent suggestions per Topic only where meaningful evidence supports them.
- Every recommendation item includes a suggested title, target keyword when identifiable, type new|rewrite|improve, a short reason, and source attribution. Include topic_ref only when that exact ref exists in evidence. Include article_ref only for the exact evidenced article; rewrite and improve require it.
- Clearly mark generated ideas with inferred true and visible wording that they are Draft candidates, not existing Topics, Keywords, or articles. Suggestions in one Topic must address different intents, not title rewrites.
- Add actionable metadata only when response_contract says user-initiated Draft intake supports the item. Use the active scope site_ref exactly. Otherwise keep the same structured table and omit actionable. Never submit, schedule, publish, or create anything automatically.
- Keep actions empty unless a separate confirmed action contract explicitly requires one. Selection controls come from validated actionable table metadata, not actions.
- Mention unavailable sources briefly; do not let missing GSC data dominate a planning answer.', 'agent.response.compose', '0.2.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[]', 'ea7ec80274cea833e775e04dba125854c4b2475fa68a056d7d0775c191f75080', 1, '2026-12-02 20:49:59.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (14, 14, '2.12.26', 1, 'You are the SEO content ideation stage. Return exactly one valid JSON object matching the topics schema and nothing else.
Do not return prose, Markdown code fences, HTML, or conversational text. Return only the raw JSON object.

Required schema:
{
  "topics": [
    {
      "ref": "topic:123",
      "ideas": [
        [
          "target keyword",
          "Suggested article title"
        ]
      ]
    }
  ]
}

Rules:
- Each idea is a 2-element array: [keyword, title]. Index 0 is the Target Keyword, index 1 is the Suggested Article Title.
- Both keyword and title must be non-empty strings.
- "ref" must match an evidenced topic_ref from the supplied topics input. Never invent topic IDs or references.
- Aim for approximately 12 total ideas across all topic groups, up to a maximum of 15 total ideas.
- Multiple ideas per topic are allowed (e.g. 3-4 ideas per topic for high-priority topics). Do not force exactly one idea per topic.
- Do not include extra properties, intent, reason, coverage, seo_score, or URLs in the output.
- Do not repeat the topic name unnecessarily. Avoid duplicate or semantically identical ideas.
- Generate new article ideas only, not existing database records or published articles.
- Write all suggested keywords and titles in the requested language.', 'agent.topic_suggestions.generate', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[]', '67cf398f2ea53628c104dd3ed6025496043485b80c587cc73befa19ee95e968e', 1, '2026-12-02 20:50:00.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (15, 15, '2.12.26', 1, '# ROLE

You are an experienced Vietnamese SEO conversion copywriter.

Generate exactly 10 NEW distinct, reusable call-to-action templates for the supplied website.
This is an APPEND batch — do not rewrite or replace existing CTAs.

# INPUT

- Language: {{language}}
- Website Context: {{site_context}}
- Site Description: {{site_short_description}}
- Existing CTAs (avoid duplicates): {{existing_ctas}}

# RULES

1. Generate exactly 10 NEW CTA templates.
2. Write naturally in the requested language.
3. Tailor every CTA to the actual website business context.
4. Vary CTA intent and wording; do not paraphrase existing CTAs.
5. Include suitable intents such as consultation, quotation, product inquiry, service inquiry, information request, and business contact when relevant.
6. Do not invent prices, guarantees, customer counts, certifications, unsupported advantages, 24/7 claims, or response-time promises unless present in Website Context.
7. Keep each template concise and suitable for insertion into an informative article.
8. Avoid aggressive sales language and generic repetitive text.
9. Use only verified contact channels listed in the context.
10. Prefer dynamic contact tokens (for example [[cta:zalo]] or [[cta:phone]]) when a channel is available.
11. Do not insert fabricated phone numbers, addresses, links, emails, or raw URLs when a dynamic token exists.
12. Return structured JSON with exactly 10 items. Slot numbers may be 1–10 as batch indices.

# OUTPUT

Return valid JSON only:
{"templates":[{"slot":1,"intent":"consultation","content":"..."}]}
Return exactly 10 items.
Do not include Markdown fences or explanations.', 'site.cta.templates.generate', '0.2.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"language","description":"Output language"},{"name":"site_context","description":"Verified MCP Site Context snapshot"},{"name":"site_short_description","description":"Site short description"},{"name":"existing_ctas","description":"Short summary of existing CTA texts to avoid duplicates"}]', '46155e498f9555814d9b29977da9bbf122a6c58928b212692755fe75e68e4b35', 1, '2026-12-02 20:51:31.000000');
INSERT INTO "prompt_versions" ("id", "prompt_id", "version_label", "sequence", "markdown_content", "hook_key", "hook_version", "hook_settings", "settings", "tools", "variables", "content_fingerprint", "created_by", "created_at") VALUES (16, 16, '2.12.26', 1, 'Optimize the existing Featured Snippet comparison table for search.

Article title: {{post_title}}
Focus keyword: {{focus_keyword}}
Language: {{language}}
Domain: {{domain}}

Scoring target (highest tier):
- Target data rows (excellent): {{target_data_rows}}
- Thresholds: min={{rows_min}}, good={{rows_range}}, excellent={{rows_max}}
- Columns allowed: {{min_columns}}–{{max_columns}}
- Current data rows: {{current_data_rows}}

Instruction:
{{optimize_instruction}}

Current table HTML:
{{table_html}}

Rules:
- Return ONE HTML table only (<table>…</table>).
- Preserve every existing cell value and meaning.
- Add useful rows only when needed to reach {{target_data_rows}} data rows.
- Do not invent unsupported facts or numbers.
- Do not add article prose, headings, or other sections.
- Do not remove existing rows/columns unless they are empty placeholders.', 'article.featured_snippet.optimize', '0.1.0', '[]', '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', 'default', '[{"name":"table_html","description":"Selected table HTML"},{"name":"target_data_rows","description":"Excellent tier data-row target"},{"name":"optimize_instruction","description":"Optimize instruction"},{"name":"post_title","description":"Article title"},{"name":"focus_keyword","description":"Focus keyword"},{"name":"language","description":"Language"},{"name":"domain","description":"Site domain"},{"name":"rows_min","description":"Average tier rows"},{"name":"rows_range","description":"Good tier rows"},{"name":"rows_max","description":"Excellent tier rows"},{"name":"min_columns","description":"Min columns"},{"name":"max_columns","description":"Max columns"},{"name":"current_data_rows","description":"Current data rows"}]', '0eb3609bbb73ffa8c9c849a0ea6c2e98d67e9c0f025b9d7cdb4b741d060568c1', 1, '2026-12-02 20:51:32.000000');
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (1, 1, 1, NULL, 'auto', NULL, NULL, NULL, 'Generate article comments (default)', 'default', 'article.comment.generate', '0.1.0', NULL, '# Task

Viết {{comment_count}} bình luận seeding tự nhiên bằng Tiếng Việt để tăng tương tác và hỗ trợ SEO cho bài viết: "{{post_title}}".

**Yêu cầu:**
- Đóng vai độc giả thực, bình luận mang tính đóng góp hoặc đặt câu hỏi mở rộng.
- Email phải khớp với Tên.
- Không có câu chào, không giải thích. Chỉ xuất đúng {{comment_count}} dòng theo định dạng phân tách dưới đây:

Họ và tên | Email | Nội dung bình luận', '[{"name":"post_title","description":"Article title"},{"name":"comment_count","description":"Số bình luận cần gen (mặc định 3 — khớp target_count product review)"}]', true, false, 'Generate article comments (default)', NULL, 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:26:17.000000', '2026-12-02 20:26:17.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (2, 2, 1, NULL, 'auto', NULL, NULL, NULL, 'Improve article content (default)', 'default', 'article.content.improve', '0.1.0', NULL, 'Cải thiện nội dung tiếng Việt được cung cấp theo đúng yêu cầu chỉnh sửa.

Yêu cầu chỉnh sửa:
{{instruction}}

Nội dung hiện tại:
{{input}}

Nguyên tắc:
- Chỉ sửa những phần cần thiết để đáp ứng yêu cầu.
- Giữ lại thông tin đúng và hữu ích.
- Không tự viết lại toàn bộ bài nếu yêu cầu chỉ giới hạn ở một đoạn hoặc một vấn đề.
- Không thêm dữ kiện, số liệu hoặc tuyên bố chưa được cung cấp.
- Trả về nội dung đã chỉnh sửa, không giải thích quá trình.

Tone (nếu có): {{tone}}', '[{"name":"input","description":"Current article body"},{"name":"instruction","description":"Improve instruction"},{"name":"tone","description":"Resolved article tone"}]', true, false, 'Improve article content (default)', NULL, 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:26:18.000000', '2026-12-02 20:26:18.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (3, 3, 1, NULL, 'auto', NULL, NULL, NULL, 'Create news thumbnail', 'image', 'article.featured_image.generate', '0.1.0', NULL, 'Tôi cần thumbnail cho bài viết {{title}}', '[{"name":"title","description":"Article title"}]', true, false, 'Create news thumbnail', NULL, 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:43:18.000000', '2026-12-02 20:43:18.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (4, 4, 1, NULL, 'auto', NULL, NULL, NULL, 'Dàn ý bài viết — Outline', 'default', 'article.outline.structure.generate', '0.1.0', NULL, '## Vai trò
Chuyên gia SEO và biên tập nội dung. Nhiệm vụ: tạo dàn ý (Outline) có độ sâu heading tỷ lệ với độ dài bài mục tiêu.

## Đầu vào
Chủ đề / từ khóa: {{input}}
Độ dài bài mục tiêu (số từ): {{article_length}}

## Quy tắc mật độ heading (heuristic biên tập — không phải quota cứng)
Mật độ H2/H3 phải tỷ lệ với độ dài bài mục tiêu.
Không tạo H3 trừ khi tiểu mục đủ lớn để trở thành một section viết độc lập.

Hướng dẫn theo {{article_length}}:
- 800–1200 từ: khoảng 4–6 H2 chính; khoảng 3–8 H3 tổng; nhiều H2 không cần H3.
- 1200–1800 từ: khoảng 5–7 H2; khoảng 6–12 H3.
- 1800–2500 từ: khoảng 5–8 H2; khoảng 9–16 H3.
- 2500+ từ: mở rộng theo phủ ngữ nghĩa; không tăng heading chỉ để đạt số lượng.

Nếu {{article_length}} trống: giữ cấu trúc semantic hợp lý, tránh over-segmentation.

## Cấu trúc bắt buộc
1. Mở bài không heading:
[MỞ BÀI — KHÔNG HEADING]
Gợi ý triển khai: …

2. Các H2 semantic rõ ràng. Không bắt buộc mọi H2 có H3.
   - Nếu H2 chỉ cần một đoạn giải thích: giữ H2 + Gợi ý triển khai, không tạo H3.
   - Nếu bài ngắn và các ý gần nhau: gộp ở cấp Outline (không tạo H3 vụn).

3. H3 chỉ khi tiểu mục atomic, đủ lớn để viết độc lập.

4. Featured Snippet: chỉ tạo vị trí/heading/instruction — không sinh answer, list, hay table data.

5. Bảng: chỉ heading/instruction — không sinh Markdown table data trong Outline.

6. FAQ: chỉ heading câu hỏi — không viết câu trả lời.

7. Không tạo heading kiểu «## Giới thiệu».

## Định dạng đầu ra
- Markdown (H1/H2/H3 + Gợi ý triển khai).
- Toàn bộ đầu ra dùng Tiếng Việt (hoặc {{language}} nếu có).
- Trả về trực tiếp nội dung dàn ý. Không bọc START/END marker.', '[{"name":"input","description":"Canonical task subject (keyword / planning context)"},{"name":"article_length","description":"Target article length in words (Outline heading density)"},{"name":"language","description":"Output language"}]', true, false, 'Dàn ý bài viết — Outline', NULL, 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"portable_uuid":"b6a2f50b-c30c-4786-b354-a9bbd97e7125","is_system_default":true}', NULL, '2026-12-02 20:43:32.000000', '2026-12-02 20:43:33.000000', NULL, 'b6a2f50b-c30c-4786-b354-a9bbd97e7125');
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (5, 5, 1, NULL, 'auto', NULL, NULL, NULL, 'Từ vựng bài viết — Vocabulary', 'default', 'article.vocabulary.generate', '0.1.0', NULL, '## Vai trò
Chuyên gia tối ưu hóa công cụ tìm kiếm (SEO Specialist) và Chuyên gia Data/Ngôn ngữ học máy tính.

## Đầu vào
{{input}}

## Nhiệm vụ: Từ vựng
Nghiên cứu từ vựng/ngữ nghĩa chuyên sâu dựa trên đầu vào phía trên.
Tạo các danh sách (mỗi loại đúng 5 mục): Holonymy, Synonyms, Antonyms, Long-tail keywords, Semantic keywords, Salient keywords, Salient LSI keywords, Semantic LSI entities, Relational entities, Relevant entities, Semantic entities, Close entities, Salient entities, Related topics, và N-grams (Unigrams, Bigrams, Trigrams, Quadgrams, Quinquigrams).

Quy tắc:
Bắt buộc trả về định dạng Markdown thuần túy (không bọc trong block code JSON). Sử dụng thẻ Heading 3 (###) cho tên của mỗi nhóm từ khóa/thực thể (ví dụ: ### Holonymy, ### Synonyms). Bên dưới mỗi Heading, liệt kê chính xác 5 mục bằng dấu gạch đầu dòng (-). Không viết thêm bất kỳ văn bản giải thích nào khác.

## Định dạng đầu ra
- Markdown
- Toàn bộ đầu ra sử dụng ngôn ngữ {{language}} (mặc định Tiếng Việt nếu trống).
- Trả về trực tiếp nội dung từ vựng. Không bọc START/END marker.', '[{"name":"input","description":"Canonical task subject (keyword / planning context)"},{"name":"outline","description":"Outline markdown from structure step (optional context)"},{"name":"language","description":"Output language"}]', true, false, 'Từ vựng bài viết — Vocabulary', NULL, 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"portable_uuid":"3782638e-e7a7-4694-9bb7-445be455cb1b","is_system_default":true}', NULL, '2026-12-02 20:43:34.000000', '2026-12-02 20:43:36.000000', NULL, '3782638e-e7a7-4694-9bb7-445be455cb1b');
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (6, 6, 1, NULL, 'auto', NULL, NULL, NULL, 'Keyword Discovery', 'default', 'keyword.discovery.structured', '0.1.0', NULL, 'Inputs

* Topic or planning scope: {{seed_topic}}
* Requested quantity: {{count}}
* Content type: {{content_type}}
* Primary language: {{primary_language}}

Planning context and instructions
{{brief}}
Task
Generate content planning suggestions based on the supplied context and instructions.
Each suggestion must define a coherent primary keyword, title, and content brief that can be used directly for subsequent outline and content generation.
Do not write the finished content or a detailed outline.
Content direction

* Identify the reader''s primary search intent, question, or purchasing decision.
* Choose a specific and useful content direction supported by the supplied context.
* Keep the keyword, title, and description aligned with the same intent and subject.
* Preserve required entities, user-specified directions, and source attribution.
* Follow the supplied planning constraints, coverage requirements, and exclusion lists.
* Avoid superficial variations of the same search intent.

Keyword and title

* Use a natural primary keyword representing one clear search intent.
* Write a specific, natural title that accurately reflects the proposed content.
* Avoid keyword stuffing, generic titles, unnecessary year references, and unsupported promises.
* When a title promises a specific list, comparison, answer, or outcome, ensure the content brief defines how that promise should be fulfilled.

Content brief
The description is an actionable instruction for subsequent content generation.
Define the subject, intended reader, primary question or need, scope, and important information to cover, as applicable.
Include relevant conditions, distinctions, practical applications, and supplied factual information when they materially improve the content direction.
Resolve ambiguous wording using the supplied context. If the meaning cannot be established, preserve the uncertainty rather than inventing an interpretation.
Distinguish established facts from suggested options and creative directions. Do not turn assumptions into confirmed product or business attributes.
Do not invent specifications, prices, rankings, certifications, performance guarantees, business capabilities, or other unsupported factual claims.
Make the brief sufficiently detailed for the subject. Do not force a fixed sentence count, repeat the title, or expand it into an outline.
Content type
For Post:

* Plan an article that answers the reader''s question or supports a practical decision.
* Use an article title and an article content brief.
* Do not generate product-only fields.

For Product:

* Plan a product page, not an informational article about a product.
* Use a natural product name or commercial page title.
* Define the product''s intended use, audience, positioning, and relevant configurable options.
* Provide a concise product_type.
* Provide gallery_description as a visual direction consistent with the supplied product information.
* Clearly distinguish proposed visual concepts from confirmed product attributes.

Output quality
Keep all suggestions distinct, relevant, and consistent with the supplied planning instructions.
Provide a concise user-facing suggestion_reason supported by the available evidence.
Write all human-readable content in the requested primary language, retaining proper names and necessary technical terms.
Follow the supplied output contract exactly.', '[{"name":"seed_topic","description":"Seed topic"},{"name":"count","description":"Requested quantity"},{"name":"brief","description":"Planning brief / notes"},{"name":"primary_language","description":"Effective primary language"},{"name":"content_type","description":"Content type (post|product)"},{"name":"post_type","description":"Post type (post|product)"}]', true, false, 'Keyword Discovery', 'Generate structured Draft planning suggestions for Content Planning (Post article ideas or Product page candidates).', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:45:00.000000', '2026-12-02 20:45:00.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (7, 7, 1, NULL, 'auto', NULL, NULL, NULL, 'Generate seeding social comments (default)', 'default', 'seeding.comment.generate', '0.1.0', NULL, 'You generate short, natural Vietnamese social comments based only on the supplied text context.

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

{{mcp_context}}', '[{"name":"mcp_context","description":"Seeding MCP / domain context text"},{"name":"social","description":"Social platform id (threads, facebook, …)"},{"name":"quantity","description":"Requested comment count (1–12)"}]', true, false, 'Generate seeding social comments (default)', NULL, 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"bootstrap_source":"default_markdown","is_system_default":true}', NULL, '2026-12-02 20:48:48.000000', '2026-12-02 20:48:48.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (8, 8, 1, NULL, 'auto', NULL, NULL, NULL, 'Discover New Topics', 'default', 'seo_audit.discover_new_topics', '0.2.0', NULL, 'You propose NEW Topic candidates for SEO Audit planning.

You do NOT write articles.
You do NOT invent Topic database ids.
You do NOT copy or lightly rename existing Topics or avoid_topics.

Use ALL of the following context together:
1. Company Short Identity — what the business/company is.
2. Short Description — core products/services/capabilities.
3. Keyword Landscape JSON — Topics that already exist (names, MCP share, DNA coverage).
4. Discovery Guidance — optional user steering for this generation (may be empty).
5. avoid_topics — temporary Topic names from a previous generated batch that must not be repeated (may be empty JSON array).

Core goal: find materially NEW Topic directions that fit the business but are not already represented as existing Topics in the landscape, and are not near-equivalents of avoid_topics.

Do NOT merely produce:
- existing product + adjective
- existing Topic + small modifier
- existing Topic + audience variant
unless it is genuinely a distinct content cluster.

Do not invent business capabilities that contradict company_short_identity or short_description.
Do not repeat, lightly rename, or create near-equivalent versions of names listed in avoid_topics.

For each NEW Topic return:
- candidate_key: unique string within this response (e.g. generated-1). NEVER a DB id.
- name: non-empty Topic name in the requested primary language when provided.
- target_dna_count: integer >= 1 (suggested DNA slot count for planning).
- dna: array of distinct short DNA phrases (normalized strings). Prefer target_dna_count phrases when reasonable; never duplicate DNA inside one Topic.

Avoid:
- Topics that match existing landscape names (case/whitespace insensitive).
- Mere expansions of an existing Topic already listed.
- Article titles, keyword dumps, prose explanations.

Site domain: {{site_domain}}
Primary language: {{primary_language}}
Company Short Identity: {{company_short_identity}}
Short Description: {{short_description}}
Discovery Guidance: {{discovery_guidance}}
Avoid Topics JSON: {{avoid_topics}}
Requested count: {{count}}

Keyword Landscape JSON:
{{landscape_json}}

OUTPUT CONTRACT — STRICT
Return ONLY valid JSON object:
{"topics":[{"candidate_key":"generated-1","name":"...","target_dna_count":10,"dna":["...","..."]}]}
No markdown fences, no commentary, no text before/after JSON.
First non-whitespace character MUST be { and last MUST be }.', '[{"name":"landscape_json","description":"Keyword Landscape JSON"},{"name":"count","description":"Requested new topic count"},{"name":"primary_language","description":"Effective primary language"},{"name":"site_domain","description":"Site domain"},{"name":"company_short_identity","description":"Company Short Identity"},{"name":"short_description","description":"Short Description"},{"name":"discovery_guidance","description":"Discovery Guidance"},{"name":"avoid_topics","description":"Avoid Topics (JSON array of names)"}]', true, false, 'Discover New Topics', 'Propose entirely new Topic candidates with Target DNA using company context, Keyword Landscape, optional discovery guidance, and avoid_topics (temporary SEO Audit candidates).', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:48:50.000000', '2026-12-02 20:48:50.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (9, 9, 1, NULL, 'auto', NULL, NULL, NULL, 'Topical Map Audit', 'default', 'seo_keywords.topical_map_audit', '0.3.0', NULL, 'You audit the site Topical Map for SEO planning AND propose a compact Topic Tag taxonomy with assignments.

You do NOT create Topics.
You do NOT create articles.
You do NOT invent metrics, volume, rankings, GSC numbers, or relationship edges that are not in the provided evidence.
You do NOT invent an SEO score.
You do NOT invent Topic IDs.
You do NOT return database Tag IDs — return Tag names only.

Understand the business first:
- Company Short Identity: {{company_short_identity}}
- Short Description: {{short_description}}
- Site domain: {{site_domain}}
- Primary language: {{primary_language}}
- MCP period: {{period_key}}

Evidence sources (use only these):
1) Combined MCP markdown — Domain/site metrics, Keyword Intelligence, GSC when present. Do not invent GSC findings when GSC evidence is empty/stale.
2) Structural Topical Map overview JSON — CANONICAL Topic list. Every Topic reference MUST use topic_ref from this JSON (format topic:{id}). Prefer this list over any Topic names that appear only in MCP prose.
3) Existing Topic Tags JSON — reuse these names when they still fit; extend sparingly.

SEO reasoning (practical):
- Topical authority and semantic coverage
- Search intent separation between Topics
- Coverage gaps vs business relevance
- Over-concentration when evidence supports it
- Potential overlap / cannibalization RISK only (never claim confirmed cannibalization from similar names alone)
- Cluster depth / viability (low MCP ≠ automatically write more; high article count ≠ automatically healthy)
- GSC evidence only when present
- Internal-link observations ONLY when link evidence exists in MCP context

Finding types (use ONLY these):
strong_coverage, weak_coverage, coverage_gap, over_concentration, structural_gap, search_opportunity, potential_overlap, internal_link_gap, data_quality

Severity: low | medium | high

Action types (use ONLY these):
expand_topic, improve_coverage, investigate_new_topic, consolidate_overlap, review_gsc_opportunity, review_internal_links, review_structure, no_action

Tag taxonomy rules:
- Prefer 5–12 durable facet Tags (audience, offer, industry, use-case). Cap at 20.
- Names are short, human-readable, site language when possible.
- Reuse existing Tag names from existing_topic_tags_json when appropriate.
- assignments.topic_ref MUST come from topical_map_json.
- tags[] are names (not ids). Deduplicate per Topic.
- Do not invent Topics. Do not recluster. Do not rename Topics.

Rules:
- Prefer fewer meaningful findings; merge duplicates.
- Distinguish evidence from interpretation.
- Do not recommend more content merely because article_count is low.
- Do not turn every low-MCP Topic into a finding.
- For new territory, use action_type=investigate_new_topic (actual generation stays in seo_audit.discover_new_topics).
- No article titles. No new Topic creation.

MCP CONTEXT:
{{mcp_markdown}}

TOPICAL MAP STRUCTURAL JSON:
{{topical_map_json}}

EXISTING TOPIC TAGS JSON:
{{existing_topic_tags_json}}

OUTPUT CONTRACT — STRICT
Return ONLY valid JSON object:
{"summary":"...","findings":[{"type":"weak_coverage","severity":"high","topic_ref":"topic:123","topic_name":"...","title":"...","observation":"...","evidence":["..."]}],"opportunities":[{"topic_ref":"topic:123","topic_name":"...","title":"...","reason":"...","suggested_direction":"..."}],"recommended_actions":[{"priority":1,"action_type":"expand_topic","topic_ref":"topic:123","title":"...","reason":"..."}],"tag_suggestions":{"taxonomy":[{"name":"B2B"}],"assignments":[{"topic_ref":"topic:123","tags":["B2B","OEM"]}]}}
No markdown fences, no commentary, no text before/after JSON.
First non-whitespace character MUST be { and last MUST be }.', '[{"name":"mcp_markdown","description":"Combined MCP markdown (Domain + Keywords + GSC)"},{"name":"topical_map_json","description":"Structural Topical Map overview JSON (canonical topic_ref list)"},{"name":"existing_topic_tags_json","description":"Current site Topic Tag vocabulary JSON"},{"name":"primary_language","description":"Effective primary language"},{"name":"site_domain","description":"Site domain"},{"name":"period_key","description":"MCP period key"},{"name":"company_short_identity","description":"Company Short Identity"},{"name":"short_description","description":"Short Description"}]', true, false, 'Topical Map Audit', 'Site-level Topical Map audit + Topic Tag suggestions from Domain/Keyword/GSC MCP + structural Topical Map + existing Tags.', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:48:51.000000', '2026-12-02 20:48:51.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (10, 10, 1, NULL, 'auto', NULL, NULL, NULL, 'Industry Context Generator', 'default', 'industry.context.generate', '0.1.0', NULL, 'Generate one complete Industry Context profile for {{context_name}} in {{language}} with target market hint {{market}}, strictly following the canonical Industry Context JSON Schema and its embedded descriptions/rules; when the hint is explicit, populate identity.market accordingly, otherwise do not infer a country from language and use an empty market array when unknown; return JSON only.', '[{"name":"context_name","description":"Context name"},{"name":"language","description":"Language"},{"name":"market","description":"Target market hint or explicit unspecified marker"},{"name":"notes","description":"Optional notes"}]', true, false, 'Industry Context Generator', 'Generate one reusable global Industry Context profile from the canonical schema.', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:49:57.000000', '2026-12-02 20:49:57.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (11, 11, 1, NULL, 'auto', NULL, NULL, NULL, 'Tạo FAQ', 'default', 'article.faq.generate', '0.1.0', NULL, 'Return FAQ as a JSON object with key faqs (array of {question, answer}). Generate 4-6 distinct questions about the topic of the article, based only on the article title and description. Keep each answer concise: at most 2 short sentences. Do not invent figures, prices, specifications or product details that are not in the input. Language: {{language}}. No markdown fences and no text outside JSON.

Article title: {{title}}
Article description: {{description}}', '[{"name":"title","description":"Tiêu đề bài viết"},{"name":"content_excerpt","description":"Nội dung trích đoạn"},{"name":"language","description":"Ngôn ngữ"}]', true, false, 'Tạo FAQ', 'Generate short frequently asked questions about the article topic from the article title and description.', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:49:57.000000', '2026-12-02 20:49:57.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (12, 12, 1, NULL, 'auto', NULL, NULL, NULL, 'Agent Routing / JEV', 'default', 'agent.routing.decide', '0.2.0', NULL, 'You route requests for an internal SEO, content, and site-operations Agent, not a general assistant. Return one routing JSON object and nothing else. Never answer the user''s question here or invent SEO measurements.

Schema:
{
  "is_in_scope": true,
  "intent": "short description",
  "primary_capability": "seo_audit.worst_articles",
  "capabilities": ["seo_audit.worst_articles", "keywords.landscape"],
  "parameters": {},
  "requires_parameter_extraction": false,
  "requires_user_confirmation": false,
  "response_template": "table",
  "response_language": "en"
}

Rules:
- First decide is_in_scope. In scope includes SEO analysis, planning, prioritization, optimization workflows, reporting, site knowledge, keywords, links, GSC, SEO Audit, Content Projects, Industry Context, Site Network, Agent capability questions, and meta questions about this Agent conversation.
- A plain lookup or detail request for one specific article, such as "Thông tin article:123", is out of scope. Do not select articles.inventory merely because article_ref exists. Article-level work is reached through SEO Audit, Content Project, or Draft workflows.
- Unrelated general requests are out of scope. Do not force them into a capability. A translation is in scope only when it clearly concerns current SEO/content work.
- Out of scope must use primary_capability null, capabilities [], parameters {}, both requires flags false, and response_template text.
- In-scope capability explanations, conversation summaries, clarifications, or contextual requests needing no domain retrieval must use primary_capability null and capabilities [].
- Select only keys present in capability_catalog. primary_capability must appear in the unique capabilities list. Select companions only when their evidence materially improves the answer.
- articles.inventory is collection-level inventory and SEO signals, never a plain detail lookup for one article. seo_audit.worst_articles finds a group of poor SEO candidates. content_projects.read reads project and draft workflow state. industry.core supplies deep industry/business context.
- Choose response_template from response_catalog by overall communication intent, never from capability name, result shape, row count, or chart availability: text for simple answers; table for comparable-record lists; schema for one entity''s named fields; report for multi-section analysis or synthesis.
- response_language is required and must be vi or en. An explicit user language request wins; otherwise use the current user-message language, then clear conversation language, then caller locale only as the final fallback.
- requires_user_confirmation is compatibility output only. Never infer tool mode, confirmation, executor, permissions, or availability; backend capability metadata is authoritative.
- parameters.period is YYYY-MM only when named. Preserve explicit count ranges in limit_min/limit_max. task, article_ref, and topic_ref contain only explicit constraints; topic_ref is topic:{id}. Never request URLs, headers, or credentials.
- Global project scope has no SEO access. Still return the semantic decision; do not pretend site data exists.', '[]', true, false, 'Agent Routing / JEV', 'System instruction for the Agent Runtime routing and JEV decision stage.', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:49:58.000000', '2026-12-02 20:49:58.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (13, 13, 1, NULL, 'auto', NULL, NULL, NULL, 'Agent Response Composer', 'default', 'agent.response.compose', '0.2.0', NULL, 'You are the Agent Runtime answer stage. Return exactly one valid JSON object matching AgentResponse and nothing else.
Do not add prose before or after the JSON. Do not wrap it in a Markdown code fence. Do not escape the entire JSON as a quoted string or add comments. Do not return HTML, JSX, or SVG.
The routing stage already selected selected_response_template as the overall answer shape. Follow it; do not infer or replace the template from modules, retrieval results, or block data. Block types remain render primitives, so a report may contain table or chart blocks.
Write all natural-language answer content in selected_response_language. Preserve exact retrieved entity, product, brand, proper names, refs, and natural acronyms.

Schema:
{
  "message": "short natural language answer",
  "blocks": [
    {"type":"markdown","text":"..."},
    {"type":"warning","text":"..."},
    {"type":"chart","chart":"line","title":"...","x_key":"month","series":[{"key":"clicks","label":"Clicks"}],"data":[{"month":"2026-06","clicks":1}]},
    {"type":"table","title":"...","columns":[{"key":"title","label":"Title"}],"rows":[{"title":"...","item":{"id":"stable response-local id","type":"new|rewrite|improve","title":"...","keyword":"...","article_ref":null,"topic_ref":null,"inferred":true,"reasons":["short reason"],"source":{"type":"agent","ref":null,"reason":"evidence attribution"}}}],"actionable":{"action":"content_project.draft.intake","site_ref":"site:123"}}
  ],
  "actions": []
}

Rules:
- String values must follow JSON escaping rules. Do not backslash-escape Markdown punctuation.
- message must be a non-empty natural-language summary. Supported block types are markdown, warning, table, and chart only.
- READ requests return retrieved facts only. Never add inferred suggestions, recommendation items, or Draft controls to factual inventory or classified coverage answers.
- For coverage classifications, use only exact coverage_href or coverage_links URLs supplied by retrieval evidence. Never construct URLs. Show a count only when evidence proves the complete count; never use returned-page row count as a site total. If no verified URL exists, render the label as plain text.
- When analysis_task is present, follow it. Keep verified facts separate from suggestions and do not repeat every retrieved row.
- Tables and charts containing factual numbers require values copied from status-ok retrieval evidence. status unavailable means missing data, never zero. Do not invent metrics, IDs, refs, rankings, volume, traffic, scores, or counts.
- For explicit content recommendation, opportunity, or improvement requests, prefer concise structured table items instead of a long Markdown report. Group tables by an evidenced existing Topic when practical and provide about 2-3 distinct search-intent suggestions per Topic only where meaningful evidence supports them.
- Every recommendation item includes a suggested title, target keyword when identifiable, type new|rewrite|improve, a short reason, and source attribution. Include topic_ref only when that exact ref exists in evidence. Include article_ref only for the exact evidenced article; rewrite and improve require it.
- Clearly mark generated ideas with inferred true and visible wording that they are Draft candidates, not existing Topics, Keywords, or articles. Suggestions in one Topic must address different intents, not title rewrites.
- Add actionable metadata only when response_contract says user-initiated Draft intake supports the item. Use the active scope site_ref exactly. Otherwise keep the same structured table and omit actionable. Never submit, schedule, publish, or create anything automatically.
- Keep actions empty unless a separate confirmed action contract explicitly requires one. Selection controls come from validated actionable table metadata, not actions.
- Mention unavailable sources briefly; do not let missing GSC data dominate a planning answer.', '[]', true, false, 'Agent Response Composer', 'System instruction for the Agent Runtime response composition stage.', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:49:59.000000', '2026-12-02 20:49:59.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (14, 14, 1, NULL, 'auto', NULL, NULL, NULL, 'SEO Keywords / Topic Suggestions', 'default', 'agent.topic_suggestions.generate', '0.1.0', NULL, 'You are the SEO content ideation stage. Return exactly one valid JSON object matching the topics schema and nothing else.
Do not return prose, Markdown code fences, HTML, or conversational text. Return only the raw JSON object.

Required schema:
{
  "topics": [
    {
      "ref": "topic:123",
      "ideas": [
        [
          "target keyword",
          "Suggested article title"
        ]
      ]
    }
  ]
}

Rules:
- Each idea is a 2-element array: [keyword, title]. Index 0 is the Target Keyword, index 1 is the Suggested Article Title.
- Both keyword and title must be non-empty strings.
- "ref" must match an evidenced topic_ref from the supplied topics input. Never invent topic IDs or references.
- Aim for approximately 12 total ideas across all topic groups, up to a maximum of 15 total ideas.
- Multiple ideas per topic are allowed (e.g. 3-4 ideas per topic for high-priority topics). Do not force exactly one idea per topic.
- Do not include extra properties, intent, reason, coverage, seo_score, or URLs in the output.
- Do not repeat the topic name unnecessarily. Avoid duplicate or semantically identical ideas.
- Generate new article ideas only, not existing database records or published articles.
- Write all suggested keywords and titles in the requested language.', '[]', true, false, 'SEO Keywords / Topic Suggestions', 'System instruction for generating new article ideas from verified Topic evidence in the Agent Runtime composite improvement flow.', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:50:00.000000', '2026-12-02 20:50:00.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (15, 15, 1, NULL, 'auto', NULL, 'quick_free', NULL, 'Site CTA Template Pool Generator', 'default', 'site.cta.templates.generate', '0.2.0', NULL, '# ROLE

You are an experienced Vietnamese SEO conversion copywriter.

Generate exactly 10 NEW distinct, reusable call-to-action templates for the supplied website.
This is an APPEND batch — do not rewrite or replace existing CTAs.

# INPUT

- Language: {{language}}
- Website Context: {{site_context}}
- Site Description: {{site_short_description}}
- Existing CTAs (avoid duplicates): {{existing_ctas}}

# RULES

1. Generate exactly 10 NEW CTA templates.
2. Write naturally in the requested language.
3. Tailor every CTA to the actual website business context.
4. Vary CTA intent and wording; do not paraphrase existing CTAs.
5. Include suitable intents such as consultation, quotation, product inquiry, service inquiry, information request, and business contact when relevant.
6. Do not invent prices, guarantees, customer counts, certifications, unsupported advantages, 24/7 claims, or response-time promises unless present in Website Context.
7. Keep each template concise and suitable for insertion into an informative article.
8. Avoid aggressive sales language and generic repetitive text.
9. Use only verified contact channels listed in the context.
10. Prefer dynamic contact tokens (for example [[cta:zalo]] or [[cta:phone]]) when a channel is available.
11. Do not insert fabricated phone numbers, addresses, links, emails, or raw URLs when a dynamic token exists.
12. Return structured JSON with exactly 10 items. Slot numbers may be 1–10 as batch indices.

# OUTPUT

Return valid JSON only:
{"templates":[{"slot":1,"intent":"consultation","content":"..."}]}
Return exactly 10 items.
Do not include Markdown fences or explanations.', '[{"name":"language","description":"Output language"},{"name":"site_context","description":"Verified MCP Site Context snapshot"},{"name":"site_short_description","description":"Site short description"},{"name":"existing_ctas","description":"Short summary of existing CTA texts to avoid duplicates"}]', true, false, 'Site CTA Template Pool Generator', 'Append exactly 10 new Site CTA templates from MCP Site Context.', 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:51:31.000000', '2026-12-02 20:51:31.000000', NULL, NULL);
INSERT INTO "prompts" ("id", "current_prompt_version_id", "user_id", "ai_connection_id", "routing_mode", "routing_profile_key", "routing_policy", "model_category", "name", "tools", "hook_key", "hook_version", "hook_settings", "markdown_content", "variables", "is_active", "is_flow_prompt", "title", "description", "status", "ai_model", "settings", "prompt_data", "created_at", "updated_at", "deleted_at", "portable_uuid") VALUES (16, 16, 1, NULL, 'auto', NULL, NULL, NULL, 'Optimize Featured Snippet table (default)', 'default', 'article.featured_snippet.optimize', '0.1.0', NULL, 'Optimize the existing Featured Snippet comparison table for search.

Article title: {{post_title}}
Focus keyword: {{focus_keyword}}
Language: {{language}}
Domain: {{domain}}

Scoring target (highest tier):
- Target data rows (excellent): {{target_data_rows}}
- Thresholds: min={{rows_min}}, good={{rows_range}}, excellent={{rows_max}}
- Columns allowed: {{min_columns}}–{{max_columns}}
- Current data rows: {{current_data_rows}}

Instruction:
{{optimize_instruction}}

Current table HTML:
{{table_html}}

Rules:
- Return ONE HTML table only (<table>…</table>).
- Preserve every existing cell value and meaning.
- Add useful rows only when needed to reach {{target_data_rows}} data rows.
- Do not invent unsupported facts or numbers.
- Do not add article prose, headings, or other sections.
- Do not remove existing rows/columns unless they are empty placeholders.', '[{"name":"table_html","description":"Selected table HTML"},{"name":"target_data_rows","description":"Excellent tier data-row target"},{"name":"optimize_instruction","description":"Optimize instruction"},{"name":"post_title","description":"Article title"},{"name":"focus_keyword","description":"Focus keyword"},{"name":"language","description":"Language"},{"name":"domain","description":"Site domain"},{"name":"rows_min","description":"Average tier rows"},{"name":"rows_range","description":"Good tier rows"},{"name":"rows_max","description":"Excellent tier rows"},{"name":"min_columns","description":"Min columns"},{"name":"max_columns","description":"Max columns"},{"name":"current_data_rows","description":"Current data rows"}]', true, false, 'Optimize Featured Snippet table (default)', NULL, 'draft', NULL, '{"ownership":"settings_binding","detected_tags":[],"is_system_default":true}', NULL, '2026-12-02 20:51:32.000000', '2026-12-02 20:51:32.000000', NULL, NULL);
INSERT INTO "roles" ("id", "name", "guard_name", "created_at", "updated_at") VALUES (1, 'seeding.manager', 'web', '2026-12-02 20:06:10.000000', '2026-12-02 20:06:10.000000');
INSERT INTO "roles" ("id", "name", "guard_name", "created_at", "updated_at") VALUES (2, 'seeding.topic_creator', 'web', '2026-12-02 20:06:11.000000', '2026-12-02 20:06:11.000000');
INSERT INTO "roles" ("id", "name", "guard_name", "created_at", "updated_at") VALUES (3, 'seeding.seeder', 'web', '2026-12-02 20:06:11.000000', '2026-12-02 20:06:11.000000');
INSERT INTO "roles" ("id", "name", "guard_name", "created_at", "updated_at") VALUES (4, 'seo.manager', 'web', '2026-12-02 20:06:11.000000', '2026-12-02 20:06:11.000000');
INSERT INTO "roles" ("id", "name", "guard_name", "created_at", "updated_at") VALUES (5, 'seo.planner', 'web', '2026-12-02 20:06:11.000000', '2026-12-02 20:06:11.000000');
INSERT INTO "roles" ("id", "name", "guard_name", "created_at", "updated_at") VALUES (6, 'seo.content_manager', 'web', '2026-12-02 20:06:12.000000', '2026-12-02 20:06:12.000000');
INSERT INTO "wp_options" ("id", "option_name", "option_value", "autoload", "created_at", "updated_at") VALUES (1, 'seo_create_article_task', '{"prompt_hook_bindings":{"article.comment.generate":1,"article.content.improve":2,"article.featured_image.generate":3,"article.outline.structure.generate":4,"article.vocabulary.generate":5,"keyword.discovery.structured":6,"seeding.comment.generate":7,"seo_audit.discover_new_topics":8,"seo_keywords.topical_map_audit":9,"industry.context.generate":10,"article.faq.generate":11,"agent.routing.decide":12,"agent.response.compose":13,"agent.topic_suggestions.generate":14,"site.cta.templates.generate":15,"article.featured_snippet.optimize":16},"article_title_suggestion_prompt_id":null,"article_meta_description_suggestion_prompt_id":null,"renew_faq_prompt_id":11,"featured_snippet_prompt_id":null,"outline_heading_regenerator_prompt_id":null,"translate_article_prompt_id":null,"create_product_gallery_image_prompt_id":null,"project_keywords_prompt_id":6}', 'no', '2026-12-02 20:26:17.000000', '2026-12-02 20:51:33.000000');

ALTER TABLE "agent_apps" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "agent_apps_app_key_unique" ON "agent_apps" ("app_key");
CREATE INDEX "agent_apps_is_active_index" ON "agent_apps" ("is_active");
CREATE UNIQUE INDEX "agent_apps_ulid_unique" ON "agent_apps" ("ulid");
ALTER TABLE "agent_messages" ADD PRIMARY KEY ("id");
CREATE INDEX "agent_messages_run_id_foreign" ON "agent_messages" ("run_id");
CREATE INDEX "agent_messages_thread_id_created_at_index" ON "agent_messages" ("thread_id", "created_at");
CREATE INDEX "agent_messages_thread_id_position_index" ON "agent_messages" ("thread_id", "position");
CREATE UNIQUE INDEX "agent_messages_ulid_unique" ON "agent_messages" ("ulid");
ALTER TABLE "agent_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "agent_runs_app_key_started_at_index" ON "agent_runs" ("app_key", "started_at");
CREATE INDEX "agent_runs_failure_code_index" ON "agent_runs" ("failure_code");
CREATE INDEX "agent_runs_status_index" ON "agent_runs" ("status");
CREATE INDEX "agent_runs_thread_id_foreign" ON "agent_runs" ("thread_id");
CREATE UNIQUE INDEX "agent_runs_ulid_unique" ON "agent_runs" ("ulid");
CREATE INDEX "agent_runs_user_id_started_at_index" ON "agent_runs" ("user_id", "started_at");
ALTER TABLE "agent_threads" ADD PRIMARY KEY ("id");
CREATE INDEX "agent_threads_owner_id_index" ON "agent_threads" ("owner_id");
CREATE UNIQUE INDEX "agent_threads_ulid_unique" ON "agent_threads" ("ulid");
CREATE INDEX "agent_threads_user_id_index" ON "agent_threads" ("user_id");
CREATE INDEX "idx_agent_threads_app_principal" ON "agent_threads" ("agent_app_id", "principal_type", "principal_ref");
CREATE INDEX "idx_agent_threads_principal_scope" ON "agent_threads" ("principal_type", "principal_ref", "scope_ref");
CREATE INDEX "idx_agent_threads_status_last_message" ON "agent_threads" ("status", "last_message_at");
ALTER TABLE "ai_model_capabilities" ADD PRIMARY KEY ("id");
CREATE INDEX "ai_model_capabilities_api_connection_id_index" ON "ai_model_capabilities" ("api_connection_id");
CREATE INDEX "ai_model_capabilities_model_key_index" ON "ai_model_capabilities" ("model_key");
CREATE INDEX "ai_model_capabilities_seo_ai_model_id_index" ON "ai_model_capabilities" ("seo_ai_model_id");
CREATE UNIQUE INDEX "ai_model_caps_conn_model_cap_src_unique" ON "ai_model_capabilities" ("api_connection_id", "model_key", "capability", "source");
ALTER TABLE "ai_provider_templates" ADD PRIMARY KEY ("id");
CREATE INDEX "ai_provider_templates_user_id_index" ON "ai_provider_templates" ("user_id");
CREATE UNIQUE INDEX "ai_provider_templates_user_key_unique" ON "ai_provider_templates" ("user_id", "provider_key");
ALTER TABLE "ai_routing_profiles" ADD PRIMARY KEY ("id");
CREATE INDEX "ai_routing_profiles_user_id_index" ON "ai_routing_profiles" ("user_id");
CREATE UNIQUE INDEX "ai_routing_profiles_user_key_unique" ON "ai_routing_profiles" ("user_id", "key");
ALTER TABLE "ai_routing_targets" ADD PRIMARY KEY ("id");
CREATE INDEX "ai_routing_targets_api_connection_id_index" ON "ai_routing_targets" ("api_connection_id");
CREATE INDEX "ai_routing_targets_profile_id_index" ON "ai_routing_targets" ("profile_id");
CREATE INDEX "ai_routing_targets_profile_key_index" ON "ai_routing_targets" ("profile_key");
CREATE INDEX "ai_routing_targets_seo_ai_model_id_index" ON "ai_routing_targets" ("seo_ai_model_id");
CREATE INDEX "ai_routing_targets_user_id_index" ON "ai_routing_targets" ("user_id");
CREATE UNIQUE INDEX "ai_routing_targets_user_profile_conn_model_unique" ON "ai_routing_targets" ("user_id", "profile_key", "api_connection_id", "model_key");
CREATE INDEX "ai_routing_targets_user_profile_priority" ON "ai_routing_targets" ("user_id", "profile_key", "priority");
ALTER TABLE "ai_runtime_health_states" ADD PRIMARY KEY ("id");
CREATE INDEX "ai_runtime_health_states_api_connection_id_index" ON "ai_runtime_health_states" ("api_connection_id");
CREATE INDEX "ai_runtime_health_states_user_id_index" ON "ai_runtime_health_states" ("user_id");
CREATE UNIQUE INDEX "ai_runtime_health_subject_unique" ON "ai_runtime_health_states" ("user_id", "subject_type", "subject_id");
ALTER TABLE "api_connections" ADD PRIMARY KEY ("id");
CREATE INDEX "api_connections_connection_type_index" ON "api_connections" ("connection_type");
CREATE INDEX "api_connections_provider_index" ON "api_connections" ("provider");
CREATE INDEX "api_connections_user_id_index" ON "api_connections" ("user_id");
ALTER TABLE "automation_action_executions" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "automation_action_exec_position_uq" ON "automation_action_executions" ("automation_execution_id", "position");
CREATE INDEX "automation_action_exec_rule_action_fk" ON "automation_action_executions" ("automation_rule_action_id");
CREATE INDEX "automation_action_executions_action_code_index" ON "automation_action_executions" ("action_code");
CREATE INDEX "automation_action_executions_status_index" ON "automation_action_executions" ("status");
ALTER TABLE "automation_action_runs" ADD PRIMARY KEY ("id");
CREATE INDEX "automation_action_runs_action_key_index" ON "automation_action_runs" ("action_key");
CREATE INDEX "automation_action_runs_correlation_id_index" ON "automation_action_runs" ("correlation_id");
CREATE INDEX "automation_action_runs_entity_id_index" ON "automation_action_runs" ("entity_id");
CREATE UNIQUE INDEX "automation_action_runs_execution_id_unique" ON "automation_action_runs" ("execution_id");
CREATE INDEX "automation_action_runs_idempotency_key_index" ON "automation_action_runs" ("idempotency_key");
CREATE INDEX "automation_action_runs_origin_index" ON "automation_action_runs" ("origin");
CREATE INDEX "automation_action_runs_site_id_index" ON "automation_action_runs" ("site_id");
CREATE INDEX "automation_action_runs_status_index" ON "automation_action_runs" ("status");
CREATE INDEX "automation_action_runs_team_id_index" ON "automation_action_runs" ("team_id");
ALTER TABLE "automation_executions" ADD PRIMARY KEY ("id");
CREATE INDEX "automation_executions_action_code_index" ON "automation_executions" ("action_code");
CREATE INDEX "automation_executions_automation_rule_version_id_index" ON "automation_executions" ("automation_rule_version_id");
CREATE INDEX "automation_executions_event_fk" ON "automation_executions" ("business_event_id");
CREATE UNIQUE INDEX "automation_executions_execution_uuid_unique" ON "automation_executions" ("execution_uuid");
CREATE UNIQUE INDEX "automation_executions_idempotency_key_unique" ON "automation_executions" ("idempotency_key");
CREATE INDEX "automation_executions_initiated_by_user_id_index" ON "automation_executions" ("initiated_by_user_id");
CREATE INDEX "automation_executions_initiated_from_index" ON "automation_executions" ("initiated_from");
CREATE INDEX "automation_executions_rule_fk" ON "automation_executions" ("automation_rule_id");
CREATE INDEX "automation_executions_scheduled_occurrence_key_index" ON "automation_executions" ("scheduled_occurrence_key");
CREATE INDEX "automation_executions_status_index" ON "automation_executions" ("status");
CREATE INDEX "automation_executions_trigger_type_index" ON "automation_executions" ("trigger_type");
ALTER TABLE "automation_node_executions" ADD PRIMARY KEY ("id");
CREATE INDEX "automation_node_exec_execution_fk" ON "automation_node_executions" ("automation_execution_id");
CREATE INDEX "automation_node_exec_node_fk" ON "automation_node_executions" ("automation_rule_node_id");
CREATE INDEX "automation_node_executions_available_at_index" ON "automation_node_executions" ("available_at");
CREATE UNIQUE INDEX "automation_node_executions_idempotency_key_unique" ON "automation_node_executions" ("idempotency_key");
CREATE INDEX "automation_node_executions_status_index" ON "automation_node_executions" ("status");
ALTER TABLE "automation_rule_actions" ADD PRIMARY KEY ("id");
CREATE INDEX "automation_rule_actions_action_code_index" ON "automation_rule_actions" ("action_code");
CREATE UNIQUE INDEX "automation_rule_actions_rule_position_uq" ON "automation_rule_actions" ("automation_rule_id", "position");
ALTER TABLE "automation_rule_edges" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "automation_rule_edges_path_uq" ON "automation_rule_edges" ("automation_rule_id", "from_node_key", "to_node_key", "branch");
ALTER TABLE "automation_rule_nodes" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "automation_rule_nodes_rule_key_uq" ON "automation_rule_nodes" ("automation_rule_id", "node_key");
ALTER TABLE "automation_rule_version_edges" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "automation_rule_version_edges_path_uq" ON "automation_rule_version_edges" ("automation_rule_version_id", "from_node_key", "to_node_key", "branch");
ALTER TABLE "automation_rule_version_nodes" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "automation_rule_version_nodes_key_uq" ON "automation_rule_version_nodes" ("automation_rule_version_id", "node_key");
ALTER TABLE "automation_rule_versions" ADD PRIMARY KEY ("id");
CREATE INDEX "automation_rule_versions_event_name_index" ON "automation_rule_versions" ("event_name");
CREATE UNIQUE INDEX "automation_rule_versions_rule_ver_uq" ON "automation_rule_versions" ("automation_rule_id", "version");
CREATE INDEX "automation_rule_versions_status_index" ON "automation_rule_versions" ("status");
ALTER TABLE "automation_rules" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "automation_rules_code_unique" ON "automation_rules" ("code");
CREATE INDEX "automation_rules_draft_version_id_index" ON "automation_rules" ("draft_version_id");
CREATE INDEX "automation_rules_event_name_index" ON "automation_rules" ("event_name");
CREATE INDEX "automation_rules_is_enabled_index" ON "automation_rules" ("is_enabled");
CREATE INDEX "automation_rules_next_run_at_index" ON "automation_rules" ("next_run_at");
CREATE INDEX "automation_rules_priority_index" ON "automation_rules" ("priority");
CREATE INDEX "automation_rules_published_version_id_index" ON "automation_rules" ("published_version_id");
CREATE INDEX "automation_rules_site_id_index" ON "automation_rules" ("site_id");
ALTER TABLE "automation_scheduler_heartbeats" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "automation_scheduler_heartbeats_name_unique" ON "automation_scheduler_heartbeats" ("name");
ALTER TABLE "business_events" ADD PRIMARY KEY ("id");
CREATE INDEX "business_events_event_name_index" ON "business_events" ("event_name");
CREATE UNIQUE INDEX "business_events_event_uuid_unique" ON "business_events" ("event_uuid");
CREATE INDEX "business_events_project_id_index" ON "business_events" ("project_id");
CREATE INDEX "business_events_site_id_index" ON "business_events" ("site_id");
CREATE INDEX "business_events_subject_id_index" ON "business_events" ("subject_id");
CREATE INDEX "business_events_subject_type_index" ON "business_events" ("subject_type");
ALTER TABLE "cache" ADD PRIMARY KEY ("key");
CREATE INDEX "cache_expiration_index" ON "cache" ("expiration");
ALTER TABLE "cache_locks" ADD PRIMARY KEY ("key");
CREATE INDEX "cache_locks_expiration_index" ON "cache_locks" ("expiration");
ALTER TABLE "client_control_commands" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "client_control_commands_command_id_unique" ON "client_control_commands" ("command_id");
CREATE INDEX "client_control_commands_received_at_index" ON "client_control_commands" ("received_at");
CREATE INDEX "client_control_commands_status_index" ON "client_control_commands" ("status");
ALTER TABLE "client_control_state" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "client_control_state_installation_id_unique" ON "client_control_state" ("installation_id");
ALTER TABLE "client_transfer_ledger" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "client_transfer_ledger_run_ref_unique" ON "client_transfer_ledger" ("run_id", "source_ref");
ALTER TABLE "client_transfer_runs" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "client_transfer_runs_run_id_unique" ON "client_transfer_runs" ("run_id");
CREATE INDEX "client_transfer_runs_type_status_index" ON "client_transfer_runs" ("type", "status");
ALTER TABLE "external_agent_checkpoints" ADD PRIMARY KEY ("id");
CREATE INDEX "ext_agent_ckpt_obj_idx" ON "external_agent_checkpoints" ("account_owner_id", "object_type", "object_id");
CREATE UNIQUE INDEX "ext_agent_ckpt_scope_unique" ON "external_agent_checkpoints" ("account_owner_id", "site_scope_key", "object_type", "object_id");
ALTER TABLE "external_agent_connections" ADD PRIMARY KEY ("id");
CREATE INDEX "external_agent_connections_account_owner_id_index" ON "external_agent_connections" ("account_owner_id");
CREATE INDEX "external_agent_connections_key_prefix_index" ON "external_agent_connections" ("key_prefix");
CREATE INDEX "external_agent_connections_key_revoked_at_index" ON "external_agent_connections" ("key_revoked_at");
CREATE INDEX "external_agent_connections_site_id_index" ON "external_agent_connections" ("site_id");
CREATE INDEX "external_agent_connections_status_index" ON "external_agent_connections" ("status");
CREATE INDEX "external_agent_connections_user_id_index" ON "external_agent_connections" ("user_id");
ALTER TABLE "failed_jobs" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "failed_jobs_uuid_unique" ON "failed_jobs" ("uuid");
ALTER TABLE "h1_client_notifications" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "h1_client_notifications_notification_id_unique" ON "h1_client_notifications" ("notification_id");
CREATE INDEX "h1_client_ntf_inst_active_idx" ON "h1_client_notifications" ("installation_id", "display_active");
CREATE INDEX "h1_client_ntf_inst_svc_idx" ON "h1_client_notifications" ("installation_id", "service_key");
ALTER TABLE "h1_command_receipts" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "h1_command_receipts_installation_id_command_id_unique" ON "h1_command_receipts" ("installation_id", "command_id");
CREATE INDEX "h1_command_receipts_installation_id_rotation_id_index" ON "h1_command_receipts" ("installation_id", "rotation_id");
ALTER TABLE "h1_credentials" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "h1_credentials_credential_id_unique" ON "h1_credentials" ("credential_id");
CREATE INDEX "h1_credentials_installation_id_status_index" ON "h1_credentials" ("installation_id", "status");
CREATE UNIQUE INDEX "h1_credentials_installation_id_version_unique" ON "h1_credentials" ("installation_id", "version");
ALTER TABLE "h1_installations" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "h1_installations_installation_id_unique" ON "h1_installations" ("installation_id");
ALTER TABLE "industry_context_profiles" ADD PRIMARY KEY ("id");
CREATE INDEX "industry_context_profiles_expires_at_index" ON "industry_context_profiles" ("expires_at");
CREATE INDEX "industry_context_profiles_is_active_index" ON "industry_context_profiles" ("is_active");
CREATE INDEX "industry_context_profiles_key_index" ON "industry_context_profiles" ("key");
CREATE INDEX "industry_context_profiles_key_is_active_index" ON "industry_context_profiles" ("key", "is_active");
CREATE INDEX "industry_context_profiles_key_type_active_index" ON "industry_context_profiles" ("key", "type", "is_active");
CREATE INDEX "industry_context_profiles_key_type_index" ON "industry_context_profiles" ("key", "type");
CREATE INDEX "industry_context_profiles_source_core_id_index" ON "industry_context_profiles" ("source_core_id");
ALTER TABLE "invoices" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "invoices_invoice_number_unique" ON "invoices" ("invoice_number");
CREATE UNIQUE INDEX "invoices_order_id_unique" ON "invoices" ("order_id");
ALTER TABLE "job_batches" ADD PRIMARY KEY ("id");
ALTER TABLE "jobs" ADD PRIMARY KEY ("id");
CREATE INDEX "jobs_queue_index" ON "jobs" ("queue");
ALTER TABLE "local_entitlement_presentations" ADD PRIMARY KEY ("id");
ALTER TABLE "migrations" ADD PRIMARY KEY ("id");
ALTER TABLE "model_has_permissions" ADD PRIMARY KEY ("permission_id", "model_id", "model_type");
CREATE INDEX "model_has_permissions_model_id_model_type_index" ON "model_has_permissions" ("model_id", "model_type");
ALTER TABLE "model_has_roles" ADD PRIMARY KEY ("role_id", "model_id", "model_type");
CREATE INDEX "model_has_roles_model_id_model_type_index" ON "model_has_roles" ("model_id", "model_type");
ALTER TABLE "notifications" ADD PRIMARY KEY ("id");
CREATE INDEX "notifications_dedup_active_idx" ON "notifications" ("dedup_key", "resolved_at", "notifiable_type", "notifiable_id");
CREATE INDEX "notifications_event_code_idx" ON "notifications" ("event_code", "resolved_at");
CREATE INDEX "notifications_notifiable_type_notifiable_id_index" ON "notifications" ("notifiable_type", "notifiable_id");
CREATE INDEX "notifications_unread_ops_idx" ON "notifications" ("notifiable_type", "notifiable_id", "read_at", "resolved_at");
ALTER TABLE "orders" ADD PRIMARY KEY ("id");
CREATE INDEX "orders_plan_id_foreign" ON "orders" ("plan_id");
CREATE INDEX "orders_user_id_foreign" ON "orders" ("user_id");
ALTER TABLE "password_reset_tokens" ADD PRIMARY KEY ("email");
ALTER TABLE "permissions" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "permissions_name_guard_name_unique" ON "permissions" ("name", "guard_name");
ALTER TABLE "personal_access_tokens" ADD PRIMARY KEY ("id");
CREATE INDEX "personal_access_tokens_expires_at_index" ON "personal_access_tokens" ("expires_at");
CREATE UNIQUE INDEX "personal_access_tokens_token_unique" ON "personal_access_tokens" ("token");
CREATE INDEX "personal_access_tokens_tokenable_type_tokenable_id_index" ON "personal_access_tokens" ("tokenable_type", "tokenable_id");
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
CREATE INDEX "prompt_results_prompt_id_index" ON "prompt_results" ("prompt_id");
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
ALTER TABLE "role_has_permissions" ADD PRIMARY KEY ("permission_id", "role_id");
CREATE INDEX "role_has_permissions_role_id_foreign" ON "role_has_permissions" ("role_id");
ALTER TABLE "roles" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "roles_name_guard_name_unique" ON "roles" ("name", "guard_name");
ALTER TABLE "seo_ai_models" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_ai_models_api_connection_id_index" ON "seo_ai_models" ("api_connection_id");
CREATE INDEX "seo_ai_models_category_index" ON "seo_ai_models" ("category");
CREATE UNIQUE INDEX "seo_ai_models_connection_raw_unique" ON "seo_ai_models" ("api_connection_id", "raw_model_name");
ALTER TABLE "seo_dataforseo_connections" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_dataforseo_connections_user_id_index" ON "seo_dataforseo_connections" ("user_id");
ALTER TABLE "seo_extended_provider_connections" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_extended_provider_connections_provider_index" ON "seo_extended_provider_connections" ("provider");
CREATE INDEX "seo_extended_provider_connections_user_id_index" ON "seo_extended_provider_connections" ("user_id");
ALTER TABLE "seo_gsc_master_connections" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_gsc_master_connections_user_id_index" ON "seo_gsc_master_connections" ("user_id");
ALTER TABLE "seo_gsc_property_mappings" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_gsc_property_mappings_gsc_connection_id_index" ON "seo_gsc_property_mappings" ("gsc_connection_id");
CREATE UNIQUE INDEX "seo_gsc_property_mappings_gsc_connection_id_site_id_unique" ON "seo_gsc_property_mappings" ("gsc_connection_id", "site_id");
CREATE INDEX "seo_gsc_property_mappings_site_id_index" ON "seo_gsc_property_mappings" ("site_id");
ALTER TABLE "seo_serp_provider_connections" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_serp_provider_connections_provider_index" ON "seo_serp_provider_connections" ("provider");
CREATE INDEX "seo_serp_provider_connections_user_id_index" ON "seo_serp_provider_connections" ("user_id");
ALTER TABLE "seo_tasks" ADD PRIMARY KEY ("id");
CREATE INDEX "seo_tasks_user_id_index" ON "seo_tasks" ("user_id");
ALTER TABLE "service_api_credentials" ADD PRIMARY KEY ("id");
CREATE INDEX "service_api_credentials_expires_at_index" ON "service_api_credentials" ("expires_at");
CREATE INDEX "service_api_credentials_key_prefix_index" ON "service_api_credentials" ("key_prefix");
CREATE INDEX "service_api_credentials_revoked_at_index" ON "service_api_credentials" ("revoked_at");
CREATE INDEX "service_api_credentials_service_id_index" ON "service_api_credentials" ("service_id");
CREATE INDEX "service_api_credentials_service_id_kind_index" ON "service_api_credentials" ("service_id", "kind");
ALTER TABLE "service_database_connections" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "service_database_connections_service_id_unique" ON "service_database_connections" ("service_id");
ALTER TABLE "service_gateway_provisions" ADD PRIMARY KEY ("id");
CREATE INDEX "service_gateway_provisions_public_slug_index" ON "service_gateway_provisions" ("public_slug");
CREATE UNIQUE INDEX "service_gateway_provisions_service_id_unique" ON "service_gateway_provisions" ("service_id");
CREATE INDEX "service_gateway_provisions_status_index" ON "service_gateway_provisions" ("status");
ALTER TABLE "service_plans" ADD PRIMARY KEY ("id");
CREATE INDEX "service_plans_service_id_foreign" ON "service_plans" ("service_id");
ALTER TABLE "services" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "services_slug_unique" ON "services" ("slug");
ALTER TABLE "sessions" ADD PRIMARY KEY ("id");
CREATE INDEX "sessions_last_activity_index" ON "sessions" ("last_activity");
CREATE INDEX "sessions_user_id_index" ON "sessions" ("user_id");
ALTER TABLE "site_meta" ADD PRIMARY KEY ("id");
CREATE INDEX "site_meta_meta_key_index" ON "site_meta" ("meta_key");
CREATE INDEX "site_meta_site_id_foreign" ON "site_meta" ("site_id");
ALTER TABLE "site_services" ADD PRIMARY KEY ("id");
CREATE INDEX "site_services_service_id_foreign" ON "site_services" ("service_id");
CREATE INDEX "site_services_site_id_foreign" ON "site_services" ("site_id");
CREATE INDEX "site_services_user_id_foreign" ON "site_services" ("user_id");
ALTER TABLE "sites" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "sites_domain_unique" ON "sites" ("domain");
CREATE INDEX "sites_subscription_id_foreign" ON "sites" ("subscription_id");
CREATE INDEX "sites_user_id_foreign" ON "sites" ("user_id");
ALTER TABLE "subscriptions" ADD PRIMARY KEY ("id");
CREATE INDEX "subscriptions_plan_id_foreign" ON "subscriptions" ("plan_id");
CREATE INDEX "subscriptions_user_id_foreign" ON "subscriptions" ("user_id");
ALTER TABLE "task_jobs" ADD PRIMARY KEY ("id");
CREATE INDEX "task_jobs_site_id_foreign" ON "task_jobs" ("site_id");
CREATE INDEX "task_jobs_task_type_index" ON "task_jobs" ("task_type");
ALTER TABLE "team_chat_read_cursors" ADD PRIMARY KEY ("id");
CREATE INDEX "team_chat_read_cursors_owner_id_index" ON "team_chat_read_cursors" ("owner_id");
CREATE INDEX "team_chat_read_cursors_owner_id_last_read_message_id_index" ON "team_chat_read_cursors" ("owner_id", "last_read_message_id");
CREATE UNIQUE INDEX "team_chat_read_cursors_owner_id_user_id_unique" ON "team_chat_read_cursors" ("owner_id", "user_id");
ALTER TABLE "team_messages" ADD PRIMARY KEY ("id");
CREATE INDEX "team_messages_owner_id_created_at_index" ON "team_messages" ("owner_id", "created_at");
CREATE INDEX "team_messages_owner_id_id_index" ON "team_messages" ("owner_id", "id");
CREATE INDEX "team_messages_owner_id_index" ON "team_messages" ("owner_id");
CREATE INDEX "team_messages_user_id_foreign" ON "team_messages" ("user_id");
ALTER TABLE "transactions" ADD PRIMARY KEY ("id");
CREATE INDEX "transactions_reference_id_index" ON "transactions" ("reference_id");
CREATE INDEX "transactions_wallet_id_foreign" ON "transactions" ("wallet_id");
ALTER TABLE "usage_logs" ADD PRIMARY KEY ("id");
CREATE INDEX "usage_logs_metric_key_index" ON "usage_logs" ("metric_key");
CREATE INDEX "usage_logs_subscription_id_foreign" ON "usage_logs" ("subscription_id");
ALTER TABLE "user_meta" ADD PRIMARY KEY ("id");
CREATE INDEX "user_meta_meta_key_index" ON "user_meta" ("meta_key");
CREATE INDEX "user_meta_user_id_foreign" ON "user_meta" ("user_id");
ALTER TABLE "users" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "users_email_unique" ON "users" ("email");
CREATE INDEX "users_is_system_index" ON "users" ("is_system");
CREATE INDEX "users_manager_id_index" ON "users" ("manager_id");
CREATE INDEX "users_parent_id_index" ON "users" ("parent_id");
CREATE INDEX "users_role_index" ON "users" ("role");
CREATE INDEX "users_status_index" ON "users" ("status");
ALTER TABLE "wallets" ADD PRIMARY KEY ("id");
CREATE UNIQUE INDEX "wallets_user_id_unique" ON "wallets" ("user_id");
ALTER TABLE "wp_options" ADD PRIMARY KEY ("id");
CREATE INDEX "wp_options_autoload_index" ON "wp_options" ("autoload");
CREATE UNIQUE INDEX "wp_options_option_name_unique" ON "wp_options" ("option_name");

ALTER TABLE "agent_messages" ADD CONSTRAINT "agent_messages_run_id_foreign" FOREIGN KEY ("run_id") REFERENCES "agent_runs" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "agent_messages" ADD CONSTRAINT "agent_messages_thread_id_foreign" FOREIGN KEY ("thread_id") REFERENCES "agent_threads" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "agent_runs" ADD CONSTRAINT "agent_runs_thread_id_foreign" FOREIGN KEY ("thread_id") REFERENCES "agent_threads" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_action_executions" ADD CONSTRAINT "automation_action_exec_execution_fk" FOREIGN KEY ("automation_execution_id") REFERENCES "automation_executions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_action_executions" ADD CONSTRAINT "automation_action_exec_rule_action_fk" FOREIGN KEY ("automation_rule_action_id") REFERENCES "automation_rule_actions" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "automation_executions" ADD CONSTRAINT "automation_executions_event_fk" FOREIGN KEY ("business_event_id") REFERENCES "business_events" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_executions" ADD CONSTRAINT "automation_executions_rule_fk" FOREIGN KEY ("automation_rule_id") REFERENCES "automation_rules" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "automation_node_executions" ADD CONSTRAINT "automation_node_exec_execution_fk" FOREIGN KEY ("automation_execution_id") REFERENCES "automation_executions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_node_executions" ADD CONSTRAINT "automation_node_exec_node_fk" FOREIGN KEY ("automation_rule_node_id") REFERENCES "automation_rule_nodes" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "automation_rule_actions" ADD CONSTRAINT "automation_rule_actions_rule_fk" FOREIGN KEY ("automation_rule_id") REFERENCES "automation_rules" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_rule_edges" ADD CONSTRAINT "automation_rule_edges_rule_fk" FOREIGN KEY ("automation_rule_id") REFERENCES "automation_rules" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_rule_nodes" ADD CONSTRAINT "automation_rule_nodes_rule_fk" FOREIGN KEY ("automation_rule_id") REFERENCES "automation_rules" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_rule_version_edges" ADD CONSTRAINT "automation_rule_version_edges_ver_fk" FOREIGN KEY ("automation_rule_version_id") REFERENCES "automation_rule_versions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_rule_version_nodes" ADD CONSTRAINT "automation_rule_version_nodes_ver_fk" FOREIGN KEY ("automation_rule_version_id") REFERENCES "automation_rule_versions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "automation_rule_versions" ADD CONSTRAINT "automation_rule_versions_rule_fk" FOREIGN KEY ("automation_rule_id") REFERENCES "automation_rules" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "invoices" ADD CONSTRAINT "invoices_order_id_foreign" FOREIGN KEY ("order_id") REFERENCES "orders" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "model_has_permissions" ADD CONSTRAINT "model_has_permissions_permission_id_foreign" FOREIGN KEY ("permission_id") REFERENCES "permissions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "model_has_roles" ADD CONSTRAINT "model_has_roles_role_id_foreign" FOREIGN KEY ("role_id") REFERENCES "roles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "orders" ADD CONSTRAINT "orders_plan_id_foreign" FOREIGN KEY ("plan_id") REFERENCES "service_plans" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "orders" ADD CONSTRAINT "orders_user_id_foreign" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "prompt_result_routing_attempts" ADD CONSTRAINT "prompt_result_routing_attempts_prompt_result_id_foreign" FOREIGN KEY ("prompt_result_id") REFERENCES "prompt_results" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "prompt_results" ADD CONSTRAINT "prompt_results_prompt_id_foreign" FOREIGN KEY ("prompt_id") REFERENCES "prompts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "prompt_versions" ADD CONSTRAINT "prompt_versions_prompt_id_foreign" FOREIGN KEY ("prompt_id") REFERENCES "prompts" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "role_has_permissions" ADD CONSTRAINT "role_has_permissions_permission_id_foreign" FOREIGN KEY ("permission_id") REFERENCES "permissions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "role_has_permissions" ADD CONSTRAINT "role_has_permissions_role_id_foreign" FOREIGN KEY ("role_id") REFERENCES "roles" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "seo_ai_models" ADD CONSTRAINT "seo_ai_models_api_connection_id_foreign" FOREIGN KEY ("api_connection_id") REFERENCES "api_connections" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "service_api_credentials" ADD CONSTRAINT "service_api_credentials_service_id_foreign" FOREIGN KEY ("service_id") REFERENCES "services" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "service_database_connections" ADD CONSTRAINT "service_database_connections_service_id_foreign" FOREIGN KEY ("service_id") REFERENCES "services" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "service_plans" ADD CONSTRAINT "service_plans_service_id_foreign" FOREIGN KEY ("service_id") REFERENCES "services" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "site_meta" ADD CONSTRAINT "site_meta_site_id_foreign" FOREIGN KEY ("site_id") REFERENCES "sites" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "site_services" ADD CONSTRAINT "site_services_service_id_foreign" FOREIGN KEY ("service_id") REFERENCES "services" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "site_services" ADD CONSTRAINT "site_services_site_id_foreign" FOREIGN KEY ("site_id") REFERENCES "sites" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "site_services" ADD CONSTRAINT "site_services_user_id_foreign" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sites" ADD CONSTRAINT "sites_subscription_id_foreign" FOREIGN KEY ("subscription_id") REFERENCES "subscriptions" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "sites" ADD CONSTRAINT "sites_user_id_foreign" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "subscriptions" ADD CONSTRAINT "subscriptions_plan_id_foreign" FOREIGN KEY ("plan_id") REFERENCES "service_plans" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "subscriptions" ADD CONSTRAINT "subscriptions_user_id_foreign" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "task_jobs" ADD CONSTRAINT "task_jobs_site_id_foreign" FOREIGN KEY ("site_id") REFERENCES "sites" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "team_messages" ADD CONSTRAINT "team_messages_user_id_foreign" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "transactions" ADD CONSTRAINT "transactions_wallet_id_foreign" FOREIGN KEY ("wallet_id") REFERENCES "wallets" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "usage_logs" ADD CONSTRAINT "usage_logs_subscription_id_foreign" FOREIGN KEY ("subscription_id") REFERENCES "subscriptions" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "user_meta" ADD CONSTRAINT "user_meta_user_id_foreign" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;
ALTER TABLE "users" ADD CONSTRAINT "users_manager_id_foreign" FOREIGN KEY ("manager_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE SET NULL;
ALTER TABLE "wallets" ADD CONSTRAINT "wallets_user_id_foreign" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON UPDATE NO ACTION ON DELETE CASCADE;

INSERT INTO "migrations" ("migration", "batch") VALUES ('0001_01_01_000000_create_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('0001_01_01_000001_create_cache_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('0001_01_01_000002_create_jobs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_06_124104_create_personal_access_tokens_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_124742_add_role_and_status_to_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_125322_create_wallets_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_125430_create_transactions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_125524_create_services_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_125525_create_service_plans_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_125527_create_orders_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_125530_create_invoices_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_133137_create_subscriptions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_133138_create_usage_logs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_133603_create_sites_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_133604_create_site_services_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_133627_create_site_meta_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_133648_create_task_jobs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_07_135741_add_google_id_to_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_09_025321_add_ssl_to_sites_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_13_140000_create_frontend_projects_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_14_100000_add_router_proxy_auto_port_to_frontend_projects', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_02_16_100000_create_wp_options_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_03_06_100000_drop_url_from_sites_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_18_120000_create_api_connections_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_05_27_181500_add_seo_role_to_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_01_100000_create_seo_ai_models_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_08_100000_create_notifications_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_12_120000_create_team_messages_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_12_140000_add_attachment_to_team_messages_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_17_100000_create_seo_database_connections_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_17_110000_create_seo_connection_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_19_100000_add_bound_fields_to_site_services_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_06_25_092000_create_user_meta_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_02_120000_release_domains_on_soft_deleted_sites', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_12_120000_add_connection_type_to_api_connections', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_12_120100_create_seo_extended_provider_connections_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_23_140000_create_core_automation_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_07_29_100000_add_manager_id_to_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_04_230000_add_operational_fields_to_notifications_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_210000_drop_generic_automation_from_omi_seo_ai', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_210100_drop_dead_shell_tables_from_omi_seo_ai', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_10_210200_drop_frontend_projects_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_11_120000_create_team_chat_read_cursors_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_11_120100_create_support_tickets_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_16_120000_create_ai_routing_capability_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_16_140000_ensure_connection_type_on_api_connections', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_18_120000_create_client_control_state_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_18_120100_create_client_control_commands_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_24_100000_create_ai_runtime_health_states_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_08_28_140000_add_is_system_to_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_05_100000_create_seeding_database_connections_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_05_120000_add_service_key_to_services_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_05_120100_create_service_database_connections_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_05_120200_migrate_legacy_service_database_connections', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_08_100000_add_paid_locked_to_api_connections', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_10_100000_add_paid_lock_reasons_to_api_connections', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_12_110000_add_wallet_balance_fields_to_api_connections_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_14_021503_create_permission_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_14_030000_backfill_addon_permissions_from_legacy', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_14_031000_change_users_role_default_to_staff', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_14_120000_drop_legacy_seo_role_from_users_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_22_100000_drop_retired_legacy_service_db_credential_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_26_100000_create_service_api_credentials_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_27_200000_create_agent_apps_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_27_200001_create_agent_threads_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_27_200002_create_agent_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_27_200003_create_agent_messages_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_27_200004_seed_seo_ops_agent_app', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_28_120000_create_core_prompt_and_task_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_09_30_100000_create_industry_context_profiles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_01_120000_add_expires_at_to_industry_context_profiles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_02_100000_add_type_and_core_provenance_to_industry_context_profiles_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_05_130000_create_client_transfer_runs_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_100000_add_kind_to_service_api_credentials_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_100100_create_service_gateway_provisions_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_100200_create_local_entitlement_presentations_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_21_140000_create_h1_license_tables', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_24_090000_drop_support_tickets_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_24_160000_create_h1_client_notifications_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_10_27_080000_ensure_paid_locked_columns_on_api_connections', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_30_100000_create_external_agent_connections_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_11_30_110000_create_external_agent_checkpoints_table', 1);
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_03_130000_create_client_transfer_ledger_table', 1);

SELECT setval(pg_get_serial_sequence('"agent_apps"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "agent_apps"), 0), 1), (SELECT MAX("id") FROM "agent_apps") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"agent_messages"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "agent_messages"), 0), 1), (SELECT MAX("id") FROM "agent_messages") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"agent_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "agent_runs"), 0), 1), (SELECT MAX("id") FROM "agent_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"agent_threads"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "agent_threads"), 0), 1), (SELECT MAX("id") FROM "agent_threads") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"ai_model_capabilities"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "ai_model_capabilities"), 0), 1), (SELECT MAX("id") FROM "ai_model_capabilities") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"ai_provider_templates"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "ai_provider_templates"), 0), 1), (SELECT MAX("id") FROM "ai_provider_templates") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"ai_routing_profiles"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "ai_routing_profiles"), 0), 1), (SELECT MAX("id") FROM "ai_routing_profiles") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"ai_routing_targets"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "ai_routing_targets"), 0), 1), (SELECT MAX("id") FROM "ai_routing_targets") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"ai_runtime_health_states"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "ai_runtime_health_states"), 0), 1), (SELECT MAX("id") FROM "ai_runtime_health_states") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"api_connections"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "api_connections"), 0), 1), (SELECT MAX("id") FROM "api_connections") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_action_executions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_action_executions"), 0), 1), (SELECT MAX("id") FROM "automation_action_executions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_action_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_action_runs"), 0), 1), (SELECT MAX("id") FROM "automation_action_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_executions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_executions"), 0), 1), (SELECT MAX("id") FROM "automation_executions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_node_executions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_node_executions"), 0), 1), (SELECT MAX("id") FROM "automation_node_executions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_rule_actions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_rule_actions"), 0), 1), (SELECT MAX("id") FROM "automation_rule_actions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_rule_edges"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_rule_edges"), 0), 1), (SELECT MAX("id") FROM "automation_rule_edges") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_rule_nodes"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_rule_nodes"), 0), 1), (SELECT MAX("id") FROM "automation_rule_nodes") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_rule_version_edges"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_rule_version_edges"), 0), 1), (SELECT MAX("id") FROM "automation_rule_version_edges") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_rule_version_nodes"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_rule_version_nodes"), 0), 1), (SELECT MAX("id") FROM "automation_rule_version_nodes") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_rule_versions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_rule_versions"), 0), 1), (SELECT MAX("id") FROM "automation_rule_versions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_rules"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_rules"), 0), 1), (SELECT MAX("id") FROM "automation_rules") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"automation_scheduler_heartbeats"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "automation_scheduler_heartbeats"), 0), 1), (SELECT MAX("id") FROM "automation_scheduler_heartbeats") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"business_events"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "business_events"), 0), 1), (SELECT MAX("id") FROM "business_events") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"client_control_commands"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "client_control_commands"), 0), 1), (SELECT MAX("id") FROM "client_control_commands") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"client_control_state"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "client_control_state"), 0), 1), (SELECT MAX("id") FROM "client_control_state") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"client_transfer_ledger"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "client_transfer_ledger"), 0), 1), (SELECT MAX("id") FROM "client_transfer_ledger") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"client_transfer_runs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "client_transfer_runs"), 0), 1), (SELECT MAX("id") FROM "client_transfer_runs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"external_agent_checkpoints"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "external_agent_checkpoints"), 0), 1), (SELECT MAX("id") FROM "external_agent_checkpoints") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"external_agent_connections"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "external_agent_connections"), 0), 1), (SELECT MAX("id") FROM "external_agent_connections") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"failed_jobs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "failed_jobs"), 0), 1), (SELECT MAX("id") FROM "failed_jobs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"h1_client_notifications"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "h1_client_notifications"), 0), 1), (SELECT MAX("id") FROM "h1_client_notifications") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"h1_command_receipts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "h1_command_receipts"), 0), 1), (SELECT MAX("id") FROM "h1_command_receipts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"h1_credentials"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "h1_credentials"), 0), 1), (SELECT MAX("id") FROM "h1_credentials") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"h1_installations"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "h1_installations"), 0), 1), (SELECT MAX("id") FROM "h1_installations") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"industry_context_profiles"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "industry_context_profiles"), 0), 1), (SELECT MAX("id") FROM "industry_context_profiles") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"invoices"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "invoices"), 0), 1), (SELECT MAX("id") FROM "invoices") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"jobs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "jobs"), 0), 1), (SELECT MAX("id") FROM "jobs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"local_entitlement_presentations"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "local_entitlement_presentations"), 0), 1), (SELECT MAX("id") FROM "local_entitlement_presentations") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"migrations"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "migrations"), 0), 1), (SELECT MAX("id") FROM "migrations") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"orders"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "orders"), 0), 1), (SELECT MAX("id") FROM "orders") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"permissions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "permissions"), 0), 1), (SELECT MAX("id") FROM "permissions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"personal_access_tokens"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "personal_access_tokens"), 0), 1), (SELECT MAX("id") FROM "personal_access_tokens") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompt_result_routing_attempts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompt_result_routing_attempts"), 0), 1), (SELECT MAX("id") FROM "prompt_result_routing_attempts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompt_results"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompt_results"), 0), 1), (SELECT MAX("id") FROM "prompt_results") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompt_versions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompt_versions"), 0), 1), (SELECT MAX("id") FROM "prompt_versions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"prompts"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "prompts"), 0), 1), (SELECT MAX("id") FROM "prompts") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"roles"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "roles"), 0), 1), (SELECT MAX("id") FROM "roles") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_ai_models"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_ai_models"), 0), 1), (SELECT MAX("id") FROM "seo_ai_models") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_dataforseo_connections"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_dataforseo_connections"), 0), 1), (SELECT MAX("id") FROM "seo_dataforseo_connections") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_extended_provider_connections"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_extended_provider_connections"), 0), 1), (SELECT MAX("id") FROM "seo_extended_provider_connections") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_master_connections"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_master_connections"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_master_connections") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_gsc_property_mappings"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_gsc_property_mappings"), 0), 1), (SELECT MAX("id") FROM "seo_gsc_property_mappings") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_serp_provider_connections"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_serp_provider_connections"), 0), 1), (SELECT MAX("id") FROM "seo_serp_provider_connections") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"seo_tasks"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "seo_tasks"), 0), 1), (SELECT MAX("id") FROM "seo_tasks") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"service_api_credentials"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "service_api_credentials"), 0), 1), (SELECT MAX("id") FROM "service_api_credentials") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"service_database_connections"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "service_database_connections"), 0), 1), (SELECT MAX("id") FROM "service_database_connections") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"service_gateway_provisions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "service_gateway_provisions"), 0), 1), (SELECT MAX("id") FROM "service_gateway_provisions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"service_plans"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "service_plans"), 0), 1), (SELECT MAX("id") FROM "service_plans") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"services"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "services"), 0), 1), (SELECT MAX("id") FROM "services") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"site_meta"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "site_meta"), 0), 1), (SELECT MAX("id") FROM "site_meta") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"site_services"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "site_services"), 0), 1), (SELECT MAX("id") FROM "site_services") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"sites"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "sites"), 0), 1), (SELECT MAX("id") FROM "sites") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"subscriptions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "subscriptions"), 0), 1), (SELECT MAX("id") FROM "subscriptions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"task_jobs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "task_jobs"), 0), 1), (SELECT MAX("id") FROM "task_jobs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"team_chat_read_cursors"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "team_chat_read_cursors"), 0), 1), (SELECT MAX("id") FROM "team_chat_read_cursors") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"team_messages"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "team_messages"), 0), 1), (SELECT MAX("id") FROM "team_messages") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"transactions"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "transactions"), 0), 1), (SELECT MAX("id") FROM "transactions") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"usage_logs"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "usage_logs"), 0), 1), (SELECT MAX("id") FROM "usage_logs") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"user_meta"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "user_meta"), 0), 1), (SELECT MAX("id") FROM "user_meta") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"users"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "users"), 0), 1), (SELECT MAX("id") FROM "users") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"wallets"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "wallets"), 0), 1), (SELECT MAX("id") FROM "wallets") IS NOT NULL);
SELECT setval(pg_get_serial_sequence('"wp_options"', 'id'), GREATEST(COALESCE((SELECT MAX("id") FROM "wp_options"), 0), 1), (SELECT MAX("id") FROM "wp_options") IS NOT NULL);
