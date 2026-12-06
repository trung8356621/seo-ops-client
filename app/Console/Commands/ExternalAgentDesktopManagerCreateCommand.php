<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Api\ExternalAgent\ExternalAgentConnectionManager;
use App\Models\ExternalAgentConnection;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Provisions a read-only Native Desktop Manager connection key for a Manager-or-above user.
 * The raw key is printed once and never stored. Does not touch existing connections.
 */
final class ExternalAgentDesktopManagerCreateCommand extends Command
{
    protected $signature = 'external-agent:desktop-manager-create
        {user : User id (account Owner or Staff with SEO manager rank)}
        {--name=Native Desktop Manager : Connection name}
        {--exclude=* : Site id to exclude (repeatable). Default mode: every account site except these}
        {--site= : Include mode: restrict to this single site id instead of exclude mode}';

    protected $description = 'Create a read-only Native Desktop Manager connection key (exclude-sites scope by default).';

    public function handle(ExternalAgentConnectionManager $manager): int
    {
        $site = $this->option('site');
        try {
            $created = $manager->createDesktopManager(
                name: (string) $this->option('name'),
                userId: (int) $this->argument('user'),
                siteMode: $site !== null && $site !== '' ? ExternalAgentConnection::SITE_MODE_INCLUDE : ExternalAgentConnection::SITE_MODE_EXCLUDE,
                excludedSiteIds: array_map('intval', (array) $this->option('exclude')),
                siteId: $site !== null && $site !== '' ? (int) $site : null,
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $c = $created['connection'];
        $this->info('Connection #'.$c->id.' created ('.$c->siteMode().', excluded: '.(implode(',', $c->excludedSiteIdList()) ?: 'none').').');
        $this->line('Key (shown once): '.$created['raw_key']);

        return self::SUCCESS;
    }
}
