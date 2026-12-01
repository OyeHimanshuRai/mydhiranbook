<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone reports: password unlock per device session (423 until then), the web reports' rows and totals, never another shop's data. */
class MobileReportsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Rep Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        self::userWithRole($this->shop, ['name' => 'O', 'email' => 'r@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('r@x.test');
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

    private function unlock(?string $token = null): void
    {
        $this->act('POST', '/reports/unlock', ['password' => self::PASS], $token)->assertOk()->assertJsonPath('data.unlocked', true);
    }

    private function activeLoan(Shop $shop, string $mobile, array $over = []): DhiranLoan
    {
        return TenantContext::runFor($shop->id, function () use ($shop, $mobile, $over) {
            $c = Customer::create(['first_name' => 'Rep', 'last_name' => 'Test', 'mobile' => $mobile, 'pan' => 'ABCDE1234F']);
            $loan = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'min_lock_months' => 0]);
            $loan->forceFill($over + ['status' => 'active', 'outstanding_interest' => 500, 'min_lock_months' => 0])->saveQuietly();
            return $loan->fresh();
        });
    }

    private function payInterest(DhiranLoan $loan, string $token, string $key): void
    {
        $this->act('POST', "/loans/{$loan->id}/pay-interest", ['amount' => 200, 'payment_method' => 'upi', 'idempotency_key' => $key], $token)->assertOk();
    }

    public function test_it_needs_a_token_and_the_reports_permission(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/reports')->assertStatus(401);
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/reports/unlock', ['password' => self::PASS])->assertStatus(401);
        $role = new Role(); $role->forceFill(['name' => 'view_only_rep', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000000940', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $viewer = $this->login('v@x.test', 'device-bbbbbbbb');
        $this->act('POST', '/reports/unlock', ['password' => self::PASS], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('GET', '/reports', [], $viewer)->assertStatus(403);
        $this->act('GET', '/reports/active', [], $viewer)->assertStatus(403);
    }

    public function test_five_wrong_unlock_passwords_lock_the_guessing_out_even_for_the_right_one(): void
    {
        $sid = \App\Models\MobileDeviceSession::withoutGlobalScopes()->value('id');
        for ($i = 0; $i < 5; $i++) { \Illuminate\Support\Facades\RateLimiter::hit('report-unlock-fails:' . $sid, 900); }
        $this->act('POST', '/reports/unlock', ['password' => self::PASS])->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
        $this->act('GET', '/reports/active')->assertStatus(423);
    }

    public function test_reports_are_locked_until_the_password_is_entered(): void
    {
        foreach (['/reports', '/reports/active', '/reports/cashbook'] as $p) {
            $this->act('GET', $p)->assertStatus(423)->assertJsonPath('errors.0.code', 'report_locked');
        }
        $this->unlock();
        $this->act('GET', '/reports')->assertOk();
    }

    public function test_a_wrong_or_malformed_password_is_a_validation_error_and_unlocks_nothing(): void
    {
        foreach ([['password' => 'nope-nope'], ['password' => ''], [], ['password' => ['x']], ['password' => str_repeat('a', 201)]] as $body) {
            $this->act('POST', '/reports/unlock', $body)->assertStatus(422)->assertJsonPath('errors.0.field', 'password');
        }
        $this->act('GET', '/reports')->assertStatus(423);
    }

    public function test_unlock_is_throttled_per_person(): void
    {
        for ($i = 0; $i < 5; $i++) { $this->act('POST', '/reports/unlock', ['password' => 'wrong-' . $i])->assertStatus(422); }
        $this->act('POST', '/reports/unlock', ['password' => self::PASS])->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
        $this->act('GET', '/reports')->assertStatus(423);
    }

    public function test_the_unlock_is_for_this_device_only_and_signing_out_ends_it(): void
    {
        $this->unlock();
        $other = $this->login('r@x.test', 'device-zzzzzzzz');
        $this->act('GET', '/reports', [], $other)->assertStatus(423);
        $this->act('GET', '/reports')->assertOk();
        $this->act('POST', '/auth/logout')->assertOk();
        $again = $this->login('r@x.test'); // same phone, a new device session
        $this->act('GET', '/reports', [], $again)->assertStatus(423);
    }

    public function test_the_list_names_the_six_reports(): void
    {
        $this->unlock();
        $keys = array_column($this->act('GET', '/reports')->assertOk()->json('data.reports'), 'key');
        $this->assertSame(['active', 'overdue', 'interest', 'forfeiture', 'cashbook', 'profitability'], $keys);
        $this->act('GET', '/reports/nonsense')->assertStatus(404);
    }

    public function test_loan_reports_show_rows_and_totals_for_this_shop_only_and_never_id_numbers(): void
    {
        $mine = $this->activeLoan($this->shop, '9000000601');
        $late = $this->activeLoan($this->shop, '9000000602', ['maturity_date' => now()->subDays(10)->toDateString(), 'outstanding_interest' => 0]);
        $far = self::createDhiranShop(['name' => 'Far Co']);
        $theirs = $this->activeLoan($far, '9000000603');
        $this->unlock();

        $r = $this->act('GET', '/reports/active')->assertOk();
        $this->assertSame('active', $r->json('data.report'));
        $ids = array_column($r->json('data.rows'), 'id');
        $this->assertEqualsCanonicalizing([$mine->id, $late->id], $ids);
        $this->assertNotContains($theirs->id, $ids);
        $this->assertSame(2, $r->json('data.totals.count'));
        $this->assertSame('100000.00', $r->json('data.totals.principal'));
        $this->assertSame('₹1,00,000.00', $r->json('data.totals.principal_formatted'));
        $this->assertEqualsWithDelta(array_sum(array_map('floatval', array_column($r->json('data.rows'), 'outstanding'))), (float) $r->json('data.totals.outstanding'), 0.005);
        $this->assertStringNotContainsString('ABCDE1234F', $r->getContent());

        $this->assertSame([$late->id], array_column($this->act('GET', '/reports/overdue')->assertOk()->json('data.rows'), 'id'));
        $this->assertEqualsCanonicalizing([$mine->id, $late->id], array_column($this->act('GET', '/reports/profitability')->assertOk()->json('data.rows'), 'id'));
        $this->assertSame([], $this->act('GET', '/reports/forfeiture')->assertOk()->json('data.rows'));
        $this->assertSame(0, $this->act('GET', '/reports/forfeiture')->json('data.totals.items'));
    }

    public function test_interest_and_cashbook_cover_this_shops_money_only_with_the_running_balance_worked_out_by_the_server(): void
    {
        $mine = $this->activeLoan($this->shop, '9000000611');
        $far = self::createDhiranShop(['name' => 'Far Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($far->id)->update(['is_enabled' => true]);
        self::userWithRole($far, ['name' => 'F', 'email' => 'f@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $farToken = $this->login('f@x.test', 'device-ffffffff');
        $theirs = $this->activeLoan($far, '9000000612');
        $this->payInterest($mine, $this->token, 'key-rep-mine-1');
        $this->payInterest($theirs, $farToken, 'key-rep-far-01');
        $this->unlock();

        $i = $this->act('GET', '/reports/interest')->assertOk();
        $this->assertCount(1, $i->json('data.rows'));
        $this->assertSame($mine->loan_number, $i->json('data.rows.0.loan_number'));
        $this->assertSame('200.00', $i->json('data.rows.0.interest'));
        $this->assertSame('200.00', $i->json('data.totals.interest'));

        // a loan books its disbursement as money out on the day (50,000), then this test's 200 comes in; the other shop's lines never show
        $c = $this->act('GET', '/reports/cashbook')->assertOk();
        $rows = $c->json('data.rows');
        $this->assertNotEmpty($rows);
        $this->assertSame([$mine->loan_number], array_values(array_unique(array_column($rows, 'loan_number'))));
        $t = $c->json('data.totals');
        $this->assertSame('0.00', $t['opening']);
        $this->assertSame('50000.00', $t['out']);
        $this->assertGreaterThanOrEqual(200.0, (float) $t['in']);
        $this->assertEqualsWithDelta((float) $t['opening'] + (float) $t['in'] - (float) $t['out'], (float) $t['closing'], 0.005);
        $this->assertSame($t['closing'], end($rows)['balance'], 'the last running balance is the closing balance');
        $this->assertSame($t['closing_formatted'], end($rows)['balance_formatted']);
        $out = $this->act('GET', '/reports/cashbook?cash=out')->assertOk()->json('data');
        $this->assertSame(['out'], array_values(array_unique(array_column($out['rows'], 'type'))));
        $this->assertSame($t['closing'], $out['totals']['closing'], 'the in/out filter narrows rows only; balances stay those of the whole book');
    }

    public function test_bad_filters_are_validation_errors(): void
    {
        $this->unlock();
        foreach (['period=bogus', 'status[]=x', 'from=notadate', 'amount_min=abc'] as $q) {
            $this->act('GET', "/reports/active?{$q}")->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed');
        }
    }
}
