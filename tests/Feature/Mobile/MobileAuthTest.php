<?php

namespace Tests\Feature\Mobile;

use App\Models\Shop;
use App\Models\User;
use App\Support\LoginCap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Mobile API sign-in: device-bound token, envelope errors, shop states, revocation, failed-sign-in cap. */
class MobileAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Mobile Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'm@x.test', 'mobile_number' => '9000000701', 'password' => self::PASS, 'email_verified_at' => now()]);
    }

    private function login(array $over = [], string $device = 'device-aaaaaaaa')
    {
        return $this->postJson('/api/mobile/v1/auth/login', $over + ['identity' => 'm@x.test', 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android']);
    }

    private function token(string $device = 'device-aaaaaaaa'): string { return $this->login([], $device)->assertOk()->json('data.token'); }

    private function api(string $method, string $path, string $token, array $headers = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => "Bearer $token"] + $headers)->json($method, "/api/mobile/v1$path");
    }

    public function test_login_returns_a_token_the_profile_and_permissions_in_the_envelope(): void
    {
        $r = $this->login()->assertOk()->assertJsonPath('errors', []);
        $this->assertStringContainsString('|mdb_', $r->json('data.token')); // Sanctum format: id|prefix+secret
        $this->assertSame('ok', $r->json('data.access'));
        $this->assertContains('dhiran.create', $r->json('data.permissions'));
        $this->assertNotEmpty($r->json('data.device_token'));
        $this->assertNotEmpty($r->json('meta.request_id'));
        $this->assertDatabaseHas('mobile_device_sessions', ['user_id' => $this->owner->id, 'shop_id' => $this->shop->id, 'platform' => 'android']);
        $this->api('GET', '/me', $r->json('data.token'))->assertOk()->assertJsonPath('data.user.email', 'm@x.test');
    }

    public function test_bad_password_mobile_login_and_a_web_cookie_never_open_the_api(): void
    {
        $this->login(['password' => 'wrong'])->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', 'identity');
        $this->login(['identity' => '+91 90000 00701'])->assertOk(); // mobile number works too
        $this->actingAs($this->owner)->getJson('/api/mobile/v1/me')->assertStatus(401)->assertJsonPath('errors.0.code', 'unauthenticated');
    }

    public function test_every_shop_state_has_its_own_code_and_me_still_answers(): void
    {
        $token = $this->token();
        foreach ([['pending', 'shop_pending', 'pending'], ['rejected', 'shop_rejected', 'rejected'], ['suspended', 'shop_suspended', 'blocked']] as [$status, $code, $access]) {
            $this->shop->forceFill(['status' => $status])->save();
            $this->api('GET', '/ping', $token)->assertStatus(403)->assertJsonPath('errors.0.code', $code);
            $this->api('GET', '/me', $token)->assertOk()->assertJsonPath('data.access', $access);
        }
        $this->shop->forceFill(['status' => 'active'])->save();
        $this->api('GET', '/ping', $token)->assertOk();
        $this->owner->forceFill(['is_active' => false])->save();
        $this->api('GET', '/ping', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'account_inactive');
        $this->owner->forceFill(['is_active' => true])->save();
        \App\Models\Platform\ShopSubscription::where('shop_id', $this->shop->id)->update(['status' => 'expired', 'ends_at' => today()->subDay(), 'grace_ends_at' => today()->subDay()]);
        $this->api('GET', '/ping', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'access_expired');
    }

    public function test_logout_password_change_and_an_old_app_end_the_session(): void
    {
        $a = $this->token('device-aaaaaaaa');
        $this->api('POST', '/auth/logout', $a)->assertOk();
        $this->api('GET', '/me', $a)->assertStatus(401);

        $b = $this->token('device-bbbbbbbb');
        $this->owner->forceFill(['password' => 'Changed-pass-123456'])->save();
        $this->api('GET', '/me', $b)->assertStatus(401)->assertJsonPath('errors.0.code', 'session_revoked');

        $c = $this->login(['password' => 'Changed-pass-123456'], 'device-cccccccc')->assertOk()->json('data.token');
        config(['mobile.min_app_version' => '2.0.0']);
        $this->api('GET', '/me', $c, ['X-App-Version' => '1.9.0'])->assertStatus(426)->assertJsonPath('errors.0.code', 'app_update_required');
        $this->api('GET', '/me', $c, ['X-App-Version' => '2.0.0'])->assertOk();
    }

    public function test_a_shop_without_pledge_loans_set_up_gets_module_disabled_but_me_still_answers(): void
    {
        $token = $this->token();
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => false]);
        $this->api('GET', '/ping', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'module_disabled');
        $this->api('GET', '/loans', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'module_disabled');
        $this->api('GET', '/me', $token)->assertOk();
    }

    public function test_signing_in_again_on_a_phone_replaces_its_old_session(): void
    {
        $old = $this->token();
        $new = $this->token();
        $this->api('GET', '/me', $old)->assertStatus(401);
        $this->api('GET', '/me', $new)->assertOk();
        $this->assertSame(1, \App\Models\MobileDeviceSession::whereNull('ended_at')->count());
    }

    public function test_a_full_failed_attempt_cap_blocks_new_phones_but_not_the_phone_with_its_device_token(): void
    {
        $deviceToken = $this->login()->assertOk()->json('data.device_token');
        for ($i = 0; $i < LoginCap::MAX; $i++) { LoginCap::failed('shop', 'm@x.test'); }
        RateLimiter::clear('mobile-login:m@x.test|127.0.0.1');
        $this->login([], 'device-zzzzzzzz')->assertStatus(422)->assertJsonPath('errors.0.field', 'identity');
        $this->login(['device_token' => $deviceToken], 'device-zzzzzzzz')->assertStatus(422); // the token is bound to its own device id
        $this->login(['device_token' => $deviceToken])->assertOk();
        $this->owner->forceFill(['password' => 'Changed-pass-123456'])->save();
        $this->login(['device_token' => $deviceToken, 'password' => 'Changed-pass-123456'])->assertStatus(422); // a password change voids it
    }

    public function test_a_phone_in_use_stays_signed_in_past_token_days_but_an_idle_one_expires(): void
    {
        $days = config('mobile.token_days');
        $active = $this->token();
        $idle = $this->token('device-bbbbbbbb');
        for ($used = 0; $used < $days + 5; $used += 7) { // used every week
            $this->travel(7)->days();
            $this->assertNotSame(401, $this->api('GET', '/me', $active)->status()); // a subscription may lapse in the test shop; only the session matters here
        }
        $this->api('GET', '/me', $idle)->assertStatus(401);
    }

    public function test_a_non_numeric_customer_id_is_a_clean_404(): void
    {
        $this->api('GET', '/customers/abc', $this->token())->assertStatus(404);
    }
}
