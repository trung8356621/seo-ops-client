# Task prompt — Regenerate articles by Article ID

Module: Content Project · Rules: [SKILL.md](SKILL.md) (§5 Prompt workflow, §5a Specialized steps, §9 Single Generate, §10 Idempotency, §11 Errors, §12 Security)

## Goal

Generate a new version of one or more existing Articles, each one separately, with the Single Generate workflow. Bulk checkpoints are never changed.

## When to use

"Gen lại bài 4239", "Viết lại bài 4239", "Gen lại các bài 4239, 4240, 4241", "Regenerate article 4239".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Article ID(s) | User's words | Required. One or more positive integers (e.g. "4239", "4239, 4240 và 4241"). Keep the user's order and remove duplicates. If the user writes a range ("từ 4239 đến 4245"), list the IDs back and confirm before starting. If no ID is given, ask. Never guess IDs and never take them from a month or project. |

## Required scopes

`prompt:read`, `project:read`, `article:result:write`.

Check write access **before** generating: `connection.ping` with `required_scope: "article:result:write"` must return `ok: true` **and** `article.result_write` must be in your tools. If the scope is granted but the tool is missing, stop before generating and ask the user to refresh the connector (SKILL.md §2 "Scope changes and the tool list"). Do not generate content you cannot save.

## Submitting artifacts that already exist

If Outline, Vocabulary and Article Body for this Article were already generated (earlier in this conversation, or provided by the user as files such as outline.md, vocabulary.md and article_body.md) and only the save step is missing (for example the write tool was not available yet), **do not regenerate**:

1. Use the existing artifacts exactly as they are. Do not rewrite, shorten or "improve" them.
2. `article.single(article_id)` → take the current `current_content.document_version` (it may have changed since generation).
3. `prompt.get` → compare `versioning.bundle_sha256` with the bundle used when the artifacts were generated. If it differs, or you do not know which bundle was used, tell the user and ask before submitting.
4. Confirm the target with the user if there is any doubt (Article ID, and Task ID if shown).
5. Submit with `article.result_write` as in step 2.5 below (new `request_id`, `result_target: { "article_id": <id> }`, `expected_document_version`, no `bulk`), then report the result.

## Workflow

1. `prompt.get` once for the session; keep `versioning.bundle_sha256` and `versioning.steps`.
2. For **each** Article ID, one at a time, in order:
   1. `article.single(article_id)`. Not found / outside scope → record it and move to the next ID.
   2. Keep `current_content.document_version`. If `variables_status.complete` is `false`, record the missing values for the report and move to the next ID (do not generate).
   3. Run Outline → Vocabulary → Paid Writing with `prompt.step_input` using `article_id` (SKILL.md §5), then the specialized steps the item's `specialized_features` requires (SKILL.md §5a; none when `any_required` is false).
   4. Self-check against the bundle's output contract and length rules.
   5. `article.result_write` with a **new** `request_id`, `result_target: { "article_id": <id> }`, the three artifacts, `specialized` + `specialized_features_fingerprint` when required, bundle hash/version and `expected_document_version` = `current_content.document_version`. **Never send `bulk`.**
   6. Check `status` (`saved` / `already_saved`). On `409` conflict, do not overwrite: report it and ask the user before trying again (SKILL.md §11).
3. A failure on one Article never stops the others.

## Expected result

A report per Article ID in the user's language: saved (new `document_version`, length validation outcome), already saved, or not done with the reason (not found, variables incomplete, conflict, validation failed, …).

## Do not

- Do not send `bulk` or call `project.item_skip`; Single mode never changes a Bulk checkpoint.
- Do not reuse a `request_id` for a different Article or a new attempt.
- Do not publish, unpublish or delete articles.
