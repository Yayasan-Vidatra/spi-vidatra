<?php

namespace App\Jobs;

use App\Console\Commands\CheckProductionReadiness;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Dikirim scheduler setiap menit; waktu eksekusinya membuktikan queue worker hidup (sistem:cek-produksi).
 */
class RecordQueueHeartbeat implements ShouldQueue
{
    use Queueable;

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Cache::forever(CheckProductionReadiness::QueueHeartbeatKey, now()->timestamp);
    }
}
