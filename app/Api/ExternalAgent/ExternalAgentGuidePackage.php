<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use RuntimeException;
use ZipArchive;

/**
 * External Agent guide package (seo-ops-external-agent.zip), built from the single resource source
 * resources/external-agent/: root AGENTS.md + README.md, plus every module folder that has its own
 * README.md and SKILL.md (flat *.md files only). Only the MCP Server URL and the public Agent Context URL
 * are rendered; no credential,
 * raw production prompt or business data is ever packaged (agents read those live through MCP).
 */
final class ExternalAgentGuidePackage
{
    public const FILENAME = 'seo-ops-external-agent.zip';

    public const CONTENT_TYPE = 'application/zip';

    public const URL_PLACEHOLDER = '%%MCP_SERVER_URL%%';

    public const CONTEXT_URL_PLACEHOLDER = '%%AGENT_CONTEXT_URL%%';

    /** @var list<string> */
    public const ROOT_FILES = ['AGENTS.md', 'README.md'];

    /** @var list<string> */
    public const MODULE_REQUIRED_FILES = ['README.md', 'SKILL.md'];

    public function __construct(private readonly ExternalAgentConnectionManager $manager) {}

    public static function basePath(): string
    {
        // Runtime override exists for tests only (a temp copy of the guide); production uses the resource folder.
        $override = config('external_agent.guide_path');

        return is_string($override) && $override !== '' ? $override : resource_path('external-agent');
    }

    /**
     * Module folder names (e.g. content-project): direct sub-folders holding README.md + SKILL.md.
     *
     * @return list<string>
     */
    public static function modules(): array
    {
        $modules = [];
        foreach (glob(self::basePath().DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if (! preg_match('/^[a-z0-9][a-z0-9-]*$/', $name)) {
                continue;
            }
            foreach (self::MODULE_REQUIRED_FILES as $required) {
                if (! is_file($dir.DIRECTORY_SEPARATOR.$required)) {
                    continue 2;
                }
            }
            $modules[] = $name;
        }
        sort($modules);

        return $modules;
    }

    /**
     * Package-relative path (forward slashes) => absolute source path.
     *
     * @return array<string, string>
     */
    public static function sourceFiles(): array
    {
        $base = self::basePath();
        $files = [];
        foreach (self::ROOT_FILES as $root) {
            $path = $base.DIRECTORY_SEPARATOR.$root;
            if (! is_file($path)) {
                throw new RuntimeException("External Agent guide file {$root} is missing.");
            }
            $files[$root] = $path;
        }

        $modules = self::modules();
        if ($modules === []) {
            throw new RuntimeException('External Agent guide has no module.');
        }
        foreach ($modules as $module) {
            $dir = $base.DIRECTORY_SEPARATOR.$module;
            $entries = glob($dir.DIRECTORY_SEPARATOR.'*.md') ?: [];
            sort($entries);
            foreach ($entries as $path) {
                $name = basename($path);
                if (is_file($path) && preg_match('/^[a-z0-9][a-z0-9.-]*\.md$/i', $name)) {
                    $files[$module.'/'.$name] = $path;
                }
            }
        }

        return $files;
    }

    /**
     * Rendered package contents: package-relative path => Markdown.
     *
     * @return array<string, string>
     */
    public function files(): array
    {
        $replacements = [
            self::URL_PLACEHOLDER => $this->manager->mcpServerUrl(),
            self::CONTEXT_URL_PLACEHOLDER => $this->manager->agentContextUrl(),
        ];
        $out = [];
        foreach (self::sourceFiles() as $relative => $path) {
            $raw = @file_get_contents($path);
            if (! is_string($raw) || $raw === '') {
                throw new RuntimeException("External Agent guide file {$relative} is empty or unreadable.");
            }
            $out[$relative] = strtr($raw, $replacements);
        }

        return $out;
    }

    /** Builds the ZIP and returns its bytes; the temporary archive is always removed. */
    public function buildZip(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ea-guide-');
        if ($tmp === false) {
            throw new RuntimeException('Cannot allocate a temporary file for the External Agent guide.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create the External Agent guide archive.');
            }
            foreach ($this->files() as $relative => $content) {
                $zip->addFromString($relative, $content);
            }
            if (! $zip->close()) {
                throw new RuntimeException('Cannot finalize the External Agent guide archive.');
            }

            $bytes = @file_get_contents($tmp);
            if (! is_string($bytes) || $bytes === '') {
                throw new RuntimeException('External Agent guide archive is empty.');
            }

            return $bytes;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
