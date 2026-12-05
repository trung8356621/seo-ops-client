# Task prompt — Analyse, choose articles, then hand off to Content Project

Module: SEO Analysis → Content Project · Rules: [SKILL.md](SKILL.md) (§5 Workflow, §6 Cross-module handoff) and [`../content-project/SKILL.md`](../content-project/SKILL.md)

## Goal

Analyse the website, select articles (or topics) to improve with evidence, get the user's confirmation, then use the existing Content Project workflow to regenerate or generate. This task never reimplements Content Project logic.

## When to use

"Phân tích website, chọn bài cần cải thiện rồi gen lại", "Tìm 3 bài yếu nhất và viết lại", "Đề xuất bài mới cho topic còn thiếu rồi tạo Content Project".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Website | User / connection | Required (SKILL §2). |
| Selection rule | User's words | e.g. weakest N, a topic, a keyword. Default: weakest 5 audited published posts. |
| Action | User's words | Regenerate existing articles, or generate an existing Content Project. |

## Required scopes

Analysis: `seo:analysis:read`. Action: `prompt:read`, `project:read`, `article:result:write` (checked by the Content Project task prompt).

## Workflow

1. Analysis with [`article-improvement.md`](article-improvement.md) and, when a topic or keyword is involved, [`keyword-topic-analysis.md`](keyword-topic-analysis.md).
2. Present the candidate list: `article:<id>`, title, evidence (score, binding, topic), what should improve.
3. **Stop and ask** the user to confirm the Article IDs and the action. No confirmation → end with the proposal.
4. On confirmation, switch module (SKILL §6):
   - Regenerate → [`../content-project/generator-regenerate.md`](../content-project/generator-regenerate.md) with the confirmed Article IDs, one at a time.
   - Existing Content Project or month → [`../content-project/generator-byproject.md`](../content-project/generator-byproject.md) / [`../content-project/generator-bymonth.md`](../content-project/generator-bymonth.md).
   - New Content Project → no MCP tool creates one: give the user the proposed items to create in SEO-OPS, then generate it with `../content-project/generator-byproject.md` once it exists.
5. If the connection lacks `article:result:write`, stop after step 3 and explain which scope the user must enable.

## Expected result

Analysis summary + confirmed candidate list, then the Content Project task result (or the proposal only, when not confirmed or not permitted).

## Do not

- Do not write anything before the user confirms the exact IDs.
- Do not pass analysis notes as prompt overrides; generation prompts always come from `prompt.get` / `prompt.step_input`.
