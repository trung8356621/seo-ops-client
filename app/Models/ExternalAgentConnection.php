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

    /** Third-party agents (Claude, ChatGPT, …): include-mode site scope, unchanged behaviour. */
    public const AUDIENCE_EXTERNAL = 'external';

    /** Native Desktop Manager: Manager-or-above verified on every request. */
    public const AUDIENCE_DESKTOP_MANAGER = 'desktop_manager';

    /** Include: one site (site_id) or, when site_id is empty, every site of the account. */
    public const SITE_MODE_INCLUDE = 'include';

    /** Exclude: every site the account may access, minus excluded_site_ids. New sites join automatically. */
    public const SITE_MODE_EXCLUDE = 'exclude';

    protected $fillable = [
        'user_id',
        'account_owner_id',
        'site_id',
        'audience',
        'site_mode',
        'excluded_site_ids',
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
            'excluded_site_ids' => 'array',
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
     * Effective scopes. A Desktop Manager connection has the scopes of its role (the stored list is only a record of
     * what was issued); an External Agent connection has exactly the scopes it was given.
     *
     * @return list<string>
     */
    public function scopeList(): array
    {
        if ($this->isDesktopManager()) {
            return ExternalAgentScopeCatalog::desktopManagerScopes();
        }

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

    public function audienceType(): string
    {
        return (string) ($this->audience ?? '') === self::AUDIENCE_DESKTOP_MANAGER
            ? self::AUDIENCE_DESKTOP_MANAGER
            : self::AUDIENCE_EXTERNAL;
    }

    public function isDesktopManager(): bool
    {
        return $this->audienceType() === self::AUDIENCE_DESKTOP_MANAGER;
    }

    public function siteMode(): string
    {
        return (string) ($this->site_mode ?? '') === self::SITE_MODE_EXCLUDE
            ? self::SITE_MODE_EXCLUDE
            : self::SITE_MODE_INCLUDE;
    }

    public function isExcludeMode(): bool
    {
        return $this->siteMode() === self::SITE_MODE_EXCLUDE;
    }

    /**
     * @return list<int>
     */
    public function excludedSiteIdList(): array
    {
        $raw = $this->excluded_site_ids;
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $out[] = (int) $id;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /**
     * Connection-level site check (the account-level check is separate, see ExternalAgentResourceScope).
     * Include mode keeps the original behaviour; exclude mode allows any site not explicitly excluded.
     */
    public function allowsSite(?int $targetSiteId): bool
    {
        if ($targetSiteId === null || $targetSiteId <= 0) {
            return true;
        }

        if ($this->isExcludeMode()) {
            return ! in_array($targetSiteId, $this->excludedSiteIdList(), true);
        }

        if ($this->site_id !== null && $this->site_id > 0) {
            return (int) $this->site_id === $targetSiteId;
        }

        return true;
    }
}
