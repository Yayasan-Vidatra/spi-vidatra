<?php

namespace App\Console\Commands;

use App\Enums\RequestItemStatus;
use App\Models\RequestItem;
use App\Services\EvidenceLinks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menyusulkan tautan bukti untuk dokumen Diterima yang belum bisa ditautkan ke 04 Bukti Unit saat diterima (US-53), misalnya
 * karena foldernya tidak ada. Dijalankan scheduler.
 */
#[Signature('permintaan:susulkan-tautan')]
#[Description('Menyusulkan tautan dokumen Diterima ke 04 Bukti Unit yang tertunda')]
class LinkPendingEvidence extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(EvidenceLinks $evidenceLinks): int
    {
        $linkedCount = 0;
        $pendingCount = 0;

        RequestItem::query()
            ->where('status', RequestItemStatus::Diterima)
            ->whereNotNull('evidence_link_pending_since')
            ->lazyById()
            ->each(function (RequestItem $item) use ($evidenceLinks, &$linkedCount, &$pendingCount): void {
                $isPending = DB::transaction(function () use ($item, $evidenceLinks): bool {
                    $locked = RequestItem::query()->lockForUpdate()->findOrFail($item->id);

                    // Dibuka lagi sejak daftarnya dibaca: tautannya dibuat saat diterima ulang.
                    if ($locked->status === RequestItemStatus::Diterima) {
                        $evidenceLinks->linkAccepted($locked, $locked->reviewer);
                    }

                    return $locked->evidence_link_pending_since !== null;
                });

                $isPending ? $pendingCount++ : $linkedCount++;
            });

        $this->info("{$linkedCount} tautan disusulkan ke 04 Bukti Unit, {$pendingCount} masih tertunda.");

        return self::SUCCESS;
    }
}
