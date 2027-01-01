<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\UsesCoreDatabaseConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One order given to the Native Desktop Agent: its websites, prohibitions and level, as the server keeps them (P17). */
class ExternalAgentRun extends Model
{
    use UsesCoreDatabaseConnection;

    public const OPEN = 'open';

    /** Finished: nothing more may be read or proposed for it. */
    public const CLOSED = 'closed';

    /** Stopped by the person, or its parent was. */
    public const CANCELLED = 'cancelled';

    protected $table = 'external_agent_runs';

    protected $guarded = [];

    protected $hidden = ['token_hash', 'token_prefix'];

    protected function casts(): array
    {
        return [
            'connection_id' => 'integer', 'account_owner_id' => 'integer', 'actor_user_id' => 'integer', 'parent_run_id' => 'integer', 'level' => 'integer',
            'site_ids' => 'array', 'constraints' => 'array',
            'expires_at' => 'datetime', 'closed_at' => 'datetime', 'last_used_at' => 'datetime',
        ];
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ExternalAgentRunAction::class, 'run_id');
    }

    /** @return list<int> */
    public function siteIds(): array
    {
        return array_values(array_map('intval', (array) $this->site_ids));
    }

    /** @return list<string> */
    public function constraintList(): array
    {
        return array_values(array_map('strval', (array) $this->constraints));
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }
}
