<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Manifest;

use App\Services\ClientTransfer\Support\TransferSecretPolicy;

/**
 * Manifest "source" block. All fields after media_stats are additive within
 * format_version 1, so V1 readers ignore them and V1 packages stay importable.
 *
 * F19 consistency: the export reads datasets slice by slice without one global
 * snapshot transaction. Queued exports cap every id-keyed dataset at the max id
 * seen at prepare time (id_watermarks), so rows created during the export are
 * excluded consistently. Rows UPDATED or DELETED between export_started_at and
 * export_finished_at may still appear in either state, and composite-key datasets
 * (topic_tag_assignments) are not capped. Export from a quiesced source
 * (scheduler and workers stopped) for a true point-in-time package.
 */
final class TransferSourceInfo
{
    /** 1 = original V1 layout; 2 = refs for article parent/media, full columns, publish state, secrets excluded. */
    public const CONTRACT_REVISION = 2;

    /**
     * @return array<string, mixed>
     */
    public static function build(?\DateTimeInterface $startedAt, ?array $mediaStats, array $watermarks = []): array
    {
        return [
            'app_version' => '1.0.0',
            'database_driver' => (string) config('database.connections.'.config('database.default').'.driver', config('database.default', 'mysql')),
            'media_stats' => $mediaStats,
            'contract_revision' => self::CONTRACT_REVISION,
            'secret_policy' => TransferSecretPolicy::POLICY,
            'export_started_at' => $startedAt?->format(\DateTimeInterface::ATOM),
            'export_finished_at' => date(\DateTimeInterface::ATOM),
            'consistency' => $watermarks !== [] ? 'id_watermark_non_snapshot' : 'per_slice_non_snapshot',
            'id_watermarks' => $watermarks !== [] ? $watermarks : null,
        ];
    }
}
