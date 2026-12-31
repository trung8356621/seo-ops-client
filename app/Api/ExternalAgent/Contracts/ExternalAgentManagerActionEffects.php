<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

/**
 * What each Manager workflow action changes, bound by the addon that serves the workflows. Used only for requests made
 * for an Agent Run that carries prohibitions (X-Agent-Constraints): the prohibition is compared with these effects
 * before the action runs.
 */
interface ExternalAgentManagerActionEffects
{
    /** @return list<string>|null null = not declared (refused while a prohibition is in force); [] = changes nothing */
    public function effects(string $workflow, string $action): ?array;

    /** @return array<string, list<string>> prohibition => effects it forbids */
    public function constraints(): array;
}
