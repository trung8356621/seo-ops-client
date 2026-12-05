<?php

declare(strict_types=1);

/**
 * Lab-only JSON API smoke as `lab-smoke-manager@seo-ops.lab`, with browser-equivalent CSRF
 * (session + XSRF cookies from a first GET of <page>). Prints status, top-level keys, list
 * sizes, a few scalar fields and the exception class; never article content, cookies or tokens.
 *
 * Usage (lab app container):
 *   php scripts/dev/lab-smoke-api.php <page-for-cookies> <METHOD> <api-uri> [json-body]
 */

use App\Models\User;
use App\Support\LabSafety\ExternalEgressGuard;
use App\Support\LabSafety\LabMode;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
[, $page, $method, $uri] = array_pad($argv, 4, '');
$json = isset($argv[4]) ? json_decode($argv[4], true, 512, JSON_THROW_ON_ERROR) : [];
if ($page === '' || $method === '' || $uri === '') {
    fwrite(STDERR, "Usage: lab-smoke-api.php <page> <METHOD> <api-uri> [json]\n");
    exit(2);
}

$user = User::query()->where('email', 'lab-smoke-manager@seo-ops.lab')->firstOrFail();
$kernel = $app->make(Kernel::class);
$jar = [];
$call = static function (string $method, string $uri, array $json = []) use ($kernel, $user, &$jar): array {
    Auth::guard('web')->setUser($user);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    if (isset($jar['XSRF-TOKEN'])) {
        $server['HTTP_X_XSRF_TOKEN'] = $jar['XSRF-TOKEN'];
    }
    $started = microtime(true);
    $request = Request::create(rtrim((string) config('app.url'), '/').$uri, $method, [], $jar, [], $server,
        $json === [] ? null : json_encode($json, JSON_THROW_ON_ERROR));
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) {
        $jar[$cookie->getName()] = (string) $cookie->getValue();
    }
    $kernel->terminate($request, $response);

    return [$response, (int) round((microtime(true) - $started) * 1000)];
};

[$pageResponse] = $call('GET', $page);
[$response, $ms] = $call(strtoupper($method), $uri, $json);
$body = json_decode((string) $response->getContent(), true);
$summary = [];
if (is_array($body)) {
    foreach ($body as $key => $value) {
        $summary[$key] = match (true) {
            is_array($value) => (array_is_list($value) ? 'list(' : 'map(').count($value).')',
            is_bool($value), is_int($value), is_float($value), $value === null => $value,
            default => in_array($key, ['status', 'error', 'code', 'source', 'mode', 'reason'], true) ? mb_substr((string) $value, 0, 120) : 'string',
        };
    }
}
$exception = $response->exception ?? null;

echo json_encode([
    'page_status' => $pageResponse->getStatusCode(),
    'method' => strtoupper($method),
    'uri' => $uri,
    'status' => $response->getStatusCode(),
    'ms' => $ms,
    'body' => $summary,
    'egress_blocked' => ExternalEgressGuard::blockedAttempts(),
    'exception' => $exception instanceof Throwable ? get_class($exception).': '.mb_substr($exception->getMessage(), 0, 240) : '',
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
