<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\LabSafety\ExternalEgressGuard;
use App\Support\LabSafety\LabMode;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * Registered first in bootstrap/providers.php so that the egress fence is in
 * place before any addon provider boots or schedules work.
 *
 * Outside lab mode this provider does nothing (production behaviour unchanged).
 */
final class LabSafetyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(config_path('seo-ops-lab.php'), 'seo-ops-lab');
    }

    public function boot(): void
    {
        if (! LabMode::isActive()) {
            return;
        }

        // 1. Every Laravel Http client request (WordPress publish/sync/media, AI, webhooks, GSC…).
        Http::globalRequestMiddleware(static function (RequestInterface $request): RequestInterface {
            ExternalEgressGuard::assertAllowed((string) $request->getUri(), $request->getMethod(), 'laravel-http');

            return $request;
        });

        // 2. Mail never leaves the lab.
        config([
            'mail.default' => 'log',
            'mail.mailers.smtp.host' => '127.0.0.1',
        ]);

        // 3. Scheduler, side-effect seeders and non-transfer queue workers are refused.
        Event::listen(CommandStarting::class, static function (CommandStarting $event): void {
            $command = (string) $event->command;
            if (in_array($command, (array) config('seo-ops-lab.blocked_commands', []), true)) {
                throw new RuntimeException("[{$command}] is disabled in SEO-OPS lab mode (external side effects).");
            }

            if (in_array($command, ['queue:work', 'queue:listen'], true)) {
                // Input is not bound to the command definition yet: read the raw option.
                $raw = $event->input->getParameterOption('--queue', '', true);
                $queues = array_filter(array_map('trim', explode(',', is_string($raw) ? $raw : '')));
                $allowed = (array) config('seo-ops-lab.allowed_queues', ['client-transfer']);
                if ($queues === [] || array_diff($queues, $allowed) !== []) {
                    throw new RuntimeException('Lab mode only allows queue workers for: '.implode(',', $allowed).'. Pass --queue explicitly.');
                }
            }
        });
    }
}
