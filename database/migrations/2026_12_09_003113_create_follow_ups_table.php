<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tenggat tindak lanjut Piagam (F-21, r2 Bagian 3 dan 10.3, keputusan Langkah 5): Kepala SPI mencatat tanggal
     * penyampaian rancangan LHA, LHA final, atau temuan berisiko tinggi; due_on dihitung aplikasi dan disimpan agar
     * eskalasi tidak bergeser bila daftar libur diubah kemudian, kecuali tanggalnya diubah dengan alasan.
     */
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained();
            $table->string('type', 30);
            $table->string('title')->nullable();
            $table->date('delivered_on');
            $table->date('due_on');
            $table->date('completed_on')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['completed_on', 'due_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
    }
};
