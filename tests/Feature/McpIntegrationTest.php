<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\VacancyBatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use phpseclib4\Crypt\RSA;
use Tests\TestCase;

/** Проверки MCP и реального OAuth Authorization Code + PKCE без внешних запросов. */
class McpIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private static ?array $keys = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$keys === null) {
            $key = RSA::createKey(2048);
            self::$keys = ['private' => (string) $key, 'public' => (string) $key->getPublicKey()];
        }

        config([
            'passport.private_key' => self::$keys['private'],
            'passport.public_key' => self::$keys['public'],
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        ]);
    }

    private function user(string $email = 'candidate@example.com'): User
    {
        return User::create([
            'name' => 'Developer', 'email' => $email, 'password' => 'A-real-test-password-123',
            'profile' => ['skills' => ['PHP', 'Laravel']], 'resume_text' => 'Three years of PHP experience.',
        ]);
    }

    private function callTool(string $name, array $arguments = [], array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1,
            'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments],
        ], ['MCP-Protocol-Version' => '2025-11-25', ...$headers]);
    }

    private function vacancy(): array
    {
        return [
            'source' => 'company', 'external_id' => 'php-123', 'company' => 'Example',
            'title' => 'PHP Developer', 'description' => 'PHP and Laravel backend development.',
            'url' => 'https://example.com/jobs/php-123',
            'match' => ['score' => 90, 'reason' => 'Relevant PHP experience.', 'critical_mismatches' => []],
        ];
    }

    public function test_oauth_discovery_and_unauthenticated_challenge_are_available(): void
    {
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256');
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()
            ->assertJsonPath('resource', url('/mcp'));
        $this->postJson('/mcp', [])->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"');
    }

    public function test_local_tunnel_uses_https_only_for_the_configured_host_and_loopback(): void
    {
        config(['app.url' => 'https://tunnel.example', 'app.local_https_tunnel' => true]);

        $this->call('GET', 'http://tunnel.example/.well-known/oauth-authorization-server', [], [], [], ['REMOTE_ADDR' => '127.0.0.1'])
            ->assertOk()->assertJsonPath('issuer', 'https://tunnel.example');
        $this->call('GET', 'http://tunnel.example/.well-known/oauth-authorization-server', [], [], [], ['REMOTE_ADDR' => '198.51.100.10'])
            ->assertOk()->assertJsonPath('issuer', 'http://tunnel.example');
        $this->call('GET', 'http://localhost/.well-known/oauth-authorization-server', [], [], [], ['REMOTE_ADDR' => '127.0.0.1'])
            ->assertOk()->assertJsonPath('issuer', 'http://localhost');
    }

    public function test_only_chatgpt_callback_domains_can_register(): void
    {
        $this->postJson('/oauth/register', [
            'client_name' => 'ChatGPT', 'redirect_uris' => ['https://chatgpt.com/connector_platform/oauth/callback'],
        ])->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'none');

        $this->postJson('/oauth/register', [
            'client_name' => 'Untrusted', 'redirect_uris' => ['https://chatgpt.com.evil.example/callback'],
        ])->assertStatus(400);
    }

    public function test_authenticated_client_discovers_complete_tool_schema(): void
    {
        Passport::actingAs($this->user(), ['mcp:use']);
        $response = $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list',
        ], ['MCP-Protocol-Version' => '2025-11-25'])->assertOk();

        $tools = collect($response->json('result.tools'))->keyBy('name');
        $this->assertTrue($tools->has('get_candidate_profile'));
        $this->assertTrue($tools->has('submit_vacancies'));
        $this->assertSame('array', $tools['submit_vacancies']['inputSchema']['properties']['vacancies']['type']);
        $this->assertArrayHasKey('match', $tools['submit_vacancies']['inputSchema']['properties']['vacancies']['items']['properties']);
    }

    public function test_profile_and_import_are_bound_to_the_oauth_user(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.com');
        Passport::actingAs($user, ['mcp:use']);

        $this->callTool('get_candidate_profile')->assertOk()
            ->assertJsonPath('result.structuredContent.user_id', $user->id)
            ->assertJsonMissingPath('result.structuredContent.password');
        $this->callTool('submit_vacancies', ['vacancies' => [$this->vacancy()]])->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.data.created', 1);
        $this->callTool('submit_vacancies', ['vacancies' => [$this->vacancy()]])->assertOk()
            ->assertJsonPath('result.structuredContent.data.existing', 1);
        $this->callTool('submit_vacancies', ['user_id' => $other->id, 'vacancies' => []])->assertOk()
            ->assertJsonPath('result.isError', true);
        $this->assertDatabaseCount('vacancies', 1);
        $this->assertSame(1, $user->vacancyMatches()->count());
        $this->assertSame(0, $other->vacancyMatches()->count());
        $this->assertSame('unknown', $user->vacancyMatches()->firstOrFail()->eligibility);
    }

    public function test_invalid_batches_are_tool_errors_with_no_partial_import(): void
    {
        Passport::actingAs($this->user(), ['mcp:use']);
        $invalid = $this->vacancy();
        $invalid['salary'] = ['min' => 230000, 'max' => 180000, 'currency' => 'RUB'];
        $response = $this->callTool('submit_vacancies', ['vacancies' => [$invalid]])->assertOk()
            ->assertJsonPath('result.isError', true);
        $this->assertStringContainsString('salary.max', $response->json('result.content.0.text'));
        $this->assertDatabaseCount('vacancies', 0);
    }

    public function test_empty_batch_is_valid_and_missing_scope_is_forbidden(): void
    {
        $user = $this->user();
        Passport::actingAs($user, ['mcp:use']);
        $this->callTool('submit_vacancies', ['vacancies' => []])->assertOk()
            ->assertJsonPath('result.structuredContent.data.processed', 0);

        Passport::actingAs($user, []);
        $this->callTool('submit_vacancies', ['vacancies' => []])->assertForbidden();
    }

    public function test_unexpected_errors_do_not_expose_internal_details(): void
    {
        Passport::actingAs($this->user(), ['mcp:use']);
        $this->mock(VacancyBatchService::class, function (\Mockery\MockInterface $mock): void {
            $mock->shouldReceive('store')->once()->andThrow(new \RuntimeException('private internal details'));
        });
        $response = $this->callTool('submit_vacancies', ['vacancies' => []])->assertOk()
            ->assertJsonPath('result.isError', true);
        $this->assertStringNotContainsString('private internal details', $response->getContent());
    }

    public function test_login_and_logout_use_the_existing_user_account(): void
    {
        $user = $this->user();
        $this->get('/login')->assertOk()->assertSee('ChatGPT');
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'A-real-test-password-123'])->assertRedirect('/mcp/connected');
        $this->assertAuthenticatedAs($user);
        $this->get('/mcp/connected')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_authorization_code_pkce_flow_issues_refreshes_and_authenticates_real_tokens(): void
    {
        $user = $this->user();
        $redirect = 'https://chatgpt.com/connector_platform/oauth/callback';
        $clientId = $this->postJson('/oauth/register', [
            'client_name' => 'ChatGPT', 'redirect_uris' => [$redirect],
        ])->assertCreated()->json('client_id');

        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $authorize = '/oauth/authorize?'.http_build_query([
            'client_id' => $clientId, 'redirect_uri' => $redirect, 'response_type' => 'code',
            'scope' => 'mcp:use', 'state' => 'test-state', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]);

        $this->get($authorize)->assertRedirect('/login');
        $intended = session('url.intended');
        $this->post('/login', ['email' => $user->email, 'password' => 'A-real-test-password-123'])->assertRedirect($intended);
        $this->get($authorize)->assertOk()->assertSee('Разрешить доступ?');

        $authToken = session('authToken');
        $approved = $this->post('/oauth/authorize', ['client_id' => $clientId, 'auth_token' => $authToken, 'state' => 'test-state'])->assertRedirect();
        parse_str(parse_url($approved->headers->get('Location'), PHP_URL_QUERY), $parameters);
        $this->assertSame('test-state', $parameters['state']);

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $clientId,
            'redirect_uri' => $redirect, 'code' => $parameters['code'], 'code_verifier' => Str::random(64),
        ])->assertStatus(400);

        $tokens = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $clientId,
            'redirect_uri' => $redirect, 'code' => $parameters['code'], 'code_verifier' => $verifier,
        ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'expires_in'])->json();

        auth('web')->logout();
        auth()->forgetGuards();
        $this->callTool('get_candidate_profile', [], ['Authorization' => 'Bearer '.$tokens['access_token']])->assertOk()
            ->assertJsonPath('result.structuredContent.user_id', $user->id);

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $clientId,
            'refresh_token' => $tokens['refresh_token'],
        ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);
    }
}
