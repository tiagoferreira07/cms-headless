<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TRUSTED_PROXIES: behind the proxy it names, the sign-in limits count each visitor (X-Forwarded-For);
 * from anywhere else that header is ignored, so it cannot be used to dodge the limits.
 */
class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const PROXY = '10.0.0.1';

    protected function setUp(): void
    {
        // Set before the app is created, as in the .env: bootstrap/app.php reads it once the app has booted.
        $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = self::PROXY;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
    }

    private function failedSignIn(string $from, string $visitor, string $email): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $from])
            ->withHeader('X-Forwarded-For', $visitor)
            ->postJson('/api/admin/login', ['email' => $email, 'password' => 'errada']);
    }

    public function test_behind_the_trusted_proxy_each_visitor_has_their_own_limit(): void
    {
        foreach (range(1, 20) as $i) {
            $this->failedSignIn(self::PROXY, '203.0.113.1', "pessoa{$i}@example.test")->assertUnprocessable();
        }

        $this->failedSignIn(self::PROXY, '203.0.113.1', 'outra@example.test')->assertTooManyRequests();
        $this->failedSignIn(self::PROXY, '203.0.113.2', 'outra@example.test')->assertUnprocessable();
    }

    public function test_the_forwarded_address_of_any_other_caller_is_ignored(): void
    {
        foreach (range(1, 20) as $i) {
            $this->failedSignIn('198.51.100.7', "203.0.113.{$i}", "pessoa{$i}@example.test")->assertUnprocessable();
        }

        $this->failedSignIn('198.51.100.7', '203.0.113.99', 'outra@example.test')->assertTooManyRequests();
    }
}
