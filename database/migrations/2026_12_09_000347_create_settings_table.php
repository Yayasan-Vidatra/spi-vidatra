<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pengaturan H-13 yang tidak punya tabel sendiri (US-29), misalnya jenis berkas dan batas ukuran unggahan. Baris
     * yang belum ada memakai nilai bawaan dari config; perubahan hanya lewat pengajuan yang disetujui Dewan Pengawas.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->json('value');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
