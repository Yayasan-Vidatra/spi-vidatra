<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Dokumen yang dibuka lagi setelah tenggat lewat punya tenggat perbaikan sendiri beserta penanda pengingatnya (US-45).
     * Eskalasi boleh terjadi lagi untuk objek yang sama sebagai baris baru, sehingga riwayat eskalasi sebelumnya tetap ada.
     */
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->date('correction_due_date')->nullable()->after('reviewed_at');
            $table->timestamp('correction_due_date_set_at')->nullable()->after('correction_due_date');
            $table->timestamp('correction_due_soon_reminded_at')->nullable()->after('correction_due_date_set_at');
            $table->timestamp('correction_due_today_reminded_at')->nullable()->after('correction_due_soon_reminded_at');
        });

        Schema::table('escalations', function (Blueprint $table) {
            $table->unsignedSmallInteger('occurrence')->default(1)->after('subject_id');
            $table->unique(['type', 'subject_type', 'subject_id', 'occurrence'], 'escalations_subject_occurrence_unique');
            $table->dropUnique(['type', 'subject_type', 'subject_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('escalations', function (Blueprint $table) {
            $table->unique(['type', 'subject_type', 'subject_id']);
            $table->dropUnique('escalations_subject_occurrence_unique');
            $table->dropColumn('occurrence');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->dropColumn(['correction_due_date', 'correction_due_date_set_at', 'correction_due_soon_reminded_at', 'correction_due_today_reminded_at']);
        });
    }
};
