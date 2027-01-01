<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\UsesCoreDatabaseConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One write an Agent run proposed, exactly as the person saw it, and what became of it (P17B). */
class ExternalAgentRunAction extends Model
{
    use UsesCoreDatabaseConnection;

    public const PROPOSED = 'proposed';

    /** Confirmed; the product may or may not have written. Nothing but the product itself can tell. */
    public const EXECUTING = 'executing';

    public const DONE = 'done';

    /** Certainly not written. */
    public const FAILED = 'failed';

    /** Withdrawn before anybody confirmed it. */
    public const VOID = 'void';

    public const EXPIRED = 'expired';

    protected $table = 'external_agent_run_actions';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'run_id' => 'integer', 'supersedes_id' => 'integer', 'undo_of_id' => 'integer', 'confirmed_by' => 'integer',
            'input' => 'array', 'site_ids' => 'array', 'effects' => 'array', 'constraints' => 'array', 'preview' => 'array', 'result' => 'array',
            'expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ExternalAgentRun::class, 'run_id');
    }
}
