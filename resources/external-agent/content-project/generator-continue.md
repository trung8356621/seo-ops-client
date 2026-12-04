# Task prompt — Continue generating (resume)

Module: Content Project · Rules: [SKILL.md](SKILL.md) (§6 Bulk Generate, §7 Skip, §8 Resume, §10 Idempotency, §11 Errors, §12 Security)

## Goal

Resume an interrupted or partial Bulk Generate of a month or a Content Project from the **latest checkpoint stored in SEO-OPS**, even if the previous run was done by another agent, another connection or another chat.

## When to use

"Gen tiếp tháng 9/2026", "Tiếp tục gen tháng 9", "Gen tiếp Content Project 901", "Làm tiếp phần còn lại", "Continue generating September 2026".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Scope | User's words | Required: a month (normalize to `YYYY-MM`, `object_type: "month"`) **or** a Content Project ID (`object_type: "project"`). If the user only says "gen tiếp", you may propose the scope used earlier in this conversation, but confirm it with the user first. If there is none, ask. |

## Required scopes

`prompt:read`, `project:read`, `article:result:write`.

## Workflow

1. **Ignore progress from chat history.** Never trust counts, indexes or "last item" remembered from earlier messages; they may be stale.
2. `project.object_info(object_type, object_id)` → read `last_generation_info` (this is the only source of progress).
   - No checkpoint yet (`last_processed_index` null, `next_index` 0) → tell the user nothing has been generated for this scope yet and start from index 0 (same as the by-month / by-project task).
   - `next_index` = `total_items` → already complete; report and stop.
   - `fingerprint_matched` is `false` → explain that the item list changed since the last run (items added, removed, archived or cancelled), so positions may have shifted. Continue only after the user confirms, using the **current** `items_fingerprint` (SKILL.md §8).
3. Fetch a fresh `prompt.get` bundle (SKILL.md §5, §8 step 4).
4. Tell the user in one line: scope, last action and time (`last_action`, `updated_at`), progress `next_index` / `total_items`.
5. Continue the Bulk loop of SKILL.md §6 from `next_index` with `seek: "next_eligible"`: SEO-OPS re-checks every item (positions may have shifted, items in progress last time may be finished now) and passes the already generated ones. Run the specialized steps the item's `specialized_features` requires (SKILL.md §5a; none when `any_required` is false) before the single `article.result_write`. An item still `in_progress` stops the run again: report it.

## Expected result

A final report in the user's language: scope, where you resumed, saved / already-saved / skipped counts (skipped with task ID + reason), number of already generated items passed, items in progress or errors that stopped the run, and the current checkpoint.

## Do not

- Do not restart from index 0 when a checkpoint exists, and do not skip ahead of `next_index` (except through `pass_from_index` from a seek).
- Do not skip an item that is still in progress unless the user explicitly decides so.
- Do not reuse an old `items_fingerprint` after a mismatch.
- Do not keep your own progress file, retry queue or failed-item list.
