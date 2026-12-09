<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GET /api/mobile/v1/loans/{loan}: whitelisted fields, server-formatted money, server-decided actions, no PII, tenant-locked. */
class MobileLoanDetailTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private const PAN = 'ABCDE1234F';
    private const ID_NUMBER = '556677889900';
    private const KYC_AADHAAR = '443322110099';
    private const KYC_PAN = 'ZZZZZ9999Z';
    private Shop $shop;
    private int $devices = 0;
    private int $customers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Detail Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        self::userWithRole($this->shop, ['name' => 'O', 'email' => 'owner@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
    }

    private function loan(Shop $shop, string $status = 'active', float $principal = 125000): DhiranLoan
    {
        return TenantContext::runFor($shop->id, function () use ($shop, $status, $principal) {
            $c = Customer::create(['first_name' => 'Asha', 'last_name' => 'Detail', 'mobile' => '90000009' . str_pad((string) ++$this->customers, 2, '0', STR_PAD_LEFT), 'pan' => self::PAN, 'id_number' => self::ID_NUMBER]);
            $loan = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => $principal, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]);
            $loan->forceFill(['status' => $status, 'outstanding_principal' => $principal, 'outstanding_interest' => 1234.5, 'outstanding_penalty' => 0,
                'kyc_aadhaar' => self::KYC_AADHAAR, 'kyc_pan' => self::KYC_PAN])->saveQuietly();
            return $loan->fresh();
        });
    }

    private function makeUser(string $email, string $role): void
    {
        self::userWithRole($this->shop, ['name' => $role, 'email' => $email, 'password' => self::PASS, 'email_verified_at' => now()], $role);
    }

    private function detail(string $email, DhiranLoan|int $loan)
    {
        $token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => 'device-detail-' . ++$this->devices, 'platform' => 'android'])->assertOk()->json('data.token');
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/loans/' . ($loan instanceof DhiranLoan ? $loan->id : $loan));
    }

    public function test_the_loan_carries_its_interest_and_penalty_terms_in_words(): void
    {
        $loan = $this->loan($this->shop);

        $terms = $this->detail('owner@x.test', $loan)->assertOk()->json('data.terms');

        $this->assertStringContainsString('monthly rate ÷ 30', $terms['interest']);
        $this->assertArrayHasKey('penalty', $terms);
    }

    private function payment(DhiranLoan $loan, string $date, string $type, float $amount): void
    {
        TenantContext::runFor($loan->shop_id, fn () => DhiranPayment::record([
            'shop_id' => $loan->shop_id, 'dhiran_loan_id' => $loan->id, 'payment_date' => $date, 'type' => $type, 'amount' => $amount, 'direction' => 'in',
            'payment_method' => 'upi', 'interest_component' => $amount, 'penalty_component' => 0, 'principal_component' => 0, 'processing_fee_component' => 0,
            'outstanding_principal_after' => $loan->principal_amount, 'outstanding_interest_after' => 0, 'outstanding_penalty_after' => 0, 'notes' => "Test $type",
            'created_by' => $loan->created_by,
        ]));
    }

    public function test_own_loan_returns_exact_and_formatted_money_and_whitelisted_fields(): void
    {
        $loan = $this->loan($this->shop);
        $r = $this->detail('owner@x.test', $loan)->assertOk()->assertJsonPath('errors', []);
        $d = $r->json('data');
        $this->assertSame(['loan', 'customer', 'money', 'items', 'payments', 'evidence', 'installment', 'terms', 'actions', 'disabled_actions', 'activity'], array_keys($d));
        $this->assertSame($loan->id, $d['loan']['id']);
        $this->assertSame($loan->loan_number, $d['loan']['number']);
        $this->assertSame('Active', $d['loan']['status_label']);
        $this->assertSame('2.00', $d['loan']['interest_rate_monthly']);
        $this->assertSame('6000.00', $d['loan']['gold_rate_at_pledge']);
        $this->assertSame('125000.00', $d['money']['principal']);
        $this->assertSame('₹1,25,000.00', $d['money']['principal_formatted']);
        $this->assertSame('1234.50', $d['money']['outstanding_interest']);
        $this->assertSame('₹1,234.50', $d['money']['outstanding_interest_formatted']);
        $this->assertSame('126234.50', $d['money']['total_outstanding']);
        $this->assertSame('₹1,26,234.50', $d['money']['total_outstanding_formatted']);
        $this->assertSame(['id', 'name', 'mobile', 'has_photo'], array_keys($d['customer']));
        $this->assertSame('Asha Detail', $d['customer']['name']);
        $this->assertSame('Chain', $d['items'][0]['description']);
        $this->assertSame('gold', $d['items'][0]['metal']);
        $this->assertSame('50.000', $d['items'][0]['gross_weight']);
        $this->assertSame('22K', $d['items'][0]['purity_label']);
        $this->assertNull($d['installment']); // not paid in advance
        $this->assertTrue($r->headers->has('Cache-Control'));
    }

    public function test_response_never_contains_pan_id_number_kyc_or_file_internals(): void
    {
        $loan = $this->loan($this->shop);
        $body = $this->detail('owner@x.test', $loan)->assertOk()->getContent();
        foreach ([self::PAN, self::ID_NUMBER, self::KYC_AADHAAR, self::KYC_PAN] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        foreach (['kyc_', 'file_path', 'user_agent', 'idempotency', '"ip"', '"pan"', 'id_number'] as $word) {
            $this->assertStringNotContainsString($word, $body);
        }
    }

    public function test_another_shops_loan_is_a_404_envelope(): void
    {
        $other = self::createDhiranShop(['name' => 'Other Detail Co']);
        $theirs = $this->loan($other);
        $this->detail('owner@x.test', $theirs)->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        $this->app['auth']->forgetGuards();
        $this->detail('owner@x.test', 99999999)->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
    }

    public function test_no_view_permission_is_forbidden_and_no_token_is_unauthenticated(): void
    {
        $loan = $this->loan($this->shop);
        $role = new Role(); $role->forceFill(['name' => 'no_view_detail', 'display_name' => 'None', 'shop_id' => $this->shop->id])->save();
        User::create(['mobile_number' => '9000000911', 'email' => 'nv@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true,
            'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $this->detail('nv@x.test', $loan)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/loans/' . $loan->id)->assertStatus(401)->assertJsonPath('errors.0.code', 'unauthenticated');
    }

    public function test_payments_come_latest_first(): void
    {
        $loan = $this->loan($this->shop);
        $this->payment($loan, today()->subDays(10)->toDateString(), 'interest', 100);
        $this->payment($loan, today()->subDays(2)->toDateString(), 'interest', 200);
        $this->payment($loan, today()->subDays(5)->toDateString(), 'interest', 300);
        $rows = $this->detail('owner@x.test', $loan)->assertOk()->json('data.payments');
        $dates = array_column($rows, 'date');
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates);
        $this->assertSame(['200.00', '300.00', '100.00'], array_slice(array_column(array_filter($rows, fn ($p) => $p['type'] === 'interest'), 'amount'), 0, 3));
        $this->assertSame(['id', 'date', 'type', 'type_label', 'method', 'method_label', 'amount', 'amount_formatted', 'principal', 'principal_formatted', 'interest', 'interest_formatted', 'penalty', 'penalty_formatted'], array_keys($rows[0]));
    }

    public function test_actions_follow_loan_status_and_permissions(): void
    {
        $active = $this->dueForRenewal($this->loan($this->shop));
        $this->makeUser('viewer@x.test', 'viewer');
        $this->makeUser('cashier@x.test', 'cashier');

        $owner = $this->detail('owner@x.test', $active)->assertOk()->json('data.actions');
        foreach (['pay_interest', 'repay', 'release_item', 'renew', 'pre_close'] as $a) { $this->assertContains($a, $owner); }
        foreach (['activate', 'cancel'] as $a) { $this->assertNotContains($a, $owner); }

        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->detail('viewer@x.test', $active)->assertOk()->json('data.actions')); // view only: no write action
        $this->app['auth']->forgetGuards();
        $this->assertEqualsCanonicalizing(['pay_interest', 'repay', 'pre_close'], $this->detail('cashier@x.test', $active)->assertOk()->json('data.actions')); // pay, not renew/release

        $this->app['auth']->forgetGuards();
        $pending = $this->loan($this->shop, 'pending_evidence');
        $p = $this->detail('owner@x.test', $pending)->assertOk()->json('data');
        $this->assertContains('cancel', $p['actions']);
        $this->assertNotContains('activate', $p['actions']); // no photo / ID proof yet: the server will not offer activation
        $this->assertNotContains('pay_interest', $p['actions']);
        $this->assertFalse($p['evidence']['ok']);

        $this->app['auth']->forgetGuards();
        $closed = $this->loan($this->shop, 'closed');
        $c = $this->detail('owner@x.test', $closed)->assertOk()->json('data');
        $this->assertSame([], $c['actions']);
        $this->assertSame('0.00', $c['money']['total_outstanding']); // a finished loan owes nothing
    }

    public function test_activity_log_only_for_dhiran_audit(): void
    {
        $loan = $this->loan($this->shop);
        $this->makeUser('manager@x.test', 'manager'); // every permission except dhiran.audit

        $withAudit = $this->detail('owner@x.test', $loan)->assertOk()->json('data.activity');
        $this->assertIsArray($withAudit);
        $this->assertLessThanOrEqual(12, count($withAudit));
        foreach ($withAudit as $line) {
            $this->assertSame(['when', 'who', 'category', 'summary'], array_keys($line));
            $this->assertNotSame('system', $line['category']);
        }

        $this->app['auth']->forgetGuards();
        $this->assertNull($this->detail('manager@x.test', $loan)->assertOk()->json('data.activity'));
    }
}
