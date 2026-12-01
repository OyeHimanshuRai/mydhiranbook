<?php

namespace Tests\Feature\Mobile;

use App\Models\Dhiran\DhiranSettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Dhiran\Notices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone settings: read-only loan / receipt values, and the notification settings saved with the web's validation. */
class MobileSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Set Co']);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true, 'default_interest_rate_monthly' => 2.5, 'max_loan_amount' => 1000000]);
        self::userWithRole($this->shop, ['name' => 'O', 'email' => 's@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('s@x.test');
    }

    private function login(string $email, string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function good(array $over = []): array
    {
        return $over + ['popup' => false, 'days' => [2, 5, 20], 'forfeit_days' => 15, 'show' => ['pending', 'inst_late']];
    }

    private function viewerToken(): string
    {
        $role = new Role(); $role->forceFill(['name' => 'view_only_set', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000000950', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('v@x.test', 'device-bbbbbbbb');
    }

    public function test_it_needs_a_token_and_the_settings_permission(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/settings')->assertStatus(401);
        $this->withoutHeader('Authorization')->putJson('/api/mobile/v1/settings/notifications', $this->good())->assertStatus(401);
        $viewer = $this->viewerToken();
        $this->act('GET', '/settings', [], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('PUT', '/settings/notifications', $this->good(), $viewer)->assertStatus(403);
        $this->assertNotSame(15, (int) DhiranSettings::getForShop($this->shop->id)->fresh()->notices_forfeit_days);
    }

    public function test_the_values_are_this_shops_own_and_formatted_by_the_server(): void
    {
        $far = self::createDhiranShop(['name' => 'Far Co']);
        DhiranSettings::getForShop($far->id)->update(['default_interest_rate_monthly' => 9]);
        $d = $this->act('GET', '/settings')->assertOk()->json('data');
        $this->assertSame('2.50', $d['loan']['interest_rate_monthly']);
        $this->assertSame('₹10,00,000.00', $d['loan']['max_loan_amount_formatted']);
        $this->assertSame(['header_text', 'footer_text', 'terms_text', 'closure_text', 'customer_photo', 'item_photos', 'hidden_fields'], array_keys($d['receipt']));
        $this->assertSame([3, 7, 30], $d['notifications']['days']);
        $this->assertCount(count(Notices::toggles(Notices::options($this->shop->id))), $d['notifications']['toggles']);
        $this->assertTrue($d['notifications']['toggles'][0]['on']);
    }

    public function test_notifications_save_with_the_web_rules_and_show_in_the_notices(): void
    {
        $r = $this->act('PUT', '/settings/notifications', $this->good())->assertOk();
        $this->assertFalse($r->json('data.notifications.popup'));
        $this->assertSame([2, 5, 20], $r->json('data.notifications.days'));
        $this->assertSame(15, $r->json('data.notifications.forfeit_days'));
        $on = array_column(array_filter($r->json('data.notifications.toggles'), fn ($t) => $t['on']), 'key');
        $this->assertEqualsCanonicalizing(['pending', 'inst_late'], $on);
        $row = DhiranSettings::getForShop($this->shop->id)->fresh();
        $this->assertFalse($row->notices_popup);
        $this->assertSame(15, (int) $row->notices_forfeit_days);
        $this->act('GET', '/notices')->assertOk()->assertJsonPath('data.popup', false);
    }

    public function test_bad_notification_input_is_refused_and_changes_nothing(): void
    {
        $before = DhiranSettings::getForShop($this->shop->id)->fresh()->only(['notices_popup', 'notices_forfeit_days', 'notices_interest_days']);
        foreach ([
            $this->good(['popup' => 'maybe']), $this->good(['days' => [5, 5, 30]]), $this->good(['days' => [1, 2]]), $this->good(['days' => [1, 'x', 30]]),
            $this->good(['forfeit_days' => 91]), $this->good(['forfeit_days' => [5]]), $this->good(['show' => ['bogus']]), $this->good(['show' => 'pending']),
        ] as $body) {
            $this->act('PUT', '/settings/notifications', $body)->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed');
        }
        $this->act('PUT', '/settings/notifications', array_diff_key($this->good(), ['popup' => 1]))->assertStatus(422)->assertJsonPath('errors.0.field', 'popup');
        $this->assertSame($before, DhiranSettings::getForShop($this->shop->id)->fresh()->only(['notices_popup', 'notices_forfeit_days', 'notices_interest_days']));
    }

    public function test_it_changes_only_this_shop(): void
    {
        $far = self::createDhiranShop(['name' => 'Far Co']);
        DhiranSettings::getForShop($far->id);
        $this->act('PUT', '/settings/notifications', $this->good())->assertOk();
        $this->assertNotSame(15, (int) DhiranSettings::getForShop($far->id)->fresh()->notices_forfeit_days);
    }
}
