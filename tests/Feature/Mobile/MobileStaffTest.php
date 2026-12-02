<?php

namespace Tests\Feature\Mobile;

use App\Models\Dhiran\DhiranSettings;
use App\Models\MobileDeviceSession;
use App\Models\Permission;
use App\Models\Platform\Plan;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Phone staff management and role permissions: the web's rules (staff.view / staff.manage / settings.edit), shop isolation, no escalation, no lockout, sessions end on removal. */
class MobileStaffTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private const NEW_PASS = 'Brand-new-pass-98765';
    private Shop $shop;
    private Shop $far;
    private User $owner;
    private User $clerk;     // role staff, this shop
    private User $stranger;  // role staff, another shop
    private string $token;   // owner

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Staff Co']);
        $this->far = self::createDhiranShop(['name' => 'Far Co']);
        foreach ([$this->shop, $this->far] as $s) { DhiranSettings::getForShop($s->id)->update(['is_enabled' => true]); }
        $this->owner = self::userWithRole($this->shop, ['name' => 'Owner', 'email' => 'o@x.test', 'mobile_number' => '9000000001', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->clerk = self::userWithRole($this->shop, ['name' => 'Sam Clerk', 'email' => 'sam@clerk.test', 'mobile_number' => '9000000011', 'password' => self::PASS, 'email_verified_at' => now()], 'staff');
        self::userWithRole($this->far, ['name' => 'Far Owner', 'email' => 'fo@x.test', 'mobile_number' => '9000000098', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->stranger = self::userWithRole($this->far, ['name' => 'Far Clerk', 'email' => 'fc@x.test', 'mobile_number' => '9000000099', 'password' => self::PASS, 'email_verified_at' => now()], 'staff');
        $this->token = $this->signIn('9000000001');
    }

    private function signIn(string $identity, string $device = 'device-aaaaaaaa', string $pass = self::PASS): string
    {
        $this->app['auth']->forgetGuards();
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $identity, 'password' => $pass, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function rid(Shop $shop, string $name): int
    {
        return (int) Role::withoutTenant()->where('shop_id', $shop->id)->where('name', $name)->value('id');
    }

    private function pid(string $name): int
    {
        return (int) Permission::where('name', $name)->value('id');
    }

    /** A signed-in person of the role, given extra permissions on top (their role is shared by name, so this changes the role). */
    private function tokenOf(string $role, string $mobile, array $extra = []): string
    {
        self::userWithRole($this->shop, ['name' => ucfirst($role) . ' P', 'mobile_number' => $mobile, 'password' => self::PASS, 'email_verified_at' => now()], $role);
        if ($extra) { Role::withoutTenant()->find($this->rid($this->shop, $role))->permissions()->syncWithoutDetaching(array_map(fn ($p) => $this->pid($p), $extra)); }
        return $this->signIn($mobile, 'device-' . $role . '-1');
    }

    private function body(array $over = []): array
    {
        return $over + ['name' => 'New Clerk', 'mobile_number' => '9000000022', 'email' => 'NEW@Clerk.test', 'role_id' => $this->rid($this->shop, 'staff'),
            'password' => self::NEW_PASS, 'password_confirmation' => self::NEW_PASS, 'idempotency_key' => 'staff-key-' . bin2hex(random_bytes(4))];
    }

    private function superRole(): Role
    {
        $role = new Role();
        $role->forceFill(['name' => 'super', 'display_name' => 'Super', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', '!=', 'settings.edit')->pluck('id')); // holds dhiran.audit, which the manager role lacks
        return $role;
    }

    public function test_every_endpoint_needs_a_token(): void
    {
        $this->app['auth']->forgetGuards();
        foreach ([['GET', '/staff'], ['GET', '/staff/1'], ['POST', '/staff'], ['PUT', '/staff/1'], ['DELETE', '/staff/1'], ['PATCH', '/staff/1/reactivate'], ['GET', '/roles'], ['PATCH', '/roles/1']] as [$m, $p]) {
            $this->withoutHeader('Authorization')->json($m, "/api/mobile/v1$p", [])->assertStatus(401);
        }
    }

    public function test_the_webs_permissions_gate_every_endpoint_before_anything_else(): void
    {
        $users = User::count();
        $roleBefore = Role::withoutTenant()->find($this->rid($this->shop, 'staff'))->permissions()->count();
        $viewer = $this->tokenOf('viewer', '9000000031');
        $manager = $this->tokenOf('manager', '9000000032'); // staff.view, but neither staff.manage nor settings.edit
        $calls = [['GET', '/staff/' . $this->clerk->id, []], ['POST', '/staff', $this->body()], ['PUT', '/staff/' . $this->clerk->id, $this->body()], ['DELETE', '/staff/' . $this->clerk->id, []],
            ['PATCH', '/staff/' . $this->clerk->id . '/reactivate', []], ['GET', '/roles', []], ['PATCH', '/roles/' . $this->rid($this->shop, 'staff'), ['permissions' => []]]];
        foreach ([$viewer, $manager] as $tok) {
            foreach ($calls as [$m, $p, $b]) { $this->act($m, $p, $b, $tok)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden'); }
        }
        $this->act('GET', '/staff', [], $viewer)->assertStatus(403);
        $list = $this->act('GET', '/staff', [], $manager)->assertOk();
        $this->assertFalse($list->json('data.can_manage'));
        $this->assertFalse($list->json('data.can_add'));
        $this->assertSame([], $list->json('data.roles'));
        $this->assertSame([], array_filter($list->json('data.staff'), fn ($r) => $r['can_manage']));
        $this->assertSame($users + 2, User::count());
        $this->assertTrue($this->clerk->fresh()->is_active);
        $this->assertSame($roleBefore, Role::withoutTenant()->find($this->rid($this->shop, 'staff'))->permissions()->count());
    }

    public function test_the_list_is_this_shops_own_masked_and_shows_last_seen(): void
    {
        $this->signIn('9000000011', 'device-clerk-01');
        $r = $this->act('GET', '/staff')->assertOk();
        $ids = array_column($r->json('data.staff'), 'id');
        $this->assertContains($this->owner->id, $ids);
        $this->assertContains($this->clerk->id, $ids);
        $this->assertNotContains($this->stranger->id, $ids);
        $row = collect($r->json('data.staff'))->firstWhere('id', $this->clerk->id);
        $this->assertSame('90******11', $row['mobile_masked']);
        $this->assertSame('s***@clerk.test', $row['email_masked']);
        $this->assertNotNull($row['last_seen_at']);
        $this->assertTrue($row['can_manage']);
        $this->assertFalse($row['is_owner']);
        $ownerRow = collect($r->json('data.staff'))->firstWhere('id', $this->owner->id);
        $this->assertTrue($ownerRow['is_owner']);
        $this->assertTrue($ownerRow['is_self']);
        $this->assertFalse($ownerRow['can_manage']);
        $this->assertNotContains('owner', array_column($r->json('data.roles'), 'name'));
        $raw = $r->getContent();
        foreach (['9000000011', '9000000001', 'sam@clerk.test', 'password', 'token', '9000000099'] as $secret) { $this->assertStringNotContainsString($secret, $raw); }
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
    }

    public function test_one_person_for_the_edit_form_with_full_contact_details(): void
    {
        $r = $this->act('GET', '/staff/' . $this->clerk->id)->assertOk();
        $this->assertSame('9000000011', $r->json('data.staff.mobile_number'));
        $this->assertSame('sam@clerk.test', $r->json('data.staff.email'));
        $this->assertNotContains('owner', array_column($r->json('data.roles'), 'name'));
        $this->assertStringNotContainsString('password', $r->getContent());
        $this->act('GET', '/staff/' . $this->owner->id)->assertStatus(403);      // the owner account is never managed here
        $this->act('GET', '/staff/' . $this->stranger->id)->assertStatus(404);   // another shop's person
        $this->act('GET', '/staff/99999999')->assertStatus(404);
    }

    public function test_add_a_person_with_the_web_rules_and_never_echo_the_password(): void
    {
        $body = $this->body();
        $r = $this->act('POST', '/staff', $body)->assertStatus(201);
        $this->assertSame('90******22', $r->json('data.staff.mobile_masked'));
        $this->assertStringNotContainsString(self::NEW_PASS, $r->getContent());
        $u = User::where('mobile_number', '9000000022')->firstOrFail();
        $this->assertSame($this->shop->id, (int) $u->shop_id);
        $this->assertSame('new@clerk.test', $u->email); // canonical lower case
        $this->assertTrue(Hash::check(self::NEW_PASS, $u->password));
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $this->shop->id, 'action' => 'staff_created', 'model_id' => $u->id]);
        $this->signIn('9000000022', 'device-new-0001', self::NEW_PASS); // the new person can sign in with the password the owner set

        // a retry with the same key records nothing more, and the stored request hash never depends on the password
        $again = $this->act('POST', '/staff', ['password' => 'Another-pass-12345', 'password_confirmation' => 'Another-pass-12345'] + $body)->assertOk();
        $this->assertTrue($again->json('data.replayed'));
        $this->assertSame(1, User::where('mobile_number', '9000000022')->count());
        $this->assertTrue(Hash::check(self::NEW_PASS, User::where('mobile_number', '9000000022')->value('password')));
        $this->assertStringNotContainsString(self::NEW_PASS, json_encode(\App\Models\IdempotencyKey::all()->toArray()));
    }

    public function test_add_refuses_bad_input(): void
    {
        $before = User::count();
        $foreignRole = $this->rid($this->far, 'staff');
        $bad = [
            ['password' => 'short1A', 'password_confirmation' => 'short1A'],
            ['password' => 'alllowercase12345', 'password_confirmation' => 'alllowercase12345'],
            ['password_confirmation' => 'Different-pass-12345'],
            ['mobile_number' => '12345'], ['mobile_number' => '9000000011'], ['mobile_number' => ['9000000022']],
            ['email' => 'not-an-email'], ['email' => 'sam@clerk.test'],
            ['name' => ''], ['name' => ['x']], ['name' => str_repeat('a', 256)],
            ['role_id' => $foreignRole], ['role_id' => $this->rid($this->shop, 'owner')], ['role_id' => 0], ['role_id' => [$this->rid($this->shop, 'staff')]],
        ];
        foreach ($bad as $over) { $this->act('POST', '/staff', $this->body($over))->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed'); }
        $missing = $this->body();
        unset($missing['idempotency_key']);
        $this->act('POST', '/staff', $missing)->assertStatus(422);
        $this->assertSame($before, User::count());
    }

    public function test_the_plan_staff_limit_blocks_adding_and_recovering(): void
    {
        $this->act('DELETE', '/staff/' . $this->clerk->id)->assertOk();            // removed people do not count
        $plan = Plan::where('code', 'dhiran_yearly')->firstOrFail();
        $plan->forceFill(['features' => array_merge($plan->features ?? [], ['staff_limit' => 1])])->save();
        $this->act('POST', '/staff', $this->body())->assertStatus(201);            // one active staff = at the limit
        $this->assertFalse($this->act('GET', '/staff')->json('data.can_add'));
        $this->act('POST', '/staff', $this->body(['mobile_number' => '9000000023', 'email' => 'x@y.test']))->assertStatus(422)->assertJsonPath('errors.0.code', 'staff_limit');
        $this->act('PATCH', '/staff/' . $this->clerk->id . '/reactivate')->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertFalse($this->clerk->fresh()->is_active);
        $this->assertNull(User::where('mobile_number', '9000000023')->first());
    }

    public function test_edit_name_mobile_email_and_role_but_never_the_password(): void
    {
        $hash = $this->clerk->password;
        $cashier = $this->rid($this->shop, 'cashier');
        $r = $this->act('PUT', '/staff/' . $this->clerk->id, ['name' => 'Sam Renamed', 'mobile_number' => '9000000012', 'email' => 'SAM2@clerk.test', 'role_id' => $cashier, 'password' => 'Sneaky-pass-12345', 'password_confirmation' => 'Sneaky-pass-12345'])->assertOk();
        $this->assertSame('Sam Renamed', $r->json('data.staff.name'));
        $this->assertSame('cashier', $r->json('data.staff.role.name'));
        $fresh = $this->clerk->fresh();
        $this->assertSame(['9000000012', 'sam2@clerk.test', $cashier], [$fresh->mobile_number, $fresh->email, (int) $fresh->role_id]);
        $this->assertSame($hash, $fresh->password);
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $this->shop->id, 'action' => 'staff_updated', 'model_id' => $this->clerk->id]);

        $keep = ['name' => 'X', 'mobile_number' => '9000000012', 'email' => 'x@clerk.test', 'role_id' => $cashier];
        $this->act('PUT', '/staff/' . $this->clerk->id, ['mobile_number' => '9000000001'] + $keep)->assertStatus(422);   // the owner's mobile: global uniqueness
        $this->act('PUT', '/staff/' . $this->clerk->id, ['role_id' => $this->rid($this->shop, 'owner')] + $keep)->assertStatus(422);
        $this->act('PUT', '/staff/' . $this->clerk->id, ['role_id' => $this->rid($this->far, 'staff')] + $keep)->assertStatus(422);
        $this->act('PUT', '/staff/' . $this->clerk->id, ['email' => ['a@b.test']] + $keep)->assertStatus(422);
        $this->act('PUT', '/staff/' . $this->stranger->id, $keep)->assertStatus(404);
        $this->act('PUT', '/staff/' . $this->owner->id, $keep)->assertStatus(403);
        $this->assertSame('Far Clerk', $this->stranger->fresh()->name);
        $this->assertSame('Owner', $this->owner->fresh()->name);
    }

    public function test_nobody_can_hand_out_roles_or_permissions_they_do_not_hold(): void
    {
        $super = $this->superRole();
        $leader = self::userWithRole($this->shop, ['name' => 'Boss', 'mobile_number' => '9000000041', 'password' => self::PASS, 'email_verified_at' => now()], 'staff');
        $leader->forceFill(['role_id' => $super->id])->save();
        $mgrToken = $this->tokenOf('manager', '9000000042', ['staff.manage']); // everything the manager had, plus staff.manage; still no dhiran.audit
        $list = $this->act('GET', '/staff', [], $mgrToken)->assertOk();
        $this->assertNotContains('super', array_column($list->json('data.roles'), 'name'));
        $this->assertContains('staff', array_column($list->json('data.roles'), 'name'));
        $this->assertFalse(collect($list->json('data.staff'))->firstWhere('id', $leader->id)['can_manage']);

        $this->act('POST', '/staff', $this->body(['role_id' => $super->id]), $mgrToken)->assertStatus(403);                      // create above own level
        $this->assertNull(User::where('mobile_number', '9000000022')->first());
        $this->act('PUT', '/staff/' . $this->clerk->id, ['name' => 'S', 'mobile_number' => '9000000011', 'email' => null, 'role_id' => $super->id], $mgrToken)->assertStatus(403); // promote above own level
        $this->act('PUT', '/staff/' . $leader->id, ['name' => 'B', 'mobile_number' => '9000000041', 'email' => null, 'role_id' => $this->rid($this->shop, 'staff')], $mgrToken)->assertStatus(403); // touch a stronger person
        $this->act('DELETE', '/staff/' . $leader->id, [], $mgrToken)->assertStatus(403);
        $this->assertSame($super->id, (int) $leader->fresh()->role_id);
        $this->act('POST', '/staff', $this->body(), $mgrToken)->assertStatus(201);                                                   // an allowed role still works
    }

    public function test_you_cannot_remove_yourself_or_change_your_own_role(): void
    {
        $mgrToken = $this->tokenOf('manager', '9000000043', ['staff.manage']);
        $me = User::where('mobile_number', '9000000043')->firstOrFail();
        $keep = ['name' => 'Mgr', 'mobile_number' => '9000000043', 'email' => null];
        $this->act('DELETE', '/staff/' . $me->id, [], $mgrToken)->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertTrue($me->fresh()->is_active);
        $this->act('PUT', '/staff/' . $me->id, $keep + ['role_id' => $this->rid($this->shop, 'staff')], $mgrToken)->assertStatus(403);
        $this->assertSame($this->rid($this->shop, 'manager'), (int) $me->fresh()->role_id);
        $this->act('PUT', '/staff/' . $me->id, $keep + ['name' => 'Renamed', 'role_id' => $this->rid($this->shop, 'manager')], $mgrToken)->assertOk(); // same role: allowed, like the web
    }

    public function test_the_owner_account_can_never_be_changed_or_removed_from_staff_management(): void
    {
        $mgrToken = $this->tokenOf('manager', '9000000044', ['staff.manage']);
        foreach ([$this->token, $mgrToken] as $tok) {
            $this->act('DELETE', '/staff/' . $this->owner->id, [], $tok)->assertStatus(403);
            $this->act('PUT', '/staff/' . $this->owner->id, ['name' => 'Hacked', 'mobile_number' => '9000000001', 'email' => null, 'role_id' => $this->rid($this->shop, 'viewer')], $tok)->assertStatus(403);
            $this->act('PATCH', '/staff/' . $this->owner->id . '/reactivate', [], $tok)->assertStatus(403);
        }
        $o = $this->owner->fresh();
        $this->assertTrue($o->is_active);
        $this->assertSame($this->rid($this->shop, 'owner'), (int) $o->role_id);
        $this->assertSame(1, User::where('shop_id', $this->shop->id)->where('role_id', $this->rid($this->shop, 'owner'))->where('is_active', true)->count());
        $this->act('GET', '/me', [], $this->token)->assertOk(); // the owner's phone still works
    }

    public function test_removing_a_person_ends_every_phone_session_and_token_and_can_be_undone(): void
    {
        $t1 = $this->signIn('9000000011', 'device-clerk-01');
        $t2 = $this->signIn('9000000011', 'device-clerk-02');
        $this->act('GET', '/me', [], $t1)->assertOk();
        $this->assertSame(2, $this->clerk->tokens()->count());

        $r = $this->act('DELETE', '/staff/' . $this->clerk->id)->assertOk();
        $this->assertTrue($r->json('data.staff.removed'));
        $this->assertFalse($r->json('data.staff.active'));
        $this->assertSame(0, $this->clerk->tokens()->count());
        $this->assertSame(0, MobileDeviceSession::where('user_id', $this->clerk->id)->whereNull('ended_at')->count());
        $this->assertSame(2, MobileDeviceSession::where('user_id', $this->clerk->id)->where('ended_reason', 'staff_deactivated')->count());
        $this->act('GET', '/me', [], $t1)->assertStatus(401);
        $this->act('GET', '/staff', [], $t2)->assertStatus(401);
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $this->shop->id, 'action' => 'staff_terminated', 'model_id' => $this->clerk->id]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => '9000000011', 'password' => self::PASS, 'device_id' => 'device-clerk-03', 'platform' => 'android'])->assertStatus(422); // cannot sign in again
        $this->act('DELETE', '/staff/' . $this->clerk->id)->assertOk(); // already removed: a quiet repeat

        $this->act('PATCH', '/staff/' . $this->clerk->id . '/reactivate')->assertOk()->assertJsonPath('data.staff.active', true);
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $this->shop->id, 'action' => 'staff_reactivated', 'model_id' => $this->clerk->id]);
        $this->signIn('9000000011', 'device-clerk-04');
        $this->act('PATCH', '/staff/' . $this->clerk->id . '/reactivate')->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule'); // already active
    }

    public function test_removing_a_person_on_the_website_ends_their_phone_sessions_too(): void
    {
        $t = $this->signIn('9000000011', 'device-clerk-01');
        $this->act('GET', '/me', [], $t)->assertOk();
        $this->app['auth']->forgetGuards();
        auth()->shouldUse('web');
        $this->actingAs($this->owner, 'web')->delete('/staff/' . $this->clerk->id)->assertRedirect();
        \App\Support\TenantContext::clear();
        $this->assertFalse($this->clerk->fresh()->is_active);
        $this->assertSame(0, $this->clerk->tokens()->count());
        $this->assertSame(0, MobileDeviceSession::where('user_id', $this->clerk->id)->whereNull('ended_at')->count());
        $this->act('GET', '/me', [], $t)->assertStatus(401);
    }

    public function test_a_signed_out_phone_or_a_closed_shop_gets_the_usual_codes(): void
    {
        $this->act('GET', '/staff')->assertOk();
        $this->act('GET', '/roles')->assertOk();
        $this->shop->forceFill(['status' => 'suspended'])->save();
        $this->act('GET', '/staff')->assertStatus(403)->assertJsonPath('errors.0.code', 'shop_suspended');
        $this->act('GET', '/roles')->assertStatus(403)->assertJsonPath('errors.0.code', 'shop_suspended');
        $this->act('POST', '/staff', $this->body())->assertStatus(403)->assertJsonPath('errors.0.code', 'shop_suspended');
        $this->shop->forceFill(['status' => 'active'])->save();
        MobileDeviceSession::where('user_id', $this->owner->id)->update(['ended_at' => now(), 'ended_reason' => 'revoked']);
        $this->act('GET', '/staff')->assertStatus(401)->assertJsonPath('errors.0.code', 'session_revoked');
        $this->act('PATCH', '/roles/' . $this->rid($this->shop, 'staff'), ['permissions' => []])->assertStatus(401);
    }

    public function test_another_shops_people_are_a_404_everywhere(): void
    {
        foreach ([['PUT', '/staff/' . $this->stranger->id, ['name' => 'X', 'mobile_number' => '9000000099', 'email' => null, 'role_id' => $this->rid($this->shop, 'staff')]],
            ['DELETE', '/staff/' . $this->stranger->id, []], ['PATCH', '/staff/' . $this->stranger->id . '/reactivate', []], ['GET', '/staff/' . $this->stranger->id, []]] as [$m, $p, $b]) {
            $this->act($m, $p, $b)->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        }
        $this->assertTrue($this->stranger->fresh()->is_active);
        $this->assertSame('Far Clerk', $this->stranger->fresh()->name);
    }

    public function test_roles_and_the_full_permission_catalogue(): void
    {
        $r = $this->act('GET', '/roles')->assertOk();
        $roles = collect($r->json('data.roles'));
        $this->assertSame($this->shop->id, (int) Role::withoutTenant()->find($roles->first()['id'])->shop_id);
        $this->assertEqualsCanonicalizing(Role::withoutTenant()->where('shop_id', $this->shop->id)->pluck('id')->all(), $roles->pluck('id')->all()); // none of the other shop's roles
        $owner = $roles->firstWhere('name', 'owner');
        $this->assertTrue($owner['is_owner']);
        $this->assertTrue($owner['is_mine']);
        $this->assertFalse($owner['editable']);
        $this->assertTrue($roles->firstWhere('name', 'staff')['editable']);
        $items = collect($r->json('data.permissions'))->pluck('items')->flatten(1);
        $this->assertSame(Permission::count(), $items->count());
        $this->assertSame(Permission::count(), $r->json('data.total'));
        $this->assertContains('staff.manage', $items->pluck('name')->all());
        $this->assertSame([], $items->where('grantable', false)->all()); // the owner holds everything
        $this->assertEqualsCanonicalizing(Permission::whereIn('name', ['dhiran.view', 'dhiran.create', 'dhiran.pay'])->pluck('id')->all(), $roles->firstWhere('name', 'staff')['permission_ids']);
    }

    public function test_save_a_roles_permissions_with_the_webs_audit(): void
    {
        $staff = $this->rid($this->shop, 'staff');
        $ids = [$this->pid('dhiran.view'), $this->pid('dhiran.release')];
        $r = $this->act('PATCH', '/roles/' . $staff, ['permissions' => $ids])->assertOk();
        $this->assertEqualsCanonicalizing($ids, $r->json('data.role.permission_ids'));
        $this->assertEqualsCanonicalizing($ids, Role::withoutTenant()->find($staff)->permissions()->pluck('permissions.id')->all());
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $this->shop->id, 'action' => 'role_permissions_updated', 'model_id' => $staff]);
        $this->act('PATCH', '/roles/' . $staff, ['permissions' => []])->assertOk(); // an explicit empty list is a real "none"
        $this->assertSame(0, Role::withoutTenant()->find($staff)->permissions()->count());
    }

    public function test_role_edits_refuse_bad_input_the_owner_role_other_shops_and_your_own_role(): void
    {
        $staff = $this->rid($this->shop, 'staff');
        $before = Role::withoutTenant()->find($staff)->permissions()->pluck('permissions.id')->sort()->values()->all();
        $this->act('PATCH', '/roles/' . $staff, [])->assertStatus(422);                                         // a missing list never wipes a role
        $this->act('PATCH', '/roles/' . $staff, ['permissions' => 'all'])->assertStatus(422);
        $this->act('PATCH', '/roles/' . $staff, ['permissions' => [[1]]])->assertStatus(422);
        $this->act('PATCH', '/roles/' . $staff, ['permissions' => [99999999]])->assertStatus(422);
        $this->assertSame($before, Role::withoutTenant()->find($staff)->permissions()->pluck('permissions.id')->sort()->values()->all());

        $ownerRole = $this->rid($this->shop, 'owner');
        $ownerBefore = Role::withoutTenant()->find($ownerRole)->permissions()->count();
        $this->act('PATCH', '/roles/' . $ownerRole, ['permissions' => []])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame($ownerBefore, Role::withoutTenant()->find($ownerRole)->permissions()->count()); // the owner keeps every permission

        $farRole = $this->rid($this->far, 'staff');
        $this->act('PATCH', '/roles/' . $farRole, ['permissions' => []])->assertStatus(404);
        $this->assertGreaterThan(0, Role::withoutTenant()->find($farRole)->permissions()->count());
        $this->act('PATCH', '/roles/99999999', ['permissions' => []])->assertStatus(404);
    }

    public function test_roles_cannot_be_widened_beyond_what_the_editor_holds(): void
    {
        $mgr = $this->tokenOf('manager', '9000000045', ['settings.edit']); // manager lacks dhiran.audit and staff.manage
        $staff = $this->rid($this->shop, 'staff');
        $base = Role::withoutTenant()->find($staff)->permissions()->pluck('permissions.id')->all();
        $cat = collect($this->act('GET', '/roles', [], $mgr)->assertOk()->json('data.permissions'))->pluck('items')->flatten(1);
        $this->assertFalse($cat->firstWhere('name', 'dhiran.audit')['grantable']);
        $this->assertTrue($cat->firstWhere('name', 'dhiran.release')['grantable']);
        $this->assertFalse(collect($this->act('GET', '/roles', [], $mgr)->json('data.roles'))->firstWhere('name', 'manager')['editable']); // their own role

        $this->act('PATCH', '/roles/' . $staff, ['permissions' => array_merge($base, [$this->pid('dhiran.audit')])], $mgr)->assertStatus(403);
        $this->act('PATCH', '/roles/' . $staff, ['permissions' => array_merge($base, [$this->pid('staff.manage')])], $mgr)->assertStatus(403);
        $this->assertEqualsCanonicalizing($base, Role::withoutTenant()->find($staff)->permissions()->pluck('permissions.id')->all());
        $this->act('PATCH', '/roles/' . $staff, ['permissions' => array_merge($base, [$this->pid('dhiran.release')])], $mgr)->assertOk();
        $this->act('PATCH', '/roles/' . $this->rid($this->shop, 'manager'), ['permissions' => []], $mgr)->assertStatus(403);   // your own role
        $super = $this->superRole();
        $this->act('PATCH', '/roles/' . $super->id, ['permissions' => []], $mgr)->assertStatus(403);                            // a role stronger than yours
        $this->assertGreaterThan(0, $super->permissions()->count());
    }

    public function test_create_rechecks_the_limit_inside_the_locked_section(): void
    {
        $this->act('DELETE', '/staff/' . $this->clerk->id)->assertOk();
        $plan = Plan::where('code', 'dhiran_yearly')->firstOrFail();
        $plan->forceFill(['features' => array_merge($plan->features ?? [], ['staff_limit' => 1])])->save();
        $this->act('POST', '/staff', $this->body())->assertStatus(201); // at the limit now

        // a request that passed the controller's early check before the first one finished lands here: the guard inside create() must refuse it
        $before = User::count();
        try {
            \App\Support\TenantContext::runFor((int) $this->shop->id, fn () => \App\Services\StaffAdmin::create($this->owner, ['name' => 'Late', 'mobile_number' => '9000000033', 'email' => null, 'password' => self::NEW_PASS, 'role_id' => $this->rid($this->shop, 'staff')]));
            $this->fail('the staff limit was not enforced');
        } catch (\App\Services\StaffLimitReached $e) {
            $this->assertSame(\App\Services\StaffAdmin::blockedMessage($this->shop), $e->getMessage());
        }
        $this->assertSame($before, User::count());
        $this->assertNull(User::where('mobile_number', '9000000033')->first());
    }
}
