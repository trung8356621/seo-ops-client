<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SEO-OPS Lab Safety
|--------------------------------------------------------------------------
|
| A "lab" instance (Import Lab, Docker lab, PostgreSQL test lane) holds a copy
| of production business data. It must never write to production WordPress,
| AI providers, mail servers or any other external system.
|
| Lab mode is FAIL-CLOSED: it turns on when ANY of these signals is present
| and cannot be switched off by a single variable:
|   - SEO_OPS_LAB_MODE=true
|   - the application folder is a dedicated lab folder (seo-ops-import-test, seo-ops-lab*)
|   - a configured database name contains "_lab_"
|
| In lab mode every outbound HTTP request is refused unless its host is a
| loopback address or listed in SEO_OPS_LAB_EGRESS_ALLOW_HOSTS (internal lab
| services only, e.g. the Docker "semantic-api" service).
|
*/

return [
    'force' => filter_var(env('SEO_OPS_LAB_MODE', false), FILTER_VALIDATE_BOOL),

    'lab_folder_patterns' => [
        '/^seo-ops-import-test$/i',
        '/^seo-ops-lab[a-z0-9_-]*$/i',
    ],

    'lab_database_pattern' => '/_lab_/i',

    'egress' => [
        // Comma separated host names (no scheme, no port). Loopback is always allowed.
        'allow_hosts' => array_values(array_filter(array_map(
            static fn (string $h): string => strtolower(trim($h)),
            explode(',', (string) env('SEO_OPS_LAB_EGRESS_ALLOW_HOSTS', '')),
        ))),
    ],

    // Artisan commands refused in lab mode (scheduler + side-effect seeders).
    'blocked_commands' => [
        'schedule:run',
        'schedule:work',
        'schedule:test',
        'automation:seed-rules',
        'seo:publish-scheduled-articles',
    ],

    // Self-registration (/admin/register, POST /register) is OFF in lab mode unless this is
    // explicitly true: a lab reachable through a tunnel must not hand out staff accounts.
    'self_registration' => filter_var(env('SEO_OPS_LAB_SELF_REGISTRATION', false), FILTER_VALIDATE_BOOL),

    // queue:work / queue:listen may only consume these queues in lab mode.
    'allowed_queues' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SEO_OPS_LAB_ALLOWED_QUEUES', 'client-transfer')),
    ))),
];
