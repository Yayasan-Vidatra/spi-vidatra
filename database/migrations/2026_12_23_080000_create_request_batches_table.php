<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Induk permintaan dokumen (US-38): satu permintaan untuk banyak unit, dengan satu tenggat dan penugasan terkait yang
     * boleh kosong. Setiap unit yang diminta mendapat satu ruang di document_requests.
     */
    public function up(): void
    {
        Schema::create('request_batches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('due_date');
            $table->foreignId('assignment_id')->nullable()->constrained();
            $table->string('status', 20)->index();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('request_batches');
    }
};
