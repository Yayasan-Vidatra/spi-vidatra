<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Berbagi folder atau berkas (F-06, UC-09, Rancangan r2 Bagian 9.2): objek, penerima (satu pengguna, satu peran,
     * atau semua PIC satu unit), hak, tanggal kedaluwarsa, dan persetujuan Dewan Pengawas untuk berbagi Rahasia ke
     * luar tim SPI (UC-10). Persetujuan disimpan sebagai status di tabel ini.
     */
    public function up(): void
    {
        Schema::create('shares', function (Blueprint $table) {
            $table->id();
            $table->morphs('shareable');
            $table->foreignId('recipient_user_id')->nullable()->constrained('users');
            $table->string('recipient_role', 30)->nullable();
            $table->foreignId('recipient_unit_id')->nullable()->constrained('units');
            $table->string('permission', 10);
            $table->boolean('allow_download')->default(false);
            $table->date('expires_on');
            $table->string('status', 20);
            $table->foreignId('shared_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            // Akses dicek di setiap permintaan dan perintah kedaluwarsa mencari share yang masih berjalan.
            $table->index(['status', 'expires_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shares');
    }
};
