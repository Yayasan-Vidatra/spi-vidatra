<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Http\Middleware\EnsureTwoFactorIsVerified;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\ConfidentialityStatement;
use App\Models\User;
use App\Notifications\AssignmentStatusChanged;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGoogleLogin;
use Tests\TestCase;

class ConfidentialityStatementControllerTest extends TestCase
{
    use InteractsWithGoogleLogin;
    use LazilyRefreshDatabase;

    public function test_new_user_is_held_at_the_statement_before_any_page(): void
    {
        ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();

        $response = $this->actingAs($user)->get(route('dasbor'));

        $response->assertRedirect(route('kerahasiaan.show'));
    }

    public function test_statement_page_shows_the_current_text_from_the_database(): void
    {
        ConfidentialityStatement::factory()->create(['body' => 'Teks lama.']);
        $currentStatement = ConfidentialityStatement::factory()->create(['body' => 'Saya menjaga kerahasiaan dokumen SPI.']);
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();

        $response = $this->actingAs($user)->get(route('kerahasiaan.show'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Keamanan/PernyataanKerahasiaan')
            ->where('statement.id', $currentStatement->id)
            ->where('statement.body', 'Saya menjaga kerahasiaan dokumen SPI.'));
    }

    public function test_statement_page_shares_no_navigation_identity_or_notification_count_before_acceptance(): void
    {
        ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::DewanPengawas)->withTwoFactor()->create();
        $user->notify(new AssignmentStatusChanged(Assignment::factory()->create(), AuditAction::AssignmentCreated, $user));

        $response = $this->actingAs($user)->withSession([EnsureTwoFactorIsVerified::SessionKey => true])->get(route('kerahasiaan.show'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Keamanan/PernyataanKerahasiaan')
            ->where('auth.isSignedIn', true)
            ->where('auth.user', null)
            ->where('auth.can', []));
    }

    public function test_navigation_is_shared_once_the_statement_is_accepted(): void
    {
        $statement = ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();
        $this->actingAs($user)->post(route('kerahasiaan.store'), ['statement_id' => $statement->id, 'agreed' => '1']);

        $response = $this->actingAs($user)->get(route('dibagikan.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.name', $user->name)
            ->where('auth.can.viewSharedWithMe', true));
    }

    public function test_acceptance_is_recorded_with_time_statement_and_client(): void
    {
        $this->travelTo('2026-11-23 08:15:00');
        $statement = ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();

        $response = $this->actingAs($user)
            ->withHeader('User-Agent', 'Peramban Uji')
            ->post(route('kerahasiaan.store'), ['statement_id' => $statement->id, 'agreed' => '1']);

        $response->assertRedirect(route('dasbor'));
        $this->assertDatabaseHas('confidentiality_acceptances', [
            'user_id' => $user->id,
            'confidentiality_statement_id' => $statement->id,
            'accepted_at' => '2026-11-23 08:15:00',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Peramban Uji',
        ]);
    }

    public function test_acceptance_and_re_acceptance_of_a_new_version_are_audit_logged_with_the_version(): void
    {
        $first = ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();

        $this->actingAs($user)->post(route('kerahasiaan.store'), ['statement_id' => $first->id, 'agreed' => '1']);
        $second = ConfidentialityStatement::factory()->create();
        $this->actingAs($user)->post(route('kerahasiaan.store'), ['statement_id' => $second->id, 'agreed' => '1']);

        $logs = AuditLog::query()->where('action', AuditAction::ConfidentialityStatementAccepted)->orderBy('id')->get();
        $this->assertSame([$user->id, $user->id], $logs->pluck('user_id')->all());
        $this->assertEquals(
            [
                ['version' => 1, 'statement_id' => $first->id, 'is_new_version' => false, 'active_role' => 'pic-unit'],
                ['version' => 2, 'statement_id' => $second->id, 'is_new_version' => true, 'active_role' => 'pic-unit'],
            ],
            $logs->pluck('properties')->all(),
        );
    }

    public function test_rejects_submission_without_agreement(): void
    {
        $statement = ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();

        $response = $this->actingAs($user)->post(route('kerahasiaan.store'), ['statement_id' => $statement->id]);

        $response->assertSessionHasErrors(['agreed' => 'Centang kotak persetujuan untuk melanjutkan.']);
        $this->assertDatabaseCount('confidentiality_acceptances', 0);
    }

    public function test_rejects_acceptance_of_an_outdated_statement(): void
    {
        $outdatedStatement = ConfidentialityStatement::factory()->create();
        ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();

        $response = $this->actingAs($user)->post(route('kerahasiaan.store'), [
            'statement_id' => $outdatedStatement->id,
            'agreed' => '1',
        ]);

        $response->assertSessionHasErrors(['statement_id' => 'Teks pernyataan telah diperbarui. Silakan baca ulang sebelum menyetujui.']);
        $this->assertDatabaseCount('confidentiality_acceptances', 0);
    }

    public function test_statement_is_not_shown_again_on_a_later_login(): void
    {
        $user = User::factory()->withRole(RoleSlug::PicUnit)->acceptedConfidentiality()->create(['email' => 'siti@vidatra.sch.id']);
        $this->loginWithGoogle($this->googleUser('siti@vidatra.sch.id', $user->google_id));

        $response = $this->get(route('dasbor'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->component('Dasbor'));
    }

    public function test_user_who_already_accepted_is_sent_away_from_the_statement_page(): void
    {
        $user = User::factory()->withRole(RoleSlug::PicUnit)->acceptedConfidentiality()->create();

        $response = $this->actingAs($user)->get(route('kerahasiaan.show'));

        $response->assertRedirect(route('dasbor'));
    }

    public function test_panel_is_held_at_the_statement_for_super_admin(): void
    {
        ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::SuperAdmin)->withTwoFactor()->create();

        $response = $this->actingAs($user)
            ->withSession([EnsureTwoFactorIsVerified::SessionKey => true])
            ->get('/panel');

        $response->assertRedirect(route('kerahasiaan.show'));
    }

    public function test_super_admin_accepting_through_inertia_gets_a_full_page_visit_to_the_panel(): void
    {
        $statement = ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::SuperAdmin)->withTwoFactor()->create();

        $response = $this->actingAs($user)
            ->withSession([EnsureTwoFactorIsVerified::SessionKey => true])
            ->post(route('kerahasiaan.store'), ['statement_id' => $statement->id, 'agreed' => '1'], ['X-Inertia' => 'true']);

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', url('/panel'));
    }

    public function test_super_admin_accepting_without_inertia_is_redirected_to_the_panel(): void
    {
        $statement = ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::SuperAdmin)->withTwoFactor()->create();

        $response = $this->actingAs($user)
            ->withSession([EnsureTwoFactorIsVerified::SessionKey => true])
            ->post(route('kerahasiaan.store'), ['statement_id' => $statement->id, 'agreed' => '1']);

        $response->assertRedirect('/panel');
    }

    public function test_other_roles_accepting_through_inertia_get_an_inertia_redirect_to_the_dashboard(): void
    {
        $statement = ConfidentialityStatement::factory()->create();
        $user = User::factory()->withRole(RoleSlug::PicUnit)->create();

        $response = $this->actingAs($user)
            ->post(route('kerahasiaan.store'), ['statement_id' => $statement->id, 'agreed' => '1'], ['X-Inertia' => 'true']);

        $response->assertRedirect(route('dasbor'));
    }
}
