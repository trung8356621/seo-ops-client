<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActionEffects;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Prohibitions of an Agent Run, checked once for every Manager workflow action.
 *
 * The headers come from the client, so on their own they are a safety net against mistakes, NOT an authorization layer: a
 * client that leaves them out is treated as before. For a registered run (P17) the prohibitions kept by the server are
 * added here, and a header can only add more.
 */
final class AgentRunConstraints
{
    public const RUN_HEADER = 'X-Agent-Run';

    public const CONSTRAINTS_HEADER = 'X-Agent-Constraints';

    /**
     * @param  list<string>  $kept  prohibitions of the registered run
     * @return array{code: string, message: string, status: int}|null what refuses the request, or null
     */
    public function refusal(Request $request, string $workflow, string $action, array $kept = []): ?array
    {
        $run = trim((string) $request->headers->get(self::RUN_HEADER, ''));
        $given = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $request->headers->get(self::CONSTRAINTS_HEADER, ''))), static fn (string $c): bool => $c !== '')));
        if ($run !== '' && preg_match('/^run_[A-Za-z0-9_-]{6,80}$/', $run) !== 1) {
            return ['code' => 'agent_run_invalid', 'message' => 'Mã lượt chạy của Agent không hợp lệ.', 'status' => 422];
        }
        $given = array_values(array_unique([...$kept, ...$given]));
        if ($given === []) {
            return null;
        }
        $table = app()->bound(ExternalAgentManagerActionEffects::class) ? app(ExternalAgentManagerActionEffects::class) : null;
        $known = $table?->constraints() ?? [];
        // A prohibition this server does not know is never dropped silently.
        if ($table !== null && array_diff($given, array_keys($known)) !== []) {
            return ['code' => 'run_constraint_invalid', 'message' => 'Máy chủ không nhận ra một lệnh cấm của lượt chạy này nên không thực hiện.', 'status' => 422];
        }
        $effects = $table?->effects($workflow, $action);
        $broken = $effects === null ? $given : array_values(array_filter($given, static fn (string $c): bool => array_intersect($known[$c], $effects) !== []));
        if ($broken === []) {
            return null;
        }
        Log::info('agent_run.constraint_refused', ['run' => $run, 'workflow' => $workflow, 'action' => $action, 'constraints' => $broken, 'declared' => $effects !== null]);

        return ['code' => 'run_constraint', 'message' => $effects === null
            ? 'Thao tác này chưa khai báo tác động nên không chạy khi lượt chạy đang có lệnh cấm.'
            : 'Lượt chạy này đang có lệnh cấm nên không thực hiện thao tác. Không có gì được ghi.', 'status' => 409];
    }
}
