<?php

namespace Modules\Orion\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use OGame\Services\SettingsService;
use Throwable;

#[Description('Settle due anomaly waves (Orion) and delete anomalies that ended a day ago')]
#[Signature('ogamex:scheduler:process-anomalies')]
class ProcessAnomalies extends Command
{
    /**
     * Execute the console command.
     *
     * Waves are also settled lazily on the owner's requests; this command makes sure they are settled
     * when nobody is online. Both paths lock the anomaly row, so a wave is settled once.
     *
     * @throws Throwable
     */
    public function handle(SettingsService $settingsService, AnomalyWaveService $waveService, AnomalyService $anomalyService): int
    {
        if (!$settingsService->orionEnabled()) {
            return 0;
        }

        $processed = $waveService->processAllDue();
        $deleted = $anomalyService->deleteEnded();

        $this->info("Processed {$processed} anomalies, deleted {$deleted} ended anomalies.");

        return 0;
    }
}
