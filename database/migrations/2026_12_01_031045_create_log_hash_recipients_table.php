<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Alamat surel Dewan Pengawas di luar domain yayasan yang menerima hash ujung rantai log setiap hari (F-20, US-25,
     * Rancangan r2 6.7). Diisi awal dari LOG_HASH_RECIPIENTS bila masih kosong; perubahan berikutnya hanya lewat
     * pengajuan yang disetujui Dewan Pengawas (log deviasi).
     */
    public function up(): void
    {
        Schema::create('log_hash_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('log_hash_recipients');
    }
};
