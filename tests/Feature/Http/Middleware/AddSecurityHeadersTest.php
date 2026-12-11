<?php

namespace Tests\Feature\Http\Middleware;

use App\Enums\RoleSlug;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Header keamanan (Rancangan r2 6.5, Langkah 6a).
 */
class AddSecurityHeadersTest extends TestCase
{
    use InteractsWithRoles;
    use LazilyRefreshDatabase;

    private function nonceOf(TestResponse $response): string
    {
        $this->assertSame(1, preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match));

        return $match[1];
    }

    /**
     * Script inline tanpa nonce yang benar akan diblokir browser; script dengan src dari origin sendiri boleh.
     */
    private function assertEveryInlineScriptCarriesTheNonce(TestResponse $response): void
    {
        $nonce = $this->nonceOf($response);
        preg_match_all('/<script\b(?![^>]*\bsrc=)[^>]*>/i', (string) $response->getContent(), $tags);

        foreach ($tags[0] as $tag) {
            if (preg_match('/type="application\/(ld\+)?json"/', $tag) === 1) {
                continue;
            }

            $this->assertStringContainsString('nonce="'.$nonce.'"', $tag, "Script inline tanpa nonce: {$tag}");
        }
    }

    public function test_app_pages_get_a_strict_policy_and_the_other_security_headers(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $nonce = $this->nonceOf($response);
        $this->assertStringContainsString("script-src 'self' 'nonce-{$nonce}'", $policy);
        $this->assertStringContainsString("style-src 'self' 'nonce-{$nonce}'", $policy);
        $this->assertStringContainsString("img-src 'self' data:", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringNotContainsString('unsafe-inline', $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);
        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeaderMissing('Strict-Transport-Security')
            ->assertSee('<meta property="csp-nonce" nonce="'.$nonce.'">', false);
        $this->assertEveryInlineScriptCarriesTheNonce($response);
    }

    public function test_each_request_gets_a_new_nonce(): void
    {
        $this->assertNotSame($this->nonceOf($this->get(route('login'))), $this->nonceOf($this->get(route('login'))));
    }

    public function test_panel_allows_what_alpine_needs_and_still_requires_nonces_on_inline_scripts(): void
    {
        $response = $this->actingAsVerified($this->userWithRole(RoleSlug::SuperAdmin))->get('/panel')->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("'unsafe-eval'", $policy);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringNotContainsString('fonts.bunny.net', (string) $response->getContent());
        $this->assertStringNotContainsString('ui-avatars.com', (string) $response->getContent());
        $this->assertEveryInlineScriptCarriesTheNonce($response);
    }

    public function test_signed_in_app_pages_still_cannot_be_framed(): void
    {
        $response = $this->actingAsVerified($this->userWithRole(RoleSlug::AuditorSpi))->get(route('dasbor'))->assertOk();

        $response->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
    }

    public function test_error_responses_get_the_headers_too(): void
    {
        $this->get('/tidak-ada-halaman-ini')->assertNotFound()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Content-Security-Policy');
    }

    public function test_hsts_only_in_production_over_https(): void
    {
        $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');

        $this->app->detectEnvironment(fn (): string => 'production');

        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
