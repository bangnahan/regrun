<?php

namespace Tests\Feature\Mcp;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class JelatixMcpAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_mcp_endpoint_requires_authentication(): void
    {
        $this->postJson('/mcp/jelatix', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ])->assertStatus(401);
    }

    public function test_authenticated_user_can_reach_mcp_endpoint(): void
    {
        Passport::actingAs(User::factory()->create(), ['mcp:use']);

        $this->postJson('/mcp/jelatix', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ])->assertStatus(200);
    }

    public function test_non_admin_role_cannot_reach_mcp_endpoint(): void
    {
        $viewer = User::factory()->create();
        $viewer->forceFill(['role' => 'viewer'])->save();
        Passport::actingAs($viewer, ['mcp:use']);

        $this->postJson('/mcp/jelatix', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ])->assertForbidden();
    }

    public function test_oauth_discovery_metadata_is_public(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource')->assertStatus(200);
        $this->getJson('/.well-known/oauth-authorization-server')->assertStatus(200);
    }
}
