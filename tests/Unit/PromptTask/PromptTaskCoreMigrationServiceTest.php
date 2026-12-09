<?php

declare(strict_types=1);

namespace Tests\Unit\PromptTask;

use App\Services\PromptTask\PromptTaskCoreMigrationService;
use PHPUnit\Framework\TestCase;

final class PromptTaskCoreMigrationServiceTest extends TestCase
{
    public function test_resolve_tables_defaults_to_full_catalog(): void
    {
        $service = new PromptTaskCoreMigrationService();
        self::assertSame(PromptTaskCoreMigrationService::TABLES, $service->resolveTables(null));
    }

    public function test_resolve_tables_filters_only_allowlist(): void
    {
        $service = new PromptTaskCoreMigrationService();
        self::assertSame(['seo_tasks'], $service->resolveTables(['seo_tasks', 'not_a_table', '']));
        self::assertSame([], $service->resolveTables(['nope']));
    }
}
