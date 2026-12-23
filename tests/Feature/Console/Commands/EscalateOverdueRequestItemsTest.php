<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Enums\EscalationStatus;
use App\Enums\EscalationType;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Escalation;
use App\Models\File;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\RequestItemsEscalated;
use App\Services\EscalationRecipients;
use App\Services\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\AssertsAuditLog;
use Tests\TestCase;

class EscalateOverdueRequestItemsTest extends TestCase
{
    use AssertsAuditLog;
    use LazilyRefreshDatabase;

    private User $overseer;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->overseer = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
    }

    private function travelToMorning(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date.' 07:00', config('app.business_timezone')));
    }

    /**
     * An open request due on the date with one slot per status, named after its status.
     *
     * @param  list<RequestItemStatus>  $itemStatuses
     */
    private function requestDueOn(string $dueDate, array $itemStatuses = [RequestItemStatus::Menunggu], ?Assignment $assignment = null): DocumentRequest
    {
        $documentRequest = DocumentRequest::factory()
            ->forAssignment($assignment ?? Assignment::factory()->create())
            ->create(['due_date' => $dueDate, 'sequence_number' => 2]);

        foreach ($itemStatuses as $index => $status) {
            RequestItem::factory()->for($documentRequest)->withStatus($status)->create(['name' => 'Dokumen '.$status->label(), 'sort_order' => $index + 1]);
        }

        return $documentRequest;
    }

    public function test_slots_not_accepted_are_forwarded_to_dewan_pengawas_the_morning_after_the_tenth_working_day(): void
    {
        // Tenggat Senin 5 April 2027; hari kerja ke-10 sesudahnya Senin 19 April.
        $documentRequest = $this->requestDueOn('2027-04-05', [
            RequestItemStatus::Menunggu, RequestItemStatus::PerluPerbaikan, RequestItemStatus::Diunggah, RequestItemStatus::Diterima,
        ]);
        $secondOverseer = User::factory()->withRole(RoleSlug::DewanPengawas)->create();
        $inactiveOverseer = User::factory()->withRole(RoleSlug::DewanPengawas)->create(['is_active' => false]);
        $auditor = User::factory()->withRole(RoleSlug::AuditorSpi)->create();

        $this->travelToMorning('2027-04-19');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('0 slot diteruskan');
        $this->assertSame(0, Escalation::query()->count());

        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('3 slot diteruskan');

        $items = $documentRequest->items()->get()->keyBy(fn (RequestItem $item): string => $item->status->value);
        foreach (['menunggu' => 'tertahan di unit', 'perlu_perbaikan' => 'tertahan di unit', 'diunggah' => 'tertahan di SPI'] as $status => $hold) {
            $item = $items[$status];
            $escalation = $item->escalations()->sole();
            $this->assertSame(EscalationType::PermintaanDokumen, $escalation->type);
            $this->assertSame(EscalationStatus::Diteruskan, $escalation->status);
            $this->assertSame('2027-04-19', $escalation->charter_deadline->toDateString());
            $this->assertEquals(now(), $escalation->escalated_at);
            $log = $this->assertAuditLogged(AuditAction::RequestItemEscalated, $item, [
                'escalation_id' => $escalation->id,
                'document_request_id' => $documentRequest->id,
                'request' => $documentRequest->batch->name,
                'name' => $item->name,
                'status' => $status,
                'hold' => $hold,
                'due_date' => '2027-04-05',
                'charter_deadline' => '2027-04-19',
                'forwarded_to' => [$this->overseer->id, $secondOverseer->id],
            ]);
            $this->assertNull($log->user_id);
        }
        $this->assertNull($items['diterima']->escalations()->first());

        Notification::assertSentToTimes($this->overseer, RequestItemsEscalated::class, 1);
        Notification::assertSentTo($secondOverseer, RequestItemsEscalated::class);
        Notification::assertNotSentTo([$inactiveOverseer, $auditor], RequestItemsEscalated::class);
        Notification::assertSentTo($this->overseer, RequestItemsEscalated::class, function (RequestItemsEscalated $notification) use ($documentRequest): bool {
            $data = $notification->toArray($this->overseer);

            return $data['message'] === sprintf(
                'Eskalasi tenggat Piagam: permintaan "%s" ke %s belum dipenuhi 10 hari kerja setelah tenggat 5 April 2027 (batas 19 April 2027). 3 dokumen belum diterima: "Dokumen Menunggu" (Menunggu, tertahan di unit); "Dokumen Perlu Perbaikan" (Perlu Perbaikan, tertahan di unit); "Dokumen Diunggah" (Diunggah, tertahan di SPI).',
                $documentRequest->batch->name,
                $documentRequest->unit->name,
            )
                && array_column($data['items'], 'hold_label') === ['tertahan di unit', 'tertahan di unit', 'tertahan di SPI']
                && $data['charter_deadline'] === '2027-04-19';
        });
    }

    public function test_the_piagam_period_skips_holidays(): void
    {
        // Tenggat Jumat 5 Maret 2027. Libur 8–15 Maret dan 25–26 Maret: hari kerja ke-10 adalah Rabu 31 Maret.
        $documentRequest = $this->requestDueOn('2027-03-05');

        $this->travelToMorning('2027-03-31');
        $this->artisan('permintaan:eskalasi')->assertSuccessful();
        $this->assertNull($documentRequest->items()->first()->escalations()->first());

        $this->travelToMorning('2027-04-01');
        $this->artisan('permintaan:eskalasi')->assertSuccessful();
        $this->assertSame('2027-03-31', $documentRequest->items()->first()->escalations()->sole()->charter_deadline->toDateString());
    }

    public function test_does_not_run_on_weekends_or_holidays(): void
    {
        // Tenggat 5 April sudah melewati batas Piagam pada kedua tanggal ini.
        $this->requestDueOn('2027-04-05');

        foreach (['2027-04-24', '2027-05-17'] as $nonWorkingDay) {
            $this->travelToMorning($nonWorkingDay);
            $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('bukan hari kerja');
        }

        $this->assertSame(0, Escalation::query()->count());
        Notification::assertNothingSent();
    }

    public function test_each_slot_is_escalated_only_once_even_after_the_deadline_is_moved(): void
    {
        $documentRequest = $this->requestDueOn('2027-04-05');
        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful();

        $documentRequest->forceFill(['due_date' => '2027-04-01'])->save();
        $this->travelToMorning('2027-04-21');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('0 slot diteruskan');

        $this->assertSame(1, Escalation::query()->count());
        $this->assertSame('2027-04-19', Escalation::query()->sole()->charter_deadline->toDateString());
        Notification::assertSentToTimes($this->overseer, RequestItemsEscalated::class, 1);
    }

    public function test_a_new_slot_of_an_already_escalated_request_is_escalated_on_its_own(): void
    {
        $documentRequest = $this->requestDueOn('2027-04-05');
        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful();
        $lateSlot = RequestItem::factory()->for($documentRequest)->create(['name' => 'Dokumen susulan', 'sort_order' => 2]);

        $this->travelToMorning('2027-04-21');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('1 slot diteruskan');

        $this->assertNotNull($lateSlot->escalations()->first());
        Notification::assertSentToTimes($this->overseer, RequestItemsEscalated::class, 2);
    }

    public function test_slots_of_closed_assignments_or_resolved_slots_are_not_escalated(): void
    {
        $this->requestDueOn('2027-04-05', assignment: Assignment::factory()->closed()->create());
        $this->requestDueOn('2027-04-05', [RequestItemStatus::Diterima])->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        $this->requestDueOn('2027-04-07');

        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('0 slot diteruskan');

        $this->assertSame(0, Escalation::query()->count());
        Notification::assertNothingSent();
    }

    private function acceptedThenReopened(DocumentRequest $documentRequest, string $correctionDueDate): RequestItem
    {
        $item = $documentRequest->items()->sole();
        $item->escalations()->update(['status' => EscalationStatus::Selesai, 'resolved_at' => now()]);
        $item->forceFill(['status' => RequestItemStatus::PerluPerbaikan, 'correction_due_date' => $correctionDueDate, 'correction_due_date_set_at' => now()])->save();

        return $item;
    }

    public function test_a_reopened_document_is_escalated_again_after_its_own_deadline_and_keeps_the_first_escalation(): void
    {
        $documentRequest = $this->requestDueOn('2027-04-05');
        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful();
        // Diterima, lalu dibuka lagi 21 April dengan tenggat perbaikan Senin 26 April; hari kerja ke-10 sesudahnya 11 Mei.
        $this->travelToMorning('2027-04-21');
        $item = $this->acceptedThenReopened($documentRequest, '2027-04-26');
        $charterDeadline = app(WorkingCalendar::class)->addWorkingDays(CarbonImmutable::parse('2027-04-26'), 10);

        foreach (['2027-04-22', $charterDeadline->toDateString()] as $morning) {
            $this->travelToMorning($morning);
            $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('0 slot diteruskan ke Dewan Pengawas, dan 0 unit');
        }

        $this->travelToMorning(app(WorkingCalendar::class)->addWorkingDays($charterDeadline, 1)->toDateString());
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('1 slot diteruskan');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('0 slot diteruskan');

        $escalations = $item->escalations()->orderBy('occurrence')->get();
        $this->assertSame([1, 2], $escalations->pluck('occurrence')->all());
        $this->assertSame([EscalationStatus::Selesai, EscalationStatus::Diteruskan], $escalations->pluck('status')->all());
        $this->assertSame(['2027-04-19', $charterDeadline->toDateString()], $escalations->map(fn (Escalation $escalation): string => $escalation->charter_deadline->toDateString())->all());
        Notification::assertSentTo($this->overseer, RequestItemsEscalated::class, fn (RequestItemsEscalated $notification): bool => str_contains($notification->toArray($this->overseer)['message'], 'setelah tenggat 26 April 2027'));
    }

    public function test_a_unit_without_a_document_list_is_escalated_once_until_it_is_marked_complete(): void
    {
        $documentRequest = $this->requestDueOn('2027-04-05', []);
        $completed = $this->requestDueOn('2027-04-05', []);
        $completed->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        // Unggahan bebas tidak membuat unitnya selesai, tetapi yang ditunggu menjadi SPI.
        $uploaded = $this->requestDueOn('2027-04-05', []);
        RequestItem::factory()->for($uploaded)->unrequested()->create([
            'file_id' => File::factory()->create(['folder_id' => $uploaded->folder_id])->id,
            'status' => RequestItemStatus::Diunggah,
        ]);

        $this->travelToMorning('2027-04-19');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('dan 0 unit');
        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('0 slot diteruskan ke Dewan Pengawas, dan 2 unit');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('dan 0 unit');

        $escalation = $documentRequest->escalations()->sole();
        $this->assertSame('2027-04-19', $escalation->charter_deadline->toDateString());
        $this->assertSame(0, $completed->escalations()->count());
        $this->assertAuditLogged(AuditAction::DocumentRequestEscalated, $documentRequest, [
            'escalation_id' => $escalation->id,
            'document_request_id' => $documentRequest->id,
            'request' => $documentRequest->batch->name,
            'name' => $documentRequest->unit->name,
            'status' => 'terbuka',
            'hold' => 'tertahan di unit',
            'due_date' => '2027-04-05',
            'charter_deadline' => '2027-04-19',
            'forwarded_to' => [$this->overseer->id],
        ]);
        $messages = Notification::sent($this->overseer, RequestItemsEscalated::class)->map(fn (RequestItemsEscalated $notification): string => $notification->toArray($this->overseer)['message']);
        $this->assertStringEndsWith('Unit ini belum ditandai selesai (tertahan di unit).', $messages[0]);
        $this->assertStringEndsWith('Unit ini belum ditandai selesai (tertahan di SPI).', $messages[1]);
    }

    public function test_a_unit_with_a_list_is_not_escalated_twice_as_document_and_as_unit(): void
    {
        $documentRequest = $this->requestDueOn('2027-04-05');
        // Unggahan bebas yang dibuka lagi punya tenggat sendiri, jadi unitnya tidak diteruskan atas tenggat lama.
        $free = $this->requestDueOn('2027-04-05', []);
        RequestItem::factory()->for($free)->unrequested()->create(['status' => RequestItemStatus::PerluPerbaikan, 'correction_due_date' => '2027-04-26']);

        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful()->expectsOutputToContain('1 slot diteruskan ke Dewan Pengawas, dan 0 unit');

        $this->assertSame(0, $documentRequest->escalations()->count());
        $this->assertSame(0, $free->escalations()->count());
    }

    public function test_heads_of_spi_are_notified_alongside_dewan_pengawas_once_each(): void
    {
        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->withRole(RoleSlug::AuditorSpi)->create();
        $this->requestDueOn('2027-04-05');

        $this->travelToMorning('2027-04-20');
        $this->artisan('permintaan:eskalasi')->assertSuccessful();

        Notification::assertSentToTimes($this->overseer, RequestItemsEscalated::class, 1);
        Notification::assertSentToTimes($headOfSpi, RequestItemsEscalated::class, 1);
    }

    public function test_recipients_are_active_dewan_pengawas_and_kepala_spi(): void
    {
        User::factory()->withRole(RoleSlug::DewanPengawas)->create(['is_active' => false]);
        User::factory()->withRole(RoleSlug::KepalaSpi)->create(['is_active' => false]);
        User::factory()->withRole(RoleSlug::AuditorSpi)->create();
        $headOfSpi = User::factory()->withRole(RoleSlug::KepalaSpi)->create();
        $recipients = app(EscalationRecipients::class);

        $this->assertSame([$this->overseer->id, $headOfSpi->id], $recipients->all()->modelKeys());
        $this->assertSame([$headOfSpi->id], $recipients->headsOfSpi()->modelKeys());
    }

    public function test_command_is_scheduled_on_weekday_mornings_in_the_business_timezone(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command, 'permintaan:eskalasi'));

        $this->assertNotNull($event);
        $this->assertSame('0 7 * * 1-5', $event->expression);
        $this->assertSame('Asia/Makassar', $event->timezone);
    }
}
