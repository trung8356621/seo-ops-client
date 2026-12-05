<?php

declare(strict_types=1);

namespace App\Support\LabSafety;

use RuntimeException;

final class ExternalEgressBlockedException extends RuntimeException
{
    public function __construct(public readonly string $host, public readonly string $method, string $channel)
    {
        parent::__construct("External egress blocked in SEO-OPS lab mode: {$method} {$host} ({$channel}). Lab instances must not call external systems.");
    }
}
