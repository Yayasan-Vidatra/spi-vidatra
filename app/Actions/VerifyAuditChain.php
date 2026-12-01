<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditChainVerifier;
use App\Services\AuditLogger;
use App\Services\SensitiveActionAlerts;
use Illuminate\Support\Facades\Log;

/**
 * Verifikasi rantai log audit dari perintah, tombol H-11, atau salinan harian (US-24). Hasilnya dicatat sebagai baris
 * log baru setelah pemeriksaan; rantai yang putus diperingatkan ke Dewan Pengawas dan tim SPI.
 */
class VerifyAuditChain
{
    public function __construct(
        private AuditChainVerifier $verifier,
        private AuditLogger $auditLogger,
        private SensitiveActionAlerts $alerts,
    ) {}

    /**
     * @return array{is_valid: bool, checked_rows: int, head_id: int|null, head_hash: string|null, broken_at_id: int|null, problem: string|null}
     */
    public function handle(?User $user = null, bool $fromServer = false): array
    {
        $result = $this->verifier->verify();

        $this->auditLogger->record(AuditAction::LogVerified, null, $result, $user);

        if (! $result['is_valid']) {
            Log::critical('Rantai log audit putus.', $result);
            $this->alerts->send(
                AuditAction::LogVerified,
                "Rantai log audit putus di baris {$result['broken_at_id']}: {$result['problem']}",
                $user,
                $user === null ? 'Sistem' : null,
                $fromServer,
            );
        }

        return $result;
    }
}
