<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\EscalationStatus;
use App\Enums\EscalationType;
use App\Enums\FollowUpType;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\Escalation;
use App\Models\FollowUp;
use App\Models\User;
use App\Notifications\FollowUpEscalationResolved;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Tindak lanjut bertenggat Piagam di H-04 (F-21, keputusan Langkah 5): hanya Kepala SPI yang mencatat, mengubah dengan
 * alasan, dan menandai selesai, juga setelah penugasan ditutup.
 */
class FollowUpControllerTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $kepalaSpi;

    private Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();

        // Senin 23 Agustus 2027.
        $this->travelTo(CarbonImmutable::parse('2027-08-23 09:00', config('app.business_timezone')));
        $this->kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);
        $this->assignment = Assignment::factory()->create();
    }

    private function followUp(array $attributes = []): FollowUp
    {
        return FollowUp::factory()->for($this->assignment)->create([
            'type' => FollowUpType::TemuanRisikoTinggi,
            'title' => 'Kas kecil',
            'delivered_on' => '2027-08-02',
            'due_on' => '2027-08-16',
            ...$attributes,
        ]);
    }

    public function test_kepala_spi_records_a_high_risk_finding_and_the_deadline_skips_weekends_and_holidays(): void
    {
        // 10 hari kerja sesudah Senin 2 Agustus: Senin 16 Agustus (Minggu 15 Agustus libur tidak berpengaruh).
        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.store', $this->assignment), [
                'type' => FollowUpType::TemuanRisikoTinggi->value,
                'title' => 'Kas kecil tanpa bukti',
                'delivered_on' => '2027-08-02',
            ])
            ->assertSessionHasNoErrors();

        $followUp = FollowUp::query()->sole();
        $this->assertSame('2027-08-16', $followUp->due_on->toDateString());
        $log = $this->assertAuditLogged(AuditAction::FollowUpRecorded, $followUp, [
            'type' => 'temuan_risiko_tinggi',
            'title' => 'Kas kecil tanpa bukti',
            'delivered_on' => '2027-08-02',
            'due_on' => '2027-08-16',
        ], $this->kepalaSpi);
        $this->assertSame($this->assignment->id, $log->assignment_id);
    }

    public function test_action_plan_deadline_is_thirty_calendar_days_and_a_finding_needs_a_title(): void
    {
        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.store', $this->assignment), ['type' => FollowUpType::RencanaAksi->value, 'delivered_on' => '2027-08-02'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-09-01', FollowUp::query()->sole()->due_on->toDateString());

        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.store', $this->assignment), ['type' => FollowUpType::TemuanRisikoTinggi->value, 'delivered_on' => '2027-08-02'])
            ->assertSessionHasErrors(['title' => 'Judul singkat temuan wajib diisi.']);
        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.store', $this->assignment), ['type' => FollowUpType::RencanaAksi->value, 'delivered_on' => '2027-08-24'])
            ->assertSessionHasErrors('delivered_on');
    }

    public function test_follow_ups_can_still_be_recorded_after_the_assignment_is_closed(): void
    {
        $closed = Assignment::factory()->closed()->create();

        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.store', $closed), ['type' => FollowUpType::RencanaAksi->value, 'delivered_on' => '2027-08-20'])
            ->assertSessionHasNoErrors();

        $this->assertSame($closed->id, FollowUp::query()->sole()->assignment_id);
    }

    public function test_only_kepala_spi_manages_follow_ups(): void
    {
        $followUp = $this->followUp();

        foreach ([RoleSlug::DewanPengawas, RoleSlug::AuditorSpi] as $role) {
            $user = $this->userWithRole($role);
            $this->actingAsVerified($user)
                ->post(route('penugasan.tindak-lanjut.store', $this->assignment), ['type' => FollowUpType::RencanaAksi->value, 'delivered_on' => '2027-08-20'])
                ->assertForbidden();
            $this->actingAsVerified($user)
                ->post(route('penugasan.tindak-lanjut.selesai', [$this->assignment, $followUp]), ['completed_on' => '2027-08-20'])
                ->assertForbidden();
        }

        $this->assertSame(1, FollowUp::query()->count());
    }

    public function test_changing_the_date_needs_a_reason_and_ends_an_escalation_whose_new_deadline_has_not_passed(): void
    {
        Notification::fake();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $followUp = $this->followUp();
        $escalation = Escalation::factory()->create([
            'type' => EscalationType::TindakLanjut,
            'subject_type' => $followUp->getMorphClass(),
            'subject_id' => $followUp->id,
            'charter_deadline' => '2027-08-16',
        ]);

        $this->actingAsVerified($this->kepalaSpi)
            ->patch(route('penugasan.tindak-lanjut.update', [$this->assignment, $followUp]), ['title' => 'Kas kecil', 'delivered_on' => '2027-08-20'])
            ->assertSessionHasErrors('reason');

        $this->actingAsVerified($this->kepalaSpi)
            ->patch(route('penugasan.tindak-lanjut.update', [$this->assignment, $followUp]), [
                'title' => 'Kas kecil',
                'delivered_on' => '2027-08-20',
                'reason' => 'Salah ketik tanggal surat.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('2027-09-03', $followUp->fresh()->due_on->toDateString());
        $this->assertSame(EscalationStatus::Selesai, $escalation->fresh()->status);
        $this->assertAuditLogged(AuditAction::FollowUpDateChanged, $followUp);
        $this->assertAuditLogged(AuditAction::FollowUpEscalationResolved, $followUp, user: $this->kepalaSpi);
        Notification::assertSentTo($overseer, FollowUpEscalationResolved::class, fn (FollowUpEscalationResolved $notification): bool => str_ends_with(
            $notification->toArray($overseer)['message'],
            ') tanggalnya diubah; tenggat baru 3 September 2027.',
        ));
    }

    public function test_marking_complete_ends_the_escalation_and_cannot_be_repeated(): void
    {
        Notification::fake();
        $overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $auditor = $this->userWithRole(RoleSlug::AuditorSpi);
        $this->assignment = Assignment::factory()->withAuditor($auditor)->create();
        $followUp = $this->followUp();
        $escalation = Escalation::factory()->create([
            'type' => EscalationType::TindakLanjut,
            'subject_type' => $followUp->getMorphClass(),
            'subject_id' => $followUp->id,
            'charter_deadline' => '2027-08-16',
        ]);

        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.selesai', [$this->assignment, $followUp]), ['completed_on' => '2027-08-20'])
            ->assertSessionHasNoErrors();

        $this->assertSame('2027-08-20', $followUp->fresh()->completed_on->toDateString());
        $this->assertSame(EscalationStatus::Selesai, $escalation->fresh()->status);
        Notification::assertSentTo([$overseer, $auditor], FollowUpEscalationResolved::class, fn (FollowUpEscalationResolved $notification): bool => str_starts_with(
            $notification->toArray($overseer)['message'],
            "Eskalasi tindak lanjut selesai. Tindak lanjut temuan berisiko tinggi: Kas kecil (penugasan {$this->assignment->code}",
        ) && str_ends_with($notification->toArray($overseer)['message'], ') ditandai selesai pada 20 Agustus 2027.'));
        Notification::assertNotSentTo($this->kepalaSpi, FollowUpEscalationResolved::class);
        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.selesai', [$this->assignment, $followUp]), ['completed_on' => '2027-08-21'])
            ->assertForbidden();
    }

    public function test_completing_a_follow_up_that_was_never_escalated_sends_no_resolution_notice(): void
    {
        Notification::fake();
        $this->userWithRole(RoleSlug::DewanPengawas);

        $this->actingAsVerified($this->kepalaSpi)
            ->post(route('penugasan.tindak-lanjut.selesai', [$this->assignment, $this->followUp()]), ['completed_on' => '2027-08-20'])
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_assignment_page_lists_follow_ups_with_their_state(): void
    {
        $this->followUp();
        $this->followUp(['type' => FollowUpType::RencanaAksi, 'title' => null, 'delivered_on' => '2027-08-20', 'due_on' => '2027-09-19']);

        $this->actingAsVerified($this->kepalaSpi)->get(route('penugasan.show', $this->assignment))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.manageFollowUps', true)
                ->has('followUps', 2)
                ->where('followUps.0.label', 'Tindak lanjut temuan berisiko tinggi: Kas kecil')
                ->where('followUps.0.is_overdue', true)
                ->where('followUps.1.is_overdue', false));

        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get(route('penugasan.show', $this->assignment))
            ->assertInertia(fn (Assert $page) => $page->where('can.manageFollowUps', false)->has('followUps', 2));
    }
}
