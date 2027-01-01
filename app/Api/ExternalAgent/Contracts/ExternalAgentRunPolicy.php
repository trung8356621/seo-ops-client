<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

/**
 * Which workflow actions a run of the Agent may read, and whether an answer stays inside its websites. Bound by the addon
 * that serves the workflows. Without it no run can be registered.
 */
interface ExternalAgentRunPolicy
{
    /** @return 'GET'|'POST'|null the only method the action answers to; null = not for a run */
    public function method(string $workflow, string $action): ?string;

    /**
     * Websites the request names, wherever they stand in it.
     *
     * @param  array<string, mixed>  $input
     * @return list<int>
     */
    public function sitesNamed(array $input): array;

    /**
     * The answer as the run may see it, and the websites in it the run may not see. One is enough to refuse the answer.
     *
     * @param  array<string, mixed>  $body
     * @param  array<int, string>  $outside  website id => domain of the account, outside the run
     * @return array{body: array<string, mixed>, outside: list<int>}
     */
    public function answer(string $workflow, string $action, array $body, array $siteIds, array $outside): array;
}
