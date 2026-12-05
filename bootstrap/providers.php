<?php

return [
    // First: lab egress fence must be active before any addon provider boots.
    App\Providers\LabSafetyServiceProvider::class,
    App\Core\ClientCoreServiceProvider::class,
    App\System\SystemServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    App\Providers\H1LicenseServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Help\HelpServiceProvider::class,
    // Business Filament panels register via addon manifests (register_early / services.is_active).
];
