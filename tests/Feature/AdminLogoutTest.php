<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminLogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_redirects_to_login_page_and_ends_session(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@regrun.test',
            'password' => Hash::make('rahasia-benar'),
            'role' => 'super_admin',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.logout'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk();
    }
}
