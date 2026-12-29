<?php

namespace Tests\Feature\Mcp;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class JelatixMcpOAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT_URI = 'https://claude.ai/api/mcp/auth_callback';

    private const CODE_VERIFIER = 'verifier-uji-alur-oauth-mcp-jelatix-0123456789-abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        config([
            'passport.private_key' => $privateKey,
            'passport.public_key' => openssl_pkey_get_details($key)['key'],
        ]);
    }

    public function test_guest_is_sent_to_admin_login(): void
    {
        $this->openAuthorizeScreen($this->registerClient())->assertRedirect(route('login'));
    }

    public function test_admin_can_approve_client_and_call_a_tool_with_the_issued_token(): void
    {
        $clientId = $this->registerClient();
        $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));

        $screen = $this->openAuthorizeScreen($clientId);
        $screen->assertOk()->assertSee('admin@example.com')->assertSee('claude.ai');

        $approval = $this->post(route('passport.authorizations.approve'), [
            'state' => '',
            'client_id' => $clientId,
            'auth_token' => $this->authTokenFrom($screen),
        ]);
        $approval->assertRedirectContains(self::REDIRECT_URI);
        parse_str((string) parse_url($approval->headers->get('Location'), PHP_URL_QUERY), $callback);
        $this->assertSame('state-uji', $callback['state']);

        $accessToken = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code_verifier' => self::CODE_VERIFIER,
            'code' => $callback['code'],
        ])->assertOk()->json('access_token');

        $this->app['auth']->forgetGuards();
        $this->withToken($accessToken)->postJson('/mcp/jelatix', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'daftar-event', 'arguments' => (object) []],
        ])->assertOk()->assertSee('Belum ada event.');
    }

    public function test_denying_returns_an_error_without_a_code(): void
    {
        $clientId = $this->registerClient();
        $this->actingAs(User::factory()->create());

        $denial = $this->delete(route('passport.authorizations.deny'), [
            'state' => '',
            'client_id' => $clientId,
            'auth_token' => $this->authTokenFrom($this->openAuthorizeScreen($clientId)),
        ]);

        $denial->assertRedirectContains('error=access_denied');
        $this->assertStringNotContainsString('code=', $denial->headers->get('Location'));
    }

    public function test_client_name_is_escaped_on_the_authorize_screen(): void
    {
        $clientId = $this->registerClient('<script>alert(1)</script>');
        $this->actingAs(User::factory()->create());

        $this->openAuthorizeScreen($clientId)->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    private function registerClient(string $name = 'Claude'): string
    {
        return $this->postJson('/oauth/register', [
            'client_name' => $name,
            'redirect_uris' => [self::REDIRECT_URI],
        ])->assertCreated()->json('client_id');
    }

    private function openAuthorizeScreen(string $clientId): TestResponse
    {
        return $this->get('/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::CODE_VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'state' => 'state-uji',
            'scope' => 'mcp:use',
            'resource' => url('/mcp/jelatix'),
        ]));
    }

    private function authTokenFrom(TestResponse $screen): string
    {
        $this->assertSame(1, preg_match('/name="auth_token" value="([^"]+)"/', $screen->getContent(), $match));

        return $match[1];
    }
}
