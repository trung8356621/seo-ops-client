<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Datasets;

use App\Models\Site;
use App\Models\SiteMeta;
use App\Models\User;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\BlobManager;
use App\Services\ClientTransfer\Support\ReferenceMap;
use App\Services\ClientTransfer\Support\TransferSecretPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

final class SitesDataset extends BaseDataset
{
    /**
     * Explicit allowlist of durable, NON-SECRET site configuration keys.
     * Runtime/cache/snapshot/heartbeat metadata must NEVER be added here.
     * Bridge credentials are excluded by TransferSecretPolicy (P0-2).
     */
    public const PORTABLE_META_KEYS = [
        'seo_platform',
        'seo_publisher_key',
        'seo_domain_type',
        'seo_industry_context_key',
        'seo_primary_language',
        'wp_home_url',
    ];

    /**
     * Bridge identity tokens: never exported, never imported, always masked in logs.
     */
    public const BRIDGE_TOKEN_KEYS = TransferSecretPolicy::SITE_SECRET_META_KEYS;

    public function key(): string
    {
        return 'sites';
    }

    public function relativeSubdir(): string
    {
        return 'core/sites';
    }

    public function dependencies(): array
    {
        return ['users'];
    }

    protected function queryForExport(): Builder|Relation
    {
        return Site::query()->with(['metas' => function ($query): void {
            $query->whereIn('meta_key', self::PORTABLE_META_KEYS);
        }]);
    }

    protected function mapRecordForExport(mixed $row, BlobManager $blobs): ?array
    {
        $portableMeta = [];
        if ($row instanceof Site) {
            if (! $row->relationLoaded('metas')) {
                $row->load(['metas' => function ($query): void {
                    $query->whereIn('meta_key', self::PORTABLE_META_KEYS);
                }]);
            }

            foreach ($row->metas as $meta) {
                $key = (string) $meta->meta_key;
                if (in_array($key, self::PORTABLE_META_KEYS, true) && ! TransferSecretPolicy::isSecretSiteMetaKey($key)) {
                    $portableMeta[$key] = $meta->meta_value !== null ? (string) $meta->meta_value : null;
                }
            }
        }

        ksort($portableMeta);

        return [
            'ref' => 'site:'.$row->id,
            'user_ref' => $row->user_id ? ('user:'.$row->user_id) : null,
            'domain' => (string) $row->domain,
            'status' => (string) ($row->status ?? 'active'),
            'ssl' => (bool) $row->ssl,
            'portable_meta' => $portableMeta,
            'created_at' => $row->created_at?->toIso8601String(),
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }

    public function importRecord(
        array $record,
        ReferenceMap $refMap,
        ImportRun $run,
        BlobManager $blobs,
        string $partFile,
        int $recordIndex,
    ): void {
        $ref = (string) ($record['ref'] ?? '');
        $domain = strtolower(trim((string) ($record['domain'] ?? '')));

        if ($domain === '') {
            $run->recordFailed('sites', $ref, 'VALIDATION', 'Site domain is required.', $partFile, $recordIndex, rawRecord: $this->sanitizeRecordForLogging($record));

            return;
        }

        try {
            $targetUserId = null;
            if (! empty($record['user_ref'])) {
                $targetUserId = $refMap->get((string) $record['user_ref']);
            }
            if ($targetUserId === null) {
                $targetUserId = User::query()->value('id');
            }

            $portableMeta = is_array($record['portable_meta'] ?? null) ? $record['portable_meta'] : [];
            [$portableMeta, $strippedSecrets] = TransferSecretPolicy::stripSiteSecrets($portableMeta);
            if ($strippedSecrets !== []) {
                // Legacy V1 packages carried bridge tokens verbatim. Key names only — never values.
                $run->recordWarning('sites', $ref, 'SECRET_STRIPPED: package credential keys ['.implode(',', $strippedSecrets).'] were not imported (secret policy).', $partFile, $recordIndex);
            }

            $site = Site::query()->where('domain', $domain)->first();
            $merged = $site instanceof Site;
            if ($merged) {
                $targetSite = $site;
                // F07: journal previous values so rollback can restore the pre-existing site.
                $refMap->trackCreated($this->key(), (int) $targetSite->id, [
                    'kind' => 'merged_site_meta',
                    'previous_meta' => $this->snapshotPortableMeta($targetSite, array_keys($portableMeta)),
                ]);
                $run->recordWarning('sites', $ref, "MERGED_EXISTING_SITE: domain already exists in target as site [{$targetSite->id}]; non-secret portable meta updated, credentials untouched.", $partFile, $recordIndex);
            } else {
                $targetSite = new Site;
                $targetSite->domain = $domain;
                $targetSite->user_id = $targetUserId;
                $targetSite->status = (string) ($record['status'] ?? 'active');
                $targetSite->ssl = (bool) ($record['ssl'] ?? false);
                if (! empty($record['created_at'])) {
                    $targetSite->created_at = $record['created_at'];
                }
                if (! empty($record['updated_at'])) {
                    $targetSite->updated_at = $record['updated_at'];
                }
                $targetSite->save();
                $refMap->trackCreated($this->key(), (int) $targetSite->id);
            }

            $this->restorePortableMeta($targetSite, $portableMeta);

            $refMap->set($ref, 'site', (int) $targetSite->id);
            $run->recordImported('sites', $ref, $partFile, $recordIndex);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (isset($record['portable_meta']) && is_array($record['portable_meta'])) {
                foreach (self::BRIDGE_TOKEN_KEYS as $tokenKey) {
                    $val = (string) ($record['portable_meta'][$tokenKey] ?? '');
                    if ($val !== '') {
                        $msg = str_replace($val, '[REDACTED]', $msg);
                    }
                }
            }
            $run->recordFailed('sites', $ref, 'DB_ERROR', $msg, $partFile, $recordIndex, rawRecord: $this->sanitizeRecordForLogging($record));
        }
    }

    public function rollbackImportedRecord(string $targetKey, array $context = []): void
    {
        if (($context['kind'] ?? null) === 'merged_site_meta') {
            // Pre-existing site: restore the previous meta values, never delete the site.
            foreach ((array) ($context['previous_meta'] ?? []) as $key => $previous) {
                if (! is_string($key) || TransferSecretPolicy::isSecretSiteMetaKey($key)) {
                    continue;
                }
                SiteMeta::query()->where('site_id', $targetKey)->where('meta_key', $key)->delete();
                if ($previous !== null) {
                    SiteMeta::query()->create(['site_id' => (int) $targetKey, 'meta_key' => $key, 'meta_value' => (string) $previous]);
                }
            }

            return;
        }

        SiteMeta::query()->where('site_id', $targetKey)->delete();
        parent::rollbackImportedRecord($targetKey, $context);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string|null> null = key absent before import
     */
    private function snapshotPortableMeta(Site $site, array $keys): array
    {
        $snapshot = [];
        foreach ($keys as $key) {
            if (! in_array($key, self::PORTABLE_META_KEYS, true)) {
                continue;
            }
            $value = $site->metas()->where('meta_key', $key)->value('meta_value');
            $snapshot[$key] = $value !== null ? (string) $value : null;
        }

        return $snapshot;
    }

    /**
     * Restores allowlisted meta keys using Site / SiteMeta domain pattern.
     * Existing target site receives updates, duplicate rows are cleaned up,
     * and absent source keys do not invent or generate values.
     *
     * @param  array<string, mixed>  $portableMeta
     */
    protected function restorePortableMeta(Site $site, array $portableMeta): void
    {
        foreach (self::PORTABLE_META_KEYS as $key) {
            if (TransferSecretPolicy::isSecretSiteMetaKey($key) || ! array_key_exists($key, $portableMeta)) {
                continue;
            }

            $val = $portableMeta[$key];
            $valueToStore = $val !== null ? (string) $val : null;

            $existingMetas = $site->metas()->where('meta_key', $key)->get();
            if ($existingMetas->count() > 1) {
                $first = $existingMetas->first();
                $existingMetas->slice(1)->each->delete();
                $first->update(['meta_value' => $valueToStore]);
            } elseif ($existingMetas->count() === 1) {
                $existingMetas->first()->update(['meta_value' => $valueToStore]);
            } else {
                $site->metas()->create([
                    'meta_key' => $key,
                    'meta_value' => $valueToStore,
                ]);
            }
        }

        $site->unsetRelation('metas');
    }

    /**
     * Redacts bridge identity tokens before logging raw record payloads.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    protected function sanitizeRecordForLogging(array $record): array
    {
        $sanitized = $record;
        if (isset($sanitized['portable_meta']) && is_array($sanitized['portable_meta'])) {
            foreach (self::BRIDGE_TOKEN_KEYS as $tokenKey) {
                if (isset($sanitized['portable_meta'][$tokenKey])) {
                    $sanitized['portable_meta'][$tokenKey] = '[REDACTED]';
                }
            }
        }

        return $sanitized;
    }
}
