# Task prompt — Internal and external link analysis

Module: SEO Analysis · Rules: [SKILL.md](SKILL.md) (§3 `seo.data_read`, §4 Evidence semantics)

## Goal

Review the website's internal and external link inventory and suggest improvements, with evidence. Read-only.

## When to use

"Kiểm tra liên kết nội bộ", "Internal link của website thế nào?", "Bài nào thiếu link nội bộ?", "Liên kết ngoài đang trỏ đi đâu?".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Website | User / connection | Required (SKILL §2). |
| Link type | User's words | Internal, external or both (default both). |

## Required scopes

`seo:analysis:read`.

## Workflow

1. `seo.data_read` `internal_links` and/or `external_links`.
2. For per-article link counts, `seo.data_read` `articles` (full projection returns `internal_link_count`, `external_link_count` per article); for topic-level internal linking opportunities add `articles` + `task: relationship_context` and use `topics[].related_articles` (articles of the same topic that could link to each other).
3. Analyse: articles with few internal links, topic clusters without cross-links, external link patterns. Mark every suggested link as a proposal.

## Expected result

Summary of the link inventory (with completeness), list of link opportunities (source `article:<id>` → target `article:<id>`, reason, evidence), limitations.

## Do not

- Do not insert or edit links; there is no tool for it in this module.
