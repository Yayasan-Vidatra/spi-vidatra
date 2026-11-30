<?php

namespace Tests\Feature\Database;

use App\Enums\RoleSlug;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migrasi users.role_id ke role_user harus menyalin peran yang sudah ada sebelum kolomnya dihapus, dan
 * rollback-nya mengembalikan satu peran per pengguna.
 */
class MoveUserRolesToRoleUserTableTest extends TestCase
{
    /*
     * Bukan RefreshDatabase: perubahan skema MySQL tidak bisa dibungkus transaksi.
     */
    use DatabaseMigrations;

    private const string Migration = 'database/migrations/2026_11_30_050624_move_user_roles_to_role_user_table.php';

    private function roleId(RoleSlug $roleSlug): int
    {
        return Role::query()->where('slug', $roleSlug)->value('id');
    }

    public function test_copies_existing_roles_before_dropping_the_column_and_rolls_back_to_one_role_per_user(): void
    {
        $this->artisan('migrate:rollback', ['--path' => self::Migration])->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('users', 'role_id'));
        $this->assertFalse(Schema::hasTable('role_user'));

        $auditorId = DB::table('users')->insertGetId(['name' => 'Auditor', 'email' => 'auditor@vidatra.sch.id', 'role_id' => $this->roleId(RoleSlug::AuditorSpi)]);
        $dewanPengawasId = DB::table('users')->insertGetId(['name' => 'DP', 'email' => 'dp@vidatra.sch.id', 'role_id' => $this->roleId(RoleSlug::DewanPengawas)]);
        $withoutRoleId = DB::table('users')->insertGetId(['name' => 'Baru', 'email' => 'baru@vidatra.sch.id', 'role_id' => null]);

        $this->artisan('migrate', ['--path' => self::Migration])->assertSuccessful();

        $this->assertFalse(Schema::hasColumn('users', 'role_id'));
        $this->assertDatabaseCount('role_user', 2);
        $this->assertDatabaseHas('role_user', ['user_id' => $auditorId, 'role_id' => $this->roleId(RoleSlug::AuditorSpi), 'is_chair' => false]);
        $this->assertDatabaseHas('role_user', ['user_id' => $dewanPengawasId, 'role_id' => $this->roleId(RoleSlug::DewanPengawas)]);
        $this->assertDatabaseMissing('role_user', ['user_id' => $withoutRoleId]);

        DB::table('role_user')->insert(['user_id' => $auditorId, 'role_id' => $this->roleId(RoleSlug::KepalaSpi), 'is_chair' => false]);

        $this->artisan('migrate:rollback', ['--path' => self::Migration])->assertSuccessful();

        $this->assertFalse(Schema::hasTable('role_user'));
        $this->assertSame(
            [
                $auditorId => min($this->roleId(RoleSlug::AuditorSpi), $this->roleId(RoleSlug::KepalaSpi)),
                $dewanPengawasId => $this->roleId(RoleSlug::DewanPengawas),
                $withoutRoleId => null,
            ],
            DB::table('users')->orderBy('id')->pluck('role_id', 'id')->all(),
        );
    }
}
