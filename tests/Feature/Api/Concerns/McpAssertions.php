<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Concerns;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;

/**
 * External Agent MCP error assertion.
 * JSON-RPC errors are HTTP 200 with error.data.http_status; pre-RPC auth middleware errors keep their HTTP status.
 */
final class McpAssertions
{
    public static function register(): void
    {
        if (TestResponse::hasMacro('assertMcpError')) {
            return;
        }

        TestResponse::macro('assertMcpError', function (int $status) {
            /** @var TestResponse $this */
            if ($this->getStatusCode() === 200) {
                Assert::assertNotNull($this->json('error'), 'Expected a JSON-RPC error object: '.$this->getContent());
                Assert::assertSame($status, $this->json('error.data.http_status'), 'Unexpected error.data.http_status: '.$this->getContent());

                return $this;
            }

            return $this->assertStatus($status);
        });
    }
}
