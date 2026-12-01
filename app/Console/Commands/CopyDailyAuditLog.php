<?php

namespace App\Console\Commands;

use App\Actions\VerifyAuditChain;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Notifications\AuditHeadHashReport;
use App\Services\AuditLogger;
use App\Services\GoogleDriveUploader;
use App\Services\HeadHashRecipients;
use App\Services\SensitiveActionAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Salinan log harian ke luar server (US-25, F-20, Rancangan r2 6.7): memverifikasi rantai, menulis log satu hari (WITA)
 * beserta hash ujung rantai ke berkas JSON, mengunggahnya ke Shared Drive bila dikonfigurasi, dan mengirim hash ujung
 * ke alamat Dewan Pengawas di luar domain. Daftar penerima tercantum di surel dan di log audit. Kegagalan apa pun
 * dicatat dan diperingatkan ke Dewan Pengawas dan tim SPI. Dijalankan scheduler pukul 00.15 WITA untuk hari sebelumnya.
 */
#[Signature('log:salin-harian {--tanggal= : Tanggal log (YYYY-MM-DD, WITA); bawaan kemarin}')]
#[Description('Menyalin log audit harian ke luar server dan mengirim hash ujung rantai ke Dewan Pengawas')]
class CopyDailyAuditLog extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(
        VerifyAuditChain $verifyAuditChain,
        GoogleDriveUploader $uploader,
        HeadHashRecipients $headHashRecipients,
        AuditLogger $auditLogger,
        SensitiveActionAlerts $alerts,
    ): int {
        $timezone = config('app.business_timezone');
        $date = $this->option('tanggal') ?? CarbonImmutable::now($timezone)->subDay()->toDateString();
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->startOfDay();
        $problems = [];

        $chain = $verifyAuditChain->handle(fromServer: true);

        if (! $chain['is_valid']) {
            $problems[] = "Rantai log putus di baris {$chain['broken_at_id']}.";
        }

        $rows = AuditLog::query()
            ->whereBetween('occurred_at', [$day->utc(), $day->endOfDay()->utc()])
            ->orderBy('id')
            ->get()
            ->map(fn (AuditLog $log): array => [...$log->getAttributes(), 'properties' => $log->properties, 'action' => $log->action->value, 'occurred_at' => $log->occurred_at->format('Y-m-d H:i:s')]);

        $content = json_encode([
            'date' => $date,
            'timezone' => $timezone,
            'generated_at' => now()->toIso8601String(),
            'chain' => $chain,
            'rows' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $fileName = "log-audit-{$date}.json";
        $this->storeLocally($fileName, $content);

        $upload = 'belum dikonfigurasi';

        if ($uploader->isConfigured()) {
            try {
                $upload = 'berhasil (ID '.$uploader->upload($fileName, $content).')';
            } catch (Throwable $exception) {
                $upload = 'gagal';
                $problems[] = $exception->getMessage();
            }
        }

        $recipients = $headHashRecipients->emails();
        $report = [
            'date' => $date,
            'rows' => $rows->count(),
            'file_sha256' => hash('sha256', $content),
            'head_id' => $chain['head_id'],
            'head_hash' => $chain['head_hash'],
            'chain_valid' => $chain['is_valid'],
            'upload' => $upload,
            'recipients' => $recipients,
        ];

        if ($recipients === []) {
            $problems[] = 'Belum ada alamat penerima hash ujung rantai.';
        } else {
            try {
                Notification::route('mail', $recipients)->notifyNow(new AuditHeadHashReport($report));
            } catch (Throwable $exception) {
                $problems[] = 'Surel hash ujung gagal dikirim: '.$exception->getMessage();
            }
        }

        if ($problems !== []) {
            $auditLogger->record(AuditAction::LogCopyFailed, null, [...$report, 'problems' => $problems]);
            Log::error('log:salin-harian gagal.', [...$report, 'problems' => $problems]);
            $alerts->send(AuditAction::LogCopyFailed, "Salinan log harian {$date} bermasalah: ".implode(' ', $problems), actorName: 'Sistem', fromServer: true);
            $this->components->error("Salinan log {$date} bermasalah: ".implode(' ', $problems));

            return self::FAILURE;
        }

        $auditLogger->record(AuditAction::LogCopied, null, $report);
        $this->components->info("Log {$date} disalin ({$rows->count()} baris, unggah {$upload}); hash ujung dikirim ke ".implode(', ', $recipients).'.');

        return self::SUCCESS;
    }

    /**
     * Salinan lokal disimpan untuk dicoba ulang, lalu dihapus setelah masa simpannya.
     */
    private function storeLocally(string $fileName, string $content): void
    {
        $directory = config('audit.daily_copy_directory');
        File::ensureDirectoryExists($directory, 0700);
        File::put("{$directory}/{$fileName}", $content);

        $oldest = now()->subDays(config('audit.daily_copy_retention_days'))->getTimestamp();

        foreach (File::glob("{$directory}/log-audit-*.json") as $path) {
            if (File::lastModified($path) < $oldest) {
                File::delete($path);
            }
        }
    }
}
