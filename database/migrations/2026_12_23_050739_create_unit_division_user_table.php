<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pemegang bidang (US-35): satu PIC bisa memegang beberapa bidang dan satu bidang bisa dipegang beberapa PIC.
     */
    public function up(): void
    {
        Schema::create('unit_division_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_division_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['unit_division_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('unit_division_user');
    }
};
