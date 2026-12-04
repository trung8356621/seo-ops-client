# Task prompt — Generate articles by Content Project

Module: Content Project · Rules: [SKILL.md](SKILL.md) (§5 Prompt workflow, §5a Specialized steps, §6 Bulk Generate, §7 Skip, §8 Resume, §10 Idempotency, §11 Errors, §12 Security)

## Goal

Generate the articles of one Content Project, one item at a time, starting from the SEO-OPS checkpoint, and save each result through MCP.

## When to use

"Gen Content Project 901", "Gen project 901", "Gen dự án 901", "Generate Content Project 901".
For "gen tiếp / tiếp tục Content Project …" use [generator-continue.md](generator-continue.md) instead.

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Content Project ID | User's words | Required. A positive integer (e.g. "901", "#901", "CP 901"). If missing, or the user gives a project name instead of an ID, ask for the ID. Never guess it. |
| Regenerate already generated items | User's words | Optional, default **no**. Only yes when the user explicitly asks. |

MCP call values: `object_type: "project"`, `object_id: "<project ID as string>"`.

## Required scopes

`prompt:read`, `project:read`, `article:result:write`. Verify with `connection.ping` (`required_scope: "article:result:write"`). If missing, stop and tell the user which scope to add.

## Workflow

1. `prompt.get` once for the session; keep `versioning.bundle_sha256` and `versioning.steps` (SKILL.md §5).
2. `project.object_info(object_type="project", object_id="<ID>")`.
   - Not found / outside scope → tell the user and stop (SKILL.md §11).
   - `items.total` = 0 → tell the user the project has no items and stop.
   - `fingerprint_matched` is `false` → stop and ask the user to confirm before continuing (SKILL.md §8).
   - `next_index` = `total_items` → the project is already complete; report and stop.
3. Tell the user in one line what you are starting: project name and ID, total items, starting index.
4. Run the Bulk loop of SKILL.md §6 from `next_index` with `object_type: "project"`: `project.object_item` with `seek: "next_eligible"` (SEO-OPS passes already generated items) → act on `scan.stop_reason` → for an `eligible` item run Outline → Vocabulary → Paid Writing and the specialized steps the item's `specialized_features` requires (SKILL.md §5a; none when `any_required` is false), then save everything with ONE `article.result_write` + `bulk` (with `pass_from_index` from the seek) → seek again from the returned `checkpoint.next_index`.
5. Keep going until `next_index` = `total_items`, until an item is reported `in_progress` (report it and stop), or until the user stops you or a blocking error occurs.

## Expected result

A final report in the user's language: project, saved count, already-saved count, skipped items (task ID + reason), blocking errors, and the current checkpoint. If the run stopped early, tell the user they can say "Gen tiếp Content Project <ID>".

## Do not

- Do not load all items at once, jump ahead of the checkpoint, or keep your own progress list or retry queue.
- Do not generate items whose `variables_status.complete` is `false`; skip them as SKILL.md says.
- Do not generate or skip an item in progress, and do not regenerate already generated items unless the user explicitly asked.
- Do not call `project.object_item` / `project.item_skip` item by item to pass already generated items; use the seek.
- Do not hardcode or guess a project, task or article.
