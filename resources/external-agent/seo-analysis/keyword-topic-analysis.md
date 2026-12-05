# Task prompt — Keyword and topic analysis

Module: SEO Analysis · Rules: [SKILL.md](SKILL.md) (§3 `seo.data_read`, §4 Relationships, §5 Workflow)

## Goal

Answer questions about keywords, topics, topic DNA and how they map to articles: which article targets a keyword, which keywords/topics lack a focus article, how well a topic is covered. Read-only.

## When to use

"Từ khóa "balo laptop" gắn bài nào?", "Topic balo du lịch có những từ khóa nào?", "Chủ đề nào còn thiếu bài?", "Phân tích topic:12", "Keyword nào chưa có bài?".

## Inputs

| Parameter | Source | Rule |
|---|---|---|
| Website | User / connection | Required (SKILL §2). |
| Keyword / topic / article | User's words | Optional entity: phrase in quotes, `keyword:<id>`, `topic:<id>`, `article:<id>` or a topic name. The entity in the current message wins over earlier turns. |

## Required scopes

`seo:analysis:read`.

## Workflow

1. Entity lookup:
   - Keyword phrase → `seo.data_read` `keyword_inventory` + `query` (`search_mode: contains` only if the user asks for "chứa"/contains). `keyword_inventory` holds the real keywords; `keywords` is the topic landscape, never use it to look up a keyword.
   - Phrase of unknown type ("tra cụm …") → check `keyword_inventory` (exact), then `topics` + `query`, then `articles` + `query`; if more than one type matches exactly, list the refs and ask instead of choosing. If the type the user named has no match, say so before using another type.
   - `keyword:<id>` → `keyword_inventory` + `keyword_ref`.
   - Topic → `topics` + `topic_ref`, or `topics` + `query` (topic name).
   - Article → `articles` + `article_ref`.
2. Relationships for articles involved: `seo.data_read` `articles` + `task: relationship_context` (with `status: published` when relevant). Read `edges`, `article_coverage`, `topics[].dna`, `topics[].related_articles`.
3. Business subject without quotes ("balo quà tặng đặt may") → look the managed keyword up first (`keyword_inventory` + `query`), follow its `topic_ref` to `topics` + `topic_ref` for focus articles; scan the full landscape (`topics`, `keywords`, paged with `page`) only for site-wide coverage questions. Add `relationship_context` for the articles you discuss.
4. Analyse: confirmed bindings vs gaps (`unlinked`), unknowns, DNA facets not covered by the related articles, overlap between articles in one topic.

## Expected result

For an entity: what it is (ref, name), its confirmed relations (article / topic / keyword group with provenance), gaps and suggestions. For coverage: topics ranked by gap with evidence, and proposed new or improved articles clearly marked as proposals.

## Do not

- Do not state that content is missing only because `focus_binding` is `unlinked` or `unknown`; say the binding is not recorded.
- Do not create keyword/topic relations yourself.
