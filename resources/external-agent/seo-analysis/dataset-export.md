# Task prompt — Export a large article list

Module: SEO Analysis · Rules: [SKILL.md](SKILL.md) (§3 `seo.dataset_export` / `seo.dataset_read`, §4 Counts)

## Goal

Return a list of articles larger than one `seo.data_read` page (more than 100 rows) without loading everything at once. Read-only.

## When to use

"Liệt kê 200 bài đã xuất bản", "Xuất toàn bộ danh sách bài dạng JSONL", "Cho tôi danh sách tất cả bài viết".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Website | User / connection | Required (SKILL §2). |
| Status | User's words | Optional, e.g. `published`. |
| Count | User's words | Optional; the server applies its row cap. |

## Required scopes

`seo:analysis:read`.

## Workflow

1. `seo.dataset_export` with `status` / `limit`. Keep the user's filter: "bài xuất bản"/"đã xuất bản" → `status: published`; "bài nháp" → `draft`; no status words or "mọi trạng thái" → omit `status`. Check `dataset.filters.status` in the manifest matches the request.
2. Report `matched_total`, `exported`, `omitted`, `truncated` and `expires_at`. If `truncated`, tell the user how many rows were not exported.
3. Page with `seo.dataset_read` (`offset`, `limit` ≤ 100) until `next_offset` is null or you have what the user needs. Present rows as a table or file in your environment; keep `article_ref`.
4. For analysis on the rows (scores, relationships), use `seo.data_read` on the specific articles instead of re-exporting.

## Expected result

The list (or a file of it), with the manifest counts and any truncation stated plainly.

## Do not

- Do not claim the export is complete when `truncated` is true.
- Do not keep dataset IDs beyond `expires_at`; export again if needed.
