# Agent Runtime V2 — Structured RAG and Context Engineering

> Status: Phase 1 vertical slice implemented locally; not deployed  
> Owner: `omnichannel-addons/agent-runtime`  
> Date: 2026-11-28  
> GSC: explicitly excluded from V2 planning and evaluation

## Delivery status

### V2.3 test deployment and Round 3 handoff

Published inventory, export and ranked audit share the stored `publish` and
`published` aliases. Returned rows retain the original status. Dataset requests
return `dataset_ready` with an authenticated JSONL manifest. Its preview contains
the first successfully written rows in article ID order and is bounded to 25
rows. The response carries the artifact at `data.dataset_manifest` and returns
no model input for dataset requests. The row cap, matched total and preview count
describe separate stages.

Ranked audit requires both a stored score and a persisted rule assessment. The
published-post and canonical focus-keyword scopes apply before ranking. SQL
reports audited, unaudited and ranking-eligible counts and selects at most
25 candidates. A stored zero remains valid within that eligible set. Ranking
direction follows the requested low or high score.

Relationship evidence attaches bounded keyword focus-article bindings to ranked
or multi-source article candidates. Each confirmed edge carries stable refs
and provenance from keyword metadata and site-scoped topic membership. An
absent edge can reflect the bounded lookup and does not establish that relevant
content is absent. Structured Model Input retains these edges and the context
stage reports entity counts separately from nested record counts.

On 28/11/2026 the test VPS smoke confirmed 25 retained edges on site 3
(24 linked to a topic), six on site 6 (five linked to a topic), and one
focus binding without topic membership on site 5. The prompt sanitizer strips
UI navigation URLs while preserving identifiers and provenance. Site 6 run
`01M8H19F8NNP3ASWC7JXE4NXXG` completed retrieval in 5,212 ms at 66.5 MiB PHP
peak. Site 3 reached 21,068 ms retrieval during the smoke.

Ranked results passed ascending and descending checks. The JSONL checks passed
for 3, 125 and 250 records, including checksum, preview membership and
authentication. Site 3 matched 1,039 published records. The QA response reported
zero Decision and Answer model calls. The pre-change rollback snapshot is
`/www/wwwroot/_backups/rag-v23-20261128T191022.tar.gz` (14 runtime files).

Use the existing authenticated Input Only endpoint for Dots Round 3. Compare
`model_input.messages` with evidence by stable references and provenance.
Check audit direction and the audited/eligible denominators, use
`data.dataset_manifest` for downloads, and record PHP peak with retrieval active.
Relationship evidence covers stored focus bindings for bounded candidates.
Additional related-article and group edges are outside the verified contract.

### V2.2 QA deployment — 28/11/2026

Structured Input Only uses the context builder as its row budget authority. The
model-input projector sanitizes the bounded bundle without a second row cap and
adds an analysis task. The legacy projection path retains its row caps.

Large article inventory requests can return a private JSONL package. Read
`data.dataset_manifest` from Input Only and download its URL with the existing QA
Bearer credential. The download route rechecks site access. The manifest reports
requested, matched, exported and omitted rows, checksum, size and expiry.

The test VPS already matched the 12-file local runtime manifest. All 12 files
passed PHP 8.3 lint. The pre-change snapshot is
`/www/wwwroot/_backups/rag-v22-runtime-20261128T171350.tar.gz`.
The deployment updated only `SeoAuditAgentReadService.php` to expose the stored
SQL ranking score separately from the audit detail score. Rollback of this
deployment requires restoring only that file from the snapshot.

HTTPS smoke tests passed on sites 5, 3 and 6. Exact keyword lookup resolved one
topic and zero directly linked focus articles for the sampled keyword.
Topic analysis returned 14 DNA rows and Model Input. Ranked audit and keyword
coverage both returned evidence. The post-deploy smoke verified ascending
`ranking_score` in evidence and Model Input, with a maximum of 25 published
posts. Site 6 retrieval took 5,361 ms and reported a PHP peak of 64.5 MiB
(run `01M8GTDKQG34HZ3101930CEGJ5`). The earlier site 6 smoke peaked at 82.5 MiB.
The 250-row JSONL download matched its manifest SHA-256. Anonymous download
returned 401 and an out-of-scope Input Only request returned 403. Smoke responses
reported zero Decision/Answer calls.

Dots Round 2 can replay all 39 cases via `POST /api/agent-qa/v1/input-only`.
Evaluate `model_input.messages`, including retained relationships, source
limitations and evidence relevance. Record run IDs and peak PHP memory. For bulk
cases, compare the authenticated JSONL with the manifest. Interpret absent
focus articles as missing recorded bindings. A stored ranking score of zero
alone does not establish a specific audit finding.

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


## V2.4 — Shared Retrieval & External SEO Analysis (2026-12-03)

Status: deployed to the test VPS and smoke-tested; not committed. Deployment evidence lives in the SEO-OPS reports folder (`SEO-OPS-V2.4-Shared-Retrieval-External-SEO-Analysis-Deployment-2026-12-03.md`).

### Shared relationship evidence

`Omnichannel\Addons\Seo\Services\Access\ArticleRelationshipResolver` (schema `seo.access.relationships.v2`) is the single source of article relationships. `SeoAccessBusinessModulesComposer::articleRelationships()` delegates to it for ranked audit (`low_score` / `high_score`) and `task=relationship_context`. The Internal Agent, QA Input Only and the External Agent therefore all receive the same evidence.

- Bounded queries: ≤25 articles, ≤200 binding rows, ≤25 edges, ≤15 topics, ≤5 DNA and ≤5 related articles per topic, ≤400 topic-keyword scan.
- `article_coverage[].focus_binding` is `confirmed`, `unlinked`, or `unknown` (binding lookup truncated). Answers must not present `unknown` as `unlinked`.
- `edges[]` are of type `keyword_focus_article`, with topic, keyword group and provenance. `topics[]` carry DNA total + sample and `related_articles` (`same_topic_focus_article`, `scan_truncated`). Relationships are never inferred from title similarity.

`QueryUnderstandingService`: a typed ref (`article:N`, `topic:N`, `keyword:N`) or a quoted entity in the current message replaces entities carried over from history.

### External SEO Analysis on the existing gateway

- Scope `seo:analysis:read` (read-only, opt-in). `ExternalAgentScopeCatalog::defaultScopes()` stays the three Content Project scopes, so existing connections do not gain it.
- Contract `App\Api\ExternalAgent\Contracts\ExternalAgentSeoAnalysisProvider`. It is implemented by `Omnichannel\Addons\AgentRuntime\ExternalAgent\ExternalAgentSeoAnalysisService` and bound in `AgentRuntimeServiceProvider`.
- Tools, listed and callable only with the scope; every result carries `mutated:false`:
  - `seo.site_list`
  - `seo.data_read`: resources `site`, `articles` (+`task`), `keyword_inventory`, `keywords`, `topics`, `internal_links`, `external_links`, `content_projects`
  - `seo.context_prepare`: `StructuredRagPipeline`, no Decision/Answer model call
  - `seo.dataset_export`, `seo.dataset_read`: paged JSONL read; `download_url` is not exposed
- Site = connection site scope ∩ `SiteAccess` of the account owner. The auth middleware also rejects an out-of-scope `site_id` (`external_agent_site_scope_denied`). Datasets are bound to the manifest `site_ref`.
- Errors without a domain code (403/404/409/424/503 or a storage error) never echo the exception message, because transport errors can contain the internal SEO Access URL with its temporary token. HTTP client timeouts map to `-32000` / 503 `temporary_error`; any other such error maps to `-32603` / 500.
- The Agent ZIP (`ExternalAgentGuidePackage`) auto-discovers `resources/external-agent/seo-analysis/`. `improve-via-content-project.md` maps analysis to the Content Project actions, which need `article:result:write` and user confirmation. No MCP tool creates a Content Project.

### Verified on the test VPS (2026-12-03)

- PHP peak per request: 64.5–66.5 MiB against `memory_limit` 128M (unchanged).
- Relationship counts in retrieved evidence equal those in `model_input.messages` for sites 3, 5 and 6.
- Known latency: site 3 ranked audit takes ~14 s inside `rankedPublishedPosts`, so the request lands near the 20 s SEO Access timeout (backlog B19).

Changed components (V2.4): `seo/Services/Access/ArticleRelationshipResolver`, `SeoAccessBusinessModulesComposer`, `agent-runtime/ExternalAgent/ExternalAgentSeoAnalysisService`, `AgentRuntimeServiceProvider`, `StructuredRag/DatasetPackageWriter::rows()`, `StructuredRag/QueryUnderstandingService`, client `app/Api/ExternalAgent/{ExternalAgentScopeCatalog, ExternalAgentMcpController, Contracts/ExternalAgentSeoAnalysisProvider}`, `resources/external-agent/**`.

### V2.4 supplement — gateway error boundary and Agent Context discovery (2026-12-03)

**Error boundary.** `App\Api\ExternalAgent\ExternalAgentResponseSanitizer` is the single guard for every MCP tool, Content Project and SEO Analysis alike.
- `rpcError()` scrubs the message and data: SEO Access URLs, `access_tmp_*`, `ext_agent_*` keys, bearer tokens, `sk-`/`rk-` keys, credential query parameters and assignments, and absolute server paths.
- `rpcToolSuccess()` scrubs only SEO-OPS-internal credential shapes, so article content that an agent may write back is never altered.
- `mapDomainException()` and `prompt.get` first turn infrastructure failures (HTTP client, Guzzle, PSR-18, Symfony HttpClient, `\Error`, `ErrorException`) into fixed messages: `-32000`/503 for timeouts, otherwise `-32603`/500.
- Business errors keep their existing codes and messages.
- The only boundary log is `external_agent.mcp.tool_failed {tool, connection_id, exception, code}`, which never includes the exception message.

**Agent Context discovery** (public documentation, no credential; MCP auth unchanged):
- `GET /api/v1/external-agent/context` returns the manifest (`seo-ops.agent-context.v1`): modules with SKILL.md entry point, README, `required_scopes`/`write_scopes` taken from SKILL.md frontmatter, per-file URL + sha256, ZIP URL, `content_sha256`, `etag`.
- `GET …/context/files/{path}.md` serves a whitelisted package file. `GET …/context/package.zip` serves the same ZIP as the admin download.
- Built by `ExternalAgentContextCatalog` on top of `ExternalAgentGuidePackage`, so `resources/external-agent/` stays the single source.
- Paths resolve only against the package's file list, so the filesystem is never looked up.
- Responses carry `ETag`/`X-Agent-Context-Version` and honour `If-None-Match` with 304. The content hash changes whenever any distributed file changes.
- The connection UI shows the Agent Context URL with a copy button. Guide docs use the placeholder `%%AGENT_CONTEXT_URL%%`.
- Tests may point the guide at a temporary copy with `config('external_agent.guide_path')`; production always uses `resources/external-agent/`.
