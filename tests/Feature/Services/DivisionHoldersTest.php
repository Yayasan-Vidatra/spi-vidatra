<?php

namespace Tests\Feature\Services;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;
use App\Notifications\PicWithoutDivision;
use App\Services\AccountChanges;
use App\Services\DivisionHolders;
use App\Services\NotificationLinks;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Bidang mengikuti perubahan peran dan unit akun (US-35), dengan dan tanpa config('peran.kepala_spi_atur_bidang').
 */
class DivisionHoldersTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->sole();
    }

    private function division(string $unitCode, string $name): UnitDivision
    {
        return $this->unit($unitCode)->divisions()->where('name', $name)->sole();
    }

    private function changeRole(User $user, RoleSlug $roleSlug, ?string $unitCode = null): void
    {
        app(AccountChanges::class)->changeRoles($user, [$roleSlug], false, $unitCode === null ? null : $this->unit($unitCode)->id);
    }

    /**
     * @return list<string>
     */
    private function heldBy(User $user): array
    {
        return $user->divisions()->with('unit')->get()->map(fn (UnitDivision $division): string => "{$division->unit->code}:{$division->name}")->all();
    }

    public function test_new_pic_holds_the_head_division_while_the_feature_is_off(): void
    {
        Notification::fake();
        User::factory()->withRole(RoleSlug::KepalaSpi)->create();
        $user = User::factory()->create();

        $this->changeRole($user, RoleSlug::PicUnit, 'SMA');

        $this->assertSame(['SMA:Kepala Sekolah'], $this->heldBy($user));
        $this->assertTrue($user->fresh()->isUnitHead());
        $this->assertTrue(AuditLog::query()->where('action', AuditAction::DivisionHolderAdded)->sole()->properties['automatic']);
        Notification::assertNothingSent();
    }

    public function test_new_pic_gets_no_division_and_active_kepala_spi_is_notified_while_the_feature_is_on(): void
    {
        config(['peran.kepala_spi_atur_bidang' => true]);
        Notification::fake();
        $kepalaSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->create();
        $inactive = User::factory()->withRole(RoleSlug::KepalaSpi)->inactive()->create();
        $user = User::factory()->create(['name' => 'Rina']);

        $this->changeRole($user, RoleSlug::PicUnit, 'SMA');

        $this->assertSame([], $this->heldBy($user));
        $this->assertFalse($user->fresh()->isUnitHead());
        Notification::assertSentTo($kepalaSpi, PicWithoutDivision::class, fn (PicWithoutDivision $notification): bool => str_contains($notification->toArray($kepalaSpi)['message'], 'menjadi PIC SMA YPVDP dan belum punya bidang'));
        Notification::assertNotSentTo($inactive, PicWithoutDivision::class);
    }

    public function test_notification_links_to_the_page_only_while_it_can_be_opened(): void
    {
        config(['peran.kepala_spi_atur_bidang' => true]);
        $kepalaSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->create();
        $kepalaSpi->notifyNow(new PicWithoutDivision(User::factory()->picOf($this->unit('SD'))->create()), ['database']);
        $notification = $kepalaSpi->notifications()->sole();
        $links = app(NotificationLinks::class);

        $this->assertSame([$notification->id => route('bidang-pic.index')], $links->targets($kepalaSpi, collect([$notification])));

        config(['peran.kepala_spi_atur_bidang' => false]);

        $this->assertSame([], $links->targets($kepalaSpi, collect([$notification])));
    }

    public function test_pic_who_moves_to_another_unit_loses_the_divisions_of_the_old_unit(): void
    {
        $pic = User::factory()->picOf($this->unit('SMP'))->create();
        app(DivisionHolders::class)->add($this->division('SMP', 'Sarpras'), $pic);
        app(DivisionHolders::class)->add($this->division('SMP', 'Bendahara'), $pic);

        $this->changeRole($pic, RoleSlug::PicUnit, 'SD');

        $this->assertSame(['SD:Kepala Sekolah'], $this->heldBy($pic));
        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::DivisionHolderRemoved)->count());
    }

    public function test_pic_who_stays_in_the_unit_keeps_the_chosen_divisions(): void
    {
        $pic = User::factory()->picOf($this->unit('SMP'))->create();
        app(DivisionHolders::class)->add($this->division('SMP', 'Sarpras'), $pic);

        $this->changeRole($pic, RoleSlug::PicUnit, 'SMP');

        $this->assertSame(['SMP:Sarpras'], $this->heldBy($pic));
    }

    public function test_account_that_is_no_longer_a_pic_or_is_deactivated_loses_every_division(): void
    {
        $formerPic = User::factory()->picOf($this->unit('SMP'))->create();
        $deactivated = User::factory()->picOf($this->unit('SMP'))->create();
        app(DivisionHolders::class)->add($this->division('SMP', 'Sarpras'), $formerPic);
        app(DivisionHolders::class)->add($this->division('SMP', 'Sarpras'), $deactivated);

        $this->changeRole($formerPic, RoleSlug::AuditorSpi);
        app(AccountChanges::class)->deactivate($deactivated);

        $this->assertDatabaseEmpty('unit_division_user');
        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::DivisionHolderRemoved)->count());
    }

    public function test_adding_a_holder_twice_is_logged_once(): void
    {
        $pic = User::factory()->picOf($this->unit('SMP'))->create();
        $division = $this->division('SMP', 'Sarpras');

        app(DivisionHolders::class)->add($division, $pic);
        app(DivisionHolders::class)->add($division, $pic);

        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::DivisionHolderAdded)->count());
    }
}
