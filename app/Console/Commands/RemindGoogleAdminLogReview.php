<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\User;
use App\Notifications\GoogleAdminLogReviewDue;
use App\Services\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Mengingatkan Dewan Pengawas meninjau log admin Google Workspace (US-27, r2 6.8 butir 5). Dijalankan scheduler pada
 * 1 Januari, April, Juli, dan Oktober pukul 08.00 WITA, dan bisa dijalankan manual.
 */
#[Signature('log:ingatkan-tinjauan-google')]
#[Description('Mengingatkan Dewan Pengawas meninjau log admin Google Workspace')]
class RemindGoogleAdminLogReview extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AuditLogger $auditLogger): int
    {
        $overseers = User::query()->activeWithRole(RoleSlug::DewanPengawas)->get();

        Notification::send($overseers, new GoogleAdminLogReviewDue);
        $auditLogger->record(AuditAction::GoogleAdminLogReviewReminded, null, ['recipients' => $overseers->pluck('email')->all()]);

        $this->components->info("Pengingat tinjauan log admin Google dikirim ke {$overseers->count()} anggota Dewan Pengawas.");

        return self::SUCCESS;
    }
}
