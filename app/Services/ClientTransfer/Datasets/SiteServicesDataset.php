<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Datasets;

use App\Models\Service;
use App\Models\SiteService;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\BlobManager;
use App\Services\ClientTransfer\Support\ReferenceMap;
use App\Services\ClientTransfer\Support\TransferSecretPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

final class SiteServicesDataset extends BaseDataset
{
    public function key(): string
    {
        return 'site_services';
    }

    public function relativeSubdir(): string
    {
        return 'core/site_services';
    }

    public function dependencies(): array
    {
        return ['sites', 'users'];
    }

    protected function queryForExport(): Builder|Relation
    {
        return SiteService::query()->with('service');
    }

    protected function mapRecordForExport(mixed $row, BlobManager $blobs): ?array
    {
        $serviceSlug = (string) ($row->service?->slug ?? '');
        if ($serviceSlug === '') {
            return null;
        }

        $sanitizedSettings = TransferSecretPolicy::stripSecretSettings((array) ($row->settings ?? []));

        return [
            'ref' => 'site_service:'.$row->id,
            'site_ref' => $row->site_id ? ('site:'.$row->site_id) : null,
            'user_ref' => $row->user_id ? ('user:'.$row->user_id) : null,
            'service_slug' => $serviceSlug,
            'bound_type' => (string) ($row->bound_type ?? 'site'),
            'status' => (string) ($row->status ?? 'active'),
            'settings' => $sanitizedSettings,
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
        $serviceSlug = (string) ($record['service_slug'] ?? '');
        $service = Service::query()->where('slug', $serviceSlug)->first();

        if (! $service instanceof Service) {
            $run->recordWarning('site_services', $ref, "Service slug [{$serviceSlug}] not found in target.", $partFile, $recordIndex);

            return;
        }

        $siteRef = (string) ($record['site_ref'] ?? '');
        $userRef = (string) ($record['user_ref'] ?? '');
        $siteId = $siteRef !== '' ? $refMap->get($siteRef) : null;
        $userId = $userRef !== '' ? $refMap->get($userRef) : null;

        // F06: a declared scope that cannot be mapped must never widen the match to
        // "any site_service with this service_id" (that overwrote other sites' settings).
        if ($siteRef !== '' && $siteId === null) {
            $run->recordWarning('site_services', $ref, "Missing site dependency [{$siteRef}]; site service skipped.", $partFile, $recordIndex, isMissingRef: true);

            return;
        }
        if ($siteRef === '' && $userRef !== '' && $userId === null) {
            $run->recordWarning('site_services', $ref, "Missing user dependency [{$userRef}]; user-bound service skipped.", $partFile, $recordIndex, isMissingRef: true);

            return;
        }
        if ($siteRef === '' && $userRef === '') {
            $run->recordWarning('site_services', $ref, 'Site service has neither site nor user scope; skipped.', $partFile, $recordIndex);

            return;
        }

        $settings = TransferSecretPolicy::stripSecretSettings((array) ($record['settings'] ?? []));

        try {
            $existing = SiteService::query()
                ->where('service_id', $service->id)
                ->when(
                    $siteId !== null,
                    fn ($q) => $q->where('site_id', $siteId),
                    fn ($q) => $q->whereNull('site_id')->where('user_id', $userId),
                )
                ->first();

            if ($existing instanceof SiteService) {
                // F07: journal the previous state so rollback restores the pre-existing row.
                $refMap->trackCreated($this->key(), (int) $existing->id, [
                    'kind' => 'merged_site_service',
                    'previous_status' => $existing->status,
                    'previous_settings' => (array) ($existing->settings ?? []),
                ]);
                $existing->status = (string) ($record['status'] ?? 'active');
                if ($settings !== []) {
                    $existing->settings = array_merge((array) ($existing->settings ?? []), $settings);
                }
                $existing->save();
                $refMap->set($ref, 'site_service', (int) $existing->id);
                $run->recordWarning('site_services', $ref, "MERGED_EXISTING_SITE_SERVICE: merged into target site service [{$existing->id}].", $partFile, $recordIndex);
                $run->recordImported('site_services', $ref, $partFile, $recordIndex);

                return;
            }

            $siteService = new SiteService;
            $siteService->site_id = $siteId;
            $siteService->user_id = $userId;
            $siteService->service_id = (int) $service->id;
            $siteService->bound_type = (string) ($record['bound_type'] ?? 'site');
            $siteService->status = (string) ($record['status'] ?? 'active');
            $siteService->settings = $settings;
            $siteService->save();
            $refMap->trackCreated($this->key(), (int) $siteService->id);

            $refMap->set($ref, 'site_service', (int) $siteService->id);
            $run->recordImported('site_services', $ref, $partFile, $recordIndex);
        } catch (\Throwable $e) {
            $run->recordFailed('site_services', $ref, 'DB_ERROR', $e->getMessage(), $partFile, $recordIndex, rawRecord: $record);
        }
    }

    public function rollbackImportedRecord(string $targetKey, array $context = []): void
    {
        if (($context['kind'] ?? null) === 'merged_site_service') {
            SiteService::query()->whereKey($targetKey)->update([
                'status' => $context['previous_status'] ?? 'active',
                'settings' => json_encode((array) ($context['previous_settings'] ?? []), JSON_UNESCAPED_UNICODE),
            ]);

            return;
        }

        parent::rollbackImportedRecord($targetKey, $context);
    }
}
