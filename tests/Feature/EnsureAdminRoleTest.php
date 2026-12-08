<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class EnsureAdminRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    #[TestWith(['super_admin'])]
    #[TestWith(['admin'])]
    public function test_admin_roles_can_open_admin_dashboard(string $role): void
    {
        $response = $this->actingAs($this->userWithRole($role))->get(route('admin.dashboard'));

        $response->assertOk();
    }

    public function test_user_created_without_explicit_role_keeps_admin_access(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('admin.dashboard'));

        $response->assertOk();
    }

    #[TestWith(['viewer'])]
    #[TestWith(['editor'])]
    #[TestWith([''])]
    public function test_forbids_admin_dashboard_for_non_admin_role(string $role): void
    {
        $response = $this->actingAs($this->userWithRole($role))->get(route('admin.dashboard'));

        $response->assertForbidden();
    }

    public function test_forbids_unknown_role_from_marking_transaction_paid(): void
    {
        $transaction = Transaction::create([
            'event_id' => Event::firstOrFail()->id,
            'invoice_number' => 'INV-20261208-ROLE1',
            'tripay_merchant_ref' => 'TRX-ROLE-01',
            'buyer_name' => 'Pelari',
            'buyer_email' => 'pelari@example.com',
            'buyer_phone' => '081234567890',
            'subtotal' => 175000,
            'fee_amount' => 4500,
            'grand_total' => 179500,
            'payment_method' => 'QRIS',
            'payment_channel_code' => 'QRIS',
            'status' => 'UNPAID',
            'expires_at' => now()->addHour(),
        ]);

        $response = $this->actingAs($this->userWithRole('viewer'))
            ->withoutMiddleware(PreventRequestForgery::class)
            ->post(route('admin.transactions.mark_paid', ['invoice' => $transaction->invoice_number]));

        $response->assertForbidden();
        $this->assertSame('UNPAID', $transaction->fresh()->status);
    }

    public function test_guest_is_still_redirected_to_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }
}
