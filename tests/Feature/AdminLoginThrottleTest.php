<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminLoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_login_resets_failed_attempt_counter(): void
    {
        $this->createAdmin();
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('admin.login.submit'), $this->credentials('salah'))
                ->assertSessionHasErrors('email');
        }
        $this->post(route('admin.login.submit'), $this->credentials('rahasia-benar'))
            ->assertRedirect(route('admin.dashboard'));
        auth()->logout();

        $responses = [];
        for ($i = 0; $i < 2; $i++) {
            $responses[] = $this->post(route('admin.login.submit'), $this->credentials('salah'));
        }

        foreach ($responses as $response) {
            $response->assertRedirect();
            $response->assertSessionHasErrors('email');
        }
    }

    public function test_sixth_failed_attempt_returns_429_even_with_correct_password(): void
    {
        $this->createAdmin();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.login.submit'), $this->credentials('salah'));
        }

        $response = $this->post(route('admin.login.submit'), $this->credentials('rahasia-benar'));

        $response->assertTooManyRequests();
        $response->assertHeader('Retry-After');
        $this->assertGuest();
    }

    private function createAdmin(): void
    {
        User::create([
            'name' => 'Admin',
            'email' => 'admin@regrun.test',
            'password' => Hash::make('rahasia-benar'),
            'role' => 'super_admin',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function credentials(string $password): array
    {
        return ['email' => 'admin@regrun.test', 'password' => $password];
    }
}
