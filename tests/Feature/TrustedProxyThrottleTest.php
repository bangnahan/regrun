<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrustedProxyThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_spoofed_forwarded_for_from_direct_client_does_not_bypass_login_throttle(): void
    {
        $statuses = [];
        for ($i = 0; $i < 6; $i++) {
            $statuses[] = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
                ->withHeader('X-Forwarded-For', '198.51.100.'.($i + 1))
                ->post(route('admin.login.submit'), $this->wrongCredentials())
                ->getStatusCode();
        }

        $this->assertSame([302, 302, 302, 302, 302, 429], $statuses);
    }

    public function test_client_behind_local_proxy_cannot_rotate_leftmost_forwarded_for(): void
    {
        $statuses = [];
        for ($i = 0; $i < 6; $i++) {
            $statuses[] = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->withHeader('X-Forwarded-For', '198.51.100.'.($i + 1).', 203.0.113.10')
                ->post(route('admin.login.submit'), $this->wrongCredentials())
                ->getStatusCode();
        }

        $this->assertSame([302, 302, 302, 302, 302, 429], $statuses);
    }

    /**
     * @return array<string, string>
     */
    private function wrongCredentials(): array
    {
        return ['email' => 'admin@regrun.test', 'password' => 'tebakan-salah'];
    }
}
