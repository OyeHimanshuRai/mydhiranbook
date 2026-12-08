<?php

namespace Tests\Feature\Mobile;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProfilePhoto;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\LoanEvent;
use App\Models\MobileDeviceSession;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Dhiran\LoanLog;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phone security pages: change password, edit name, remove customer photo, full loan activity log. */
class MobileSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private const NEW_PASS = 'Brand-new-secret-9876';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Sec Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'Olive', 'email' => 'o@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->signIn('o@x.test');
    }

    private function signIn(string $email, string $device = 'device-aaaaaaaa', string $pass = self::PASS): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => $pass, 'device_id' => $device, 'device_name' => 'Pixel', 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function change(array $over = [], ?string $token = null)
    {
        return $this->act('POST', '/account/password', $over + ['current_password' => self::PASS, 'password' => self::NEW_PASS, 'password_confirmation' => self::NEW_PASS], $token);
    }

    /** A user whose role holds only the named permissions (none = no dhiran.* right at all). */
    private function limited(string $email, array $permissions = [], string $device = 'device-bbbbbbbb'): string
    {
        $role = new Role(); $role->forceFill(['name' => 'sec_' . substr(md5($email), 0, 6), 'display_name' => 'Limited', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(\App\Models\Permission::whereIn('name', $permissions)->pluck('id'));
        User::create(['mobile_number' => '9' . str_pad(substr((string) crc32($email), 0, 9), 9, '0'), 'email' => $email, 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->signIn($email, $device);
    }

    private function customer(?Shop $shop = null, string $mobile = '9000000701'): Customer
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, fn () => Customer::create(['first_name' => 'Asha', 'last_name' => 'Patel', 'mobile' => $mobile]));
    }

    private function loan(?Shop $shop = null): DhiranLoan
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, function () use ($shop) {
            $c = Customer::create(['first_name' => 'Loan', 'last_name' => 'Holder', 'mobile' => '90000008' . random_int(10, 99)]);
            return app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 100000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]);
        });
    }

    // ---- signed out ----

    public function test_every_endpoint_is_401_without_a_token(): void
    {
        $c = $this->customer();
        $loan = $this->loan();
        foreach ([['POST', '/account/password'], ['PATCH', '/account/profile'], ['DELETE', "/customers/{$c->id}/photo"], ['GET', "/loans/{$loan->id}/activity"]] as [$method, $path]) {
            $this->app['auth']->forgetGuards();
            $this->withoutHeader('Authorization')->json($method, "/api/mobile/v1$path", ['name' => 'X'])->assertStatus(401);
        }
    }

    // ---- change password ----

    public function test_wrong_current_password_is_refused_and_five_wrong_guesses_lock_it_even_for_the_right_one(): void
    {
        $this->change(['current_password' => 'not-it'])->assertStatus(422)->assertJsonPath('errors.0.field', 'current_password');
        $this->assertTrue(Hash::check(self::PASS, $this->owner->fresh()->password));
        for ($i = 0; $i < 4; $i++) { RateLimiter::hit('pw-reverify:' . $this->owner->id, 900); }
        $this->change()->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
        $this->assertTrue(Hash::check(self::PASS, $this->owner->fresh()->password), 'locked out: nothing changed');
        $this->act('GET', '/sessions')->assertOk(); // still signed in
    }

    public function test_weak_mismatched_reused_or_malformed_passwords_are_422_and_change_nothing(): void
    {
        $this->change(['password' => 'Short1!', 'password_confirmation' => 'Short1!'])->assertStatus(422)->assertJsonPath('errors.0.field', 'password');
        $this->change(['password_confirmation' => 'Another-secret-1234'])->assertStatus(422)->assertJsonPath('errors.0.field', 'password');
        $this->change(['password' => self::PASS, 'password_confirmation' => self::PASS])->assertStatus(422)->assertJsonPath('errors.0.field', 'password'); // reuse of the current one
        $this->act('POST', '/account/password', ['current_password' => self::PASS], null)->assertStatus(422);
        $this->change(['password' => ['x'], 'password_confirmation' => ['x']])->assertStatus(422);
        $this->change(['current_password' => ['x']])->assertStatus(422);
        $this->change(['password' => str_repeat('a', 201), 'password_confirmation' => str_repeat('a', 201)])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->token])->postJson('/api/mobile/v1/account/password?current_password=' . self::PASS . '&password=' . self::NEW_PASS . '&password_confirmation=' . self::NEW_PASS)->assertStatus(422); // URL values are never read
        $this->assertTrue(Hash::check(self::PASS, $this->owner->fresh()->password));
        $this->assertSame(0, AuditLog::withoutGlobalScopes()->where('action', 'password_changed')->count());
    }

    public function test_change_keeps_this_phone_signed_in_and_signs_every_other_one_out(): void
    {
        $second = $this->signIn('o@x.test', 'device-cccccccc');
        $third = $this->signIn('o@x.test', 'device-dddddddd');
        $ids = MobileDeviceSession::where('user_id', $this->owner->id)->where('device_id', '!=', 'device-aaaaaaaa')->pluck('id');
        MobileDeviceSession::whereIn('id', $ids)->update(['push_token' => 'ExponentPushToken[abc]']);
        foreach ($ids as $id) { Cache::put("report_unlock:{$id}", true, 3600); }
        $mine = MobileDeviceSession::where('device_id', 'device-aaaaaaaa')->firstOrFail();
        Cache::put("report_unlock:{$mine->id}", true, 3600);

        $r = $this->change()->assertOk()->assertJsonPath('data.changed', true)->assertJsonPath('data.other_devices_signed_out', 2);
        $this->assertNotEmpty($r->json('data.device_token'));
        $this->assertStringNotContainsString(self::NEW_PASS, $r->getContent());
        $this->assertStringNotContainsString(self::PASS, $r->getContent());

        $this->assertTrue(Hash::check(self::NEW_PASS, $this->owner->fresh()->password));
        $this->act('GET', '/sessions')->assertOk(); // the current session survived (its password stamp moved on)
        $this->act('GET', '/sessions', [], $second)->assertStatus(401); // its token is gone, so it is simply signed out
        $this->act('GET', '/sessions', [], $third)->assertStatus(401);
        foreach (MobileDeviceSession::whereIn('id', $ids)->get() as $s) {
            $this->assertNotNull($s->ended_at);
            $this->assertSame('password_changed', $s->ended_reason);
            $this->assertNull($s->push_token);
            $this->assertNull(Cache::get("report_unlock:{$s->id}"));
        }
        $this->assertNull($mine->fresh()->ended_at);
        $this->assertSame(1, \Laravel\Sanctum\PersonalAccessToken::where('tokenable_id', $this->owner->id)->count(), 'one token left: this phone');
        // signing in works with the new password only
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'o@x.test', 'password' => self::PASS, 'device_id' => 'device-eeeeeeee', 'platform' => 'android'])->assertStatus(422);
        $this->signIn('o@x.test', 'device-eeeeeeee', self::NEW_PASS);
        // one audit line, with no password in it
        $line = AuditLog::withoutGlobalScopes()->where('action', 'password_changed')->where('user_id', $this->owner->id)->get();
        $this->assertCount(1, $line);
        $this->assertStringNotContainsString(self::NEW_PASS, json_encode($line->first()->toArray()));
        $this->assertStringNotContainsString(self::PASS, json_encode($line->first()->toArray()));
    }

    public function test_changing_my_password_leaves_another_persons_devices_alone(): void
    {
        $other = self::userWithRole($this->shop, ['name' => 'S', 'email' => 's@x.test', 'password' => self::PASS, 'email_verified_at' => now()], 'owner');
        $theirs = $this->signIn('s@x.test', 'device-ffffffff');
        $this->change()->assertOk()->assertJsonPath('data.other_devices_signed_out', 0);
        $this->act('GET', '/sessions', [], $theirs)->assertOk();
        $this->assertTrue(Hash::check(self::PASS, $other->fresh()->password));
    }

    public function test_a_person_with_no_dhiran_rights_can_still_change_their_own_password_and_name(): void
    {
        $none = $this->limited('n@x.test');
        $this->change([], $none)->assertOk();
        $this->act('PATCH', '/account/profile', ['name' => 'Nobody Much'], $none)->assertOk()->assertJsonPath('data.user.name', 'Nobody Much');
    }

    public function test_password_change_is_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) { $this->act('POST', '/account/password', [])->assertStatus(422); }
        $this->act('POST', '/account/password', [])->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
    }

    // ---- edit profile ----

    public function test_name_is_saved_trimmed_audited_and_email_or_mobile_cannot_be_changed(): void
    {
        $r = $this->act('PATCH', '/account/profile', ['name' => "  Olive   Green  ", 'email' => 'evil@x.test', 'mobile_number' => '9999999999', 'password' => 'x', 'role_id' => 1])->assertOk();
        $this->assertSame('Olive Green', $r->json('data.user.name'));
        $this->assertSame('o@x.test', $r->json('data.user.email'));
        $u = $this->owner->fresh();
        $this->assertSame('Olive Green', $u->name);
        $this->assertSame('o@x.test', $u->email);
        $this->assertSame('Olive', AuditLog::withoutGlobalScopes()->where('action', 'profile_updated')->firstOrFail()->before['name']);
        $this->act('GET', '/me')->assertJsonPath('data.user.name', 'Olive Green');
        $this->act('PATCH', '/account/profile', ['name' => 'Olive Green'])->assertOk(); // unchanged: no second audit line
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', 'profile_updated')->count());
    }

    public function test_bad_names_are_422(): void
    {
        foreach ([[], ['name' => ''], ['name' => 'A'], ['name' => '   '], ['name' => ['x']], ['name' => '<script>alert(1)</script>'], ['name' => str_repeat('a', 121)], ['name' => "Line\nbreak"]] as $body) {
            $this->act('PATCH', '/account/profile', $body)->assertStatus(422)->assertJsonPath('errors.0.field', 'name');
        }
        $this->assertSame('Olive', $this->owner->fresh()->name);
    }

    // ---- remove customer photo ----

    public function test_photo_remove_deletes_the_row_and_the_file_and_repeating_it_is_harmless(): void
    {
        Storage::fake('local');
        $c = $this->customer();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'])->post("/api/mobile/v1/customers/{$c->id}/photo", ['customer_photo' => UploadedFile::fake()->image('p.jpg', 200, 200)])->assertOk();
        $path = CustomerProfilePhoto::withoutGlobalScopes()->where('customer_id', $c->id)->value('file_path');
        Storage::disk('local')->assertExists($path);

        $this->act('DELETE', "/customers/{$c->id}/photo")->assertOk()->assertJsonPath('data.has_photo', false);
        $this->assertSame(0, CustomerProfilePhoto::withoutGlobalScopes()->where('customer_id', $c->id)->count());
        Storage::disk('local')->assertMissing($path);
        $this->act('GET', "/customers/{$c->id}/photo")->assertStatus(404);
        $this->act('GET', "/customers/{$c->id}")->assertJsonPath('data.customer.has_photo', false);
        $this->act('DELETE', "/customers/{$c->id}/photo")->assertOk(); // already gone
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', 'customer_photo_removed')->where('model_id', $c->id)->count());
    }

    public function test_photo_remove_is_404_across_shops_and_403_without_create_right(): void
    {
        Storage::fake('local');
        $stranger = self::createDhiranShop(['name' => 'Far Co']);
        $theirs = $this->customer($stranger, '9000000799');
        TenantContext::runFor($stranger->id, fn () => CustomerProfilePhoto::create(['shop_id' => $stranger->id, 'customer_id' => $theirs->id, 'file_path' => "customer-profile-photos/{$stranger->id}/{$theirs->id}/00000000-0000-4000-8000-000000000000.webp", 'version' => '11111111-1111-4111-8111-111111111111', 'width' => 10, 'height' => 10, 'size_bytes' => 5]));
        $this->act('DELETE', "/customers/{$theirs->id}/photo")->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        $this->act('DELETE', '/customers/999999/photo')->assertStatus(404);
        $this->act('DELETE', '/customers/abc/photo')->assertStatus(404);
        $this->assertSame(1, CustomerProfilePhoto::withoutGlobalScopes()->where('customer_id', $theirs->id)->count(), "another shop's photo untouched");

        $mine = $this->customer();
        $viewer = $this->limited('v@x.test', ['dhiran.view']);
        $this->act('DELETE', "/customers/{$mine->id}/photo", [], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
    }

    // ---- full activity log ----

    private function seedEvents(DhiranLoan $loan, int $n): int
    {
        $before = LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->count();
        TenantContext::runFor((int) $loan->shop_id, function () use ($loan, $n) {
            for ($i = 1; $i <= $n; $i++) {
                LoanLog::record((int) $loan->shop_id, (int) $loan->id, 'test.event', $i % 5 === 0 ? 'system' : 'money', "Line {$i}", ['secret' => 'ZZ-HIDDEN-DETAIL'], now()->addMinutes($i), ['id' => null, 'name' => 'Teller']);
            }
        });
        return $before + $n;
    }

    public function test_activity_is_paginated_newest_first_with_system_lines_and_no_details_or_ip(): void
    {
        $loan = $this->loan();
        $total = $this->seedEvents($loan, 30);

        $p1 = $this->act('GET', "/loans/{$loan->id}/activity")->assertOk();
        $rows = $p1->json('data.events');
        $this->assertCount(25, $rows);
        $this->assertSame('Line 30', $rows[0]['summary']);
        $this->assertSame('Line 29', $rows[1]['summary']);
        $this->assertSame(['id', 'when', 'who', 'category', 'category_label', 'summary'], array_keys($rows[0]));
        $this->assertSame(['current' => 1, 'last' => (int) ceil($total / 25), 'per_page' => 25, 'total' => $total], $p1->json('data.page'));
        $this->assertContains('system', array_column($rows, 'category'), 'the full log keeps the daily system lines');
        $this->assertStringNotContainsString('ZZ-HIDDEN-DETAIL', $p1->getContent());
        $this->assertStringNotContainsString('127.0.0.1', $p1->getContent());

        $p2 = $this->act('GET', "/loans/{$loan->id}/activity?page=2")->assertOk();
        $this->assertCount($total - 25, $p2->json('data.events'));
        $this->assertSame(2, $p2->json('data.page.current'));
        $this->assertEmpty(array_intersect(array_column($rows, 'id'), array_column($p2->json('data.events'), 'id')), 'no line on two pages');
        $this->assertSame([], $this->act('GET', "/loans/{$loan->id}/activity?page=99")->json('data.events'));

        foreach (['0', '-1', 'abc', '1.5', '100001'] as $bad) {
            $this->act('GET', "/loans/{$loan->id}/activity?page={$bad}")->assertStatus(422);
        }
        $this->act('GET', "/loans/{$loan->id}/activity?page[]=1")->assertStatus(422);
    }

    public function test_activity_needs_dhiran_audit_and_another_shops_loan_is_404(): void
    {
        $loan = $this->loan();
        $manager = $this->signManager();
        $this->act('GET', "/loans/{$loan->id}/activity", [], $manager)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('GET', "/loans/{$loan->id}/activity", [], $this->limited('a@x.test', ['dhiran.view']))->assertStatus(403);

        $stranger = self::createDhiranShop(['name' => 'Far Co 2']);
        $theirs = $this->loan($stranger);
        $this->seedEvents($theirs, 3);
        $this->act('GET', "/loans/{$theirs->id}/activity")->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        $this->act('GET', '/loans/999999/activity')->assertStatus(404);
        $this->act('GET', '/loans/abc/activity')->assertStatus(404);
        // a person who holds the audit right sees only their own shop's lines
        $mineOnly = $this->act('GET', "/loans/{$loan->id}/activity")->assertOk();
        $this->assertStringNotContainsString('Line 1', $mineOnly->getContent());
    }

    private function signManager(): string
    {
        self::userWithRole($this->shop, ['name' => 'Mgr', 'email' => 'm@x.test', 'password' => self::PASS, 'email_verified_at' => now()], 'manager'); // every right except dhiran.audit
        return $this->signIn('m@x.test', 'device-mmmmmmmm');
    }
}
