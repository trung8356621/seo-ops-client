<?php

declare(strict_types=1);

/**
 * Lab-only HTTP smoke: dispatches one GET through the application HTTP kernel as a lab smoke
 * account (no password, no login form) and prints one JSON line with status, final path,
 * duration, query count/time and the first SQL error, if any. Response bodies, cookies and
 * credentials are never printed.
 *
 * Usage (lab app container): php scripts/dev/lab-smoke-http.php <email> <path-with-query>
 * Only `lab-smoke@seo-ops.lab` and `lab-smoke-manager@seo-ops.lab` are accepted.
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
[$email, $path] = [(string) ($argv[1] ?? ''), (string) ($argv[2] ?? '')];
if (! in_array($email, ['lab-smoke@seo-ops.lab', 'lab-smoke-manager@seo-ops.lab'], true) || $path === '') {
    fwrite(STDERR, "Usage: lab-smoke-http.php <lab smoke email> <path>\n");
    exit(2);
}
$user = User::query()->where('email', $email)->firstOrFail();

$queries = 0;
$queryMs = 0.0;
// QueryExecuted is dispatched on the shared event bus: one listener sees every connection.
DB::listen(static function ($q) use (&$queries, &$queryMs): void {
    $queries++;
    $queryMs += $q->time;
});

$kernel = $app->make(Kernel::class);
$status = 0;
$final = '/'.ltrim($path, '/');
$error = '';
$started = microtime(true);
for ($hop = 0; $hop < 5; $hop++) {
    Auth::guard('web')->setUser($user);
    $request = Request::create(rtrim((string) config('app.url'), '/').$final, 'GET');
    $response = $kernel->handle($request);
    $status = $response->getStatusCode();
    $exception = $response->exception ?? null;
    if ($exception instanceof Throwable) {
        $error = get_class($exception).': '.mb_substr(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '', 0, 300);
    }
    $kernel->terminate($request, $response);
    if ($status >= 300 && $status < 400 && ($location = (string) $response->headers->get('Location')) !== '') {
        $next = parse_url($location);
        $final = ($next['path'] ?? '/').(isset($next['query']) ? '?'.$next['query'] : '');
        continue;
    }
    break;
}

echo json_encode([
    'user' => $email === 'lab-smoke@seo-ops.lab' ? 'owner' : 'manager',
    'path' => '/'.ltrim($path, '/'),
    'status' => $status,
    'final' => strtok($final, '?'),
    'ms' => (int) round((microtime(true) - $started) * 1000),
    'queries' => $queries,
    'query_ms' => (int) round($queryMs),
    'error' => $error,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
