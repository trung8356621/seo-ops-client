<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

/**
 * The writes an Agent run may propose (AG-02 P17B), bound by the addon that owns the data. The core keeps the proposal and
 * decides who may confirm; the addon knows what would be written, writes it, and can always tell whether it did.
 *
 * Proposals live in the core database and business data in another one, so no transaction covers both. That is why every
 * write leaves a receipt with the action_ref in the SAME transaction as the data: the receipt is the proof, never a name.
 * Refusals are thrown as AgentRunRefusal and mean that nothing was written.
 */
interface ExternalAgentRunOperations
{
    /** @return array{level: int, effects: list<string>, proposable: bool, undo: string|null}|null null = no such write */
    public function describe(string $workflow, string $action): ?array;

    /**
     * What the Agent asked for, reduced to what will be kept. Everything the server has to choose (references of new
     * records) is chosen here, once.
     *
     * @param  array<string, mixed>  $input
     * @return array{input: array<string, mixed>, site_ids: list<int>}
     */
    public function normalize(string $workflow, string $action, array $input, ExternalAgentManagerActor $actor): array;

    /**
     * The same proposal with another choice of its items.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function select(string $workflow, string $action, array $input, array $keys): array;

    /**
     * What confirming would do now. Writes nothing; the same data gives the same answer. `count` is how many records
     * change. What stands under `context` is shown but not compared when the person confirms.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function preview(string $workflow, string $action, array $input, ExternalAgentManagerActor $actor): array;

    /**
     * Writes, in one transaction: lock, preview again, hand it to $agreed (throws when it is not what the person saw or
     * when they may no longer do this), write, leave the receipt.
     *
     * @param  array<string, mixed>  $input
     * @param  \Closure(array<string, mixed>): void  $agreed
     * @return array<string, mixed> the result kept in the receipt
     */
    public function execute(string $workflow, string $action, string $actionRef, array $input, \Closure $agreed, ExternalAgentManagerActor $actor): array;

    /** @return array<string, mixed>|null the result of a finished write; null = no receipt (yet) */
    public function written(string $actionRef): ?array;

    /**
     * Settles a write nobody heard from: its result, or null after making sure it can never happen any more.
     *
     * @return array<string, mixed>|null
     */
    public function seal(string $workflow, string $action, string $actionRef, ExternalAgentManagerActor $actor): ?array;

    /**
     * Input of the action that takes a finished one back.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public function undoInput(string $workflow, string $action, string $actionRef, array $input, array $result): array;
}
