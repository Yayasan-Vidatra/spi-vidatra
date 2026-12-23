<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\DocumentRequestStatus;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\AssignmentMember;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\DocumentRequestDueSoon;
use App\Notifications\DocumentRequestDueToday;
use App\Notifications\RequestItemCorrectionDue;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class SendDueDateRemindersTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function travelToMorning(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date.' 07:00', config('app.business_timezone')));
    }

    /**
     * An open request due on the date, with slots in the given statuses and one PIC for its unit. By default it
     * was created well before its H-3 date.
     *
     * @param  list<RequestItemStatus>  $itemStatuses
     * @return array{DocumentRequest, User}
     */
    private function requestDueOn(string $dueDate, array $itemStatuses = [RequestItemStatus::Menunggu], ?Assignment $assignment = null, ?CarbonImmutable $createdAt = null): array
    {
        $documentRequest = DocumentRequest::factory()
            ->forAssignment($assignment ?? Assignment::factory()->create())
            ->create(['due_date' => $dueDate]);
        $documentRequest->batch->forceFill(['name' => 'Pemeriksaan kas'])->save();
        $documentRequest->forceFill(['created_at' => $createdAt ?? CarbonImmutable::parse('2027-01-04 09:00', config('app.business_timezone'))])->save();

        foreach ($itemStatuses as $status) {
            RequestItem::factory()->for($documentRequest)->withStatus($status)->create();
        }

        return [$documentRequest, User::factory()->picOf($documentRequest->unit)->create()];
    }

    public function test_h3_reminder_goes_to_the_unit_pic_three_working_days_before_the_deadline(): void
    {
        Notification::fake();
        $this->travelToMorning('2027-04-07');
        [$dueMonday, $pic] = $this->requestDueOn('2027-04-12', [RequestItemStatus::Menunggu, RequestItemStatus::PerluPerbaikan, RequestItemStatus::Diunggah]);
        [$dueTuesday, $otherPic] = $this->requestDueOn('2027-04-13');
        $picOfAnotherUnit = User::factory()->picOf($dueTuesday->unit)->create();

        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful()->expectsOutputToContain('1 pengingat H-3 dan 0 pengingat hari-H');

        Notification::assertSentTo($pic, DocumentRequestDueSoon::class, function (DocumentRequestDueSoon $notification) use ($dueMonday, $pic): bool {
            $data = $notification->toArray($pic);

            return $notification->documentRequest->is($dueMonday)
                && $data['pending_item_count'] === 2
                && $data['message'] === 'Pengingat: tenggat permintaan "Pemeriksaan kas" dari SPI jatuh pada Senin, 12 April 2027. Masih ada 2 dokumen yang belum diunggah atau perlu diperbaiki.';
        });
        Notification::assertNotSentTo([$otherPic, $picOfAnotherUnit], DocumentRequestDueSoon::class);
        $this->assertNotNull($dueMonday->fresh()->due_soon_reminded_at);
        $this->assertNull($dueTuesday->fresh()->due_soon_reminded_at);
    }

    public function test_a_unit_without_a_document_list_is_reminded_until_it_is_marked_complete(): void
    {
        Notification::fake();
        $this->travelToMorning('2027-04-07');
        [, $pic] = $this->requestDueOn('2027-04-12', []);
        [$completed, $completedPic] = $this->requestDueOn('2027-04-12', []);
        $completed->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        // Semua dokumennya menunggu SPI, jadi unitnya tidak perlu diingatkan.
        [, $waitingPic] = $this->requestDueOn('2027-04-12', [RequestItemStatus::Diunggah]);

        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful()->expectsOutputToContain('1 pengingat H-3 dan 0 pengingat hari-H');
        $this->travelToMorning('2027-04-12');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful()->expectsOutputToContain('0 pengingat H-3 dan 1 pengingat hari-H');

        Notification::assertSentTo($pic, DocumentRequestDueSoon::class, fn (DocumentRequestDueSoon $notification): bool => $notification->toArray($pic)['message'] === 'Pengingat: tenggat permintaan "Pemeriksaan kas" dari SPI jatuh pada Senin, 12 April 2027. Lengkapi unggahan unit Anda.');
        Notification::assertSentTo($pic, DocumentRequestDueToday::class, fn (DocumentRequestDueToday $notification): bool => $notification->toArray($pic)['message'] === 'Hari ini tenggat permintaan "Pemeriksaan kas" dari SPI. Lengkapi unggahan unit Anda; unggah paling lambat pukul 23.59 WITA.');
        Notification::assertNothingSentTo($completedPic);
        Notification::assertNothingSentTo($waitingPic);
    }

    public function test_a_reopened_document_is_reminded_about_its_own_deadline(): void
    {
        Notification::fake();
        [$documentRequest, $pic] = $this->requestDueOn('2027-03-01', [RequestItemStatus::PerluPerbaikan]);
        $item = $documentRequest->items()->sole();
        $item->forceFill([
            'name' => 'Buku kas',
            'correction_due_date' => '2027-04-12',
            'correction_due_date_set_at' => CarbonImmutable::parse('2027-04-01 09:00', config('app.business_timezone')),
        ])->save();

        foreach (['2027-04-06', '2027-04-07', '2027-04-08', '2027-04-12', '2027-04-13'] as $morning) {
            $this->travelToMorning($morning);
            $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        }

        $messages = Notification::sent($pic, RequestItemCorrectionDue::class)->map(fn (RequestItemCorrectionDue $notification): string => $notification->toArray($pic)['message']);
        $this->assertSame([
            'Pengingat: tenggat perbaikan "Buku kas" dari SPI jatuh pada Senin, 12 April 2027.',
            'Hari ini tenggat perbaikan "Buku kas" dari SPI; unggah paling lambat pukul 23.59 WITA.',
        ], $messages->all());
        Notification::assertNotSentTo($pic, DocumentRequestDueSoon::class);
    }

    public function test_h3_counts_working_days_around_holidays(): void
    {
        Notification::fake();
        // 8–15 Maret 2027: Nyepi, Idulfitri, dan cuti bersamanya. Tiga hari kerja sebelum Selasa 16 Maret adalah Rabu 3 Maret.
        [, $pic] = $this->requestDueOn('2027-03-16');

        $this->travelToMorning('2027-03-02');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travelToMorning('2027-03-03');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        Notification::assertSentTo($pic, DocumentRequestDueSoon::class);
    }

    public function test_each_reminder_is_sent_once(): void
    {
        Notification::fake();
        $this->travelToMorning('2027-04-07');
        [, $pic] = $this->requestDueOn('2027-04-12');

        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        $this->travelToMorning('2027-04-08');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();

        Notification::assertSentToTimes($pic, DocumentRequestDueSoon::class, 1);
    }

    public function test_missed_h3_is_sent_late_for_a_request_created_before_its_h3_date(): void
    {
        Notification::fake();
        // Dibuat Selasa 6 April, sehari sebelum H-3 (Rabu 7 April); perintah baru jalan lagi Jumat 9 April.
        [, $pic] = $this->requestDueOn('2027-04-12', createdAt: CarbonImmutable::parse('2027-04-06 15:00', config('app.business_timezone')));
        $this->travelToMorning('2027-04-09');

        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();

        Notification::assertSentTo($pic, DocumentRequestDueSoon::class);
    }

    public function test_request_created_on_or_after_its_h3_date_gets_no_h3_but_still_gets_the_due_today_reminder(): void
    {
        Notification::fake();
        // H-3 untuk tenggat Senin 12 April adalah Rabu 7 April. 6 April 17:00 UTC sudah 7 April 01:00 WITA.
        [$createdOnH3, $picOnH3] = $this->requestDueOn('2027-04-12', createdAt: CarbonImmutable::parse('2027-04-06 17:00', 'UTC'));
        [$createdAfterH3, $picAfterH3] = $this->requestDueOn('2027-04-12', createdAt: CarbonImmutable::parse('2027-04-08 10:00', config('app.business_timezone')));

        foreach (['2027-04-07', '2027-04-08', '2027-04-09'] as $morning) {
            $this->travelToMorning($morning);
            $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        }

        Notification::assertNothingSent();
        $this->assertNull($createdOnH3->fresh()->due_soon_reminded_at);
        $this->assertNull($createdAfterH3->fresh()->due_soon_reminded_at);

        $this->travelToMorning('2027-04-12');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();

        Notification::assertSentTo([$picOnH3, $picAfterH3], DocumentRequestDueToday::class);
        Notification::assertNotSentTo([$picOnH3, $picAfterH3], DocumentRequestDueSoon::class);
    }

    public function test_due_today_reminder_is_sent_on_the_deadline_once_instead_of_h3(): void
    {
        Notification::fake();
        $this->travelToMorning('2027-04-12');
        [$documentRequest, $pic] = $this->requestDueOn('2027-04-12');

        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful()->expectsOutputToContain('0 pengingat H-3 dan 1 pengingat hari-H');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();

        Notification::assertSentToTimes($pic, DocumentRequestDueToday::class, 1);
        Notification::assertSentTo($pic, DocumentRequestDueToday::class, fn (DocumentRequestDueToday $notification): bool => $notification->toArray($pic)['message']
            === 'Hari ini tenggat permintaan "Pemeriksaan kas" dari SPI. Masih ada 1 dokumen yang belum diunggah atau perlu diperbaiki; unggah paling lambat pukul 23.59 WITA.');
        Notification::assertNotSentTo($pic, DocumentRequestDueSoon::class);
        $this->assertNotNull($documentRequest->fresh()->due_today_reminded_at);
        $this->assertNull($documentRequest->fresh()->due_soon_reminded_at);
    }

    public function test_due_today_reminder_is_sent_on_a_deadline_that_falls_on_a_holiday(): void
    {
        Notification::fake();
        $this->travelToMorning('2027-03-10');
        [, $pic] = $this->requestDueOn('2027-03-10');

        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();

        Notification::assertSentTo($pic, DocumentRequestDueToday::class);
    }

    public function test_no_reminder_without_slots_awaiting_upload_or_for_closed_completed_or_past_requests(): void
    {
        Notification::fake();
        $this->travelToMorning('2027-04-12');
        [$allUploaded] = $this->requestDueOn('2027-04-12', [RequestItemStatus::Diunggah, RequestItemStatus::Diterima]);
        [$closedAssignment] = $this->requestDueOn('2027-04-12', assignment: Assignment::factory()->closed()->create());
        [$completed] = $this->requestDueOn('2027-04-12');
        $completed->forceFill(['status' => 'selesai'])->save();
        [$pastDue] = $this->requestDueOn('2027-04-09');

        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful()->expectsOutputToContain('0 pengingat H-3 dan 0 pengingat hari-H');

        Notification::assertNothingSent();
        foreach ([$allUploaded, $closedAssignment, $completed, $pastDue] as $documentRequest) {
            $this->assertNull($documentRequest->fresh()->due_today_reminded_at);
        }
    }

    public function test_deadline_changed_on_or_after_its_h3_date_gets_no_h3_but_still_gets_the_due_today_reminder(): void
    {
        Notification::fake();
        // Tenggat diubah Kamis 8 April menjadi Senin 12 April, yang H-3-nya Rabu 7 April.
        [$documentRequest, $pic] = $this->requestDueOn('2027-04-12');
        $documentRequest->forceFill(['due_date_changed_at' => CarbonImmutable::parse('2027-04-08 10:00', config('app.business_timezone'))])->save();

        $this->travelToMorning('2027-04-09');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travelToMorning('2027-04-12');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        Notification::assertSentTo($pic, DocumentRequestDueToday::class);
    }

    public function test_deadline_changed_before_its_h3_date_gets_the_h3_reminder_again(): void
    {
        Notification::fake();
        [$documentRequest, $pic] = $this->requestDueOn('2027-04-12');
        $this->travelToMorning('2027-04-07');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();

        // Auditor memperpanjang tenggat ke Senin 19 April lewat H-17; H-3 barunya Rabu 14 April.
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->withTwoFactor()->acceptedConfidentiality()->create();
        AssignmentMember::factory()->for($documentRequest->assignment)->create(['user_id' => $auditor->id]);
        $this->actingAsVerified($auditor)
            ->patch(route('permintaan-dokumen.tenggat.update', $documentRequest->request_batch_id), ['due_date' => '2027-04-19', 'reason' => 'Diperpanjang.'])
            ->assertSessionHasNoErrors();

        $this->travelToMorning('2027-04-13');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        Notification::assertSentToTimes($pic, DocumentRequestDueSoon::class, 1);

        $this->travelToMorning('2027-04-14');
        $this->artisan('permintaan:kirim-pengingat')->assertSuccessful();
        Notification::assertSentToTimes($pic, DocumentRequestDueSoon::class, 2);
    }

    public function test_command_is_scheduled_every_morning_in_the_business_timezone(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command, 'permintaan:kirim-pengingat'));

        $this->assertNotNull($event);
        $this->assertSame('0 7 * * *', $event->expression);
        $this->assertSame('Asia/Makassar', $event->timezone);
    }
}
