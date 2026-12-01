<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\ApprovalRequest;
use App\Models\LogHashRecipient;
use App\Models\User;
use App\Notifications\LogHashRecipientsChangeNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Daftar alamat Dewan Pengawas di luar domain yayasan yang menerima hash ujung rantai log harian (F-20, US-25).
 * Disimpan di basis data; LOG_HASH_RECIPIENTS hanya isi awal saat tabel masih kosong. Perubahan hanya lewat pengajuan
 * yang disetujui Dewan Pengawas, dan alamat lama maupun baru diberi tahu saat diajukan dan saat berlaku.
 */
class HeadHashRecipients
{
    public const int MaxRecipients = 5;

    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @return list<string>
     */
    public function emails(): array
    {
        if (! LogHashRecipient::query()->exists()) {
            foreach (self::parse((string) config('audit.initial_head_hash_recipients')) as $email) {
                LogHashRecipient::query()->firstOrCreate(['email' => $email]);
            }
        }

        return LogHashRecipient::query()->orderBy('email')->pluck('email')->all();
    }

    /**
     * Alamat dipisah koma, titik koma, spasi, atau baris baru; huruf kecil dan tanpa duplikat.
     *
     * @return list<string>
     */
    public static function parse(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $email): string => Str::lower(trim($email)),
            preg_split('/[\s,;]+/', $value) ?: [],
        ))));
    }

    /**
     * Alasan daftar baru ditolak: kosong, terlalu banyak, alamat tidak valid, alamat di dalam domain yayasan (F-20
     * mensyaratkan surel di luar domain), atau sama dengan daftar sekarang.
     *
     * @param  list<string>  $emails
     */
    public function refusal(array $emails): ?string
    {
        $domain = config('services.google.allowed_domain');

        return match (true) {
            $emails === [] => 'Isi minimal satu alamat surel.',
            count($emails) > self::MaxRecipients => 'Paling banyak '.self::MaxRecipients.' alamat.',
            collect($emails)->contains(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) === false) => 'Ada alamat surel yang tidak valid.',
            collect($emails)->contains(fn (string $email): bool => Str::endsWith($email, '@'.$domain)) => "Alamat penerima harus di luar domain {$domain}, agar tidak bisa diubah admin Google Workspace.",
            $emails === $this->emails() => 'Daftar penerima tidak berubah.',
            default => null,
        };
    }

    /**
     * @param  list<string>  $emails
     */
    public function replace(array $emails, User $approver, ApprovalRequest $approvalRequest): void
    {
        DB::transaction(function () use ($emails, $approver, $approvalRequest): void {
            $previous = $this->emails();
            LogHashRecipient::query()->delete();

            foreach ($emails as $email) {
                LogHashRecipient::query()->create(['email' => $email]);
            }

            $this->auditLogger->record(AuditAction::LogHashRecipientsChanged, $approvalRequest, ['from' => $previous, 'to' => $emails], $approver);
        });
    }

    /**
     * Memberi tahu alamat lama dan alamat baru, lewat antrean.
     *
     * @param  list<string>  $previous
     * @param  list<string>  $proposed
     */
    public function notifyChange(string $stage, array $previous, array $proposed, User $actor, string $reason): void
    {
        Notification::route('mail', array_values(array_unique([...$previous, ...$proposed])))
            ->notify(new LogHashRecipientsChangeNotice($stage, $previous, $proposed, $actor->name, $reason));
    }
}
