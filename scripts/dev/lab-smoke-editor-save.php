<?php

declare(strict_types=1);

/**
 * Lab-only editor save smoke (PostgreSQL runtime check) through the real editor-session API:
 * acquire session -> explicit save with a marker paragraph -> verify the stored body ->
 * save the original HTML back -> close the session. Runs as `lab-smoke-manager@seo-ops.lab`.
 * Prints statuses, response keys and booleans only (no article content, cookies or tokens).
 *
 * Usage (lab app container): php scripts/dev/lab-smoke-editor-save.php <article-id>
 */

use App\Models\User;
use App\Support\LabSafety\LabMode;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Root-owned cache/log files break php-fpm (www-data) with HTTP 500: run as the web user.
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "Refused: run as www-data (docker exec -u www-data ...), not root.
");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! array_filter(LabMode::reasons(), static fn (string $r): bool => str_starts_with($r, 'lab_folder:'))) {
    fwrite(STDERR, "Refused: not running from a dedicated SEO-OPS lab folder.\n");
    exit(2);
}
$articleId = (int) ($argv[1] ?? 0);
if ($articleId <= 0) {
    fwrite(STDERR, "Usage: lab-smoke-editor-save.php <article-id>\n");
    exit(2);
}

$user = User::query()->where('email', 'lab-smoke-manager@seo-ops.lab')->firstOrFail();
$kernel = $app->make(Kernel::class);
$seo = DB::connection('omi_seo_ai');
$marker = '<p data-lab-smoke="1">lab smoke save marker</p>';

// Browser-equivalent CSRF: the first GET issues the session + XSRF-TOKEN cookies, which every
// later call sends back (cookie + X-XSRF-TOKEN header). Values stay in memory, never printed.
$jar = [];
$call = static function (string $method, string $uri, array $json = []) use ($kernel, $user, &$jar): array {
    Auth::guard('web')->setUser($user);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    if (isset($jar['XSRF-TOKEN'])) {
        $server['HTTP_X_XSRF_TOKEN'] = $jar['XSRF-TOKEN'];
    }
    $request = Request::create(rtrim((string) config('app.url'), '/').$uri, $method, [], $jar, [], $server,
        $json === [] ? null : json_encode($json, JSON_THROW_ON_ERROR));
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) {
        $jar[$cookie->getName()] = (string) $cookie->getValue();
    }
    $kernel->terminate($request, $response);
    $body = json_decode((string) $response->getContent(), true);
    $error = ($response->exception ?? null) instanceof Throwable
        ? get_class($response->exception).': '.mb_substr($response->exception->getMessage(), 0, 240) : '';

    return [$response->getStatusCode(), is_array($body) ? $body : [], $error];
};
$find = static function (array $data, array $keys): mixed {
    $stack = [$data];
    while ($stack !== []) {
        $node = array_pop($stack);
        foreach ($node as $k => $v) {
            if (in_array($k, $keys, true) && (is_scalar($v) && $v !== '')) {
                return $v;
            }
            if (is_array($v)) {
                $stack[] = $v;
            }
        }
    }

    return null;
};

$before = $seo->table('articles')->where('id', $articleId)->first(['body', 'updated_at']);
if ($before === null) {
    fwrite(STDERR, "article not found\n");
    exit(1);
}
$original = (string) $before->body;
$revisionsBefore = $seo->table('seo_article_revisions')->where('article_id', $articleId)->count();
$report = ['article' => $articleId, 'driver' => $seo->getDriverName()];

[$status] = $call('GET', "/seo/articles/{$articleId}/edit");
$report['editor_page'] = $status;
[$status, $session, $error] = $call('POST', "/api/seo/articles/{$articleId}/editor-sessions", ['tab_id' => (string) Str::uuid()]);
$sessionId = (string) ($find($session, ['session_id', 'editor_session_id', 'uuid']) ?? $find($session, ['id']) ?? '');
$version = $find($session, ['document_version', 'known_document_version']);
$report['acquire'] = ['status' => $status, 'keys' => array_keys($session), 'session' => $sessionId !== '', 'code' => is_scalar($session['error'] ?? null) ? (string) $session['error'] : '', 'message' => mb_substr((string) ($session['message'] ?? ''), 0, 200), 'error' => $error];

$save = static function (string $html, string $mode) use ($call, $articleId, &$sessionId, &$version, $find): array {
    [$status, $body, $error] = $call('PUT', "/api/seo/articles/{$articleId}/editor-sessions/{$sessionId}/document", [
        'html' => $html,
        'save_mode' => $mode,
        'expected_document_version' => $version,
    ]);
    $version = $find($body, ['document_version']) ?? $version;

    return ['status' => $status, 'keys' => array_keys($body), 'error' => $error];
};

if ($sessionId !== '') {
    $report['save_marker'] = $save($original.$marker, 'explicit');
    $stored = (string) $seo->table('articles')->where('id', $articleId)->value('body');
    $report['marker_persisted'] = str_contains($stored, 'data-lab-smoke="1"');
    $report['revisions_added'] = $seo->table('seo_article_revisions')->where('article_id', $articleId)->count() - $revisionsBefore;

    $report['save_restore'] = $save($original, 'explicit');
    $restored = (string) $seo->table('articles')->where('id', $articleId)->value('body');
    $report['marker_removed'] = ! str_contains($restored, 'data-lab-smoke="1"');
    $report['body_restored_exactly'] = $restored === $original;

    [$status, , $error] = $call('POST', "/api/seo/articles/{$articleId}/editor-sessions/{$sessionId}/close", ['html' => $original, 'expected_document_version' => $version]);
    $report['close'] = ['status' => $status, 'error' => $error];
}

echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n";
