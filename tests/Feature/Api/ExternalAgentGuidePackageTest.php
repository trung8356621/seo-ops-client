<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Api\ExternalAgent\ExternalAgentGuidePackage;
use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Http\Middleware\EnsureApplicationInstalled;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Omnichannel\Addons\AiPrompt\Filament\Resources\AiConnectionResource\Pages\EditExternalAgentApiConnection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * Agent guide ZIP delivery (structure, rendering, safety, routing) + SKILL.md contract consistency
 * against the live MCP tool definitions.
 */
final class ExternalAgentGuidePackageTest extends TestCase
{
    private const MODULE_FILES = [
        'README.md', 'SKILL.md', 'check-connection.md', 'generator-bymonth.md', 'generator-byproject.md',
        'generator-continue.md', 'generator-regenerate.md', 'audit-article.md',
    ];

    private const SEO_ANALYSIS_FILES = [
        'README.md', 'SKILL.md', 'site-overview.md', 'article-improvement.md', 'keyword-topic-analysis.md',
        'link-analysis.md', 'dataset-export.md', 'improve-via-content-project.md',
    ];

    private const ROUTES = [
        'Kiểm tra kết nối' => 'check-connection.md',
        'Gen bài theo tháng' => 'generator-bymonth.md',
        'Gen theo Content Project' => 'generator-byproject.md',
        'Tiếp tục Generate' => 'generator-continue.md',
        'Generate lại bài' => 'generator-regenerate.md',
        'Audit bài' => 'audit-article.md',
    ];

    private const WRITE_TOOLS = ['article.result_write', 'project.item_skip'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureApplicationInstalled::class);
        config(['app.url' => 'https://seo-ops.example.test']);

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role')->default(User::ROLE_OWNER);
                $table->string('status')->default(User::STATUS_NORMAL);
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->timestamps();
            });
        }
        Schema::dropIfExists('external_agent_connections');
        Schema::create('external_agent_connections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('account_owner_id')->nullable();
            $table->unsignedBigInteger('site_id')->nullable();
            $table->string('name', 120);
            $table->string('key_prefix', 64)->nullable();
            $table->string('key_hash', 128)->nullable();
            $table->json('scopes')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamp('key_revoked_at')->nullable();
            $table->timestamp('last_connected_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function test_download_action_returns_valid_zip_with_exact_structure(): void
    {
        $tmpBefore = $this->tempArchives();
        $response = (new EditExternalAgentApiConnection)->downloadAgentGuide();

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame('seo-ops-external-agent.zip', ExternalAgentGuidePackage::FILENAME);
        self::assertStringContainsString('seo-ops-external-agent.zip', (string) $response->headers->get('Content-Disposition'));
        self::assertSame('application/zip', $response->headers->get('Content-Type'));

        ob_start();
        $response->sendContent();
        $files = $this->unzip((string) ob_get_clean());

        $expected = ['AGENTS.md', 'README.md'];
        foreach (self::MODULE_FILES as $file) {
            $expected[] = 'content-project/'.$file;
        }
        foreach (self::SEO_ANALYSIS_FILES as $file) {
            $expected[] = 'seo-analysis/'.$file;
        }
        $names = array_keys($files);
        sort($names);
        sort($expected);
        self::assertSame($expected, $names);
        foreach ($names as $name) {
            self::assertStringNotContainsString('prompts/', $name);
            self::assertStringNotContainsString('\\', $name);
        }
        self::assertSame(['content-project', 'seo-analysis'], ExternalAgentGuidePackage::modules());
        self::assertSame($tmpBefore, $this->tempArchives(), 'Temporary archive was not cleaned up');
        self::assertFileDoesNotExist(resource_path('external-agent/SKILL.md'));
        self::assertDirectoryDoesNotExist(resource_path('external-agent/prompts'));
    }

    public function test_package_renders_mcp_url_and_contains_no_credentials_or_raw_prompts(): void
    {
        $files = $this->unzip(app(ExternalAgentGuidePackage::class)->buildZip());
        $url = 'https://seo-ops.example.test/api/v1/external-agent/mcp';

        self::assertStringContainsString($url, $files['README.md']);
        self::assertStringContainsString($url, $files['content-project/SKILL.md']);
        self::assertStringStartsWith("---\nname: seo-ops-external-agent", str_replace("\r\n", "\n", $files['content-project/SKILL.md']));

        foreach ($files as $name => $content) {
            self::assertStringNotContainsString(ExternalAgentGuidePackage::URL_PLACEHOLDER, $content, $name);
            self::assertDoesNotMatchRegularExpression('/ext_agent_[0-9a-f]{8}_/i', $content, $name);
            self::assertDoesNotMatchRegularExpression('/Bearer\s+(?!<)[A-Za-z0-9_\-]{12,}/', $content, $name);
            self::assertDoesNotMatchRegularExpression('/\b(sk-[A-Za-z0-9]{16,}|AKIA[0-9A-Z]{16})\b/', $content, $name);
            self::assertStringNotContainsString('service_key', $content, $name);
            self::assertStringNotContainsString('X-Api-Key:', $content, $name);
            // Raw production generation prompts are never embedded — only read live via MCP.
            self::assertStringNotContainsString('[MỞ BÀI', $content, $name);
            self::assertLessThan(40000, strlen($content), "{$name} looks like an embedded raw prompt");
        }
    }

    public function test_relative_links_resolve_inside_package_and_no_stale_skill_location(): void
    {
        $files = $this->unzip(app(ExternalAgentGuidePackage::class)->buildZip());

        $checked = 0;
        foreach ($files as $name => $content) {
            $dir = str_contains($name, '/') ? dirname($name) : '';
            preg_match_all('/\]\(([^)\s#]+)(?:#[^)]*)?\)/', $content, $links);
            preg_match_all('/`((?:\.\.\/)?(?:[a-z0-9-]+\/)?[a-z0-9-]+\.md)`/i', $content, $code);
            foreach (array_unique(array_merge($links[1], $code[1])) as $target) {
                if (preg_match('#^[a-z]+://#i', $target) || ! str_ends_with($target, '.md')) {
                    continue;
                }
                $resolved = $this->resolve($dir, $target);
                if (! str_contains($target, '/') && ! isset($files[$resolved]) && isset($files[$target])) {
                    $resolved = $target; // root-level mention such as `README.md` in AGENTS.md
                }
                self::assertArrayHasKey($resolved, $files, "{$name} → {$target} does not resolve");
                $checked++;
            }
            self::assertStringNotContainsString('resources/external-agent/SKILL.md', $content, $name);
            self::assertDoesNotMatchRegularExpression('#(?<![\w./-])prompts/#', $content, $name);
        }
        self::assertGreaterThan(20, $checked);
        // Root never points to a root-level SKILL.md (old location).
        self::assertDoesNotMatchRegularExpression('/\]\(\.?\/?SKILL\.md\)/', $files['AGENTS.md'].$files['README.md']);
    }

    public function test_router_and_module_readme_route_all_six_request_types(): void
    {
        $files = $this->unzip(app(ExternalAgentGuidePackage::class)->buildZip());
        $agents = $files['AGENTS.md'];
        $readme = $files['content-project/README.md'];

        self::assertStringContainsString('Module Registry', $agents);
        self::assertStringContainsString('(content-project/README.md)', $agents);
        self::assertStringContainsString('<module>/SKILL.md', $agents);
        foreach (['Gen bài tháng 9/2026', 'Gen tiếp tháng 9/2026', 'Gen Content Project 901', 'Gen lại bài 4239', 'Kiểm tra bài 4239', 'Kiểm tra kết nối SEO-OPS'] as $example) {
            self::assertStringContainsString($example, $agents);
        }
        foreach (['No work on upload alone', 'Audit means read-only', 'Never invent business data', 'No MCP, no simulation'] as $rule) {
            self::assertStringContainsString($rule, $agents);
        }
        // Content Project business rules stay out of the router.
        foreach (['items_fingerprint', 'next_index', 'request_id', 'project.object_item'] as $moduleDetail) {
            self::assertStringNotContainsString($moduleDetail, $agents);
        }

        foreach (self::ROUTES as $function => $prompt) {
            self::assertMatchesRegularExpression(
                '/^\|\s*'.preg_quote($function, '/').'\s*\|\s*\['.preg_quote($prompt, '/').'\]\('.preg_quote($prompt, '/').'\)\s*\|/mu',
                $readme,
                "Function row {$function} → {$prompt} missing",
            );
            self::assertStringContainsString('[SKILL.md](SKILL.md)', $files['content-project/'.$prompt]);
        }
        self::assertStringContainsString('4239, 4240, 4241', $readme);
        self::assertStringContainsString('[content-project/README.md](content-project/README.md)', $files['README.md']);
        self::assertStringContainsString('Hãy đọc AGENTS.md trong bộ hướng dẫn SEO-OPS tôi vừa cung cấp.', $files['README.md']);
    }

    public function test_task_prompts_keep_their_contracts(): void
    {
        $files = $this->unzip(app(ExternalAgentGuidePackage::class)->buildZip());

        // Audit is read-only: write tools appear only in the forbidden line, never as allowed.
        $audit = $files['content-project/audit-article.md'];
        preg_match('/## Allowed tools\n(.*?)\*\*Forbidden in this task:\*\*(.*?)\n/s', str_replace("\r\n", "\n", $audit), $m);
        self::assertNotEmpty($m, 'Audit prompt must declare allowed and forbidden tools');
        foreach (self::WRITE_TOOLS as $tool) {
            self::assertStringNotContainsString($tool, $m[1]);
            self::assertStringContainsString($tool, $m[2]);
        }
        self::assertStringNotContainsString('bulk:', $audit);

        $regen = $files['content-project/generator-regenerate.md'];
        self::assertStringContainsString('**Never send `bulk`.**', $regen);
        self::assertStringContainsString('expected_document_version', $regen);

        self::assertStringContainsString('Ignore progress from chat history', $files['content-project/generator-continue.md']);
        self::assertStringContainsString('`object_type: "month"`', $files['content-project/generator-bymonth.md']);
        self::assertStringContainsString('`YYYY-MM`', $files['content-project/generator-bymonth.md']);
        self::assertStringContainsString('`object_type: "project"`', $files['content-project/generator-byproject.md']);
        self::assertStringContainsString('connection.ping', $files['content-project/check-connection.md']);
        // Check connection never writes; it may only mention write tools to detect a stale connector tool list.
        $check = $files['content-project/check-connection.md'];
        self::assertStringContainsString('Do not run any generation workflow, write results or skip items.', $check);
        self::assertDoesNotMatchRegularExpression('/(call|submit with)\s+`(article\.result_write|project\.item_skip)`/i', $check);
        self::assertStringContainsString('stale', $check);

        // Write tools missing after a scope grant = stale connector tool list, not a permission error; never regenerate to save.
        self::assertStringContainsString('Scope changes and the tool list', $skill = $files['content-project/SKILL.md']);
        self::assertStringContainsString('no key rotation is needed', $skill);
        self::assertStringContainsString('**do not regenerate**', $regen);
        self::assertStringContainsString('Use the existing artifacts exactly as they are.', $regen);

        // Prompts reference SKILL.md instead of copying it, and hardcode no IDs in their logic.
        $skill = $files['content-project/SKILL.md'];
        foreach (self::ROUTES as $prompt) {
            $body = $files['content-project/'.$prompt];
            self::assertLessThan(strlen($skill) / 2, strlen($body), "{$prompt} duplicates SKILL.md");
            self::assertStringNotContainsString('## 4. MCP tool reference', $body);
            $workflow = preg_split('/^## Workflow$/m', str_replace("\r\n", "\n", $body))[1] ?? '';
            self::assertDoesNotMatchRegularExpression('/\b(4239|901|2026-09)\b/', $workflow, "{$prompt} hardcodes an ID");
        }
    }

    public function test_skill_documents_every_live_tool_field_and_scope(): void
    {
        $owner = User::query()->create([
            'name' => 'Owner', 'email' => 'skill-'.uniqid('', true).'@example.test',
            'password' => Hash::make('password'), 'role' => User::ROLE_OWNER, 'status' => User::STATUS_NORMAL,
        ]);
        $agent = app(ExternalAgentConnectionManager::class)
            ->create('Skill check', ExternalAgentScopeCatalog::defaultScopes(), (int) $owner->id, (int) $owner->id);

        $tools = $this->postJson('/api/v1/external-agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
            ['Authorization' => 'Bearer '.$agent['raw_key']])->assertOk()->json('result.tools');

        $names = array_column($tools, 'name');
        sort($names);
        self::assertSame(
            ['article.result_write', 'article.single', 'connection.ping', 'project.item_skip', 'project.object_info', 'project.object_item', 'prompt.get', 'prompt.step_input'],
            $names,
        );

        $skill = (string) file_get_contents(ExternalAgentGuidePackage::basePath().'/content-project/SKILL.md');
        foreach ($tools as $tool) {
            self::assertStringContainsString('### `'.$tool['name'].'`', $skill, "Tool {$tool['name']} not documented");
            foreach ($this->schemaFields($tool['inputSchema']) as $field) {
                self::assertStringContainsString('`'.$field.'`', $skill, "Field {$field} of {$tool['name']} not documented");
            }
        }
        foreach (ExternalAgentScopeCatalog::allowedScopes() as $scope) {
            self::assertStringContainsString('`'.$scope.'`', $skill);
        }
        self::assertMatchesRegularExpression('/expected_document_version` = `result_target\.document_version/', $skill);
        self::assertMatchesRegularExpression('/expected_document_version` = `current_content\.document_version/', $skill);
        self::assertStringContainsString('bulk: { object_type, object_id, index: i, items_fingerprint }', $skill);
        self::assertStringContainsString('error.data.http_status', $skill);
        self::assertStringContainsString('variables_status.complete', $skill);
    }

    /**
     * @return array<string, string>
     */
    private function unzip(string $bytes): array
    {
        self::assertStringStartsWith("PK\x03\x04", $bytes, 'Not a ZIP archive');
        $tmp = tempnam(sys_get_temp_dir(), 'ea-guide-test-');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive;
        self::assertTrue($zip->open($tmp, ZipArchive::CHECKCONS) === true, 'ZIP failed consistency check');
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $out[$name] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        @unlink($tmp);

        return $out;
    }

    private function resolve(string $dir, string $target): string
    {
        $parts = $dir === '' ? [] : explode('/', $dir);
        foreach (explode('/', $target) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } elseif ($segment !== '.' && $segment !== '') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
    }

    /**
     * @return list<string>
     */
    private function tempArchives(): array
    {
        $found = glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'ea-guide-*') ?: [];
        $found = array_values(array_filter($found, static fn (string $f): bool => ! str_contains($f, 'ea-guide-test-')));
        sort($found);

        return $found;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function schemaFields(array $schema): array
    {
        $out = [];
        foreach (($schema['properties'] ?? []) as $name => $def) {
            $out[] = (string) $name;
            if (is_array($def) && isset($def['properties'])) {
                $out = array_merge($out, $this->schemaFields($def));
            }
        }

        return $out;
    }
}
