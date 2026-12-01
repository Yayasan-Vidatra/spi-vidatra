<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Baris awal rantai log (US-24, Langkah 4b). AuditLogger mengunci baris terakhir sebelum menulis; tanpa baris sama
     * sekali tidak ada yang dikunci, sehingga dua penulisan pertama yang bersamaan bisa sama-sama tanpa previous_hash.
     * Dengan baris genesis, hanya baris pertama yang boleh tanpa previous_hash. Tabel yang sudah berisi tidak diubah.
     */
    public function up(): void
    {
        if (AuditLog::query()->exists()) {
            return;
        }

        $genesis = (new AuditLog)->forceFill([
            'occurred_at' => now()->startOfSecond(),
            'user_id' => null,
            'action' => AuditAction::LogGenesis,
            'subject_type' => null,
            'subject_id' => null,
            'ip_address' => null,
            'user_agent' => null,
            'properties' => ['note' => 'Awal rantai log audit.'],
            'previous_hash' => null,
        ]);

        $genesis->forceFill(['hash' => $genesis->calculateHash()])->save();
    }

    /**
     * Reverse the migrations.
     *
     * Log audit hanya bisa ditambah, jadi baris genesis tidak dihapus.
     */
    public function down(): void
    {
        //
    }
};
