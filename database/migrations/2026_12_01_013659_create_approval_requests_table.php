<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pengajuan yang menunggu persetujuan Dewan Pengawas di H-09 (US-22, UC-15, Langkah 4a): perubahan peran, reset
     * 2FA, nonaktifkan akun, buka kunci penugasan, hapus permanen, dan hapus berkas milik orang lain. Satu tabel untuk
     * semua jenis menggantikan role_change_requests di Rancangan r2 Bagian 9.2 (log deviasi). Berbagi Rahasia tetap di
     * tabel shares. Pengajuan batal bila tidak diputuskan sebelum expires_at (7 hari).
     */
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->morphs('subject');
            $table->json('payload')->nullable();
            $table->text('reason');
            $table->foreignId('requested_by')->constrained('users');
            $table->string('status', 20);
            $table->timestamp('expires_at');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();

            // Antrean H-09 dan perintah pembatalan mencari pengajuan Menunggu menurut batas waktunya.
            $table->index(['status', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
