<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

/**
 * Agent Context discovery: a sitemap-like manifest over the External Agent guide package.
 *
 * Single source of truth is resources/external-agent/ via ExternalAgentGuidePackage (same file set,
 * same rendering as the ZIP). Only the package's whitelisted Markdown files are addressable; there is
 * no filesystem path lookup, so nothing outside the package (prompts, source, credentials) can be served.
 * The content hash covers every rendered file, so any documentation change yields a new version/ETag.
 */
final class ExternalAgentContextCatalog
{
    public const SCHEMA = 'seo-ops.agent-context.v1';

    /** @var array<string, string>|null */
    private ?array $files = null;

    public function __construct(
        private readonly ExternalAgentGuidePackage $package,
        private readonly ExternalAgentConnectionManager $manager,
    ) {}

    /** @return array<string, string> package-relative path => rendered Markdown */
    public function files(): array
    {
        return $this->files ??= $this->package->files();
    }

    /** Rendered Markdown for an exact package path, or null (unknown paths are never resolved on disk). */
    public function file(string $path): ?string
    {
        if ($path === '' || str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/')) {
            return null;
        }
        $files = $this->files();

        return array_key_exists($path, $files) ? $files[$path] : null;
    }

    public function fileHash(string $content): string
    {
        return hash('sha256', $content);
    }

    /** sha256 over the sorted (path, file sha256) list: changes whenever any distributed file changes. */
    public function contentHash(): string
    {
        $files = $this->files();
        ksort($files, SORT_STRING);
        $lines = '';
        foreach ($files as $path => $content) {
            $lines .= $path."\t".$this->fileHash($content)."\n";
        }

        return hash('sha256', $lines);
    }

    public function version(): string
    {
        return substr($this->contentHash(), 0, 16);
    }

    public function discoveryUrl(): string
    {
        return $this->manager->agentContextUrl();
    }

    public function fileUrl(string $path): string
    {
        return $this->discoveryUrl().'/files/'.$path;
    }

    public function zipUrl(): string
    {
        return $this->discoveryUrl().'/package.zip?v='.$this->version();
    }

    /** @return array<string, mixed> */
    public function manifest(): array
    {
        $files = $this->files();
        $modules = [];
        foreach (ExternalAgentGuidePackage::modules() as $module) {
            $skill = $files[$module.'/SKILL.md'] ?? '';
            $meta = $this->frontmatter($skill);
            $modules[] = [
                'name' => $module,
                'title' => $this->title($files[$module.'/README.md'] ?? '') ?? $module,
                'skill_name' => $meta['name'] ?? null,
                'description' => $meta['description'] ?? null,
                'entry_point' => $this->ref($module.'/SKILL.md'),
                'readme' => $this->ref($module.'/README.md'),
                'required_scopes' => $this->scopeList($meta['required_scopes'] ?? null),
                'write_scopes' => $this->scopeList($meta['write_scopes'] ?? null),
                'mcp_contract_version' => $meta['mcp_contract_version'] ?? null,
                'files' => array_values(array_filter(array_keys($files), static fn (string $p): bool => str_starts_with($p, $module.'/'))),
            ];
        }

        $entries = [];
        foreach ($files as $path => $content) {
            $slash = strpos($path, '/');
            $entries[] = [
                'path' => $path,
                'module' => $slash === false ? null : substr($path, 0, $slash),
                'url' => $this->fileUrl($path),
                'sha256' => $this->fileHash($content),
                'bytes' => strlen($content),
                'media_type' => 'text/markdown',
            ];
        }

        $hash = $this->contentHash();

        return [
            'schema' => self::SCHEMA,
            'name' => 'SEO-OPS External Agent context',
            'version' => substr($hash, 0, 16),
            'content_sha256' => $hash,
            'etag' => '"'.$hash.'"',
            'discovery_url' => $this->discoveryUrl(),
            'mcp_server_url' => $this->manager->mcpServerUrl(),
            'entry_point' => $this->ref('AGENTS.md'),
            'readme' => $this->ref('README.md'),
            'zip' => [
                'url' => $this->zipUrl(),
                'filename' => ExternalAgentGuidePackage::FILENAME,
                'media_type' => ExternalAgentGuidePackage::CONTENT_TYPE,
            ],
            'auth' => [
                'context' => 'none: this context is public documentation and contains no credential',
                'mcp' => 'Authorization: Bearer <External Agent API key>, configured in the MCP client only (never in chat or files)',
            ],
            'update' => [
                'strategy' => 'Request discovery_url with If-None-Match set to the previous etag. 304 means unchanged. On a new content_sha256, re-fetch the files whose sha256 changed, or download zip.url.',
                'compare' => 'content_sha256',
            ],
            'modules' => $modules,
            'files' => $entries,
        ];
    }

    /** @return array{path: string, url: string} */
    private function ref(string $path): array
    {
        return ['path' => $path, 'url' => $this->fileUrl($path)];
    }

    private function title(string $markdown): ?string
    {
        return preg_match('/^#\s+(.+)$/m', $markdown, $m) === 1 ? trim($m[1]) : null;
    }

    /**
     * Minimal frontmatter reader (scalar and inline-list values only), enough for SKILL.md metadata.
     *
     * @return array<string, string>
     */
    private function frontmatter(string $markdown): array
    {
        if (preg_match('/\A---\r?\n(.*?)\r?\n---\r?\n/s', $markdown, $m) !== 1) {
            return [];
        }
        $out = [];
        foreach (preg_split('/\r?\n/', $m[1]) ?: [] as $line) {
            if (preg_match('/^([a-z_][a-z0-9_]*):\s*(.*)$/i', $line, $kv) === 1) {
                $out[$kv[1]] = trim($kv[2], " \t\"'");
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function scopeList(?string $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $items = array_map(static fn (string $s): string => trim($s, " \t\"'"), explode(',', trim($raw, '[] ')));

        return array_values(array_filter($items, static fn (string $s): bool => in_array($s, ExternalAgentScopeCatalog::allowedScopes(), true)));
    }
}
