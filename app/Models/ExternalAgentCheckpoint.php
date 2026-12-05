<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\UsesCoreDatabaseConnection;
use Illuminate\Database\Eloquent\Model;

/**
 * Bulk Generate checkpoint for External Agent MCP — CORE mysql (omi_client).
 */
class ExternalAgentCheckpoint extends Model
{
    use UsesCoreDatabaseConnection;

    protected $fillable = [
        'account_owner_id',
        'site_scope_key',
        'object_type',
        'object_id',
        'last_processed_index',
        'next_index',
        'total_items',
        'items_fingerprint',
        'last_task_id',
        'last_action',
        'updated_by_connection_id',
    ];

    protected function casts(): array
    {
        return [
            'account_owner_id' => 'integer',
            'last_processed_index' => 'integer',
            'next_index' => 'integer',
            'total_items' => 'integer',
            'last_task_id' => 'integer',
            'updated_by_connection_id' => 'integer',
        ];
    }
}
