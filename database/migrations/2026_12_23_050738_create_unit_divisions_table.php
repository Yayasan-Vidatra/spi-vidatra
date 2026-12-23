<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Bidang per unit (US-35, US-36). is_head menandai bidang kepala unit, yang pemegangnya mewakili semua bidang unitnya
     * (US-37). Bidang nonaktif tetap menyimpan pemegangnya.
     */
    public function up(): void
    {
        Schema::create('unit_divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_head')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Kolasi MySQL tidak membedakan huruf besar dan kecil, jadi "sarpras" dan "Sarpras" dianggap sama.
            $table->unique(['unit_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('unit_divisions');
    }
};
