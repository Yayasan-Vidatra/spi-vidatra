<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\ShareStatus;
use App\Models\Share;
use App\Services\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengakhiri share yang lewat tanggal kedaluwarsanya (US-19), termasuk pengajuan berbagi Rahasia yang belum
 * diputuskan sampai tanggal itu, dan mencatatnya di log audit. Akses sendiri sudah berhenti saat tanggalnya lewat
 * karena dicek di setiap permintaan; perintah ini merapikan statusnya. Dijalankan scheduler setiap hari setelah
 * tengah malam waktu yayasan, dan bisa dijalankan manual.
 */
#[Signature('berbagi:akhiri-kedaluwarsa')]
#[Description('Menandai share yang lewat tanggal kedaluwarsa sebagai Kedaluwarsa')]
class ExpireShares extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AuditLogger $auditLogger): int
    {
        $expiredCount = 0;

        Share::query()
            ->open()
            ->whereDate('expires_on', '<', Share::today())
            ->with(['shareable', 'recipientUser', 'recipientUnit'])
            ->lazyById()
            ->each(function (Share $share) use ($auditLogger, &$expiredCount): void {
                DB::transaction(function () use ($share, $auditLogger): void {
                    $share->end(ShareStatus::Kedaluwarsa);

                    $auditLogger->record(AuditAction::ShareExpired, $share, $share->auditProperties());
                });

                $expiredCount++;
            });

        $this->info("{$expiredCount} share diakhiri karena kedaluwarsa.");

        return self::SUCCESS;
    }
}
