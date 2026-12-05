# Task prompt — Generate articles by month

Module: Content Project · Rules: [SKILL.md](SKILL.md) (§5 Prompt workflow, §5a Specialized steps, §6 Bulk Generate, §7 Skip, §8 Resume, §10 Idempotency, §11 Errors, §12 Security)

## Goal

Generate the articles of every Content Project of one month inside the connection scope, one item at a time, starting from the SEO-OPS checkpoint, and save each result through MCP.

## When to use

"Gen bài tháng 9/2026", "Gen tháng 09/2026", "Generate all Content Projects for September 2026".
For "gen tiếp / tiếp tục tháng …" use [generator-continue.md](generator-continue.md) instead.

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Month | User's words | Required. Normalize to `YYYY-MM` (e.g. "tháng 9/2026", "T9/2026", "09/2026", "September 2026" → `2026-09`). If the year or month is missing or unclear, ask. Never assume the current month. |
| Regenerate already generated items | User's words | Optional, default **no**. Only yes when the user explicitly asks to regenerate existing articles of the month. |

MCP call values: `object_type: "month"`, `object_id: "<YYYY-MM>"`.

## Required scopes

`prompt:read`, `project:read`, `article:result:write`. Verify with `connection.ping` (`required_scope: "article:result:write"`). If missing, stop and tell the user which scope to add.

## Workflow

1. `prompt.get` once for the session; keep `versioning.bundle_sha256` and `versioning.steps` (SKILL.md §5).
2. `project.object_info(object_type="month", object_id=<YYYY-MM>)`.
   - `items.total` = 0 → tell the user the month has no items in scope and stop.
   - `fingerprint_matched` is `false` → stop and ask the user to confirm before continuing (SKILL.md §8).
   - `next_index` = `total_items` → the month is already complete; report and stop.
3. Tell the user in one line what you are starting: month, number of projects, total items, starting index.
4. Run the Bulk loop of SKILL.md §6 from `next_index`: `project.object_item` with `seek: "next_eligible"` (SEO-OPS passes already generated items) → act on `scan.stop_reason` → for an `eligible` item Outline → Vocabulary → Paid Writing via `prompt.step_input` → the specialized steps the item's `specialized_features` requires (SKILL.md §5a; none when `any_required` is false) → self-check → ONE `article.result_write` with `bulk` (with `pass_from_index` from the seek, and `specialized` + `specialized_features_fingerprint` when required) → seek again from the returned `checkpoint.next_index`. Use `project.item_skip` only for the cases SKILL.md §6–§7 allow.
5. Keep going until `next_index` = `total_items`, until an item is reported `in_progress` (report it and stop), or until the user stops you or a blocking error (SKILL.md §11) occurs.

## Expected result

A final report in the user's language: month, saved count, already-saved count, number of already generated items passed, skipped items (task ID + reason), items in progress or errors that stopped the run, and the current checkpoint (`next_index` / `total_items`). If the run stopped early, tell the user they can say "Gen tiếp tháng <M/YYYY>".

## Do not

- Do not load all items at once, jump ahead of the checkpoint, or keep your own progress list or retry queue.
- Do not generate items whose `variables_status.complete` is `false`; skip them as SKILL.md says.
- Do not generate or skip an item in progress, and do not regenerate already generated items unless the user explicitly asked.
- Do not call `project.object_item` / `project.item_skip` item by item to pass already generated items; use the seek.
- Do not hardcode or guess a month, project, task or article.
