<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Satu pengguna dapat memegang lebih dari satu peran (Rancangan r2 Bagian 2 dan 9.2), misalnya Auditor
     * Internal sebagai Kepala SPI dan Auditor SPI. `is_chair` menandai Ketua Dewan Pengawas. Peran yang ada
     * disalin dulu sebelum kolom users.role_id dihapus.
     */
    public function up(): void
    {
        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained();
            $table->boolean('is_chair')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'role_id']);
        });

        DB::table('role_user')->insertUsing(
            ['user_id', 'role_id', 'created_at', 'updated_at'],
            DB::table('users')->whereNotNull('role_id')->select('id', 'role_id', DB::raw('now()'), DB::raw('now()')),
        );

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * users.role_id hanya memuat satu peran: pengguna dengan beberapa peran menyimpan peran dengan id terkecil,
     * dan penanda Ketua hilang.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('google_id')->constrained();
        });

        DB::table('users')->update([
            'role_id' => DB::raw('(select min(role_user.role_id) from role_user where role_user.user_id = users.id)'),
        ]);

        Schema::dropIfExists('role_user');
    }
};
