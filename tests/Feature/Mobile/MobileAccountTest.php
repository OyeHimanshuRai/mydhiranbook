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
    // ---- Delete my account ----

    /** A second owner with its own phone, so the first owner is allowed to delete (a shop must keep one active owner). */
    private function secondOwner(): array
    {
        $u = self::userWithRole($this->shop, ['name' => 'Second', 'email' => 'second@x.test', 'password' => self::PASS, 'email_verified_at' => now()], 'owner');
        return [$u, $this->login('second@x.test', 'device-gggggggg')];
    }

    public function test_delete_needs_a_token_and_a_password_in_the_json_body_only(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/account/delete', ['password' => self::PASS])->assertStatus(401);
        $this->secondOwner();
        $this->act('POST', '/account/delete', [])->assertStatus(422)->assertJsonPath('errors.0.field', 'password');
        $this->act('POST', '/account/delete', ['password' => ['x']])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->token])->postJson('/api/mobile/v1/account/delete?password=' . self::PASS)->assertStatus(422); // a URL password is never read
        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_wrong_password_is_refused_and_five_wrong_guesses_lock_it_even_for_the_right_one(): void
    {
        $this->secondOwner();
        $this->act('POST', '/account/delete', ['password' => 'nope'])->assertStatus(422)->assertJsonPath('errors.0.field', 'password');
        $this->assertTrue($this->owner->fresh()->is_active);
        for ($i = 0; $i < 4; $i++) { \Illuminate\Support\Facades\RateLimiter::hit('pw-reverify:' . $this->owner->id, 900); }
        $this->act('POST', '/account/delete', ['password' => self::PASS])->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
        $this->assertTrue($this->owner->fresh()->is_active);
        $this->act('GET', '/sessions')->assertOk(); // the person is still signed in
    }

    public function test_the_only_owner_cannot_delete_and_nothing_changes(): void
    {
        $this->act('POST', '/account/delete', ['password' => self::PASS])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertTrue($this->owner->fresh()->is_active);
        $this->assertSame('a@x.test', $this->owner->fresh()->email);
        $this->act('GET', '/sessions')->assertOk();
        // another owner who is switched off does not count
        [$second] = $this->secondOwner();
        $second->forceFill(['is_active' => false])->save();
        $this->act('POST', '/account/delete', ['password' => self::PASS])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_delete_removes_the_login_ends_every_device_and_keeps_the_shop_and_other_people(): void
    {
        [$second, $secondToken] = $this->secondOwner();
        $other = $this->login('a@x.test', 'device-hhhhhhhh');
        $ids = MobileDeviceSession::where('user_id', $this->owner->id)->pluck('id');
        MobileDeviceSession::whereIn('id', $ids)->update(['push_token' => 'ExponentPushToken[abc]']);
        foreach ($ids as $id) { \Illuminate\Support\Facades\Cache::put("report_unlock:{$id}", true, 3600); }

        $this->act('POST', '/account/delete', ['password' => self::PASS])->assertOk()->assertJsonPath('data.deleted', true);

        $u = $this->owner->fresh();
        $this->assertFalse($u->is_active);
        $this->assertSame('terminated', $u->employment_status);
        $this->assertNotNull($u->terminated_at);
        $this->assertNull($u->email);
        $this->assertNull($u->mobile_number);
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check(self::PASS, $u->password));
        $this->assertSame(0, $u->tokens()->count());
        foreach (MobileDeviceSession::whereIn('id', $ids)->get() as $row) {
            $this->assertSame('account_deleted', $row->ended_reason);
            $this->assertNotNull($row->ended_at);
            $this->assertNull($row->push_token);
            $this->assertNull(\Illuminate\Support\Facades\Cache::get("report_unlock:{$row->id}"));
        }
        foreach ([$this->token, $other] as $t) { $this->act('GET', '/sessions', [], $t)->assertStatus(401); }
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'a@x.test', 'password' => self::PASS, 'device_id' => 'device-iiiiiiii', 'platform' => 'android'])->assertStatus(422);
        // the shop and the other owner are untouched
        $this->assertNotNull(Shop::find($this->shop->id));
        $this->assertTrue($second->fresh()->is_active);
        $this->act('GET', '/sessions', [], $secondToken)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $this->shop->id, 'user_id' => $this->owner->id, 'action' => 'account_deleted']);
        $this->assertSame(0, \App\Models\AuditLog::withoutTenant()->where('action', 'account_deleted')->where('description', 'like', '%a@x.test%')->count(), 'no personal data in the audit line');
    }

    public function test_a_staff_member_can_delete_and_a_suspended_shop_does_not_block_it(): void
    {
        $staff = self::userWithRole($this->shop, ['name' => 'Cash', 'email' => 'c@x.test', 'password' => self::PASS, 'email_verified_at' => now()], 'cashier');
        $tok = $this->login('c@x.test', 'device-jjjjjjjj');
        $this->shop->forceFill(['status' => 'suspended'])->save();
        $this->act('POST', '/account/delete', ['password' => self::PASS], $tok)->assertOk();
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertTrue($this->owner->fresh()->is_active, 'only the caller is deleted');
    }

    public function test_delete_is_throttled(): void
    {
        $this->secondOwner();
        for ($i = 0; $i < 5; $i++) { $this->act('POST', '/account/delete', ['password' => 'wrong-' . $i])->assertStatus(422); }
        $this->act('POST', '/account/delete', ['password' => self::PASS])->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
    }
}
