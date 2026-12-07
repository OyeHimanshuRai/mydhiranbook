<?php

namespace Tests\Feature\Mobile;

use App\Models\Dhiran\DhiranSettings;
use App\Models\MobileDeviceSession;
use App\Models\Platform\Plan;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Staff and roles are managed on the website only: the phone API has no endpoint for them, and a removal on the website still reaches the phone. */
class MobileNoStaffTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;
    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Staff Co']);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'Owner', 'email' => 'o@x.test', 'mobile_number' => '9000000001', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->clerk = self::userWithRole($this->shop, ['name' => 'Sam Clerk', 'mobile_number' => '9000000011', 'password' => self::PASS, 'email_verified_at' => now()], 'staff');
    }

    private function signIn(string $mobile, string $device): string
    {
        $this->app['auth']->forgetGuards();
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $mobile, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function act(string $method, string $path, string $token)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => "Bearer $token"])->json($method, "/api/mobile/v1$path");
    }

    public function test_the_phone_api_has_no_staff_or_role_endpoints_even_for_the_owner(): void
    {
        $token = $this->signIn('9000000001', 'device-owner-01');
        foreach ([['GET', '/staff'], ['POST', '/staff'], ['GET', "/staff/{$this->clerk->id}"], ['PUT', "/staff/{$this->clerk->id}"], ['DELETE', "/staff/{$this->clerk->id}"],
            ['PATCH', "/staff/{$this->clerk->id}/reactivate"], ['GET', '/roles'], ['PATCH', '/roles/' . $this->clerk->role_id]] as [$method, $path]) {
            $this->act($method, $path, $token)->assertStatus(404);
        }
        $this->assertTrue($this->clerk->fresh()->is_active);
    }

    public function test_removing_a_person_on_the_website_ends_their_phone_sessions(): void
    {
        $token = $this->signIn('9000000011', 'device-clerk-01');
        $this->act('GET', '/me', $token)->assertOk();
        $this->app['auth']->forgetGuards();
        auth()->shouldUse('web');
        $this->actingAs($this->owner, 'web')->delete('/staff/' . $this->clerk->id)->assertRedirect();
        TenantContext::clear();
        $this->assertFalse($this->clerk->fresh()->is_active);
        $this->assertSame(0, $this->clerk->tokens()->count());
        $this->assertSame(0, MobileDeviceSession::where('user_id', $this->clerk->id)->whereNull('ended_at')->count());
        $this->act('GET', '/me', $token)->assertStatus(401);
    }

    /** A request that passed the controller's early check before a parallel add finished lands here: create() must refuse it. */
    public function test_create_rechecks_the_staff_limit_inside_the_locked_section(): void
    {
        $plan = Plan::where('code', 'dhiran_yearly')->firstOrFail();
        $plan->forceFill(['features' => array_merge($plan->features ?? [], ['staff_limit' => 1])])->save(); // the clerk fills it
        $role = (int) Role::withoutTenant()->where('shop_id', $this->shop->id)->where('name', 'staff')->value('id');
        $before = User::count();
        try {
            TenantContext::runFor((int) $this->shop->id, fn () => \App\Services\StaffAdmin::create($this->owner, ['name' => 'Late', 'mobile_number' => '9000000033', 'email' => null, 'password' => self::PASS, 'role_id' => $role]));
            $this->fail('the staff limit was not enforced');
        } catch (\App\Services\StaffLimitReached $e) {
            $this->assertSame(\App\Services\StaffAdmin::blockedMessage($this->shop), $e->getMessage());
        }
        $this->assertSame($before, User::count());
    }
}
