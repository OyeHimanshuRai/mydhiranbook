<?php

namespace Tests\Feature\Security;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Access tokens (mobile) and session cookies (web): storage, expiry, revocation, cookie flags, CSRF, throttles, leakage. */
class TokenAndSessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Sec Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'sec@x.test', 'mobile_number' => '9000000801', 'password' => self::PASS, 'email_verified_at' => now()]);
    }

    private function token(string $device = 'device-secaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'sec@x.test', 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function me(string $token)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/me');
    }

    public function test_mobile_token_is_stored_only_as_a_sha256_hash(): void
    {
        $token = $this->token();
        [$id, $secret] = explode('|', $token, 2);
        $stored = DB::table('personal_access_tokens')->where('id', $id)->value('token');
        $this->assertNotSame($secret, $stored);
        $this->assertSame(hash('sha256', $secret), $stored);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('token', $secret)->count());
    }

    public function test_expired_token_is_refused(): void
    {
        $token = $this->token();
        DB::table('personal_access_tokens')->where('id', explode('|', $token)[0])->update(['expires_at' => now()->subMinute()]);
        $this->me($token)->assertStatus(401);
    }

    public function test_tampered_or_unknown_token_is_refused(): void
    {
        $token = $this->token();
        $this->me($token.'x')->assertStatus(401);
        $this->me('999999|mdb_'.str_repeat('a', 40))->assertStatus(401);
    }

    public function test_password_reset_by_email_link_signs_every_phone_out(): void
    {
        $token = $this->token();
        $this->me($token)->assertOk();
        $reset = Password::broker('users')->createToken($this->owner);
        // One PHP process runs both requests here: undo the API middleware's Auth::shouldUse('sanctum') before the web request.
        \Illuminate\Support\Facades\Auth::shouldUse('web');
        $this->app['auth']->forgetGuards();
        $this->post('/reset-password', ['token' => $reset, 'email' => 'sec@x.test', 'password' => 'Brand-new-pass-6789', 'password_confirmation' => 'Brand-new-pass-6789'])->assertRedirect('/login');
        $this->me($token)->assertStatus(401)->assertJsonPath('errors.0.code', 'session_revoked');
    }

    public function test_web_login_regenerates_session_id_and_logout_invalidates_it(): void
    {
        $this->get('/login')->assertOk();
        $before = session()->getId();
        $this->post('/login', ['email' => 'sec@x.test', 'password' => self::PASS])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->owner);
        $afterLogin = session()->getId();
        $this->assertNotSame($before, $afterLogin, 'session fixation: id must change on login');

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotSame($afterLogin, session()->getId(), 'logout must invalidate the session');
    }

    public function test_session_cookie_is_httponly_samesite_and_secure_when_configured(): void
    {
        config(['session.secure' => true]);
        $cookies = $this->get('/login')->assertOk()->headers->getCookies();
        $session = collect($cookies)->first(fn ($c) => str_ends_with($c->getName(), '_session'));
        $this->assertNotNull($session, 'session cookie not set');
        $this->assertTrue($session->isHttpOnly());
        $this->assertTrue($session->isSecure());
        $this->assertSame('lax', strtolower((string) $session->getSameSite()));
        $xsrf = collect($cookies)->first(fn ($c) => $c->getName() === 'XSRF-TOKEN');
        if ($xsrf) {
            $this->assertTrue($xsrf->isSecure());
        }
    }

    public function test_csrf_post_without_token_is_419(): void
    {
        // The framework skips CSRF while running unit tests; switch that off for this one request.
        $this->app['env'] = 'local';
        try {
            $this->post('/login', ['email' => 'sec@x.test', 'password' => self::PASS])->assertStatus(419);
            $this->assertGuest();
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_forgot_password_and_mobile_login_are_throttled(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => 'sec@x.test'])->assertStatus(302);
        }
        $this->post('/forgot-password', ['email' => 'sec@x.test'])->assertStatus(429);

        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'nobody@x.test', 'password' => 'wrong', 'device_id' => 'device-thr00000', 'platform' => 'android']);
        }
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'nobody@x.test', 'password' => 'wrong', 'device_id' => 'device-thr00000', 'platform' => 'android'])->assertStatus(429);
    }

    public function test_tokens_and_passwords_never_reach_logs(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) { $logged[] = $e->message.' '.json_encode($e->context); });
        $token = $this->token();
        $this->me($token)->assertOk();
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'sec@x.test', 'password' => 'Wrong-pass-00000', 'device_id' => 'device-secbbbbb', 'platform' => 'android']);
        $all = implode("\n", $logged);
        $this->assertStringNotContainsString(explode('|', $token)[1], $all);
        $this->assertStringNotContainsString(self::PASS, $all);
        $this->assertStringNotContainsString('Wrong-pass-00000', $all);
    }

    public function test_security_headers_on_login_and_api(): void
    {
        $web = $this->get('/login')->assertOk();
        $web->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertTrue($web->headers->has('X-Frame-Options') || str_contains((string) $web->headers->get('Content-Security-Policy'), 'frame-ancestors'));
        $this->assertNotEmpty($web->headers->get('Referrer-Policy'));
        $this->assertNotEmpty($web->headers->get('Content-Security-Policy'));
        $api = $this->me($this->token());
        $api->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
