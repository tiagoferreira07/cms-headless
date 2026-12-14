<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private function assertBasicHeaders(TestResponse $response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_the_public_site_gets_the_security_headers_but_no_content_security_policy(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertBasicHeaders($response);
        $response->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_the_public_api_gets_the_security_headers(): void
    {
        [, $key] = $this->makeKey($this->makeSite());

        $response = $this->withToken($key)->getJson('/api/v1/collections');

        $response->assertOk();
        $this->assertBasicHeaders($response);
    }

    public function test_responses_outside_any_route_also_get_the_security_headers(): void
    {
        $response = $this->delete('/sobre');

        $response->assertMethodNotAllowed();
        $this->assertBasicHeaders($response);
    }

    public function test_https_requests_get_strict_transport_security(): void
    {
        $this->get('https://localhost/')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_strict_transport_security_can_leave_subdomains_out(): void
    {
        config(['cms.hsts_include_subdomains' => false]);

        $this->get('https://localhost/')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_the_admin_policy_allows_images_and_videos_from_app_url_when_the_panel_is_opened_at_another_address(): void
    {
        $this->withoutVite();
        config([
            'app.url' => 'http://localhost:8000',
            'cms.media.disk' => 'public',
            'filesystems.disks.public.url' => 'https://ficheiros.exemplo.pt/storage',
        ]);

        $policy = $this->get('http://127.0.0.1:8000/admin')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString(
            "img-src 'self' data: blob: https: http://localhost:8000 https://ficheiros.exemplo.pt;",
            (string) $policy,
        );
        $this->assertStringContainsString(
            "media-src 'self' https: http://localhost:8000 https://ficheiros.exemplo.pt;",
            (string) $policy,
        );
    }

    public function test_the_admin_panel_gets_a_strict_policy_whose_nonce_is_on_its_inline_script(): void
    {
        $this->withoutVite();
        config(['app.url' => 'http://localhost', 'cms.media.disk' => 'public', 'filesystems.disks.public.url' => 'http://localhost/storage']);

        $response = $this->get('/admin/paginas');

        $response->assertOk();
        $this->assertBasicHeaders($response);
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertSame(1, preg_match("/'nonce-([A-Za-z0-9]{40})'/", (string) $policy, $match));
        $this->assertSame(
            "default-src 'self'; script-src 'self' 'nonce-{$match[1]}'; style-src 'self' 'unsafe-inline'; "
            ."img-src 'self' data: blob: https: http://localhost; media-src 'self' https: http://localhost; font-src 'self' data:; connect-src 'self'; frame-src 'self'; "
            ."frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'",
            $policy,
        );
        $response->assertSee('<script nonce="'.$match[1].'">', false);
    }

    public function test_each_admin_page_load_gets_a_new_nonce(): void
    {
        $this->withoutVite();

        $first = $this->get('/admin')->headers->get('Content-Security-Policy');
        $second = $this->get('/admin')->headers->get('Content-Security-Policy');

        $this->assertNotNull($first);
        $this->assertNotSame($first, $second);
    }

    public function test_the_admin_policy_allows_the_asset_url_origin(): void
    {
        $this->withoutVite();
        config(['app.asset_url' => 'https://cdn.exemplo.pt/cms']);

        $policy = $this->get('/admin')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+' https:\\/\\/cdn\\.exemplo\\.pt;/", $policy);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline' https://cdn.exemplo.pt;", $policy);
        $this->assertStringContainsString("font-src 'self' data: https://cdn.exemplo.pt;", $policy);
    }

    public function test_the_admin_panel_has_no_policy_while_the_vite_dev_server_runs(): void
    {
        $hotFile = tempnam(sys_get_temp_dir(), 'vite-hot');
        file_put_contents($hotFile, 'http://localhost:5173');
        Vite::useHotFile($hotFile);

        try {
            $response = $this->get('/admin');
        } finally {
            unlink($hotFile);
        }

        $response->assertOk()
            ->assertSee('http://localhost:5173/@vite/client', false)
            ->assertHeaderMissing('Content-Security-Policy');
        $this->assertBasicHeaders($response);
    }
}
