<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Filament\Pages\ActiveSessions as ActiveSessionsPage;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use App\Services\ActiveSessions;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Daftar sesi aktif dan pencabutannya (US-04 sisa, keputusan Langkah 5): Dewan Pengawas di halaman Inertia, Super Admin
 * di H-12 panel, satu service yang sama; tercatat di log dan memicu peringatan US-23.
 */
class ActiveSessionControllerTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function sessionFor(User $user, int $minutesAgo = 1, string $ip = '10.0.0.1'): string
    {
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => $ip,
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            'payload' => '',
            'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
        ]);

        return $id;
    }

    public function test_dewan_pengawas_sees_active_sessions_per_user_without_raw_session_ids(): void
    {
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $id = $this->sessionFor($auditor);
        $this->sessionFor($this->userWithRole(RoleSlug::PicUnit), minutesAgo: 45);

        $response = $this->actingAsVerified($dewanPengawas)->get(route('sesi-aktif.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('SesiAktif/Index')
            ->has('users', 1)
            ->where('users.0.email', $auditor->email)
            ->where('users.0.sessions.0.key', hash('sha256', $id))
            ->where('users.0.sessions.0.device', 'Chrome di Windows')
            ->where('users.0.sessions.0.ip_address', '10.0.0.1'));
        $this->assertStringNotContainsString($id, $response->getContent());
    }

    public function test_dewan_pengawas_revokes_one_session_with_a_reason_and_it_is_logged_and_alerted(): void
    {
        Notification::fake();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $revoked = $this->sessionFor($auditor, ip: '10.0.0.9');
        $kept = $this->sessionFor($auditor);

        $this->actingAsVerified($dewanPengawas)
            ->post(route('sesi-aktif.cabut', $auditor), ['session_key' => hash('sha256', $revoked), 'reason' => 'Laptop hilang.'])
            ->assertRedirect(route('sesi-aktif.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => $revoked]);
        $this->assertDatabaseHas('sessions', ['id' => $kept]);
        $log = AuditLog::query()->where('action', AuditAction::SessionRevoked)->sole();
        $this->assertSame($dewanPengawas->id, $log->user_id);
        $this->assertSame($auditor->id, $log->subject_id);
        $this->assertEquals(['scope' => 'satu', 'sessions' => 1, 'ip_addresses' => ['10.0.0.9'], 'reason' => 'Laptop hilang.', 'active_role' => 'dewan-pengawas'], $log->properties);
        Notification::assertSentTo($kepalaSpi, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->action === AuditAction::SessionRevoked
            && str_contains($alert->summary, $auditor->email));
    }

    public function test_revoking_all_sessions_of_a_user_requires_a_reason(): void
    {
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->sessionFor($auditor);
        $this->sessionFor($auditor);

        $this->actingAsVerified($dewanPengawas)->post(route('sesi-aktif.cabut', $auditor), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(2, DB::table('sessions')->where('user_id', $auditor->id)->count());

        $this->actingAsVerified($dewanPengawas)->post(route('sesi-aktif.cabut', $auditor), ['reason' => 'Pindah tugas.'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $auditor->id)->count());
    }

    public function test_the_current_session_of_the_actor_is_never_revoked(): void
    {
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);
        $current = $this->sessionFor($dewanPengawas);
        $other = $this->sessionFor($dewanPengawas);
        $service = app(ActiveSessions::class);

        $this->assertSame(1, $service->revoke($dewanPengawas, $dewanPengawas, null, 'Perangkat lama.', $current));
        $this->assertDatabaseHas('sessions', ['id' => $current]);
        $this->assertDatabaseMissing('sessions', ['id' => $other]);

        $this->expectException(ValidationException::class);
        $service->revoke($dewanPengawas, $dewanPengawas, hash('sha256', $current), 'Coba.', $current);
    }

    public function test_other_roles_cannot_see_or_revoke_sessions(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $this->sessionFor($auditor);

        $this->actingAsVerified($kepalaSpi)->get(route('sesi-aktif.index'))->assertForbidden();
        $this->actingAsVerified($kepalaSpi)->post(route('sesi-aktif.cabut', $auditor), ['reason' => 'Coba.'])->assertForbidden();
        $this->assertSame(1, DB::table('sessions')->where('user_id', $auditor->id)->count());
    }

    public function test_super_admin_revokes_all_sessions_from_h12(): void
    {
        Notification::fake();
        $superAdmin = $this->userWithRole(RoleSlug::SuperAdmin);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->sessionFor($auditor);
        $this->actingAs($superAdmin);

        Livewire::test(ActiveSessionsPage::class)
            ->assertCanSeeTableRecords([$auditor])
            ->callAction(TestAction::make('cabutSemua')->table($auditor), data: ['reason' => 'Akun dicurigai.'])
            ->assertHasNoActionErrors()
            ->assertNotified('1 sesi dicabut');

        $this->assertSame(0, DB::table('sessions')->where('user_id', $auditor->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::SessionRevoked->value, 'user_id' => $superAdmin->id, 'subject_id' => $auditor->id]);
    }
}
