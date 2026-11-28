# Agent Runtime V2 — Structured RAG and Context Engineering

> Status: Phase 1 vertical slice implemented locally; not deployed  
> Owner: `omnichannel-addons/agent-runtime`  
> Date: 2026-11-28  
> GSC: explicitly excluded from V2 planning and evaluation

## Delivery status

Implemented:

- Deterministic query understanding using current message plus bounded conversation history.
- Independent multi-capability planning through the existing capability catalog and catalog authorization.
- Existing SEO Access mint/read transport reused for one bounded multi-resource retrieval pass.
- Evidence deduplication, row/source/byte budgets, explicit truncation metadata and limitations.
- Real Answer Model input construction through the existing `AgentModelInputBuilder`.
- Authenticated `POST /api/agent-qa/v1/input-only`, persisted run/thread IDs, stage diagnostics, and guaranteed zero Decision/Answer model calls.
- Direct factual response path when `FactualAgentResponseComposer` can answer from evidence.

Designed but not implemented in this slice:

- Streaming dataset package creation/upload/download, TTL and cleanup.
- Production `/turns` cutover from closed-set routing to V2.
- New local classifier/reranker or Semantic service API changes.
- Durable stage-specific database schema and abandoned-run reaper.
- Aggregate endpoints not already exposed by SEO Access.

## Runtime architecture

```text
Message + bounded thread history
  -> QueryUnderstandingService
  -> StructuredRetrievalPlanner
     -> AgentCapabilityCatalog
     -> CatalogToolRouteAuthority
  -> RetrievalDecision (multiple modules)
  -> existing RetrievalPlanner / SeoAccessExecutor
  -> RetrievalBundle
  -> EvidenceContextBuilder
     -> dedupe
     -> bounded lists
     -> source and byte budgets
     -> limitations / truncation metadata
  -> FactualAgentResponseComposer (simple factual path)
     OR AgentModelInputBuilder (analysis path)
  -> production Answer gateway (future cutover)
     OR QA Input Only response (implemented)
```

Semantic score remains advisory and never grants authorization. V2 plans only capabilities that are known, selectable, available, non-mutating, and accepted by `CatalogToolRouteAuthority`.

## Data and capability map

| Requirement | Capability | SEO Access resource | Typical depth | Notes |
|---|---|---|---|---|
| Site facts | `site.knowledge` | `site` | summary | Site-scoped identity/context |
| Managed keywords | `keywords.inventory` | `keyword_inventory` | summary/evidence | Bounded by `per_page` |
| Keyword landscape | `keywords.landscape` | `keywords` | summary/evidence | Coverage and planning signals |
| Topic relationships/coverage | `keywords.relationship` | `topics`, `keywords` | evidence | Preserves topic refs and coverage |
| Article inventory | `articles.inventory` | `articles` | summary/evidence | Supports article ref/limit |
| Poor article candidates | `seo_audit.worst_articles` | `articles` | evidence | Existing audit read service |
| Internal links | `links.internal` | `internal_links` | summary/evidence | Read-only |
| External links | `links.external` | `external_links` | summary/evidence | Read-only |
| Content projects | `content_projects.read` | `content_projects` | summary/evidence | Read-only project state |

`site.network`, `industry.core`, mutations, and `content.topic_suggestions` are unavailable/not connected and are returned as missing requirements rather than silently substituted. GSC is never added to a V2 plan.

## Query understanding contract

`QueryUnderstanding` returns:

- `intent`: `general_knowledge`, `factual`, or `analysis`.
- `requiresRetrieval` and `requiresAnalysis` independently.
- resolved scope (`site`, `module`, `topic:*`, `article:*`).
- `depth`: `summary` or `evidence`.
- multi-label `dataRequirements`.
- entity refs and validated parameters.
- bounded-history resolution metadata.
- explicit limitations, including `gsc_excluded`.

This is an extensible deterministic baseline, not a closed question catalog. A future local classifier/reranker must preserve the same contract and pass the same tests before replacement.

## Retrieval strategy

- A plan may select multiple independent capabilities; no composite operation is created.
- One SEO Access token is minted and reused for plan steps.
- Existing resource-specific validation remains in `RetrievalPlanner` and `SeoAccessExecutor`.
- Missing/unavailable resources produce partial evidence and limitations; other successful sources remain usable.
- Aggregate/summary endpoints should be preferred when owners expose them. V2 does not calculate full-site counts by loading all records.

## Context engineering contract

`EvidenceContextBuilder`:

1. Deduplicates identical source/request pairs.
2. Preserves source status, request label, reason, and site scope.
3. Caps nested record lists and adds `_context_meta` with included/omitted counts.
4. Caps source count and serialized evidence bytes.
5. Emits explicit limitation codes instead of silently dropping evidence.
6. Passes the bounded `RetrievalBundle` to the existing evidence projector/model input builder.

Facts, limitations and missing requirements remain distinct. Missing data is never represented as zero.

## Resource budget

Defaults, configurable in `agent-runtime.structured_rag`:

| Budget | Default | Environment override |
|---|---:|---|
| Capabilities per plan | 5 | `AGENT_RAG_MAX_CAPABILITIES` |
| Evidence sources | 5 | `AGENT_RAG_MAX_SOURCES` |
| Records per nested list | 25 | `AGENT_RAG_MAX_RECORDS_PER_LIST` |
| Serialized evidence | 120,000 bytes | `AGENT_RAG_MAX_EVIDENCE_BYTES` |

These protect the current 192 MiB PHP request budget. They do not authorize upstream services to materialize unbounded collections; source modules still need SQL aggregation/projection/pagination for large-site endpoints.

## Large dataset packaging design

Not implemented in this slice. The planned boundary is a read-only `DatasetPackageWriter` that consumes paged/cursor iterators and writes JSONL/CSV incrementally. A manifest must include site/scope, purpose, source/schema, filters, row count, timestamps, relationships, truncation/sampling, checksum, size, expiry and missing data.

Packages require authenticated download references, site authorization recheck, maximum size, TTL and cleanup. Provider upload support must be explicit; a local path must never be placed in model input. No package may contain secrets.

## QA Input Only API

`POST /api/agent-qa/v1/input-only`

Authentication, allowed-site scope and rate limiting are inherited from `/api/agent-qa/v1`. Request:

```json
{
  "site_id": 6,
  "message": "Website nên tối ưu bài cũ hay phát triển nội dung mới?",
  "thread_ulid": "optional",
  "history": [{"role": "assistant", "content": "optional QA-supplied prior response"}]
}
```

QA-supplied history is labeled `qa_supplied_unverified`. It may resolve conversational references but is never inserted as retrieval evidence or allowed to bypass site/capability authorization.

Response includes original message, resolved scope/context, understanding, requirements, selected capabilities, parameters, evidence, limitations, missing requirements, budget, real model input, stage timings, run/thread IDs, and:

```json
{
  "model_execution": {
    "decision_model_called": false,
    "answer_model_called": false,
    "status": "not_called_input_only"
  }
}
```

Possible statuses: `no_retrieval_required`, `missing_capability`, `direct_response_ready`, `model_input_ready`. Input Only persists a normal completed run for auditability but never invokes either model gateway.

## Tests and current evidence

- `StructuredRagPipelineTest`: factual, multi-capability, follow-up, no-retrieval, large bounded/deduplicated evidence, and end-to-end real model input with fake SEO Access transport.
- `AgentQaApiTest`: authenticated Input Only request, run/thread IDs, completed run and both model-call flags false.
- Existing QA route behavior remains on `/turns`; production behavior has not been cut over.

No VPS/deployment integration has been run. The local tests prove the pipeline contract and model-call boundary, not production data quality or Dots acceptance.

## Deployment plan

1. Review and merge addon/client documentation changes; retain current QA authentication settings.
2. Deploy code without switching production `/turns` to V2.
3. Clear/rebuild Laravel config/route cache only as part of the approved deployment procedure.
4. Verify `POST /api/agent-qa/v1/input-only` on an allowed small site, then site 6; confirm memory, response bytes, stage timings and zero model attempts.
5. Give Dots Input Only access and run non-GSC regression plus unseen paraphrases/follow-ups.
6. Fix source aggregation/pagination gaps and tune budgets using measured evidence.
7. Approve production cutover separately; retain rollback to current coordinator path.

No migration is required for this slice.

## Dots handoff

Dots should evaluate query understanding, capability selection, precision/recall/sufficiency of evidence, context efficiency, cross-source consistency and follow-up resolution. Exclude all GSC-dependent baseline cases while retaining the original ZIP unchanged.

For each case, preserve `run_ulid`, `thread_ulid`, `site_id`, status, selected capabilities, limitations, budget and stage timings. Confirm the returned `model_input.messages` is the same prepared input intended for the Answer gateway. Do not score answer prose because Input Only performs no completion.

Required first set:

- Factual article/keyword counts and inventories.
- Whole-site old-content versus new-content comparison.
- Topic/keyword/article paraphrases with equivalent data needs.
- Follow-up such as “Vậy nhóm nào nên ưu tiên trước?”.
- Internal/external link questions.
- No-retrieval general SEO definitions.
- Site 6 large-data cases that previously exhausted PHP memory.
- Partial/unavailable source behavior and explicit limitations.

## Changed components

- `StructuredRag/QueryUnderstanding*`
- `StructuredRag/StructuredRetrievalPlanner`
- `StructuredRag/EvidenceContextBuilder`
- `StructuredRag/StructuredRagPipeline` and result DTOs
- `Http/AgentQaInputController`
- QA routes, service bindings and structured RAG config
- focused unit/API tests

