<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\EscalationStatus;
use App\Enums\EscalationType;
use App\Enums\FollowUpType;
use App\Enums\RoleSlug;
use App\Models\Assignment;
use App\Models\Escalation;
use App\Models\FollowUp;
use App\Models\User;
use App\Notifications\FollowUpEscalated;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\AssertsAuditLog;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Eskalasi tenggat tindak lanjut Piagam (F-21, UC-17, keputusan Langkah 5).
 */
class EscalateOverdueFollowUpsTest extends TestCase
{
    use AssertsAuditLog;
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private User $overseer;

    private User $kepalaSpi;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->overseer = $this->userWithRole(RoleSlug::DewanPengawas);
        $this->kepalaSpi = $this->userWithRole(RoleSlug::KepalaSpi);
    }

    private function travelToMorning(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date.' 07:00', config('app.business_timezone')));
    }

    private function followUpDueOn(string $dueOn, array $attributes = []): FollowUp
    {
        return FollowUp::factory()->create([
            'type' => FollowUpType::TemuanRisikoTinggi,
            'title' => 'Kas kecil',
            'delivered_on' => '2027-08-02',
            'due_on' => $dueOn,
            ...$attributes,
        ]);
    }

    public function test_an_unfinished_follow_up_is_forwarded_on_the_first_working_day_after_its_deadline(): void
    {
        $followUp = $this->followUpDueOn('2027-08-16');

        $this->travelToMorning('2027-08-16');
        $this->artisan('tindak-lanjut:eskalasi')->assertSuccessful()->expectsOutputToContain('0 tindak lanjut');

        // Selasa 17 Agustus libur nasional: perintah tidak berjalan.
        $this->travelToMorning('2027-08-17');
        $this->artisan('tindak-lanjut:eskalasi')->assertSuccessful()->expectsOutputToContain('bukan hari kerja');

        $this->travelToMorning('2027-08-18');
        $this->artisan('tindak-lanjut:eskalasi')->assertSuccessful()->expectsOutputToContain('1 tindak lanjut');

        $escalation = Escalation::query()->sole();
        $this->assertSame(EscalationType::TindakLanjut, $escalation->type);
        $this->assertSame('2027-08-16', $escalation->charter_deadline->toDateString());
        $this->assertAuditLogged(AuditAction::FollowUpEscalated, $followUp);
        Notification::assertSentTo([$this->overseer, $this->kepalaSpi], FollowUpEscalated::class, fn (FollowUpEscalated $notification): bool => str_contains(
            $notification->toArray($this->overseer)['message'],
            'Tindak lanjut temuan berisiko tinggi: Kas kecil',
        ));

        $this->actingAsVerified($this->overseer)->get(route('dasbor'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('escalations.total', 1)
                ->where('escalations.items.0.type_label', 'Tindak lanjut')
                ->where('escalations.items.0.name', 'Tindak lanjut temuan berisiko tinggi: Kas kecil'));

        $this->travelToMorning('2027-08-19');
        $this->artisan('tindak-lanjut:eskalasi')->assertSuccessful()->expectsOutputToContain('0 tindak lanjut');
        $this->assertSame(1, Escalation::query()->count());
    }

    public function test_completed_follow_ups_are_not_forwarded_but_closed_assignments_still_are(): void
    {
        $this->followUpDueOn('2027-08-16', ['completed_on' => '2027-08-16']);
        $closedFollowUp = $this->followUpDueOn('2027-08-16', ['assignment_id' => Assignment::factory()->closed()]);

        $this->travelToMorning('2027-08-18');
        $this->artisan('tindak-lanjut:eskalasi')->assertSuccessful();

        $this->assertSame($closedFollowUp->id, Escalation::query()->sole()->subject_id);
    }

    public function test_an_escalation_ended_by_a_date_change_opens_again_when_the_new_deadline_passes(): void
    {
        $followUp = $this->followUpDueOn('2027-08-20');
        $escalation = Escalation::factory()->resolved()->create([
            'type' => EscalationType::TindakLanjut,
            'subject_type' => $followUp->getMorphClass(),
            'subject_id' => $followUp->id,
            'charter_deadline' => '2027-08-16',
        ]);

        $this->travelToMorning('2027-08-23');
        $this->artisan('tindak-lanjut:eskalasi')->assertSuccessful()->expectsOutputToContain('1 tindak lanjut');

        $escalation->refresh();
        $this->assertSame(EscalationStatus::Diteruskan, $escalation->status);
        $this->assertSame('2027-08-20', $escalation->charter_deadline->toDateString());
        $this->assertNull($escalation->resolved_at);
    }

    public function test_notification_keeps_the_capitalisation_of_lha_mid_sentence(): void
    {
        $this->followUpDueOn('2027-08-16', ['type' => FollowUpType::TanggapanRancanganLha, 'title' => null]);

        $this->travelToMorning('2027-08-18');
        $this->artisan('tindak-lanjut:eskalasi')->assertSuccessful();

        Notification::assertSentTo($this->overseer, FollowUpEscalated::class, fn (FollowUpEscalated $notification): bool => str_contains(
            $notification->toArray($this->overseer)['message'],
            'Tanggapan rancangan LHA (penugasan ',
        ) && str_contains($notification->toArray($this->overseer)['message'], '(10 hari kerja sejak rancangan LHA disampaikan 2 Agustus 2027).'));
    }
}
