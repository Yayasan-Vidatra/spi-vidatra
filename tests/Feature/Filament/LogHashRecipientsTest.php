<?php

namespace Tests\Feature\Filament;

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Filament\Pages\LogHashRecipients;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\LogHashRecipient;
use App\Models\User;
use App\Notifications\LogHashRecipientsChangeNotice;
use App\Notifications\SensitiveActionAlert;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Perubahan penerima hash ujung rantai log lewat pengajuan (US-25, F-20, log deviasi).
 */
class LogHashRecipientsTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->userWithRole(RoleSlug::SuperAdmin);
        LogHashRecipient::query()->create(['email' => 'lama@contoh.org']);
        $this->actingAs($this->superAdmin);
    }

    private function submit(string $emails): mixed
    {
        return Livewire::test(LogHashRecipients::class)->callAction('ajukanPerubahan', data: ['emails' => $emails, 'reason' => 'Ketua baru.']);
    }

    public function test_super_admin_requests_a_change_and_old_and_new_addresses_are_told(): void
    {
        Notification::fake();
        $dewanPengawas = $this->userWithRole(RoleSlug::DewanPengawas);

        $this->submit("baru@contoh.org\nKetua@Contoh.org")->assertNotified('Pengajuan dikirim ke Dewan Pengawas');

        $approvalRequest = ApprovalRequest::query()->sole();
        $this->assertSame(ApprovalType::PenerimaHashLog, $approvalRequest->type);
        $this->assertNull($approvalRequest->subject_type);
        $this->assertSame(['baru@contoh.org', 'ketua@contoh.org'], $approvalRequest->payload['emails']);
        $this->assertSame(['lama@contoh.org'], LogHashRecipient::query()->pluck('email')->all());
        Notification::assertSentOnDemand(LogHashRecipientsChangeNotice::class, fn (LogHashRecipientsChangeNotice $notice, array $channels, AnonymousNotifiable $notifiable): bool => $notice->stage === LogHashRecipientsChangeNotice::StageRequested
            && $notifiable->routes['mail'] === ['lama@contoh.org', 'baru@contoh.org', 'ketua@contoh.org']);
        Notification::assertSentTo($dewanPengawas, SensitiveActionAlert::class);
    }

    public function test_addresses_inside_the_foundation_domain_or_invalid_ones_are_refused(): void
    {
        $this->submit('pengawas@vidatra.sch.id')
            ->assertHasFormErrors(['emails' => 'Alamat penerima harus di luar domain '.config('services.google.allowed_domain').', agar tidak bisa diubah admin Google Workspace.'])
            ->assertActionMounted('ajukanPerubahan');
        $this->submit('bukan-surel')->assertHasFormErrors(['emails'])->assertActionMounted('ajukanPerubahan');
        $this->submit('lama@contoh.org')->assertHasFormErrors(['emails'])->assertActionMounted('ajukanPerubahan');

        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_approved_change_replaces_the_list_logs_it_and_tells_both_addresses(): void
    {
        Notification::fake();
        $this->submit('baru@contoh.org');
        $chair = User::factory()->withRole(RoleSlug::DewanPengawas, isChair: true)->withTwoFactor()->acceptedConfidentiality()->create();
        $approvalRequest = ApprovalRequest::query()->sole();

        $this->actingAsVerified($chair)->post(route('persetujuan.pengajuan.store', $approvalRequest), [
            'decision' => 'setujui',
            'code' => (new Google2FA)->getCurrentOtp($chair->two_factor_secret),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['baru@contoh.org'], LogHashRecipient::query()->pluck('email')->all());
        $log = AuditLog::query()->where('action', AuditAction::LogHashRecipientsChanged)->sole();
        $this->assertEquals(['from' => ['lama@contoh.org'], 'to' => ['baru@contoh.org'], 'active_role' => 'dewan-pengawas'], $log->properties);
        $this->assertSame($chair->id, $log->user_id);
        Notification::assertSentOnDemand(LogHashRecipientsChangeNotice::class, fn (LogHashRecipientsChangeNotice $notice, array $channels, AnonymousNotifiable $notifiable): bool => $notice->stage === LogHashRecipientsChangeNotice::StageApplied
            && $notifiable->routes['mail'] === ['lama@contoh.org', 'baru@contoh.org']);
    }

    public function test_h11_shows_the_recipients_to_dewan_pengawas_and_super_admin(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('log-audit.index'))
            ->assertInertia(fn (Assert $page) => $page->where('dailyCopy.recipients', ['lama@contoh.org'])->where('dailyCopy.drive_configured', false));
        $this->actingAsVerified($this->superAdmin)->get(route('log-audit.index'))
            ->assertInertia(fn (Assert $page) => $page->where('dailyCopy.recipients', ['lama@contoh.org']));
        $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->get(route('log-audit.index'))
            ->assertInertia(fn (Assert $page) => $page->where('dailyCopy', null));
    }

    public function test_super_admin_sees_the_recipient_change_in_the_system_log(): void
    {
        $this->submit('baru@contoh.org');

        $this->actingAsVerified($this->superAdmin)->get(route('log-audit.index', ['action' => 'persetujuan.diajukan']))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1));
    }
}
