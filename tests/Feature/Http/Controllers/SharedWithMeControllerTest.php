<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ShareUpdated;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class SharedWithMeControllerTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    public function test_lists_running_shares_with_links_for_spi_recipients(): void
    {
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $folder = Folder::factory()->create();
        $file = File::factory()->withVersion()->create();
        Share::factory()->of($folder)->toUser($auditor)->create();
        Share::factory()->of($file)->toRole(RoleSlug::AuditorSpi)->create();
        Share::factory()->toUser($auditor)->pending()->create();

        $response = $this->actingAsVerified($auditor)->get(route('dibagikan.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dibagikan/Index')
            ->has('shares', 2)
            ->where('shares', fn ($shares): bool => collect($shares)->pluck('url')->sort()->values()->all() === collect([
                route('penugasan.show', ['assignment' => $folder->assignment_id, 'folder' => $folder->id]),
                route('berkas.show', $file),
            ])->sort()->values()->all()));
    }

    public function test_recipients_outside_the_spi_team_get_no_regular_page_links(): void
    {
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        Share::factory()->of(File::factory()->withVersion()->create())->toRole(RoleSlug::PengurusYayasan)->create();

        $response = $this->actingAsVerified($pengurus)->get(route('dibagikan.index'));

        $response->assertInertia(fn (Assert $page) => $page->has('shares', 1)->where('shares.0.url', null));
    }

    public function test_assignment_code_is_hidden_from_unit_pics_but_shown_to_pengurus(): void
    {
        $unit = Unit::factory()->create();
        $pic = User::factory()->picOf($unit)->withTwoFactor()->acceptedConfidentiality()->create();
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $file = File::factory()->withVersion()->create();
        Share::factory()->of($file)->toUnit($unit)->create();
        Share::factory()->of($file)->toUser($pengurus)->create();

        $this->actingAsVerified($pic)->get(route('dibagikan.index'))
            ->assertInertia(fn (Assert $page) => $page->has('shares', 1)->where('shares.0.assignment_code', null));
        $this->actingAsVerified($pengurus)->get(route('dibagikan.index'))
            ->assertInertia(fn (Assert $page) => $page->where('shares.0.assignment_code', $file->folder->assignment->code));
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function rolesWithoutSharedWithMe(): array
    {
        return [
            'super admin' => [RoleSlug::SuperAdmin],
            'dewan pengawas' => [RoleSlug::DewanPengawas],
            'kepala spi' => [RoleSlug::KepalaSpi],
        ];
    }

    #[DataProvider('rolesWithoutSharedWithMe')]
    public function test_roles_that_never_receive_shares_cannot_open_the_page(RoleSlug $roleSlug): void
    {
        $this->actingAsVerified($this->userWithRole($roleSlug))->get(route('dibagikan.index'))->assertForbidden();
    }

    public function test_share_notification_links_to_the_page(): void
    {
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $share = Share::factory()->toUser($pengurus)->create();
        $pengurus->notify(new ShareUpdated($share, AuditAction::ShareCreated, 'Dibagikan.'));

        $response = $this->actingAsVerified($pengurus)->get(route('notifikasi.buka', $pengurus->notifications()->sole()));

        $response->assertRedirect(route('dibagikan.index'));
    }
}
