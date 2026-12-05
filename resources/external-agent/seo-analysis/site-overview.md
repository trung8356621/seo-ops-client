# Task prompt — Website SEO overview

Module: SEO Analysis · Rules: [SKILL.md](SKILL.md) (§2 Site selection, §3 Tools, §4 Evidence semantics, §5 Workflow)

## Goal

Give the user a factual overview of one website's SEO assets (content inventory, audit state, topic/keyword coverage, links, Content Project activity) and the main opportunities, citing SEO-OPS evidence. Read-only.

## When to use

"Tổng quan SEO website congtybalo.com", "Website site 3 đang thế nào?", "Tình trạng SEO hiện tại", "Nên tối ưu bài cũ hay viết bài mới?".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Website | User's words or connection scope | Required unless the connection has one site. Match a domain through `seo.site_list`; ask if unclear. |
| Focus | User's words | Optional (content, keywords, links, projects). Default: all. |

## Required scopes

`seo:analysis:read`.

## Workflow

1. Resolve the site (SKILL §2).
2. `seo.data_read` `site` → business context.
3. `seo.data_read` `articles` with `status: published`, `limit: 25` → read `pagination.total` for the real count; the rows are a sample.
4. `seo.data_read` `articles` + `task: low_score`, `limit: 10` → `universe` (published, audit scope, audited, eligible, excluded by reason) and the weakest eligible posts.
5. `seo.data_read` `topics` → topic coverage; add `keywords` if the user asks about keyword planning.
6. Only if the focus needs them: `internal_links`, `external_links`, `content_projects` (with `period` when the user names a month).
7. Alternatively for a broad question you may call `seo.context_prepare` with the user's question and use its `retrieved_evidence`; check `selected_capabilities` and fill gaps with `seo.data_read`.
8. Analyse and answer (SKILL §5 step 5).

## Expected result

Short summary, a facts table (metric, value, source ref, completeness), 3–5 prioritized opportunities each tied to evidence, and the limitations that matter (unaudited articles, truncated lists, unavailable sources).

## Do not

- Do not present sample counts as totals or unaudited articles as low quality.
- Do not use GSC, traffic or ranking positions; SEO-OPS does not return them here.
