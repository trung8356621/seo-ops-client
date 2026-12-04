<?php

declare(strict_types=1);

namespace App\Models;

use App\Api\ExternalAgent\ExternalAgentScopeCatalog;
use App\Models\Concerns\UsesCoreDatabaseConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Inbound External Agent MCP connection — CORE mysql (physical omi_client).
 * Independent of outbound ApiConnection (Model/SEO providers) and services.service_key.
 */
class ExternalAgentConnection extends Model
{
    use UsesCoreDatabaseConnection;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'user_id',
        'account_owner_id',
        'site_id',
        'name',
        'key_prefix',
        'key_hash',
        'scopes',
        'status',
        'key_revoked_at',
        'last_connected_at',
        'created_by',
    ];

    protected $hidden = [
        'key_hash',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'account_owner_id' => 'integer',
            'site_id' => 'integer',
            'scopes' => 'array',
            'key_revoked_at' => 'datetime',
            'last_connected_at' => 'datetime',
            'created_by' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function isActive(): bool
    {
        return (string) $this->status === self::STATUS_ACTIVE;
    }

    public function isKeyRevoked(): bool
    {
        return $this->key_revoked_at !== null || ! is_string($this->key_hash) || $this->key_hash === '';
    }

    public function isUsable(?Carbon $now = null): bool
    {
        unset($now);

        return $this->isActive() && ! $this->isKeyRevoked();
    }

    /**
     * @return list<string>
     */
    public function scopeList(): array
    {
        $scopes = $this->scopes;
        if (! is_array($scopes)) {
            return [];
        }

        $out = [];
        foreach ($scopes as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = strtolower(trim($item));
            }
        }

        return array_values(array_unique($out));
    }

    public function hasScope(string $scope): bool
    {
        $scope = strtolower(trim($scope));
        if ($scope === '' || ! ExternalAgentScopeCatalog::isAllowed($scope)) {
            return false;
        }

        return in_array($scope, $this->scopeList(), true);
    }

    public function isReadOnly(): bool
    {
        return ! $this->hasScope(ExternalAgentScopeCatalog::SCOPE_ARTICLE_RESULT_WRITE);
    }

    public function allowsSite(?int $targetSiteId): bool
    {
        if ($targetSiteId === null || $targetSiteId <= 0) {
            return true;
        }

        if ($this->site_id !== null && $this->site_id > 0) {
            return (int) $this->site_id === $targetSiteId;
        }

        return true;
    }
}
