<?php

namespace App\Jobs;

use App\Models\RequestItem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Dulu menyalin dokumen yang diterima ke "04 Bukti Unit"; sejak Tahap 8d bukti ditautkan (EvidenceLinks). Kelas kosong ini
 * hanya supaya job lama yang masih ada di antrean saat deploy selesai tanpa membuat salinan dan tanpa gagal berulang. Boleh
 * dihapus di rilis berikutnya.
 */
class CopyAcceptedRequestItem implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public RequestItem $item) {}

    public function handle(): void
    {
        //
    }
}
