<?php

namespace Tests\Feature\Mobile;

use App\Models\MobileDeviceSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone Account pages: referral, access status and the person's own devices (list, sign one out). */
class MobileAccountTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Acct Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'a@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('a@x.test');
    }

    private function login(string $email, string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'device_name' => 'Pixel', 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function viewerlessToken(): string
    {
        $role = new Role(); $role->forceFill(['name' => 'nobody_test', 'display_name' => 'Nobody', 'shop_id' => $this->shop->id])->save();
        User::create(['mobile_number' => '9000000920', 'email' => 'n@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('n@x.test', 'device-cccccccc');
    }

    public function test_unauthenticated_and_without_permission_are_refused(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/referral')->assertStatus(401);
        $none = $this->viewerlessToken();
        foreach (['/referral', '/access'] as $p) { $this->act('GET', $p, [], $none)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden'); }
        $this->act('GET', '/sessions', [], $none)->assertOk(); // your own devices need no dhiran.* permission (and list only yours)
    }

    public function test_referral_shows_the_shops_own_code_link_and_referred_shops_by_name_only(): void
    {
        $child = self::createDhiranShop(['name' => 'Kid Co', 'phone' => '9111111111', 'address' => 'Secret Lane 5']);
        $child->forceFill(['referred_by_shop_id' => $this->shop->id])->save();
        $r = $this->act('GET', '/referral')->assertOk();
        $this->assertSame($this->shop->fresh()->referral_code, $r->json('data.code'));
        $this->assertStringEndsWith('/register?ref=' . $this->shop->fresh()->referral_code, $r->json('data.link'));
        $this->assertSame(1, $r->json('data.approved'));
        $this->assertSame(['name' => 'Kid Co', 'status' => 'active', 'date' => $child->created_at->toDateString()], $r->json('data.referred.0'));
        $this->assertStringNotContainsString('Secret Lane', $r->getContent());
        $this->assertStringNotContainsString('9111111111', $r->getContent());
    }

    public function test_access_shows_the_term_and_no_payment_data(): void
    {
        $r = $this->act('GET', '/access')->assertOk();
        $this->assertNotNull($r->json('data.until'));
        $this->assertNotNull($r->json('data.days_left'));
        $this->assertContains($r->json('data.state'), ['active', 'ending']);
        $this->assertEqualsCanonicalizing(['plan', 'state', 'state_label', 'from', 'until', 'access_until', 'days_left', 'contact'], array_keys($r->json('data')));
    }

    public function test_sessions_list_only_my_own_live_devices_without_tokens(): void
    {
        self::userWithRole($this->shop, ['name' => 'S', 'email' => 's@x.test', 'password' => self::PASS, 'email_verified_at' => now()], 'owner');
        $this->login('s@x.test', 'device-dddddddd');
        $this->login('a@x.test', 'device-eeeeeeee');
        MobileDeviceSession::where('device_id', 'device-eeeeeeee')->update(['push_token' => 'ExponentPushToken[secret]']);

        $r = $this->act('GET', '/sessions')->assertOk();
        $rows = $r->json('data.sessions');
        $this->assertCount(2, $rows, "only the signed-in user's own devices");
        $this->assertCount(1, array_filter($rows, fn ($x) => $x['current']));
        $this->assertSame('Pixel', $rows[0]['device_name']);
        $this->assertEqualsCanonicalizing(['id', 'device_name', 'platform', 'app_version', 'last_seen_at', 'current'], array_keys($rows[0]));
        $this->assertStringNotContainsString('ExponentPushToken', $r->getContent());
        $this->assertStringNotContainsString('device-', $r->getContent(), 'raw device ids never leave');
    }

    public function test_revoking_a_device_ends_it_and_its_token_stops_working(): void
    {
        $second = $this->login('a@x.test', 'device-eeeeeeee');
        $id = MobileDeviceSession::where('device_id', 'device-eeeeeeee')->value('id');
        $this->act('DELETE', "/sessions/{$id}")->assertOk()->assertJsonPath('data.revoked', true)->assertJsonPath('data.current', false);
        $row = MobileDeviceSession::findOrFail($id);
        $this->assertNotNull($row->ended_at);
        $this->assertSame('revoked', $row->ended_reason);
        $this->assertNull($row->push_token);
        $this->act('GET', '/sessions', [], $second)->assertStatus(401);
        $this->act('GET', '/sessions')->assertOk(); // the other device keeps working
        $this->act('DELETE', "/sessions/{$id}")->assertStatus(404); // already ended
    }

    public function test_revoking_the_current_device_is_allowed(): void
    {
        $id = MobileDeviceSession::where('device_id', 'device-aaaaaaaa')->value('id');
        $this->act('DELETE', "/sessions/{$id}")->assertOk()->assertJsonPath('data.current', true);
        $this->act('GET', '/sessions')->assertStatus(401);
    }

    public function test_another_persons_or_shops_session_is_not_found_and_stays_live(): void
    {
        self::userWithRole($this->shop, ['name' => 'S', 'email' => 's@x.test', 'password' => self::PASS, 'email_verified_at' => now()], 'owner');
        $this->login('s@x.test', 'device-dddddddd');
        $mine = MobileDeviceSession::where('device_id', 'device-dddddddd')->firstOrFail();
        $stranger = self::createDhiranShop(['name' => 'Far Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($stranger->id)->update(['is_enabled' => true]);
        self::userWithRole($stranger, ['name' => 'F', 'email' => 'f@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->login('f@x.test', 'device-ffffffff');
        $theirs = MobileDeviceSession::where('device_id', 'device-ffffffff')->firstOrFail();

        foreach ([$mine->id, $theirs->id, 999999] as $id) {
            $this->act('DELETE', "/sessions/{$id}")->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        }
        $this->assertNull($mine->fresh()->ended_at);
        $this->assertNull($theirs->fresh()->ended_at);
        $this->act('DELETE', '/sessions/abc')->assertStatus(404);
    }

    public function test_revoke_is_throttled(): void
    {
        for ($i = 0; $i < 20; $i++) { $this->act('DELETE', '/sessions/999999')->assertStatus(404); }
        $this->act('DELETE', '/sessions/999999')->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
    }
}
