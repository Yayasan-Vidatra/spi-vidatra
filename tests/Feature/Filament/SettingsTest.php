<?php

namespace Tests\Feature\Filament;

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\HolidayType;
use App\Enums\RoleSlug;
use App\Enums\SettingType;
use App\Filament\Pages\Settings\ConfidentialityStatementSetting;
use App\Filament\Pages\Settings\FolderTemplateSetting;
use App\Filament\Pages\Settings\Officials;
use App\Filament\Pages\Settings\UploadSetting;
use App\Filament\Resources\Holidays\Pages\ManageHolidays;
use App\Filament\Resources\Units\Pages\ManageUnits;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\ConfidentialityStatement;
use App\Models\Folder;
use App\Models\FolderTemplate;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use App\Services\SettingChanges;
use App\Services\UploadRules;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * H-13 Pengaturan (US-29, keputusan Langkah 5): unit dan hari libur langsung oleh Super Admin; teks kerahasiaan, jenis
 * dan ukuran berkas, serta templat subfolder lewat pengajuan ubah_pengaturan yang disetujui Dewan Pengawas.
 */
class SettingsTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->userWithRole(RoleSlug::SuperAdmin);
        $this->actingAs($this->superAdmin);
    }

    private function approve(ApprovalRequest $approvalRequest): void
    {
        $chair = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->withTwoFactor()->acceptedConfidentiality()->create();

        $this->actingAsVerified($chair)->post(route('persetujuan.pengajuan.store', $approvalRequest), [
            'decision' => 'setujui',
            'code' => (new Google2FA)->getCurrentOtp($chair->two_factor_secret),
        ])->assertSessionHasNoErrors();
    }

    public function test_super_admin_adds_and_renames_a_unit_directly_and_it_is_logged(): void
    {
        Livewire::test(ManageUnits::class)
            ->callAction('create', data: ['code' => 'TK', 'name' => 'TK YPVDP'])
            ->assertHasNoActionErrors();
        $unit = Unit::query()->where('code', 'TK')->sole();

        Livewire::test(ManageUnits::class)
            ->callAction(TestAction::make('edit')->table($unit), data: ['name' => 'TK Vidatra'])
            ->assertHasNoActionErrors();

        $this->assertSame('TK Vidatra', $unit->fresh()->name);
        $this->assertSame(['Kepala Unit'], $unit->divisions()->where('is_head', true)->pluck('name')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::UnitCreated->value, 'subject_type' => 'unit', 'subject_id' => $unit->id]);
        $this->assertEquals(['code' => 'TK', 'from' => 'TK YPVDP', 'to' => 'TK Vidatra', 'active_role' => 'super-admin'], AuditLog::query()->where('action', AuditAction::UnitUpdated)->sole()->properties);
    }

    public function test_a_unit_in_use_cannot_be_deleted_but_an_unused_one_can(): void
    {
        $used = Assignment::factory()->create()->unit;
        $unused = Unit::factory()->create();

        Livewire::test(ManageUnits::class)
            ->assertActionHidden(TestAction::make('delete')->table($used))
            ->callAction(TestAction::make('delete')->table($unused));

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::UnitDeleted->value, 'subject_id' => $unused->id]);
    }

    public function test_holiday_change_is_logged_and_alerts_dewan_pengawas_and_spi(): void
    {
        Notification::fake();
        $kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);

        Livewire::test(ManageHolidays::class)
            ->callAction('create', data: ['date' => '2027-08-18', 'description' => 'Cuti bersama HUT RI', 'type' => HolidayType::CutiBersama->value])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('holidays', ['date' => '2027-08-18', 'type' => HolidayType::CutiBersama->value]);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::HolidayCreated->value, 'subject_type' => 'hari-libur']);
        Notification::assertSentTo($kepalaSpi, SensitiveActionAlert::class, fn (SensitiveActionAlert $alert): bool => $alert->action === AuditAction::HolidayCreated
            && str_contains($alert->summary, '18-08-2027'));
    }

    public function test_new_confidentiality_text_applies_after_approval_and_logged_in_users_must_accept_it_again(): void
    {
        Notification::fake();
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);

        Livewire::test(ConfidentialityStatementSetting::class)
            ->callAction('ajukanPerubahan', data: ['body' => 'Teks kerahasiaan versi baru.', 'reason' => 'Disusun SPI.'])
            ->assertHasNoActionErrors()
            ->assertNotified('Pengajuan dikirim ke Dewan Pengawas');

        $approvalRequest = ApprovalRequest::query()->sole();
        $this->assertSame(ApprovalType::UbahPengaturan, $approvalRequest->type);
        $this->assertEquals(['setting' => 'kerahasiaan', 'body' => 'Teks kerahasiaan versi baru.'], $approvalRequest->payload);
        $this->assertTrue($auditor->hasAcceptedConfidentialityStatement());
        Notification::assertSentTo($auditor, SensitiveActionAlert::class);

        $this->approve($approvalRequest);

        $this->assertSame('Teks kerahasiaan versi baru.', ConfidentialityStatement::current()->body);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::SettingChanged->value, 'subject_type' => 'pengajuan', 'subject_id' => $approvalRequest->id]);
        $this->actingAsVerified($auditor)->get(route('dasbor'))->assertRedirect(route('kerahasiaan.show'));
        $this->actingAsVerified($auditor)->get(route('kerahasiaan.show'))
            ->assertInertia(fn (Assert $page) => $page->where('statement.body', 'Teks kerahasiaan versi baru.')->where('isNewVersion', true));
    }

    public function test_unchanged_confidentiality_text_is_refused_on_the_field(): void
    {
        Livewire::test(ConfidentialityStatementSetting::class)
            ->callAction('ajukanPerubahan', data: ['body' => ConfidentialityStatement::current()->body, 'reason' => 'Tidak berubah.'])
            ->assertHasFormErrors(['body' => 'Teks pernyataan tidak berubah.'])
            ->assertActionMounted('ajukanPerubahan');

        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_upload_rules_change_after_approval_and_stay_within_the_server_ceiling(): void
    {
        Livewire::test(UploadSetting::class)
            ->callAction('ajukanPerubahan', data: ['max_size_mb' => 51, 'allowed_extensions' => ['pdf'], 'reason' => 'Berkas besar.'])
            ->assertHasFormErrors(['max_size_mb']);

        Livewire::test(UploadSetting::class)
            ->callAction('ajukanPerubahan', data: ['max_size_mb' => 20, 'allowed_extensions' => ['png', 'pdf'], 'reason' => 'Hanya PDF dan gambar.'])
            ->assertHasNoActionErrors();

        $this->assertSame(config('berkas.max_size_mb'), app(UploadRules::class)->maxSizeMb());

        $this->approve(ApprovalRequest::query()->sole());

        $this->assertSame(20, app(UploadRules::class)->maxSizeMb());
        $this->assertSame(['pdf', 'png'], app(UploadRules::class)->allowedExtensions());
    }

    public function test_different_settings_may_wait_together_but_not_two_of_the_same(): void
    {
        Livewire::test(UploadSetting::class)
            ->callAction('ajukanPerubahan', data: ['max_size_mb' => 20, 'allowed_extensions' => ['pdf'], 'reason' => 'Satu.'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('ajukanPerubahan');
        Livewire::test(ConfidentialityStatementSetting::class)
            ->callAction('ajukanPerubahan', data: ['body' => 'Teks baru.', 'reason' => 'Dua.'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseCount('approval_requests', 2);
    }

    public function test_marked_and_used_templates_cannot_be_removed(): void
    {
        $templates = collect(app(SettingChanges::class)->current(SettingType::Templat));
        $requestsTemplate = FolderTemplate::query()->whereNotNull('purpose')->orderBy('sort_order')->first();

        Livewire::test(FolderTemplateSetting::class)
            ->callAction('ajukanPerubahan', data: [
                'templates' => $templates->reject(fn (array $template): bool => $template['id'] === $requestsTemplate->id)->values()->all(),
                'reason' => 'Ringkas.',
            ])
            ->assertHasFormErrors(['templates' => "Templat \"{$requestsTemplate->name}\" dipakai aplikasi dan tidak bisa dihapus."]);

        $usedTemplate = Folder::factory()->standard()->create()->template;

        Livewire::test(FolderTemplateSetting::class)
            ->callAction('ajukanPerubahan', data: [
                'templates' => $templates->reject(fn (array $template): bool => $template['id'] === $usedTemplate->id)->values()->all(),
                'reason' => 'Ringkas.',
            ])
            ->assertHasFormErrors(['templates']);

        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_approved_templates_are_renamed_added_and_reordered_without_touching_the_markers(): void
    {
        $templates = app(SettingChanges::class)->current(SettingType::Templat);
        $first = array_shift($templates);
        $templates[] = ['id' => null, 'name' => '08 Arsip', 'description' => null, 'default_classification' => 'rahasia'];
        $templates[] = [...$first, 'name' => '01 Perencanaan Audit'];
        $markedBefore = FolderTemplate::query()->whereNotNull('purpose')->pluck('purpose', 'id')->all();

        Livewire::test(FolderTemplateSetting::class)
            ->callAction('ajukanPerubahan', data: ['templates' => $templates, 'reason' => 'Templat final SPI.'])
            ->assertHasNoActionErrors();
        $this->approve(ApprovalRequest::query()->sole());

        $ordered = FolderTemplate::query()->orderBy('sort_order')->get();
        $this->assertSame('08 Arsip', $ordered[count($ordered) - 2]->name);
        $this->assertSame('01 Perencanaan Audit', $ordered->last()->name);
        $this->assertSame($first['id'], $ordered->last()->id);
        $this->assertSame($markedBefore, FolderTemplate::query()->whereNotNull('purpose')->pluck('purpose', 'id')->all());
    }

    public function test_h09_shows_the_full_proposed_text_to_dewan_pengawas(): void
    {
        Livewire::test(ConfidentialityStatementSetting::class)
            ->callAction('ajukanPerubahan', data: ['body' => 'Teks baru yang panjang.', 'reason' => 'Disusun SPI.']);

        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('persetujuan.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('requests.0.summary', 'Ubah pengaturan: teks pernyataan kerahasiaan')
                ->where('requests.0.details', "Teks baru:\nTeks baru yang panjang."));
    }

    public function test_officials_page_lists_role_holders_read_only(): void
    {
        $chair = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->create(['name' => 'Ketua Pengawas']);

        Livewire::test(Officials::class)->assertSee('Ketua Pengawas')->assertSee('Ketua');
        $this->assertTrue($chair->isOversightChair());
    }

    public function test_settings_pages_are_for_super_admin_only(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))
            ->get(UploadSetting::getUrl())
            ->assertForbidden();
    }
}
