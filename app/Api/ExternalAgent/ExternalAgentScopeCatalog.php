<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use InvalidArgumentException;

/**
 * Strict allowlist of Phase 1 External Agent permission scopes.
 * Never grants publish, delete article, edit prompt, modify site, or credential access.
 */
final class ExternalAgentScopeCatalog
{
    public const SCOPE_PROMPT_READ = 'prompt:read';

    public const SCOPE_PROJECT_READ = 'project:read';

    public const SCOPE_ARTICLE_RESULT_WRITE = 'article:result:write';

    /** Read-only SEO Analysis data (articles, keywords, topics, audit ranking, links, relationships, datasets). */
    public const SCOPE_SEO_ANALYSIS_READ = 'seo:analysis:read';

    /**
     * @return list<string>
     */
    public static function allowedScopes(): array
    {
        return [
            self::SCOPE_PROMPT_READ,
            self::SCOPE_PROJECT_READ,
            self::SCOPE_ARTICLE_RESULT_WRITE,
            self::SCOPE_SEO_ANALYSIS_READ,
        ];
    }

    /**
     * @return list<string>
     */
    public static function readOnlyScopes(): array
    {
        return [
            self::SCOPE_PROMPT_READ,
            self::SCOPE_PROJECT_READ,
            self::SCOPE_SEO_ANALYSIS_READ,
        ];
    }

    /**
     * Content Project generation scopes. SEO Analysis read is opt-in per connection.
     *
     * @return list<string>
     */
    public static function defaultScopes(): array
    {
        return [
            self::SCOPE_PROMPT_READ,
            self::SCOPE_PROJECT_READ,
            self::SCOPE_ARTICLE_RESULT_WRITE,
        ];
    }

    /**
     * Scopes of every Native Desktop Manager connection. They follow the Manager role, not the stored key: a scope
     * added here reaches keys already issued on their next request. Read scopes only — what a Manager writes goes
     * through the Manager workflows, which check the role and the website on every call.
     *
     * @return list<string>
     */
    public static function desktopManagerScopes(): array
    {
        return self::readOnlyScopes();
    }

    /**
     * Explicitly forbidden capabilities that must never be granted to External Agents.
     *
     * @return list<string>
     */
    public static function forbiddenScopes(): array
    {
        return [
            '*',
            'article:publish',
            'article:delete',
            'prompt:write',
            'site:write',
            'credentials:read',
            'service:read',
            'seo:read',
            'content-projects:draft:write',
            'topics:write',
        ];
    }

    public static function isAllowed(string $scope): bool
    {
        return in_array(strtolower(trim($scope)), self::allowedScopes(), true);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::SCOPE_PROMPT_READ => 'Read Prompt (prompt:read)',
            self::SCOPE_PROJECT_READ => 'Read Content Project & Article (project:read)',
            self::SCOPE_ARTICLE_RESULT_WRITE => 'Submit Generated Result (article:result:write)',
            self::SCOPE_SEO_ANALYSIS_READ => 'Read SEO Analysis Data (seo:analysis:read)',
        ];
    }

    /**
     * Normalize and strictly validate scopes against the External Agent allowlist.
     *
     * @param  mixed  $scopes
     * @return list<string>
     */
    public static function normalize(mixed $scopes): array
    {
        if ($scopes === null) {
            return [];
        }

        if (is_string($scopes)) {
            $scopes = preg_split('/[\s,]+/', $scopes) ?: [];
        }

        if (! is_array($scopes)) {
            throw new InvalidArgumentException('Scopes must be a flat list of strings.');
        }

        $out = [];
        foreach ($scopes as $item) {
            if ($item === null || $item === '') {
                continue;
            }
            if (! is_string($item)) {
                throw new InvalidArgumentException('Scopes must be a flat list of strings.');
            }
            $value = strtolower(trim($item));
            if ($value === '') {
                continue;
            }
            if ($value === '*') {
                throw new InvalidArgumentException('Wildcard scope (*) is not allowed for External Agent.');
            }
            if (! self::isAllowed($value)) {
                throw new InvalidArgumentException("Scope '{$value}' is not permitted for External Agent.");
            }
            $out[] = $value;
        }

        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }
}
