<?php

namespace App\Console\Commands;

use App\Actions\VerifyAuditChain;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Memeriksa rantai hash log audit dari server (US-24). Gagal (kode keluar 1) bila rantai putus, sehingga bisa dipakai
 * pemantauan.
 */
#[Signature('log:verifikasi')]
#[Description('Memeriksa rantai hash log audit')]
class VerifyAuditLog extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VerifyAuditChain $verifyAuditChain): int
    {
        $result = $verifyAuditChain->handle(fromServer: true);

        if (! $result['is_valid']) {
            $this->components->error("Rantai log audit putus di baris {$result['broken_at_id']}: {$result['problem']} ({$result['checked_rows']} baris sebelumnya utuh).");

            return self::FAILURE;
        }

        $this->components->info("Rantai log audit utuh: {$result['checked_rows']} baris, hash ujung {$result['head_hash']} (baris {$result['head_id']}).");

        return self::SUCCESS;
    }
}
