<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use Illuminate\Http\Request;

/**
 * MCP tool-name compatibility for native agent runtimes.
 *
 * Canonical External Agent tool names contain a dot (seo.site_list, connection.ping, ...). Several native
 * runtimes (e.g. Google Antigravity `agy`) prefix tool names with the server name and only accept
 * ^[a-zA-Z0-9_-]{1,64}$, so every dotted tool is dropped. A client opts in to dot-free names per request;
 * tools/list then advertises only the native alias (dot replaced by underscore), never both spellings.
 *
 * - Default (no opt-in): catalog and behaviour are unchanged for existing External Agent connections.
 * - tools/call accepts the canonical name or its alias in both modes and dispatches on the canonical name,
 *   so authorization, site scope, read-only enforcement and business services are untouched.
 *
 * Opt-in: header `X-SEO-OPS-Tool-Names: native` or query `?tool_names=native` on the MCP URL.
 */
final class ExternalAgentToolNaming
{
    public const HEADER = 'X-SEO-OPS-Tool-Names';

    public const QUERY = 'tool_names';

    public const STYLE_CANONICAL = 'canonical';

    public const STYLE_NATIVE = 'native';

    /** Accepted opt-in values (case-insensitive). */
    private const NATIVE_VALUES = ['native', 'underscore', 'snake'];

    /** Native runtimes that prefix "mcp_<server>_" still need room inside 64 characters. */
    private const NAME_PATTERN = '/^[a-zA-Z0-9_-]{1,64}$/';

    /** @var list<string> Every canonical tool name the MCP endpoint can dispatch. */
    public const CANONICAL_TOOLS = [
        'connection.ping',
        'prompt.get',
        'project.object_info',
        'project.object_item',
        'article.single',
        'prompt.step_input',
        'article.result_write',
        'project.item_skip',
        'seo.site_list',
        'seo.data_read',
        'seo.context_prepare',
        'seo.dataset_export',
        'seo.dataset_read',
        'seo.intent_route',
    ];

    public static function styleFromRequest(Request $request): string
    {
        $value = $request->headers->get(self::HEADER);
        if (! is_string($value) || trim($value) === '') {
            $query = $request->query(self::QUERY);
            $value = is_string($query) ? $query : '';
        }

        return in_array(strtolower(trim($value)), self::NATIVE_VALUES, true)
            ? self::STYLE_NATIVE
            : self::STYLE_CANONICAL;
    }

    /** Native alias of a canonical name: seo.site_list -> seo_site_list. */
    public static function alias(string $canonical): string
    {
        return str_replace('.', '_', $canonical);
    }

    /**
     * Resolve a requested tool name (canonical or native alias) to the canonical name.
     * Unknown names are returned unchanged so the caller reports them as unknown.
     */
    public static function canonical(string $requested): string
    {
        if (in_array($requested, self::CANONICAL_TOOLS, true)) {
            return $requested;
        }
        foreach (self::CANONICAL_TOOLS as $name) {
            if (self::alias($name) === $requested) {
                return $name;
            }
        }

        return $requested;
    }

    /**
     * Present tool definitions in the requested style. Only `name` and tool references inside `description`
     * strings change; input schemas are passed through untouched.
     *
     * @param  list<array<string, mixed>>  $tools
     * @return list<array<string, mixed>>
     */
    public static function presentTools(array $tools, string $style): array
    {
        if ($style !== self::STYLE_NATIVE) {
            return $tools;
        }

        return array_map(static function (array $tool): array {
            if (isset($tool['name']) && is_string($tool['name'])) {
                $tool['name'] = self::alias($tool['name']);
            }
            if (isset($tool['description']) && is_string($tool['description'])) {
                $tool['description'] = self::rewriteReferences($tool['description']);
            }
            if (isset($tool['inputSchema']) && is_array($tool['inputSchema'])) {
                $tool['inputSchema'] = self::rewriteSchemaDescriptions($tool['inputSchema']);
            }

            return $tool;
        }, $tools);
    }

    /** True when every presented name is acceptable to strict native runtimes. */
    public static function isNativeSafe(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1 && ! str_contains($name, '.');
    }

    /** Replace canonical tool names mentioned in free text with their aliases (longest names first). */
    public static function rewriteReferences(string $text): string
    {
        $names = self::CANONICAL_TOOLS;
        usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($names as $name) {
            $text = preg_replace('/(?<![A-Za-z0-9_.])'.preg_quote($name, '/').'(?![A-Za-z0-9_])/', self::alias($name), $text) ?? $text;
        }

        return $text;
    }

    /**
     * Only `description` strings inside the schema are rewritten; types, enums, required lists and
     * property names are left exactly as they are.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function rewriteSchemaDescriptions(array $schema): array
    {
        foreach ($schema as $key => $value) {
            if ($key === 'description' && is_string($value)) {
                $schema[$key] = self::rewriteReferences($value);
            } elseif (is_array($value)) {
                $schema[$key] = self::rewriteSchemaDescriptions($value);
            }
        }

        return $schema;
    }
}
