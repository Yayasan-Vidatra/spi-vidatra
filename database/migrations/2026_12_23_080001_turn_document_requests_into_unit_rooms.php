<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * document_requests menjadi ruang satu unit di dalam induknya. Penugasan terkait dibaca dari request_batches;
     * assignment_id dan sequence_number hanya terisi di permintaan lama. Kolom baru boleh kosong karena baris lama baru
     * diisi oleh migrasi data sesudahnya.
     */
    public function up(): void
    {
        Schema::table('document_requests', function (Blueprint $table) {
            $table->foreignId('request_batch_id')->nullable()->after('id')->constrained();
            $table->unsignedBigInteger('assignment_id')->nullable()->change();
            $table->unsignedSmallInteger('sequence_number')->nullable()->change();
            $table->unique(['request_batch_id', 'unit_id']);
        });

        Schema::create('document_request_division', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_request_id')->constrained()->cascadeOnDelete();
            // Tanpa cascade: bidang yang sudah dipakai permintaan tidak bisa dihapus (US-36).
            $table->foreignId('unit_division_id')->constrained();
            $table->timestamps();
            $table->unique(['document_request_id', 'unit_division_id'], 'document_request_division_unique');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->foreignId('unit_division_id')->nullable()->after('document_request_id')->constrained();
            $table->boolean('is_requested')->default(true)->after('unit_division_id');
            // Kosong untuk unggahan bebas; MySQL membolehkan banyak NULL di unique index.
            $table->string('requested_name', 150)->nullable()->storedAs('if(`is_requested`, `name`, null)')->after('name');
            // Versi yang terakhir disalin ke "04 Bukti Unit", agar penerimaan ulang tahu ada versi yang belum disalin.
            $table->foreignId('evidence_version_id')->nullable()->after('evidence_file_id')->constrained('file_versions');
        });

        // Index baru dibuat lebih dulu agar foreign key document_request_id selalu punya index pendukung.
        Schema::table('request_items', function (Blueprint $table) {
            $table->unique(['document_request_id', 'unit_division_id', 'requested_name'], 'request_items_division_requested_name_unique');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->dropUnique('request_items_request_name_unique');
        });

        Schema::table('folders', function (Blueprint $table) {
            $table->foreignId('document_request_id')->nullable()->after('assignment_id')->constrained();
            $table->foreignId('unit_division_id')->nullable()->after('document_request_id')->constrained();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_division_id');
            $table->dropConstrainedForeignId('document_request_id');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->unique(['document_request_id', 'name'], 'request_items_request_name_unique');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->dropUnique('request_items_division_requested_name_unique');
            $table->dropConstrainedForeignId('evidence_version_id');
            $table->dropConstrainedForeignId('unit_division_id');
            $table->dropColumn(['requested_name', 'is_requested']);
        });

        Schema::dropIfExists('document_request_division');

        Schema::table('document_requests', function (Blueprint $table) {
            $table->dropForeign(['request_batch_id']);
            $table->dropUnique(['request_batch_id', 'unit_id']);
            $table->dropColumn('request_batch_id');
        });
    }
};
