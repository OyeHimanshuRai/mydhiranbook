<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\MobileDeviceSession;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Dhiran\Notices;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Push token endpoints (own session only) and the daily dhiran:push-notices summary (counts only, per-user per-day, shop-scoped). */
class MobilePushTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private const TOKEN_A = 'ExponentPushToken[aaaaaaaaaaaaaaaaaaaaaa]';
    private const TOKEN_B = 'ExponentPushToken[bbbbbbbbbbbbbbbbbbbbbb]';
    private Shop $shop;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15 08:30', 'Asia/Kolkata'));
        $this->shop = self::createDhiranShop(['name' => 'Push Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'p@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        Notices::forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Notices::forget();
        parent::tearDown();
    }

    private function pending(Shop $shop): DhiranLoan
    {
        return TenantContext::runFor($shop->id, function () use ($shop) {
            $c = Customer::create(['first_name' => 'Secret' . random_int(100, 999), 'last_name' => 'Name', 'mobile' => '9' . random_int(100000000, 999999999)]);
            $loan = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 12, 'loan_date' => '2026-06-01']);
            DhiranLoan::withoutGlobalScopes()->whereKey($loan->id)->update(['status' => 'pending_evidence']);
            Notices::forget();
            return $loan;
        });
    }

    private function token(string $email = 'p@x.test', string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function request(string $method, ?string $token, string $uri, array $body = [])
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization');
        return ($token ? $this->withHeaders(['Authorization' => "Bearer $token"]) : $this)->json($method, $uri, $body);
    }

    private function register(string $token, string $push): void
    {
        $this->request('POST', $token, '/api/mobile/v1/devices/push-token', ['token' => $push])->assertOk();
    }

    private function noViewUser(): User
    {
        $role = new Role(); $role->forceFill(['name' => 'no_view_push', 'display_name' => 'None', 'shop_id' => $this->shop->id])->save();
        return User::create(['mobile_number' => '9000000812', 'email' => 'nv@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true,
            'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
    }

    private function pushRun(): void
    {
        Notices::forget();
        $this->artisan('dhiran:push-notices')->assertSuccessful();
    }

    /** A fresh fake each time (the first matching stub wins, so stubs must not pile up). */
    private function fakeExpo(?array $tickets = null, int $status = 200): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['exp.host/*' => fn (HttpRequest $r) => Http::response(['data' => $tickets ?? array_map(fn () => ['status' => 'ok', 'id' => 'x'], $r->data())], $status)]);
    }

    public function test_token_endpoints_need_sign_in_and_validate_the_expo_format(): void
    {
        $this->request('POST', null, '/api/mobile/v1/devices/push-token', ['token' => self::TOKEN_A])->assertStatus(401);
        $this->request('DELETE', null, '/api/mobile/v1/devices/push-token')->assertStatus(401);
        $t = $this->token();
        foreach ([[], ['token' => ''], ['token' => 'not-a-token'], ['token' => 'ExponentPushToken[short]'], ['token' => ['ExponentPushToken[aaaaaaaaaaaaaaaaaaaaaa]']], ['token' => 'ExponentPushToken[' . str_repeat('a', 300) . ']']] as $bad) {
            $this->request('POST', $t, '/api/mobile/v1/devices/push-token', $bad)->assertStatus(422)->assertJsonPath('errors.0.field', 'token');
        }
        $this->assertNull(MobileDeviceSession::first()->push_token);
    }

    public function test_token_is_stored_on_this_session_only_moves_between_sessions_and_can_be_cleared(): void
    {
        $other = self::userWithRole($this->shop, ['name' => 'S', 'email' => 's@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $mine = $this->token();
        $theirs = $this->token('s@x.test', 'device-bbbbbbbb');
        $this->register($theirs, self::TOKEN_B);
        $this->register($mine, self::TOKEN_A);
        $this->assertSame(self::TOKEN_A, MobileDeviceSession::where('user_id', $this->owner->id)->value('push_token'));
        $this->assertSame(self::TOKEN_B, MobileDeviceSession::where('user_id', $other->id)->value('push_token'));

        // the same phone now signed in by the other person: the token follows the live session, the first person stops getting it
        $this->register($theirs, self::TOKEN_A);
        $this->assertNull(MobileDeviceSession::where('user_id', $this->owner->id)->value('push_token'));
        $this->assertSame(self::TOKEN_A, MobileDeviceSession::where('user_id', $other->id)->value('push_token'));

        $this->request('DELETE', $theirs, '/api/mobile/v1/devices/push-token')->assertOk()->assertJsonPath('data.registered', false);
        $this->assertNull(MobileDeviceSession::where('user_id', $other->id)->value('push_token'));
        $this->assertStringNotContainsString('push_token', json_encode(MobileDeviceSession::first()->toArray())); // hidden from any serialisation
    }

    public function test_push_is_counts_only_and_sent_to_the_signed_in_phone_with_view_permission(): void
    {
        $this->pending($this->shop);
        $this->pending($this->shop);
        $this->register($this->token(), self::TOKEN_A);
        $this->fakeExpo();

        $this->pushRun();

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) {
            $m = $r->data();
            $this->assertSame('https://exp.host/--/api/v2/push/send', $r->url());
            $this->assertCount(1, $m);
            $this->assertSame(self::TOKEN_A, $m[0]['to']);
            $this->assertSame('MyDhiranBook', $m[0]['title']);
            $this->assertSame('2 loan alerts need attention today', $m[0]['body']);
            $this->assertSame(['screen' => 'notices'], $m[0]['data']);
            $this->assertArrayNotHasKey('_key', $m[0]);
            $flat = json_encode($m);
            foreach (['Secret', 'Name', 'Chain', '50000', '9000', 'PAN'] as $leak) { $this->assertStringNotContainsString($leak, $flat); }
            return true;
        });
    }

    public function test_skips_people_without_permission_or_token_or_a_live_session_and_shops_with_notices_off(): void
    {
        $this->pending($this->shop);
        $this->noViewUser();
        $this->register($this->token('nv@x.test', 'device-cccccccc'), self::TOKEN_B);   // token but no dhiran.view
        $this->token();                                                                    // owner signed in, no push token
        $this->fakeExpo();
        $this->pushRun();
        Http::assertNothingSent();

        $t = $this->token('p@x.test', 'device-dddddddd');
        $this->register($t, self::TOKEN_A);
        $this->request('POST', $t, '/api/mobile/v1/auth/logout')->assertOk();            // signed out: token cleared and session ended
        $this->pushRun();
        Http::assertNothingSent();

        $t = $this->token('p@x.test', 'device-eeeeeeee');
        $this->register($t, self::TOKEN_A);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['notices_popup' => false]);
        $this->pushRun();
        Http::assertNothingSent();
    }

    public function test_nothing_is_sent_when_there_is_nothing_to_do(): void
    {
        $this->register($this->token(), self::TOKEN_A);
        $this->fakeExpo();
        $this->pushRun();
        Http::assertNothingSent();
    }

    public function test_a_second_run_the_same_day_does_not_send_again_but_the_next_day_does(): void
    {
        $this->pending($this->shop);
        $this->register($this->token(), self::TOKEN_A);
        $this->fakeExpo();
        $this->pushRun();
        $this->pushRun();
        Http::assertSentCount(1);

        Carbon::setTestNow(Carbon::parse('2026-06-16 08:30', 'Asia/Kolkata'));
        $this->pushRun();
        Http::assertSentCount(2);
    }

    public function test_dead_tokens_are_removed(): void
    {
        $this->pending($this->shop);
        $this->register($this->token(), self::TOKEN_A);
        $this->fakeExpo([['status' => 'error', 'message' => 'x', 'details' => ['error' => 'DeviceNotRegistered']]]);
        $this->pushRun();
        $this->assertNull(MobileDeviceSession::where('user_id', $this->owner->id)->value('push_token'));
    }

    public function test_a_failed_request_keeps_the_token_and_gives_the_daily_slot_back_for_a_retry(): void
    {
        $this->pending($this->shop);
        $this->register($this->token(), self::TOKEN_B);
        $this->fakeExpo([], 500);
        $this->pushRun();
        $this->assertSame(self::TOKEN_B, MobileDeviceSession::where('user_id', $this->owner->id)->value('push_token')); // not pruned on a server error
        $this->fakeExpo();
        $this->pushRun();
        Http::assertSent(fn (HttpRequest $r) => $r->data()[0]['to'] === self::TOKEN_B);
    }

    public function test_another_shops_loans_are_never_counted(): void
    {
        $other = self::createDhiranShop(['name' => 'Other Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($other->id)->update(['is_enabled' => true]);
        $this->pending($other);
        $this->pending($other);
        $this->pending($other);
        $this->pending($this->shop);
        $this->register($this->token(), self::TOKEN_A);
        $this->fakeExpo();
        $this->pushRun();
        Http::assertSent(fn (HttpRequest $r) => $r->data()[0]['body'] === '1 loan alert needs attention today');
    }
}
