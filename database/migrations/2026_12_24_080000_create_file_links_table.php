<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tautan bukti (US-51 sampai US-53): folder penugasan menunjuk ke satu versi dokumen unit tanpa menyalin berkasnya. Foreign
     * key tanpa cascade, sehingga berkas dan versi yang ditautkan juga tidak bisa dihapus permanen di tingkat basis data.
     */
    public function up(): void
    {
        Schema::create('file_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->constrained();
            $table->foreignId('file_id')->constrained();
            $table->foreignId('file_version_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['folder_id', 'file_version_id']);
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->renameColumn('evidence_copy_pending_since', 'evidence_link_pending_since');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->renameColumn('evidence_link_pending_since', 'evidence_copy_pending_since');
        });

        Schema::dropIfExists('file_links');
    }
};
