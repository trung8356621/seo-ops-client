<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\Auth\ApiKeyHasher;
use App\Models\ExternalAgentConnection;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves a raw External Agent Bearer token via indexed prefix + constant-time hash verify.
 */
final class ExternalAgentKeyResolver
{
    public function __construct(
        private readonly ExternalAgentKeyGenerator $generator,
        private readonly ApiKeyHasher $hasher,
    ) {}

    public function resolve(string $rawKey): ?ExternalAgentConnection
    {
        $rawKey = trim($rawKey);
        if ($rawKey === '') {
            return null;
        }

        $prefix = $this->generator->extractPrefix($rawKey);
        if ($prefix === null) {
            return null;
        }

        if (! Schema::connection((new ExternalAgentConnection)->getConnectionName() ?? config('database.core_connection', 'mysql'))
            ->hasTable('external_agent_connections')) {
            return null;
        }

        $candidates = ExternalAgentConnection::query()
            ->where('key_prefix', $prefix)
            ->limit(25)
            ->get();

        foreach ($candidates as $connection) {
            if (! $connection instanceof ExternalAgentConnection) {
                continue;
            }
            if ($this->hasher->verify($rawKey, (string) ($connection->key_hash ?? ''))) {
                return $connection;
            }
        }

        return null;
    }
}
