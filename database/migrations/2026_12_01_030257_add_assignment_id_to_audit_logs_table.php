<?php

use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penugasan tempat objek log berada (US-26, Langkah 4b), untuk menyaring H-11 per peran. Kolom ini turunan dari
     * subjek dan tidak ikut di-hash: mengubahnya hanya memengaruhi penyaringan, bukan isi log yang diverifikasi. Baris
     * lama diisi mundur lewat DB::table karena model AuditLog menolak perubahan.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('assignment_id')->nullable()->after('subject_id')->index();
        });

        AuditLog::query()
            ->whereNotNull('subject_type')
            ->with('subject')
            ->chunkById(500, function ($logs): void {
                foreach ($logs as $log) {
                    $assignmentId = AuditLog::assignmentIdFor($log->subject)
                        ?? AuditLog::assignmentIdOfFolder($log->properties['folder_id'] ?? null);

                    if ($assignmentId !== null) {
                        DB::table('audit_logs')->where('id', $log->id)->update(['assignment_id' => $assignmentId]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['assignment_id']);
            $table->dropColumn('assignment_id');
        });
    }
};
