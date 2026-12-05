<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gateway-boundary guard for everything the External Agent MCP endpoint returns or logs.
 *
 * - Every tool result passes through scrub(): minted SEO Access URLs, temporary access tokens and
 *   External Agent keys are redacted. Every JSON-RPC error message/data passes through scrubError(),
 *   which also redacts bearer tokens, provider-style keys, credential query parameters / assignments
 *   and absolute server paths.
 * - Infrastructure failures (HTTP transport, PHP engine errors) never expose their message: callers get
 *   a fixed, safe message; the log gets tool / connection / exception class only (never the message,
 *   which can hold the same URL + token).
 * Business errors keep their code and (scrubbed) message, so validation feedback stays useful.
 */
final class ExternalAgentResponseSanitizer
{
    public const REDACTED = '[redacted]';

    /**
     * SEO-OPS-internal credential shapes, applied to every string returned to the External Agent
     * (tool results included): they never belong in article or prompt content.
     */
    private const INTERNAL_SECRET_PATTERNS = [
        '#https?://[^\s"\'<>]*/api/v1/access/[^\s"\'<>]*#i' => '[internal-url]',
        '#/api/v1/access/[^\s"\'<>]+#i' => '[internal-url]',
        '#\baccess_tmp_[A-Za-z0-9_\-]+#' => self::REDACTED,
        '#\bext_agent_[a-f0-9]{8}_[A-Za-z0-9_\-]{16,}#' => self::REDACTED,
    ];

    /**
     * Error text only: generic secrets and server paths. Not applied to tool results, where article
     * bodies may legitimately contain such strings and an agent may write the content back.
     */
    private const ERROR_PATTERNS = [
        '#\bBearer\s+[A-Za-z0-9._~+/=\-]{16,}#i' => 'Bearer '.self::REDACTED,
        '#\b(?:sk|rk)-[A-Za-z0-9_\-]{20,}#' => self::REDACTED,
        '#([?&](?:token|access_token|api_key|apikey|key|signature|password|secret)=)[^&\s"\'<>]+#i' => '$1'.self::REDACTED,
        '#\b(?:password|passwd|secret|api_key|token)\s*[=:]\s*[^\s"\'<>,;]+#i' => self::REDACTED,
        '#(?:/www/wwwroot|/var/www|/home|/root|/srv|/opt|/tmp)/[^\s"\'<>:,)]+#' => '[path]',
        '#\b[A-Za-z]:\\\\[^\s"\'<>:,)]+#' => '[path]',
    ];

    /** Tool results: SEO-OPS-internal credentials only (article bodies and prompts are legitimate content). */
    public function scrub(mixed $value): mixed
    {
        return $this->walk($value, false);
    }

    /** Error messages / error data: credentials and server paths. */
    public function scrubError(mixed $value): mixed
    {
        return $this->walk($value, true);
    }

    /**
     * Transport and engine failures: their messages are never business feedback and may hold an
     * internal URL with a token, a file path or SQL. Domain exceptions (InvalidArgument, Runtime with
     * a business code, ...) are not infrastructure and keep their existing mapping.
     */
    public function isInfrastructureFailure(Throwable $e): bool
    {
        return $e instanceof \Illuminate\Http\Client\HttpClientException
            || $e instanceof \GuzzleHttp\Exception\TransferException
            || $e instanceof \Psr\Http\Client\ClientExceptionInterface
            || $e instanceof \Symfony\Contracts\HttpClient\Exception\ExceptionInterface
            || $e instanceof \Error
            || $e instanceof \ErrorException;
    }

    public function isTransportTimeout(Throwable $e): bool
    {
        return $e instanceof \Illuminate\Http\Client\ConnectionException
            || $e instanceof \GuzzleHttp\Exception\ConnectException;
    }

    /** Log without message, trace arguments or request data. */
    public function logFailure(string $tool, ?int $connectionId, Throwable $e): void
    {
        Log::warning('external_agent.mcp.tool_failed', [
            'tool' => mb_substr($tool, 0, 64),
            'connection_id' => $connectionId,
            'exception' => $e::class,
            'code' => $e->getCode(),
        ]);
    }

    private function walk(mixed $value, bool $error): mixed
    {
        if (is_string($value)) {
            return $this->scrubString($value, $error);
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->walk($item, $error);
            }
        }

        return $value;
    }

    private function scrubString(string $value, bool $error): string
    {
        $patterns = $error ? self::INTERNAL_SECRET_PATTERNS + self::ERROR_PATTERNS : self::INTERNAL_SECRET_PATTERNS;
        foreach ($patterns as $pattern => $replacement) {
            $value = preg_replace($pattern, $replacement, $value) ?? $value;
        }

        return $value;
    }
}
