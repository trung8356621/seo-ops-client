<?php

declare(strict_types=1);

/*
| Runs of the Native Desktop Agent, kept by the server (AG-02 P17). Everything is off by default.
| Rollback: enabled=false. The Desktop then goes back to reading only; the two tables stay.
*/
return [
    'agent_runs' => [
        // Registration of a run and its short-lived token.
        'enabled' => (bool) env('EXTERNAL_AGENT_RUNS_ENABLED', false),
        // Once every Desktop uses tokens: a workflow call made for a run with the Manager key is refused.
        'require_run_token' => (bool) env('EXTERNAL_AGENT_RUNS_REQUIRE_TOKEN', false),
        // 0 = read only · 1 = may propose drafts (Idea store) · 2 = may propose handing over work (nothing uses it yet).
        'max_level' => (int) env('EXTERNAL_AGENT_RUNS_MAX_LEVEL', 0),
        'token_minutes' => 60,
        'proposal_minutes' => 10,
        // A confirmed action without an outcome after this long is settled by asking the product what was written.
        'settle_after_seconds' => 120,
        'keep_days' => 30,
        'keep_months_with_actions' => 12,
    ],
];
