<?php

declare(strict_types=1);

namespace App\Services\ImportLab;

interface ImportLabRuntime
{
    /**
     * F21: drop refmaps/staging/imported media left by earlier lab runs.
     * Destructive: implementations must refuse outside a dedicated lab folder.
     */
    public function clearTransferStorage(): void;

    public function clearConfig(): void;

    public function migrate(): void;

    public function bootstrapServices(): void;
}
