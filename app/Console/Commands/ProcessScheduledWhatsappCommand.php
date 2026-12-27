<?php

namespace App\Console\Commands;

use App\Services\WhatsappBridgeService;
use App\Services\WhatsappBroadcastService;
use Illuminate\Console\Command;

class ProcessScheduledWhatsappCommand extends Command
{
    protected $signature = 'whatsapp:process-scheduled';

    protected $description = 'Dispatch due scheduled WhatsApp bulk/staff campaigns with anti-ban pacing';

    public function handle(WhatsappBroadcastService $broadcastService, WhatsappBridgeService $bridge): int
    {
        $summary = $broadcastService->processDueScheduledCampaigns($bridge, true);

        $this->info(sprintf(
            'Processed scheduled WhatsApp campaigns: %d promoted, %d sent, %d failed, %d paused.',
            $summary['promoted'],
            $summary['sent'],
            $summary['failed'],
            $summary['paused']
        ));

        return self::SUCCESS;
    }
}
