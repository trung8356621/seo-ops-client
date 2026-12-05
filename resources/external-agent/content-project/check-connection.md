# Task prompt — Check connection

Module: Content Project · Rules: [SKILL.md](SKILL.md) (§2 Connection, §3 Response format, §11 Error handling, §12 Security)

## Goal

Verify that this agent can reach the SEO-OPS External Agent MCP server, which permission scopes and site scope the connection has, and which Content Project functions the user can therefore use. Read-only.

## When to use

"Kiểm tra kết nối SEO-OPS", "Test kết nối", "Agent đã kết nối được chưa?", "Check the SEO-OPS connection", or before the first job of a session when you are not sure the MCP server is configured.

## Inputs

None. The MCP Server URL is `%%MCP_SERVER_URL%%`; the API Key is configured by the user in your platform's MCP settings. Never ask the user to paste the API Key into the chat.

## Required scopes

Any scope.

## Workflow

1. Confirm that an SEO-OPS MCP server is configured and reachable in your environment. If your platform has no MCP support, or the server is not configured, stop and tell the user what is missing (see the root `README.md`, section 2). Do not simulate a result.
2. Call `connection.ping` with no arguments.
3. Read `connection.status`, `connection.scopes`, `connection.read_only`, `connection.site_id` (null = all sites the account can access) and `connection.name`.
4. Call `tools/list` (or look at the tools your platform exposes to you) and note which tools are available.
5. Map scopes to functions:
   - `prompt:read` + `project:read` → audit an article.
   - `prompt:read` + `project:read` + `article:result:write` → generate by month, by project, continue, regenerate.
   - `seo:analysis:read` → SEO Analysis functions (see `../seo-analysis/README.md`).
6. Compare scopes with tools. If `article:result:write` is in `connection.scopes` (confirm with `connection.ping` + `required_scope: "article:result:write"` → `ok: true`) but `article.result_write` / `project.item_skip` are missing from your tools, the connector's tool list is stale (it was loaded before the scope was granted). Report this clearly and tell the user how to refresh it (SKILL.md §2 "Scope changes and the tool list"): new conversation, or disconnect/reconnect the SEO-OPS connector, and make sure those tools are enabled in the connector settings. Do not call it a permission error.
7. On an error, follow SKILL.md §11 and translate it into plain words (for example: key invalid or revoked → ask the user to check or re-issue the key in SEO-OPS; connection disabled → ask the user to activate it).

## Expected result

A short report in the user's language:

- Connection OK / not OK, connection name, site scope (one site ID or all accessible sites).
- Granted scopes and the functions they allow; which functions are unavailable and which scope the user must add in SEO-OPS to enable them.
- The list of SEO-OPS tools you can actually call. If a granted scope has no matching tools, say that the connector must be refreshed (not that permission is missing).

## Do not

- Do not run any generation workflow, write results or skip items.
- Do not print or repeat the API Key or the Authorization header.
