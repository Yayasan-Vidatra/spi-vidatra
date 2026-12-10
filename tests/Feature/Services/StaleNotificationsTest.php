<?php

namespace Tests\Feature\Services;

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\GoogleAdminLogReviewDue;
use App\Notifications\SensitiveActionAlert;
use App\Notifications\ShareUpdated;
use App\Services\AccountChanges;
use App\Services\StaleNotifications;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use ReflectionClass;
use Tests\Concerns\AssertsAuditLog;
use Tests\TestCase;

/**
 * Notifikasi dari peran lama (keputusan Langkah 6a): dihapus saat peran berubah, berdasarkan peta jenis → peran.
 */
class StaleNotificationsTest extends TestCase
{
    use AssertsAuditLog;
    use LazilyRefreshDatabase;

    /**
     * @param  array<string, mixed>  $data
     */
    private function notify(User $user, string $type, array $data = []): DatabaseNotification
    {
        return $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => $type, 'data' => ['message' => 'Isi rahasia', ...$data]]);
    }

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->sole();
    }

    public function test_every_notification_class_is_mapped_and_only_stored_ones_have_roles(): void
    {
        $classes = collect(glob(app_path('Notifications/*.php')))
            ->map(fn (string $path): string => 'App\\Notifications\\'.basename($path, '.php'))
            ->sort()
            ->values()
            ->all();

        $mapped = array_keys(StaleNotifications::EligibleRoles);
        sort($mapped);
        $this->assertSame($classes, $mapped, 'Setiap kelas notifikasi wajib dipetakan di StaleNotifications::EligibleRoles.');

        foreach (StaleNotifications::EligibleRoles as $class => $roles) {
            $isStored = in_array('database', (new ReflectionClass($class))->newInstanceWithoutConstructor()->via(new User), true);
            $this->assertSame($isStored, $roles !== null, "{$class}: hanya notifikasi tersimpan yang punya daftar peran.");
        }
    }

    public function test_a_former_overseer_who_is_now_pic_keeps_only_what_a_pic_may_receive(): void
    {
        $user = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $this->notify($user, SensitiveActionAlert::class);
        $this->notify($user, GoogleAdminLogReviewDue::class);
        $this->notify($user, ApprovalRequestUpdated::class, ['approval_request_id' => ApprovalRequest::factory()->ofType(ApprovalType::BukaKunciPenugasan)->create()->id]);
        $this->notify($user, ShareUpdated::class, ['share_id' => Share::factory()->pending()->create()->id]);
        $sharedWithUnit = $this->notify($user, ShareUpdated::class, ['share_id' => Share::factory()->toUnit($this->unit('SMP'))->create()->id]);

        app(AccountChanges::class)->changeRoles($user, [RoleSlug::PicUnit], false, $this->unit('SMP')->id);

        $this->assertSame([$sharedWithUnit->id], $user->notifications()->pluck('id')->all());
        $this->assertSame(4, $this->assertAuditLogged(AuditAction::AccountRolesChanged, $user)->properties['removed_notifications']);
    }

    public function test_approval_notifications_follow_the_type_of_request(): void
    {
        $user = User::factory()->withRole(RoleSlug::SuperAdmin)->create();
        User::factory()->withRole(RoleSlug::SuperAdmin)->create();
        $this->notify($user, ApprovalRequestUpdated::class, ['approval_request_id' => ApprovalRequest::factory()->ofType(ApprovalType::PerubahanPeran)->create()->id]);
        $fileDeletion = $this->notify($user, ApprovalRequestUpdated::class, ['approval_request_id' => ApprovalRequest::factory()->ofType(ApprovalType::HapusBerkas)->create()->id]);

        app(AccountChanges::class)->changeRoles($user, [RoleSlug::AuditorSpi], false, null);

        $this->assertSame([$fileDeletion->id], $user->notifications()->pluck('id')->all());
    }

    public function test_deactivation_removes_every_notification_and_counts_them_in_the_log(): void
    {
        $user = User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $this->notify($user, SensitiveActionAlert::class);
        $this->notify($user, SensitiveActionAlert::class);

        app(AccountChanges::class)->deactivate($user);

        $this->assertSame(0, $user->notifications()->count());
        $this->assertSame(2, $this->assertAuditLogged(AuditAction::AccountDeactivated, $user)->properties['removed_notifications']);
    }

    public function test_unknown_notification_types_are_treated_as_stale(): void
    {
        $user = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $this->notify($user, 'App\\Notifications\\SudahDihapus');

        $this->assertSame(1, app(StaleNotifications::class)->remove($user));
    }

    public function test_cleanup_command_previews_without_deleting_or_showing_content_then_removes_and_logs_the_counts(): void
    {
        $pic = User::factory()->picOf($this->unit('SD'))->create(['email' => 'pic@vidatra.sch.id']);
        $this->notify($pic, SensitiveActionAlert::class);
        $overseer = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $this->notify($overseer, SensitiveActionAlert::class);

        $this->artisan('notifikasi:bersihkan-peran-lama', ['--dry-run' => true])
            ->expectsTable(['Surel', 'Jenis', 'Jumlah'], [['pic@vidatra.sch.id', 'SensitiveActionAlert', 1]])
            ->doesntExpectOutputToContain('Isi rahasia')
            ->expectsOutputToContain('1 notifikasi dari 1 akun akan dihapus')
            ->assertSuccessful();
        $this->assertSame(1, $pic->notifications()->count());
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::StaleNotificationsRemoved)->count());

        $this->artisan('notifikasi:bersihkan-peran-lama')->expectsOutputToContain('1 notifikasi dari 1 akun dihapus')->assertSuccessful();

        $this->assertSame(0, $pic->notifications()->count());
        $this->assertSame(1, $overseer->notifications()->count());
        $log = AuditLog::query()->where('action', AuditAction::StaleNotificationsRemoved)->sole();
        $this->assertSame(1, $log->properties['removed_notifications']);
        $this->assertEquals([$pic->id => 1], $log->properties['per_user']);

        $this->artisan('notifikasi:bersihkan-peran-lama')->expectsOutputToContain('Tidak ada notifikasi peran lama.')->assertSuccessful();
    }
}
