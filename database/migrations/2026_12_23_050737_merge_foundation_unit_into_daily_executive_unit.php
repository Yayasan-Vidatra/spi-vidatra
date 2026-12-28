<?php

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\ShareStatus;
use App\Models\Share;
use App\Models\Unit;
use App\Notifications\ShareUpdated;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

return new class extends Migration
{
    private const string MergedName = 'Pelaksana Harian (Yayasan)';

    /**
     * Run the migrations.
     *
     * Yayasan (YYS) dan Pelaksana Harian (PH) adalah satu unit (US-61, PRD r3 A-2). Semua rujukan unit YYS pindah ke PH,
     * lalu YYS dihapus. Kode penugasan, nama folder, dan log audit lama yang memuat YYS tidak diubah. Hanya berisi
     * perubahan data tanpa DDL, sehingga transaksinya utuh di MySQL.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $units = Unit::query()->whereIn('code', ['PH', 'YYS'])->lockForUpdate()->get()->keyBy('code');
            $target = $units->get('PH');
            $foundation = $units->get('YYS');

            match (true) {
                $target !== null && $foundation !== null => $this->merge($foundation, $target),
                $foundation !== null => $this->rename($foundation),
                // Nama yang sudah diganti sendiri di panel tidak ditimpa.
                $target?->name === 'Pelaksana Harian' => $this->rename($target),
                default => null,
            };
        });
    }

    /**
     * Reverse the migrations.
     *
     * Data yang sudah digabung tidak bisa dipisah lagi, karena asal setiap barisnya tidak disimpan.
     */
    public function down(): void
    {
        //
    }

    private function merge(Unit $foundation, Unit $target): void
    {
        // Dinilai sebelum PIC pindah, karena yang dibandingkan adalah penerima sebelum digabung.
        $revokedCount = $this->revokeWidenedConfidentialShares($foundation, $target);

        $moved = [
            'moved_users' => DB::table('users')->where('unit_id', $foundation->id)->update(['unit_id' => $target->id]),
            'moved_assignments' => DB::table('assignments')->where('unit_id', $foundation->id)->update(['unit_id' => $target->id]),
            'moved_document_requests' => DB::table('document_requests')->where('unit_id', $foundation->id)->update(['unit_id' => $target->id]),
            'moved_shares' => DB::table('shares')->where('recipient_unit_id', $foundation->id)->update(['recipient_unit_id' => $target->id]),
            'moved_approval_requests' => DB::table('approval_requests')
                ->where('type', ApprovalType::PerubahanPeran->value)
                // Dibandingkan sebagai teks: MySQL menolak UPDATE yang membandingkan unit_id kosong (null) dengan angka.
                ->where('payload->unit_id', (string) $foundation->id)
                ->update(['payload->unit_id' => $target->id]),
        ];

        $previousName = $target->name;
        $foundation->delete();
        $target->update(['name' => self::MergedName]);

        app(AuditLogger::class)->record(AuditAction::UnitMerged, $target, [
            'code' => $target->code,
            'merged_code' => $foundation->code,
            'merged_name' => $foundation->name,
            'from' => $previousName,
            'to' => $target->name,
            ...$moved,
            'revoked_confidential_shares' => $revokedCount,
        ]);
    }

    private function rename(Unit $unit): void
    {
        $before = $unit->only(['code', 'name']);
        $unit->update(['code' => 'PH', 'name' => self::MergedName]);

        app(AuditLogger::class)->record(AuditAction::UnitUpdated, $unit, [
            'code' => $unit->code,
            ...($before['code'] === $unit->code ? [] : ['previous_code' => $before['code']]),
            'from' => $before['name'],
            'to' => $unit->name,
        ]);
    }

    /**
     * Persetujuan Dewan Pengawas atas berbagi Rahasia berlaku untuk PIC unit saat itu. Share yang masih berjalan dan
     * penerimanya bertambah karena unit lain punya PIC aktif dicabut, dan pembaginya diminta mengajukan ulang.
     */
    private function revokeWidenedConfidentialShares(Unit $foundation, Unit $target): int
    {
        $widenedUnitIds = array_keys(array_filter([
            $foundation->id => $target->picUsers()->exists(),
            $target->id => $foundation->picUsers()->exists(),
        ]));

        return $this->confidentialSharesTo($widenedUnitIds)
            ->each(function (Share $share) use ($foundation, $target): void {
                $reason = "Unit {$foundation->name} digabung dengan {$target->name}, sehingga penerimanya bertambah di luar persetujuan Dewan Pengawas.";
                $share->end(ShareStatus::Dicabut);
                app(AuditLogger::class)->record(AuditAction::ShareRevoked, $share, [...$share->auditProperties(), 'reason' => $reason]);
                $this->notifySharer($share, $reason);
            })
            ->count();
    }

    /**
     * Berkas di Tempat Sampah ikut dinilai, karena aksesnya terbuka lagi bila berkasnya dipulihkan.
     *
     * @param  list<int>  $unitIds
     * @return Collection<int, Share>
     */
    private function confidentialSharesTo(array $unitIds): Collection
    {
        return Share::query()
            ->running()
            ->whereIn('recipient_unit_id', $unitIds)
            ->with(['recipientUnit', 'sharer'])
            ->get()
            ->each(fn (Share $share) => $share->setRelation('shareable', $share->shareable()->withoutGlobalScopes()->first()))
            ->filter(fn (Share $share): bool => $share->shareable !== null && $share->coversConfidential());
    }

    /**
     * Hanya notifikasi dalam aplikasi, ditulis langsung di transaksi ini: antrean atau server surel yang tidak siap saat
     * deploy tidak boleh menggagalkan migrasi, dan notifikasi tidak terkirim bila migrasinya batal.
     */
    private function notifySharer(Share $share, string $reason): void
    {
        if (! $share->sharer->is_active) {
            return;
        }

        $assignmentCode = $share->assignment()?->code;
        $message = 'Berbagi '.$share->shareableName().($assignmentCode === null ? '' : " di penugasan {$assignmentCode}")
            ." kepada {$share->recipientLabel()} dicabut. {$reason} Bagikan lagi bila masih diperlukan; Dewan Pengawas akan diminta menyetujuinya.";

        Notification::sendNow($share->sharer, new ShareUpdated($share, AuditAction::ShareRevoked, $message), ['database']);
    }
};
