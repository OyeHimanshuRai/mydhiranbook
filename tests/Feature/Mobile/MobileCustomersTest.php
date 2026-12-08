<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** GET /api/mobile/v1/customers and /customers/{id}: web search and tenant scope, one grouped totals query, masked KYC, errors in the envelope. */
class MobileCustomersTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private const PAN = 'ABCDE1234F';
    private const ID_NUMBER = '234567890123';
    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Cust Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        self::userWithRole($this->shop, ['name' => 'O', 'email' => 'c@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
    }

    private function customer(Shop $shop, string $first, string $mobile, bool $withLoan = false, array $extra = []): Customer
    {
        return TenantContext::runFor($shop->id, function () use ($shop, $first, $mobile, $withLoan, $extra) {
            $c = Customer::create(['first_name' => $first, 'last_name' => 'Test', 'mobile' => $mobile] + $extra);
            if ($withLoan) {
                app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                    ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]);
            }
            return $c->fresh();
        });
    }

    private function token(string $email = 'c@x.test', string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function fetchApi(string $token, string $path)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/customers' . $path);
    }

    private function names($response): array
    {
        return array_column($response->json('data.customers'), 'name');
    }

    public function test_lists_only_this_shops_customers_newest_first_with_loan_totals(): void
    {
        $other = self::createDhiranShop(['name' => 'Other Co']);
        $this->customer($other, 'Stranger', '9000000899', true);
        $a = $this->customer($this->shop, 'Asha', '9000000801', true);
        $b = $this->customer($this->shop, 'Bela', '9000000802');
        $t = $this->token();
        $r = $this->fetchApi($t, '')->assertOk()->assertJsonPath('errors', []);
        $this->assertSame([$b->id, $a->id], array_column($r->json('data.customers'), 'id'));
        $row = $r->json('data.customers.1');
        $this->assertSame(['id', 'name', 'customer_code', 'mobile', 'has_photo', 'loan_state', 'pending_evidence', 'active_loans', 'outstanding', 'outstanding_formatted'], array_keys($row));
        $this->assertFalse($row['has_photo']);
        $this->assertSame(1, $row['active_loans']);
        $this->assertSame(['active_loans' => 0, 'outstanding' => '0.00'], array_intersect_key($r->json('data.customers.0'), ['active_loans' => 1, 'outstanding' => 1]));
        $this->assertGreaterThan(0, (float) $row['outstanding']);
        $this->assertSame(['current' => 1, 'last' => 1, 'per_page' => 20, 'total' => 2], $r->json('data.page'));
        // another shop's customer never shows, even when searched for by its exact mobile
        $this->assertSame([], $this->fetchApi($t, '?search=9000000899')->assertOk()->json('data.customers'));
    }

    public function test_each_row_says_the_loan_state_the_way_the_web_table_does(): void
    {
        $this->customer($this->shop, 'Never', '9000000801');
        $this->customer($this->shop, 'Open', '9000000802', true);
        $waiting = $this->customer($this->shop, 'Waiting', '9000000803', true);
        $done = $this->customer($this->shop, 'Done', '9000000804', true);
        \App\Models\Dhiran\DhiranLoan::withoutGlobalScopes()->where('customer_id', $waiting->id)->update(['status' => 'pending_evidence']);
        \App\Models\Dhiran\DhiranLoan::withoutGlobalScopes()->where('customer_id', $done->id)->update(['status' => 'closed']);

        $rows = collect($this->fetchApi($this->token(), '')->assertOk()->json('data.customers'))->keyBy('mobile');
        $this->assertSame('none', $rows['9000000801']['loan_state']);
        $this->assertSame('active', $rows['9000000802']['loan_state']);
        $this->assertSame('evidence', $rows['9000000803']['loan_state']);
        $this->assertSame(1, $rows['9000000803']['pending_evidence']);
        $this->assertSame('no_open', $rows['9000000804']['loan_state']);
    }

    public function test_search_by_name_partial_mobile_and_code_and_wildcards_are_literal(): void
    {
        $a = $this->customer($this->shop, 'Asha', '9000000801');
        $this->customer($this->shop, 'Bela', '9000000802');
        $t = $this->token();
        $this->assertSame(['Asha Test'], $this->names($this->fetchApi($t, '?search=asha')));
        $this->assertSame(['Bela Test'], $this->names($this->fetchApi($t, '?search=00802')));
        $this->assertNotEmpty($a->customer_code);
        $this->assertSame(['Asha Test'], $this->names($this->fetchApi($t, '?search=' . urlencode(strtolower($a->customer_code)))));
        $this->assertSame([], $this->names($this->fetchApi($t, '?search=nobody')));
        $this->assertSame([], $this->names($this->fetchApi($t, '?search=%25')));  // % matches nothing, not everything
        $this->assertSame([], $this->names($this->fetchApi($t, '?search=_')));
        $this->assertSame([], $this->names($this->fetchApi($t, '?search=' . urlencode('A_ha'))));
    }

    public function test_bad_search_and_paging_input_is_handled_and_pagination_meta_is_right(): void
    {
        foreach (range(1, 12) as $i) { $this->customer($this->shop, "N$i", '90000009' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)); }
        $t = $this->token();
        $r = $this->fetchApi($t, '?per_page=10')->assertOk();
        $this->assertSame(['current' => 1, 'last' => 2, 'per_page' => 10, 'total' => 12], $r->json('data.page'));
        $this->assertCount(2, $this->fetchApi($t, '?per_page=10&page=2')->json('data.customers'));
        $this->assertSame(20, $this->fetchApi($t, '?per_page=100000')->assertOk()->json('data.page.per_page'));
        $this->assertSame(20, $this->fetchApi($t, '?per_page[]=5')->assertOk()->json('data.page.per_page'));
        $this->assertSame(1, $this->fetchApi($t, '?page=abc')->assertOk()->json('data.page.current'));
        $this->assertSame(1, $this->fetchApi($t, '?page=-5')->assertOk()->json('data.page.current'));
        $this->fetchApi($t, '?search=' . str_repeat('x', 101))->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', 'search');
        $this->fetchApi($t, '?search[]=a')->assertStatus(422);
    }

    public function test_profile_shows_masked_kyc_only_and_the_customers_loans(): void
    {
        $c = $this->customer($this->shop, 'Asha', '9000000801', true, ['pan' => self::PAN, 'id_number' => self::ID_NUMBER, 'address' => '1 Main Rd', 'state_code' => '27', 'notes' => 'Regular']);
        $r = $this->fetchApi($this->token(), "/{$c->id}")->assertOk()->assertJsonPath('errors', []);
        $d = $r->json('data');
        $this->assertSame(['customer', 'summary', 'loans'], array_keys($d));
        $this->assertSame(['id', 'name', 'customer_code', 'mobile', 'address', 'state_code', 'notes', 'has_photo', 'kyc'], array_keys($d['customer']));
        $this->assertSame('Asha Test', $d['customer']['name']);
        $this->assertSame(['has_pan' => true, 'pan_masked' => '******234F', 'has_id_number' => true, 'aadhaar_masked' => 'XXXX-XXXX-0123', 'has_id_proof' => false], $d['customer']['kyc']);
        $this->assertSame(1, $d['summary']['loans_by_status']['active'] + $d['summary']['loans_by_status']['pending_evidence']);
        $this->assertSame(1, $d['summary']['total_loans']);
        $this->assertGreaterThan(0, (float) $d['summary']['outstanding']);
        $this->assertCount(1, $d['loans']);
        $this->assertSame('Asha Test', $d['loans'][0]['customer']['name']);
        $body = $r->getContent();
        $this->assertStringNotContainsString(self::PAN, $body);
        $this->assertStringNotContainsString(self::ID_NUMBER, $body);
        $this->assertStringNotContainsString('file_path', $body);
        // a customer with no KYC: nulls and false flags, not errors
        $n = $this->customer($this->shop, 'Bela', '9000000802');
        $this->assertSame(['has_pan' => false, 'pan_masked' => null, 'has_id_number' => false, 'aadhaar_masked' => null, 'has_id_proof' => false], $this->fetchApi($this->token(device: 'device-cccccccc'), "/{$n->id}")->json('data.customer.kyc'));
    }

    public function test_another_shops_customer_is_a_404_envelope(): void
    {
        $other = self::createDhiranShop(['name' => 'Other Co']);
        $theirs = $this->customer($other, 'Stranger', '9000000899');
        $this->fetchApi($this->token(), "/{$theirs->id}")->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found')->assertJsonPath('data', null);
        $this->fetchApi($this->token(device: 'device-dddddddd'), '/999999999')->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
    }

    public function test_no_permission_is_forbidden_and_no_token_is_unauthenticated(): void
    {
        $c = $this->customer($this->shop, 'Asha', '9000000801');
        $role = new Role(); $role->forceFill(['name' => 'no_view_test', 'display_name' => 'None', 'shop_id' => $this->shop->id])->save();
        User::create(['mobile_number' => '9000000810', 'email' => 'nv@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true,
            'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $t = $this->token('nv@x.test', 'device-bbbbbbbb');
        $this->fetchApi($t, '')->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->fetchApi($t, "/{$c->id}")->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/customers')->assertStatus(401)->assertJsonPath('errors.0.code', 'unauthenticated');
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson("/api/mobile/v1/customers/{$c->id}")->assertStatus(401);
    }

    public function test_listing_twelve_customers_runs_no_more_queries_than_listing_two(): void
    {
        foreach (range(1, 2) as $i) { $this->customer($this->shop, "Q$i", '90000007' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), true); }
        $t = $this->token();
        $count = function () use ($t): int {
            $this->fetchApi($t, '')->assertOk(); // warm-up: first request after login does one-off work
            $log = [];
            DB::listen(function ($q) use (&$log) { $log[] = $q->sql; });
            $this->fetchApi($t, '')->assertOk();
            return count($log);
        };
        $two = $count();
        foreach (range(3, 12) as $i) { $this->customer($this->shop, "Q$i", '90000007' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), true); }
        $this->assertCount(12, $this->fetchApi($t, '')->json('data.customers'));
        $this->assertSame($two, $count(), 'customers list must not run a query per customer');
    }
}
