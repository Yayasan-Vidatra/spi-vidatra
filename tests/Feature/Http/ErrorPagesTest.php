<?php

namespace Tests\Feature\Http;

use App\Enums\RoleSlug;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Halaman galat berbahasa Indonesia tanpa detail teknis (Rancangan r2 6.5, Langkah 6a).
 */
class ErrorPagesTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function (): void {
            Route::post('/uji-galat/419', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
            Route::get('/uji-galat/429', fn () => abort(429, 'Too Many Attempts.', ['Retry-After' => 30]));
            Route::get('/uji-galat/500', fn () => throw new RuntimeException('SQLSTATE[42S02] tabel rahasia'));
            Route::get('/panel/uji-galat/503', fn () => abort(503));
        });
    }

    public function test_forbidden_page_in_the_app_is_indonesian_without_the_framework_message(): void
    {
        $response = $this->actingAsVerified($this->userWithRole(RoleSlug::PicUnit))->get(route('penugasan.index'));

        $response->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('status', 403)->where('title', 'Akses ditolak'))
            ->assertDontSee('This action is unauthorized.');
    }

    public function test_forbidden_inertia_visit_gets_the_error_page_as_an_inertia_response(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::PicUnit))
            ->get(route('penugasan.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Galat')
            ->assertJsonPath('props.status', 403);
    }

    public function test_unknown_address_gets_the_not_found_page_even_before_session_middleware(): void
    {
        $this->get('/alamat-yang-tidak-ada')
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('status', 404)->where('title', 'Halaman tidak ditemukan'));
    }

    public function test_expired_session_invites_reloading_or_signing_in_again(): void
    {
        $this->post('/uji-galat/419')
            ->assertStatus(419)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('status', 419)->where('title', 'Sesi berakhir'))
            ->assertDontSee('CSRF token mismatch.');
    }

    public function test_too_many_requests_keeps_retry_after(): void
    {
        $this->get('/uji-galat/429')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('status', 429))
            ->assertDontSee('Too Many Attempts.');
    }

    public function test_server_error_hides_details_when_debug_is_off_and_keeps_the_debug_page_locally(): void
    {
        config(['app.debug' => false]);

        $this->get('/uji-galat/500')
            ->assertStatus(500)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('status', 500)->where('title', 'Terjadi kesalahan'))
            ->assertDontSee('SQLSTATE');

        config(['app.debug' => true]);

        $this->get('/uji-galat/500')->assertStatus(500)->assertSee('SQLSTATE');
    }

    public function test_panel_gets_the_blade_page(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::DewanPengawas))->get('/panel')
            ->assertForbidden()
            ->assertSee('Akses ditolak')
            ->assertSee('<html lang="id">', false)
            ->assertDontSee('This action is unauthorized.')
            ->assertDontSee('data-page', false);

        config(['app.debug' => false]);

        $this->get('/panel/uji-galat/503')->assertStatus(503)->assertSee('Sedang dalam pemeliharaan')->assertDontSee('Kembali ke beranda');
    }

    public function test_json_requests_get_only_a_general_message(): void
    {
        $this->actingAsVerified($this->userWithRole(RoleSlug::PicUnit))
            ->getJson(route('penugasan.index'))
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak memiliki izin untuk membuka halaman ini. Bila menurut Anda ini keliru, hubungi Kepala SPI atau Super Admin.']);
    }
}
