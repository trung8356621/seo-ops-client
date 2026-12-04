<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\ExternalAgentGuidePackage;
use App\Http\Middleware\EnsureApplicationInstalled;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

/** Agent Context discovery: manifest, whitelisted Markdown, ZIP snapshot, ETag/versioning, no traversal. */
final class ExternalAgentContextDiscoveryTest extends TestCase
{
    private const BASE = '/api/v1/external-agent/context';

    private ?string $tmpGuide = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        config(['app.url' => 'https://seo-ops.test']);
    }

    protected function tearDown(): void
    {
        if ($this->tmpGuide !== null) {
            File::deleteDirectory($this->tmpGuide);
        }
        parent::tearDown();
    }

    public function test_discovery_manifest_lists_both_modules_with_entry_points_scopes_and_hashes(): void
    {
        $response = $this->getJson(self::BASE)->assertOk();
        $manifest = $response->json();

        self::assertSame('seo-ops.agent-context.v1', $manifest['schema']);
        self::assertSame('https://seo-ops.test/api/v1/external-agent/context', $manifest['discovery_url']);
        self::assertSame('https://seo-ops.test/api/v1/external-agent/mcp', $manifest['mcp_server_url']);
        self::assertSame('"'.$manifest['content_sha256'].'"', $response->headers->get('ETag'));
        self::assertSame($manifest['version'], $response->headers->get('X-Agent-Context-Version'));
        self::assertSame(self::BASE.'/files/AGENTS.md', parse_url($manifest['entry_point']['url'], PHP_URL_PATH));
        self::assertStringEndsWith('/package.zip?v='.$manifest['version'], $manifest['zip']['url']);

        $modules = array_column($manifest['modules'], null, 'name');
        self::assertSame(['content-project', 'seo-analysis'], array_keys($modules));
        self::assertSame(['prompt:read', 'project:read'], $modules['content-project']['required_scopes']);
        self::assertSame(['article:result:write'], $modules['content-project']['write_scopes']);
        self::assertSame(['seo:analysis:read'], $modules['seo-analysis']['required_scopes']);
        self::assertSame([], $modules['seo-analysis']['write_scopes']);
        self::assertSame('seo-analysis/SKILL.md', $modules['seo-analysis']['entry_point']['path']);
        self::assertSame('seo-ops-seo-analysis', $modules['seo-analysis']['skill_name']);

        $paths = array_column($manifest['files'], 'path');
        self::assertSame(array_keys(app(ExternalAgentGuidePackage::class)->files()), $paths);

        $body = (string) $response->getContent();
        self::assertStringNotContainsString('%%', $body);
        self::assertStringNotContainsString('ext_agent_', $body);
        self::assertStringNotContainsString(base_path(), $body);
    }

    public function test_every_listed_markdown_url_serves_the_hashed_file(): void
    {
        $manifest = $this->getJson(self::BASE)->json();
        foreach ($manifest['files'] as $file) {
            $response = $this->get(parse_url($file['url'], PHP_URL_PATH))->assertOk();
            self::assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'));
            self::assertSame($file['sha256'], hash('sha256', (string) $response->getContent()), $file['path']);
            self::assertSame('"'.$file['sha256'].'"', $response->headers->get('ETag'));
            self::assertStringNotContainsString('%%', (string) $response->getContent());
        }
    }

    public function test_zip_snapshot_matches_the_manifest(): void
    {
        $manifest = $this->getJson(self::BASE)->json();
        $response = $this->get(parse_url($manifest['zip']['url'], PHP_URL_PATH).'?v='.$manifest['version'])->assertOk();
        self::assertSame('application/zip', $response->headers->get('Content-Type'));
        self::assertSame('"'.$manifest['content_sha256'].'"', $response->headers->get('ETag'));

        $tmp = tempnam(sys_get_temp_dir(), 'ctx-zip-');
        file_put_contents($tmp, $response->getContent());
        $zip = new ZipArchive();
        self::assertTrue($zip->open($tmp) === true);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $entries[$name] = hash('sha256', (string) $zip->getFromIndex($i));
        }
        $zip->close();
        @unlink($tmp);

        self::assertSame(array_column($manifest['files'], 'sha256', 'path'), $entries);
    }

    public function test_if_none_match_returns_304_for_manifest_files_and_zip(): void
    {
        $manifest = $this->getJson(self::BASE)->json();
        $etag = '"'.$manifest['content_sha256'].'"';

        $this->get(self::BASE, ['If-None-Match' => $etag])->assertStatus(304)->assertHeader('ETag', $etag);
        $this->get(self::BASE.'/package.zip', ['If-None-Match' => $etag])->assertStatus(304);
        $file = $manifest['files'][0];
        $this->get(parse_url($file['url'], PHP_URL_PATH), ['If-None-Match' => '"'.$file['sha256'].'"'])->assertStatus(304);
        $this->get(self::BASE, ['If-None-Match' => '"stale"'])->assertOk();
    }

    public function test_content_hash_changes_when_documentation_changes(): void
    {
        $this->tmpGuide = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ea-guide-'.uniqid();
        File::copyDirectory(resource_path('external-agent'), $this->tmpGuide);
        config(['external_agent.guide_path' => $this->tmpGuide]);

        $before = $this->getJson(self::BASE)->json();
        file_put_contents($this->tmpGuide.'/seo-analysis/site-overview.md', "\nChanged for the version test.\n", FILE_APPEND);
        $after = $this->getJson(self::BASE)->json();

        self::assertNotSame($before['content_sha256'], $after['content_sha256']);
        self::assertNotSame($before['version'], $after['version']);
        $changed = array_keys(array_diff_assoc(array_column($after['files'], 'sha256', 'path'), array_column($before['files'], 'sha256', 'path')));
        self::assertSame(['seo-analysis/site-overview.md'], $changed);
        // The old ETag no longer matches.
        $this->get(self::BASE, ['If-None-Match' => $before['etag']])->assertOk();
    }

    public function test_path_traversal_and_unlisted_files_are_rejected(): void
    {
        foreach ([
            '/files/../../.env',
            '/files/%2e%2e/%2e%2e/.env',
            '/files/content-project/../../../../.env.md',
            '/files/content-project/..%2f..%2f..%2fcomposer.json',
            '/files/..%5c..%5c.env.md',
            '/files/content-project%2f..%2f..%2fREADME.md',
            '/files/private-prompt.md',
            '/files/content-project/missing.md',
            '/files/content-project/SKILL.txt',
            '/files/'.str_replace('\\', '/', base_path('composer.json')),
        ] as $suffix) {
            $response = $this->get(self::BASE.$suffix);
            self::assertContains($response->status(), [404], $suffix.' → '.$response->status());
            self::assertStringNotContainsString('APP_KEY', (string) $response->getContent());
        }
    }
}
