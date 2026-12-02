<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/', ['Accept' => 'text/html'])->assertOk()->assertSee('imap-mcp')->assertSee('Giriş yap');
        $this->get('/panel')->assertRedirect(route('login'));
        $this->get('/login')->assertOk()->assertSee('Giriş yap');
        $this->get('/panel/login')->assertRedirect('/login');
    }

    public function test_footer_shows_version(): void
    {
        $footer = 'imap-mcp '.config('app.version');

        $this->get('/', ['Accept' => 'text/html'])->assertOk()->assertSee($footer);
        $this->get('/login')->assertOk()->assertSee($footer);
        $this->actingAs(User::factory()->create())->get(route('accounts.index'))->assertOk()->assertSee($footer);
    }

    public function test_user_can_log_in(): void
    {
        $user = User::factory()->create(['password' => 'dogru-sifre-123']);

        $this->post('/login', ['email' => $user->email, 'password' => 'dogru-sifre-123'])
            ->assertRedirect(route('accounts.index'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'yanlis'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_password_change_keeps_the_current_browser_and_logs_out_the_other_browser(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => 'eski-sifre-12345']);
        $credentials = ['email' => $user->email, 'password' => 'eski-sifre-12345'];
        $sessionCookie = config('session.cookie');

        $firstLogin = $this->browserRequest('POST', '/login', $credentials)
            ->assertRedirect(route('accounts.index'))
            ->assertCookie($sessionCookie);
        $secondLogin = $this->browserRequest('POST', '/login', $credentials)
            ->assertRedirect(route('accounts.index'))
            ->assertCookie($sessionCookie);
        $this->assertNotSame(
            $firstLogin->getCookie($sessionCookie)->getValue(),
            $secondLogin->getCookie($sessionCookie)->getValue(),
        );

        $firstBrowser = [$sessionCookie => $firstLogin->getCookie($sessionCookie, decrypt: false)->getValue()];
        $secondBrowser = [$sessionCookie => $secondLogin->getCookie($sessionCookie, decrypt: false)->getValue()];
        $this->browserRequest('GET', '/panel/accounts', cookies: $firstBrowser)->assertOk();
        $this->browserRequest('GET', '/panel/accounts', cookies: $secondBrowser)->assertOk();

        $changed = $this->browserRequest('PUT', '/panel/password', [
            'current_password' => 'eski-sifre-12345',
            'password' => 'yeni-sifre-12345',
            'password_confirmation' => 'yeni-sifre-12345',
        ], $firstBrowser)->assertRedirect(route('password.edit'))->assertCookie($sessionCookie);
        $firstBrowser[$sessionCookie] = $changed->getCookie($sessionCookie, decrypt: false)->getValue();

        $this->browserRequest('GET', '/panel/accounts', cookies: $secondBrowser)->assertRedirect(route('login'));
        $this->browserRequest('GET', '/panel/accounts', cookies: $firstBrowser)->assertOk();
    }

    private function browserRequest(string $method, string $uri, array $data = [], array $cookies = []): TestResponse
    {
        // Her istekte kullanıcı ve oturum yalnızca o tarayıcının çerezinden yüklenir.
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');

        return $this->call($method, $uri, $data, $cookies);
    }

    public function test_mcp_endpoint_requires_token(): void
    {
        $this->postJson('/', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
    }

    public function test_root_get_for_sse_is_not_supported(): void
    {
        $this->get('/', ['Accept' => 'text/event-stream'])->assertStatus(405)->assertHeader('Allow', 'POST');
    }

    public function test_mcp_endpoint_returns_401_even_without_json_accept_header(): void
    {
        $this->post('/', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized();
    }
}
