<?php

declare(strict_types=1);

namespace App\Support\LabSafety;

use Illuminate\Support\Facades\Log;

/**
 * Refuses outbound requests to non-allowlisted hosts while lab mode is active.
 *
 * Every outbound channel goes through here: the Laravel Http client (global
 * request middleware), direct Guzzle clients and raw curl/stream call sites.
 * Reads are blocked too: the lab must not depend on production systems.
 */
final class ExternalEgressGuard
{
    private const LOOPBACK = ['localhost', '127.0.0.1', '::1', '[::1]'];

    /** @var list<array{method: string, host: string, channel: string}> */
    private static array $blocked = [];

    public static function assertAllowed(string $url, string $method = 'GET', string $channel = 'http'): void
    {
        if (! LabMode::isActive()) {
            return;
        }

        $host = self::hostOf($url);
        if (self::isAllowedHost($host)) {
            return;
        }

        $method = strtoupper($method);
        self::$blocked[] = ['method' => $method, 'host' => $host, 'channel' => $channel];

        // Host + method only: never log paths, query strings or bodies (they may carry tokens).
        try {
            Log::warning('seo_ops_lab.egress_blocked', ['host' => $host, 'method' => $method, 'channel' => $channel]);
        } catch (\Throwable) {
            // Logging must not turn a block into an allow.
        }

        throw new ExternalEgressBlockedException($host, $method, $channel);
    }

    public static function isAllowedHost(string $host): bool
    {
        $host = strtolower(trim($host, '[] '));
        if ($host === '') {
            return false;
        }
        if (in_array($host, self::LOOPBACK, true) || str_ends_with($host, '.localhost')) {
            return true;
        }

        return in_array($host, (array) config('seo-ops-lab.egress.allow_hosts', []), true);
    }

    public static function hostOf(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'http://'.$url;
        }
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? strtolower(trim($host, '[]')) : '';
    }

    /**
     * Handler stack for code that builds its own Guzzle client (bypassing the Http facade).
     */
    public static function guzzleHandlerStack(string $channel = 'guzzle'): \GuzzleHttp\HandlerStack
    {
        $stack = \GuzzleHttp\HandlerStack::create();
        $stack->push(\GuzzleHttp\Middleware::mapRequest(
            static function (\Psr\Http\Message\RequestInterface $request) use ($channel): \Psr\Http\Message\RequestInterface {
                self::assertAllowed((string) $request->getUri(), $request->getMethod(), $channel);

                return $request;
            },
        ), 'seo_ops_lab_egress_guard');

        return $stack;
    }

    /**
     * @return list<array{method: string, host: string, channel: string}>
     */
    public static function blockedAttempts(): array
    {
        return self::$blocked;
    }

    public static function resetBlockedAttempts(): void
    {
        self::$blocked = [];
    }
}
