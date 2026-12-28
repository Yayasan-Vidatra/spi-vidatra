<?php

namespace Tests\Feature\Notifications;

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\Share;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\DocumentRequestDueDateChanged;
use App\Notifications\DocumentRequestReceived;
use App\Notifications\RequestItemEscalationResolved;
use App\Notifications\RequestItemUploaded;
use App\Notifications\ShareUpdated;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use ReflectionClass;
use RuntimeException;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Surel untuk semua notifikasi dalam aplikasi (US-30): lewat antrean setelah transaksi, kalimat umum untuk objek
 * Rahasia, dan nama objek Rahasia di notifikasi dalam aplikasi hanya bagi penerima yang boleh melihatnya.
 */
class NotificationMailTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assignment = Assignment::factory()->create(['code' => 'PGS-2026-777']);
    }

    /**
     * @template TNotification of Notification
     *
     * @param  TNotification  $notification
     * @return TNotification
     */
    private function withId(Notification $notification): Notification
    {
        $notification->id = (string) Str::uuid();

        return $notification;
    }

    private function confidentialRequest(): DocumentRequest
    {
        return DocumentRequest::factory()->forAssignment($this->assignment)->confidential()->create();
    }

    public function test_every_in_app_notification_is_also_mailed_through_the_queue_after_commit(): void
    {
        $user = User::factory()->make();
        $checked = [];

        foreach (glob(app_path('Notifications/*.php')) as $path) {
            $class = new ReflectionClass('App\\Notifications\\'.basename($path, '.php'));
            $notification = $class->newInstanceWithoutConstructor();

            if (! in_array('database', $notification->via($user), true)) {
                continue;
            }

            $this->assertContains('mail', $notification->via($user), $class->getShortName());
            $this->assertTrue($class->implementsInterface(ShouldQueueAfterCommit::class), $class->getShortName());
            $this->assertSame('sync', $notification->viaConnections()['database'] ?? null, $class->getShortName());
            $checked[] = $class->getShortName();
        }

        $this->assertContains('RequestItemEscalationResolved', $checked);
        $this->assertContains('FollowUpEscalationResolved', $checked);
        $this->assertContains('DocumentRequestDueSoon', $checked);
        $this->assertContains('DocumentRequestDueToday', $checked);
        $this->assertContains('DocumentRequestEscalationResolved', $checked);
        $this->assertContains('RequestItemCorrectionDue', $checked);
        $this->assertCount(21, $checked);
    }

    public function test_mail_repeats_the_in_app_message_with_a_link_in_an_indonesian_layout(): void
    {
        $documentRequest = DocumentRequest::factory()->forAssignment($this->assignment)->create(['due_date' => '2027-01-15']);
        RequestItem::factory()->for($documentRequest)->count(2)->create();
        $pic = User::factory()->withRole(RoleSlug::PicUnit)->create();
        $notification = $this->withId(new DocumentRequestReceived($documentRequest));

        $mail = $notification->toMail($pic);
        $html = (string) $mail->render();

        $this->assertSame('Folder Kerja SPI: Permintaan dokumen baru', $mail->subject);
        $this->assertSame(["Permintaan dokumen baru dari SPI: \"{$documentRequest->batch->name}\", 2 dokumen, tenggat 15 Januari 2027."], $mail->introLines);
        $this->assertSame(route('notifikasi.buka', $notification->id), $mail->actionUrl);
        $this->assertStringStartsWith('http', $mail->actionUrl);
        $this->assertStringContainsString('lang="id"', $html);
        $this->assertStringContainsString('Buka di aplikasi', $html);
        $this->assertStringContainsString('Surel otomatis, jangan dibalas.', $html);
        $this->assertStringContainsString('Salam,', $html);
        $this->assertStringContainsString('Bila tombol', $html);
        $this->assertStringNotContainsString('Regards', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
    }

    public function test_mail_about_confidential_objects_says_only_a_generic_sentence_and_the_link(): void
    {
        $documentRequest = $this->confidentialRequest();
        $item = RequestItem::factory()->for($documentRequest)->create(['name' => 'Rekening koran yayasan']);
        $uploader = User::factory()->picOf($documentRequest->unit)->create(['name' => 'Pengunggah Uji']);
        $file = File::factory()->confidential()->create(['folder_id' => Folder::factory()->create(['assignment_id' => $this->assignment->id])->id, 'original_name' => 'Memo temuan.pdf']);
        $approvalRequest = ApprovalRequest::factory()->about($file)->ofType(ApprovalType::HapusBerkas)->create();
        $share = Share::factory()->of($file)->create();
        $notifications = [
            new DocumentRequestReceived($documentRequest),
            new DocumentRequestDueDateChanged($documentRequest, '2026-12-01', 'Alasan pergeseran rahasia'),
            new RequestItemUploaded($item, $uploader),
            new RequestItemEscalationResolved($item->forceFill(['reviewed_at' => now()])),
            new ApprovalRequestUpdated($approvalRequest, AuditAction::ApprovalRequested, "Kepala mengajukan {$approvalRequest->summary()}. Alasan: Alasan pengajuan rahasia"),
            new ShareUpdated($share, AuditAction::ShareCreated, "Kepala membagikan {$share->shareableName()} kepada Anda."),
        ];

        foreach ($notifications as $notification) {
            $mail = $this->withId($notification)->toMail($uploader);
            $html = (string) $mail->render();

            $this->assertSame('Pembaruan dokumen Rahasia di Folder Kerja SPI', $mail->subject, $notification::class);
            $this->assertSame(['Ada pembaruan pada dokumen Rahasia di Folder Kerja SPI.'], $mail->introLines, $notification::class);
            $this->assertSame(route('notifikasi.buka', $notification->id), $mail->actionUrl, $notification::class);

            foreach (['Rekening koran yayasan', 'Permintaan Investigasi Kas', 'PGS-2026-777', 'Alasan', 'Memo temuan.pdf', 'Pengunggah Uji', $documentRequest->unit->name] as $secret) {
                $this->assertStringNotContainsString($secret, $html, $notification::class);
            }
        }

        // Notifikasi dalam aplikasi untuk PIC tetap lengkap, karena PIC memang melihat slot itu.
        $this->assertStringContainsString('Rekening koran yayasan', (new RequestItemUploaded($item, $uploader))->toArray($uploader)['message']);
    }

    public function test_in_app_text_names_a_confidential_file_only_for_recipients_who_may_see_it(): void
    {
        $withAccess = $this->userWithRole(RoleSlug::AuditorSpi);
        $withoutAccess = $this->userWithRole(RoleSlug::AuditorSpi);
        $assignment = Assignment::factory()->withAuditor($withAccess, canAccessConfidential: true)->withAuditor($withoutAccess)->create();
        $file = File::factory()->confidential()->withVersion()->create([
            'folder_id' => Folder::factory()->create(['assignment_id' => $assignment->id])->id,
            'original_name' => 'Memo temuan.pdf',
        ]);
        $approvalRequest = ApprovalRequest::factory()->about($file)->ofType(ApprovalType::HapusBerkas)->create();
        $approvalNotice = new ApprovalRequestUpdated($approvalRequest, AuditAction::ApprovalApproved, "Ketua menyetujui pengajuan {$approvalRequest->summary()}.");
        $pengurus = $this->userWithRole(RoleSlug::PengurusYayasan);
        $share = Share::factory()->of($file)->toUser($pengurus)->create();
        $shareNotice = new ShareUpdated($share, AuditAction::ShareCreated, "Kepala membagikan {$share->shareableName()} kepada Anda.");

        foreach ([$this->userWithRole(RoleSlug::DewanPengawas), $withAccess] as $recipient) {
            $this->assertSame('Ketua menyetujui pengajuan Hapus berkas milik orang lain: Memo temuan.pdf.', $approvalNotice->toArray($recipient)['message']);
            $this->assertSame('Kepala membagikan berkas Memo temuan.pdf kepada Anda.', $shareNotice->toArray($recipient)['message']);
        }

        $this->assertSame('Ketua menyetujui pengajuan Hapus berkas milik orang lain: berkas Rahasia.', $approvalNotice->toArray($withoutAccess)['message']);
        $this->assertSame('Kepala membagikan berkas Rahasia kepada Anda.', $shareNotice->toArray($withoutAccess)['message']);
        // Penerima share di luar tim SPI membaca berkas itu di H-10, jadi tetap melihat namanya.
        $this->assertSame('Kepala membagikan berkas Memo temuan.pdf kepada Anda.', $shareNotice->toArray($pengurus)['message']);
    }

    public function test_in_app_notification_is_saved_at_once_while_the_mail_waits_in_the_queue_after_commit(): void
    {
        config(['queue.default' => 'database']);
        $documentRequest = DocumentRequest::factory()->forAssignment($this->assignment)->create();
        $pic = User::factory()->withRole(RoleSlug::PicUnit)->create();

        try {
            DB::transaction(function () use ($pic, $documentRequest): void {
                $pic->notify(new DocumentRequestReceived($documentRequest));

                throw new RuntimeException('Aksi dibatalkan.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $pic->notifications()->count());
        $this->assertSame(0, DB::table('jobs')->count());

        $pic->notify(new DocumentRequestReceived($documentRequest));

        $this->assertSame(1, $pic->notifications()->count());
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertStringContainsString('mail', DB::table('jobs')->value('payload'));
    }

    public function test_a_mail_that_finally_fails_is_logged(): void
    {
        Log::spy();
        $notification = $this->withId(new DocumentRequestReceived(DocumentRequest::factory()->forAssignment($this->assignment)->create()));

        $notification->failed(new RuntimeException('Koneksi SMTP ditolak.'));

        Log::shouldHaveReceived('error')->once()->with('Notifikasi gagal terkirim.', Mockery::on(fn (array $context): bool => $context['notification'] === DocumentRequestReceived::class
            && $context['notification_id'] === $notification->id
            && $context['error'] === 'Koneksi SMTP ditolak.'));
    }
}
