# Task prompt — Choose articles to improve (or strongest assets)

Module: SEO Analysis · Rules: [SKILL.md](SKILL.md) (§3 `seo.data_read`, §4 Audit ranking and Relationships, §5 Workflow, §6 Handoff)

## Goal

Rank articles by stored SEO audit score and explain, with evidence, which ones to improve first (or which are the strongest assets). Read-only; produces a candidate list, never edits.

## When to use

"Bài nào điểm SEO thấp nhất?", "10 bài cần tối ưu trước", "Bài yếu cần sửa", "Tài sản SEO mạnh nhất", "Bài điểm cao nhất".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Website | User / connection | Required (SKILL §2). |
| Direction | User's words | Weak / need fixing → `low_score`; strongest / highest → `high_score`. |
| Count | User's words | Default 10, max 100. |
| Topic or keyword filter | User's words | Optional; resolve with `keyword-topic-analysis.md` steps first. |

## Required scopes

`seo:analysis:read`.

## Workflow

1. `seo.data_read` `articles` + `task: low_score` (or `high_score`) + `limit`.
2. Read `audit_counts`: report how many published posts are audited, unaudited and eligible. The ranking covers audited posts only.
3. Read `relationships`: for each candidate note `article_coverage.focus_binding` and the confirmed keyword/topic/group from `edges`; use `topics[].related_articles` to spot overlap or cannibalisation risks between articles of the same topic.
4. For the top candidates where the user wants detail, `seo.data_read` `articles` + `article_ref` (detail).
5. Analyse: why each article ranks where it does, what to fix, expected priority. Keep facts and your suggestions separate.
6. If the user wants to act (rewrite / regenerate), follow SKILL §6 → Content Project module.

## Expected result

Ranked table (rank, `article:<id>`, title, stored score, focus keyword / topic or "unlinked"/"unknown", main issue), the ranking universe (`universe.eligible_total`, `excluded`, tie-breaker), prioritized recommendations, limitations. More than 25 rows: continue with `offset = pagination.next_offset`.

## Do not

- Do not treat a missing score as 0 or rank unaudited articles.
- Do not invent keyword bindings from similar titles.
- Do not call any write tool from this task.
