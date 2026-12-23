<?php

use App\Models\Unit;
use App\Models\User;
use App\Services\DivisionHolders;
use Database\Seeders\UnitDivisionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Bidang bawaan untuk unit yang sudah ada. PIC yang sudah ada memegang bidang kepala unit di unitnya, apa pun nilai
     * konfigurasinya, supaya aksesnya tetap seperti sebelumnya (US-37). Di instalasi baru belum ada unit, jadi bidangnya
     * dibuat UnitDivisionSeeder.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            app(UnitDivisionSeeder::class)->run();

            Unit::query()
                ->with(['headDivision', 'picUsers' => fn ($query) => $query->whereDoesntHave('divisions')])
                ->get()
                ->each(fn (Unit $unit) => $unit->picUsers->each(
                    fn (User $user) => app(DivisionHolders::class)->add($unit->headDivision, $user, isAutomatic: true),
                ));
        });
    }

    /**
     * Reverse the migrations.
     *
     * Isinya ikut terhapus bersama tabelnya.
     */
    public function down(): void
    {
        //
    }
};
