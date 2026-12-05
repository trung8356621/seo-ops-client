<?php

declare(strict_types=1);

namespace App\Services\ImportLab;

use App\Support\LabSafety\LabMode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class ArtisanImportLabRuntime implements ImportLabRuntime
{
    /**
     * Fail closed on the strongest signal only: the application folder itself must be a
     * dedicated lab folder (seo-ops-import-test, seo-ops-lab*). SEO_OPS_LAB_MODE, lab DB
     * names or a test override are not enough, because a developer checkout can carry
     * them while its storage/ holds real local media.
     */
    public function clearTransferStorage(): void
    {
        $inLabFolder = (bool) array_filter(LabMode::reasons(), static fn (string $r): bool => str_starts_with($r, 'lab_folder:'));
        if (! $inLabFolder) {
            throw new RuntimeException('Refusing to clear transfer storage: the application folder is not a dedicated SEO-OPS lab folder.');
        }
        $transfer = storage_path('app/client-transfer');
        foreach ((array) glob($transfer.DIRECTORY_SEPARATOR.'*') as $path) {
            if (in_array(basename((string) $path), ['exports', 'uploads', 'packages'], true)) {
                continue;
            }
            if (is_dir((string) $path) ? ! File::deleteDirectory((string) $path) : ! unlink((string) $path)) {
                throw new RuntimeException('Could not clear lab transfer storage entry: '.basename((string) $path));
            }
        }
        $media = Storage::disk('public')->path('uploads/seo_media');
        if (is_dir($media) && ! File::deleteDirectory($media)) {
            throw new RuntimeException('Could not clear lab media directory uploads/seo_media.');
        }
    }

    public function clearConfig(): void
    {
        if (Artisan::call('config:clear') !== 0) {
            throw new RuntimeException('Config cache clear failed: '.trim(Artisan::output()));
        }
    }

    public function migrate(): void
    {
        try {
            $status = Artisan::call('migrate', ['--force' => true]);
        } catch (Throwable $e) {
            throw new RuntimeException(trim($e->getMessage()), 0, $e);
        }
        if ($status !== 0) {
            throw new RuntimeException(trim(Artisan::output()));
        }
    }

    public function bootstrapServices(): void
    {
        if (Artisan::call('service:simulate', ['--all' => true, '--force' => true]) !== 0) {
            throw new RuntimeException('Service bootstrap failed: '.trim(Artisan::output()));
        }
    }
}
