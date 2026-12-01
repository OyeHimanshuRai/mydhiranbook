<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GET /api/mobile/v1/loans: the web list's filters and tenant scope, money formatted by the server, errors in the envelope. */
class MobileLoansTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'List Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'l@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
    }

    private function loan(Shop $shop, string $first, string $mobile, float $principal = 50000, ?string $status = null): \App\Models\Dhiran\DhiranLoan
    {
        return TenantContext::runFor($shop->id, function () use ($shop, $first, $mobile, $principal, $status) {
            $c = Customer::create(['first_name' => $first, 'last_name' => 'Test', 'mobile' => $mobile]);
            $loan = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => $principal, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]);
            if ($status) { $loan->forceFill(['status' => $status])->saveQuietly(); }
            return $loan->fresh();
        });
    }

    private function token(string $email = 'l@x.test', string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function list(string $token, string $query = '')
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/loans' . $query);
    }

    public function test_lists_this_shops_loans_newest_first_with_server_formatted_money(): void
    {
        $a = $this->loan($this->shop, 'Asha', '9000000801', 100000);
        $b = $this->loan($this->shop, 'Bela', '9000000802', 50000);
        $r = $this->list($this->token())->assertOk()->assertJsonPath('errors', []);
        $this->assertSame([$b->id, $a->id], array_column($r->json('data.loans'), 'id'));
        $row = $r->json('data.loans.1');
        $this->assertSame('1,00,000.00', ltrim($row['principal_formatted'], '₹'));
        $this->assertSame('100000.00', $row['principal']);
        $this->assertSame('Asha Test', $row['customer']['name']);
        $this->assertSame(['current' => 1, 'last' => 1, 'per_page' => 20, 'total' => 2], $r->json('data.page'));
        $this->assertArrayHasKey('active', $r->json('data.statuses'));
    }

    public function test_search_and_status_filters_work_like_the_web_and_bad_values_are_envelope_errors(): void
    {
        $this->loan($this->shop, 'Asha', '9000000801');
        $this->loan($this->shop, 'Bela', '9000000802', 50000, 'closed');
        $t = $this->token();
        $this->assertSame(['Asha Test'], array_column(array_column($this->list($t, '?search=asha')->json('data.loans'), 'customer'), 'name'));
        $this->assertSame(['Bela Test'], array_column(array_column($this->list($t, '?status=closed')->json('data.loans'), 'customer'), 'name'));
        $this->assertSame([], $this->list($t, '?search=nobody')->json('data.loans'));
        $this->list($t, '?status=bogus')->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', 'status');
        // odd paging input never errors or widens the page: unknown per_page falls back to 20, junk page to 1
        $this->assertSame(20, $this->list($t, '?per_page=100000')->assertOk()->json('data.page.per_page'));
        $this->assertSame(1, $this->list($t, '?page=abc')->assertOk()->json('data.page.current'));
        $this->assertSame(1, $this->list($t, '?page=-5')->assertOk()->json('data.page.current'));
        $this->list($t, '?search=' . str_repeat('x', 101))->assertStatus(422)->assertJsonPath('errors.0.field', 'search');
        $this->list($t, '?search[]=a')->assertStatus(422);
    }

    public function test_another_shops_loans_never_appear_and_paging_follows_per_page(): void
    {
        $other = self::createDhiranShop(['name' => 'Other Co']);
        $this->loan($other, 'Stranger', '9000000899');
        foreach (range(1, 12) as $i) { $this->loan($this->shop, "N$i", '90000009' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)); }
        $t = $this->token();
        $r = $this->list($t, '?per_page=10')->assertOk();
        $this->assertCount(10, $r->json('data.loans'));
        $this->assertSame(12, $r->json('data.page.total'));
        $this->assertSame(2, $r->json('data.page.last'));
        $names = array_merge(array_column(array_column($r->json('data.loans'), 'customer'), 'name'), array_column(array_column($this->list($t, '?per_page=10&page=2')->json('data.loans'), 'customer'), 'name'));
        $this->assertNotContains('Stranger Test', $names);
    }

    public function test_a_user_without_view_permission_gets_forbidden_in_the_envelope(): void
    {
        $role = new Role(); $role->forceFill(['name' => 'no_view_test', 'display_name' => 'None', 'shop_id' => $this->shop->id])->save();
        User::create(['mobile_number' => '9000000810', 'email' => 'nv@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true,
            'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $this->list($this->token('nv@x.test', 'device-bbbbbbbb'))->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/loans')->assertStatus(401)->assertJsonPath('errors.0.code', 'unauthenticated');
    }
}
