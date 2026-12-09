<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Models\IdempotencyKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone money actions: same service rules as the web, recorded once (idempotency), refused requests leave nothing and release their key. */
class MobilePaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Pay Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'p@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('p@x.test');
    }

    private function login(string $email, string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    /** An ACTIVE loan: 50,000 principal, 500 interest outstanding, no lock period. */
    private function activeLoan(?Shop $shop = null, string $mobile = '9000000901', array $over = []): DhiranLoan
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, function () use ($shop, $mobile, $over) {
            $c = Customer::create(['first_name' => 'Pay', 'last_name' => 'Test', 'mobile' => $mobile]);
            $loan = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'min_lock_months' => 0]);
            $loan->forceFill($over + ['status' => 'active', 'outstanding_interest' => 500, 'min_lock_months' => 0])->saveQuietly();
            return $loan->fresh();
        });
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function payments(DhiranLoan $loan): int { return DhiranPayment::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->count(); }
    private function keys(): int { return IdempotencyKey::where('key', 'like', 'mobile:%')->count(); }

    public function test_pay_interest_records_once_through_the_service_and_returns_the_new_state(): void
    {
        $loan = $this->activeLoan();
        $before = $this->payments($loan);
        $r = $this->act('POST', "/loans/{$loan->id}/pay-interest", ['amount' => 200, 'payment_method' => 'upi', 'idempotency_key' => 'key-pay-0001'])->assertOk()->assertJsonPath('data.replayed', false);
        $this->assertSame($before + 1, $this->payments($loan));
        $this->assertSame('300.00', $r->json('data.loan.money.outstanding_interest'));
        $this->assertSame('₹200.00', $r->json('data.payment.amount_formatted'));
        $this->assertSame('upi', DhiranPayment::withoutGlobalScopes()->findOrFail($r->json('data.payment.id'))->payment_method);
        $this->assertSame(1, $this->keys());
        // the audit trail and the cash book, exactly as for a web payment, under the signed-in person
        $pid = $r->json('data.payment.id');
        $event = \App\Models\Dhiran\LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('event', 'like', 'payment.%')->latest('id')->first();
        $this->assertNotNull($event, 'a loan activity line for the payment');
        $this->assertSame($this->owner->name, $event->actor_name);
        $this->assertSame($this->owner->id, (int) $event->user_id);
        $this->assertTrue(\App\Models\Dhiran\DhiranCashEntry::withoutGlobalScopes()->where('dhiran_payment_id', $pid)->where('type', 'in')->exists(), 'a cash-book line for the payment');
    }

    public function test_the_same_request_again_is_replayed_not_recorded_twice_and_other_values_are_a_conflict(): void
    {
        $loan = $this->activeLoan();
        $body = ['amount' => 200, 'payment_method' => 'cash', 'idempotency_key' => 'key-pay-0002'];
        $first = $this->act('POST', "/loans/{$loan->id}/pay-interest", $body)->assertOk();
        $after = $this->payments($loan);
        $again = $this->act('POST', "/loans/{$loan->id}/pay-interest", $body)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame($after, $this->payments($loan), 'a retry never records a second payment');
        $this->assertSame($first->json('data.payment.id'), $again->json('data.payment.id'));
        $this->assertSame('300.00', $again->json('data.loan.money.outstanding_interest'), 'the replay shows the current state');
        $this->act('POST', "/loans/{$loan->id}/pay-interest", ['amount' => 250] + $body)->assertStatus(409)->assertJsonPath('errors.0.code', 'idempotency_conflict');
        $this->assertSame($after, $this->payments($loan));
        // the same key on another loan or another action is a different request
        $other = $this->activeLoan(null, '9000000902');
        $this->act('POST', "/loans/{$other->id}/pay-interest", $body)->assertStatus(409);
        $this->assertSame(1, $this->keys());
    }

    public function test_a_refused_request_records_nothing_and_releases_its_key_so_the_corrected_one_goes_through(): void
    {
        $loan = $this->activeLoan();
        $before = $this->payments($loan);
        $this->act('POST', "/loans/{$loan->id}/repay", ['amount' => 60000, 'idempotency_key' => 'key-pay-0003'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame($before, $this->payments($loan));
        $this->assertSame(0, $this->keys(), 'a refused request must not keep its key');
        $r = $this->act('POST', "/loans/{$loan->id}/repay", ['amount' => 1000, 'idempotency_key' => 'key-pay-0003'])->assertOk();
        $this->assertSame('49,500.00', ltrim($r->json('data.loan.money.outstanding_principal_formatted'), '₹'), 'a repayment clears the 500 interest first, then reduces principal (the service order, as on the web)');
        $this->assertSame('0.00', $r->json('data.loan.money.outstanding_interest'));
        $this->assertSame($before + 1, $this->payments($loan));
    }

    public function test_bad_input_is_a_validation_error_and_never_records_anything(): void
    {
        $loan = $this->activeLoan();
        $before = $this->payments($loan);
        $k = 'key-bad-000';
        foreach ([
            ['amount' => null, 'amount_field' => 'amount'], ['amount' => 0, 'amount_field' => 'amount'], ['amount' => -5, 'amount_field' => 'amount'], ['amount' => 'abc', 'amount_field' => 'amount'],
            ['amount' => [100], 'amount_field' => 'amount'], ['amount' => '12.345', 'amount_field' => 'amount'], ['amount' => 1e12, 'amount_field' => 'amount'], ['amount' => 100, 'payment_method' => 'crypto', 'amount_field' => 'payment_method'],
        ] as $i => $c) {
            $field = $c['amount_field']; unset($c['amount_field']);
            $this->act('POST', "/loans/{$loan->id}/pay-interest", $c + ['idempotency_key' => $k . $i])->assertStatus(422)->assertJsonPath('errors.0.field', $field);
        }
        foreach (['', 'short', 'has space key', str_repeat('a', 65), 'bad/slash/key'] as $bad) {
            $this->act('POST', "/loans/{$loan->id}/pay-interest", ['amount' => 100, 'idempotency_key' => $bad])->assertStatus(422)->assertJsonPath('errors.0.field', 'idempotency_key');
        }
        $this->act('POST', "/loans/{$loan->id}/pay-interest", ['amount' => 100])->assertStatus(422)->assertJsonPath('errors.0.field', 'idempotency_key');
        $this->assertSame($before, $this->payments($loan));
        $this->assertSame(0, $this->keys());
    }

    public function test_without_pay_permission_it_is_forbidden_and_burns_no_key_and_another_shops_loan_is_not_found(): void
    {
        $loan = $this->activeLoan();
        $role = new Role(); $role->forceFill(['name' => 'view_only_test', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000000910', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $viewer = $this->login('v@x.test', 'device-bbbbbbbb');
        $this->act('POST', "/loans/{$loan->id}/pay-interest", ['amount' => 100, 'idempotency_key' => 'key-viewer-01'], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('POST', "/loans/{$loan->id}/pre-close", ['idempotency_key' => 'key-viewer-02'], $viewer)->assertStatus(403);
        $this->act('GET', "/loans/{$loan->id}/pre-close-preview", [], $viewer)->assertStatus(403);
        $this->assertSame(0, $this->keys());

        $stranger = self::createDhiranShop(['name' => 'Other Pay Co']);
        $theirs = $this->activeLoan($stranger, '9000000999');
        $before = $this->payments($theirs);
        $this->act('POST', "/loans/{$theirs->id}/pay-interest", ['amount' => 100, 'idempotency_key' => 'key-cross-001'])->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        $this->act('GET', "/loans/{$theirs->id}/pre-close-preview")->assertStatus(404);
        $this->assertSame($before, $this->payments($theirs));
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->postJson("/api/mobile/v1/loans/{$loan->id}/repay", ['amount' => 1, 'idempotency_key' => 'key-notoken-01'])->assertStatus(401);
    }

    public function test_an_inactive_loan_refuses_payments_with_the_engines_own_sentence(): void
    {
        $loan = $this->activeLoan(null, '9000000903', ['status' => 'closed']);
        $this->act('POST', "/loans/{$loan->id}/pay-interest", ['amount' => 100, 'idempotency_key' => 'key-closed-001'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->act('POST', "/loans/{$loan->id}/repay", ['amount' => 100, 'idempotency_key' => 'key-closed-002'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame(0, $this->keys());
    }

    public function test_pre_close_previews_the_servers_number_closes_once_and_respects_the_lock_period(): void
    {
        $loan = $this->activeLoan();
        $prev = $this->act('GET', "/loans/{$loan->id}/pre-close-preview")->assertOk();
        $this->assertTrue($prev->json('data.allowed'));
        $this->assertNull($prev->json('data.reason'));
        $this->assertSame('0.00', $prev->json('data.unused_advance'));
        $collect = $prev->json('data.collect');
        $this->assertGreaterThanOrEqual(50500.0, (float) $collect, 'principal plus interest due');

        $body = ['payment_method' => 'cash', 'idempotency_key' => 'key-close-0001'];
        $r = $this->act('POST', "/loans/{$loan->id}/pre-close", $body)->assertOk()->assertJsonPath('data.loan.loan.status', 'closed');
        $this->assertSame($collect, number_format((float) DhiranPayment::withoutGlobalScopes()->findOrFail($r->json('data.payment.id'))->amount, 2, '.', ''), 'it collected exactly what the preview promised');
        $count = $this->payments($loan);
        $this->act('POST', "/loans/{$loan->id}/pre-close", $body)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame($count, $this->payments($loan));
        $this->act('POST', "/loans/{$loan->id}/pre-close", ['idempotency_key' => 'key-close-0002'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule'); // already closed

        $locked = $this->activeLoan(null, '9000000904', ['min_lock_months' => 3]);
        $p = $this->act('GET', "/loans/{$locked->id}/pre-close-preview")->assertOk();
        $this->assertFalse($p->json('data.allowed'));
        $this->assertNotEmpty($p->json('data.reason'));
        $this->act('POST', "/loans/{$locked->id}/pre-close", ['idempotency_key' => 'key-lock-00001'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame('active', DhiranLoan::withoutGlobalScopes()->findOrFail($locked->id)->status);
    }

    public function test_interest_preview_shows_what_is_due_today_and_matches_what_the_pay_path_accepts(): void
    {
        $loan = $this->activeLoan(null, '9000000906', ['loan_date' => today()->subDays(30)->toDateString(), 'interest_accrued_through' => today()->subDays(30)->toDateString(), 'outstanding_interest' => 0]);
        $viewer = $this->viewerToken();
        $this->act('GET', "/loans/{$loan->id}/interest-preview", [], $viewer)->assertStatus(403);
        $this->act('GET', "/loans/{$loan->id}/interest-preview", [], 'invalid-token')->assertStatus(401);

        $paymentsBefore = $this->payments($loan);
        $prev = $this->act('GET', "/loans/{$loan->id}/interest-preview")->assertOk();
        $this->assertTrue($prev->json('data.allowed'));
        $this->assertGreaterThan(0.0, (float) $prev->json('data.interest_due'), 'interest accrued to today, not the stored 0');
        $this->assertSame(\App\Support\IndianNumber::rupee((float) $prev->json('data.interest_due'), 2), $prev->json('data.interest_due_formatted'));
        $this->assertSame($prev->json('data.interest_due'), number_format((float) DhiranLoan::withoutGlobalScopes()->findOrFail($loan->id)->outstanding_interest, 2, '.', ''));
        $this->assertSame($paymentsBefore, $this->payments($loan), 'a preview records no payment');
        $this->assertSame(0, $this->keys());

        $closed = $this->activeLoan(null, '9000000907', ['status' => 'closed']);
        $c = $this->act('GET', "/loans/{$closed->id}/interest-preview")->assertOk();
        $this->assertFalse($c->json('data.allowed'));
        $this->assertSame('0.00', $c->json('data.interest_due'));

        $theirs = $this->activeLoan(self::createDhiranShop(['name' => 'Other Preview Co']), '9000000998');
        $this->act('GET', "/loans/{$theirs->id}/interest-preview")->assertStatus(404);
    }

    private function viewerToken(): string
    {
        $role = new Role(); $role->forceFill(['name' => 'view_only_prev', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000000911', 'email' => 'vp@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('vp@x.test', 'device-cccccccc');
    }

    public function test_installments_for_paid_in_advance_loans_are_collected_once_and_only_when_due(): void
    {
        $due = $this->activeLoan(null, '9000000905', ['advance_interest_months' => 3, 'interest_periods_paid' => 1, 'loan_date' => today()->subMonth()->addDays(3)->toDateString()]);
        $detail = $this->act('GET', "/loans/{$due->id}")->assertOk();
        $this->assertContains('pay_installment', $detail->json('data.actions'));
        $before = $this->payments($due);
        $body = ['payment_method' => 'cash', 'idempotency_key' => 'key-inst-00001'];
        $this->act('POST', "/loans/{$due->id}/pay-installment", $body)->assertOk()->assertJsonPath('data.replayed', false);
        $this->assertSame($before + 1, $this->payments($due));
        $this->act('POST', "/loans/{$due->id}/pay-installment", $body)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame($before + 1, $this->payments($due));

        $notDue = $this->activeLoan(null, '9000000906', ['advance_interest_months' => 3, 'interest_periods_paid' => 3, 'loan_date' => today()->toDateString()]);
        $this->assertNotContains('pay_installment', $this->act('GET', "/loans/{$notDue->id}")->json('data.actions'));
        $this->act('POST', "/loans/{$notDue->id}/pay-installment", ['idempotency_key' => 'key-inst-00002'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $plain = $this->activeLoan(null, '9000000907');
        $this->assertNotContains('pay_installment', $this->act('GET', "/loans/{$plain->id}")->json('data.actions'));
        $this->act('POST', "/loans/{$plain->id}/pay-installment", ['idempotency_key' => 'key-inst-00003'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
    }

    public function test_money_writes_are_throttled_per_user(): void
    {
        $loan = $this->activeLoan();
        foreach (range(1, 20) as $i) { $this->act('POST', "/loans/{$loan->id}/repay", ['amount' => 'x', 'idempotency_key' => "key-throttle-$i-aaaa"])->assertStatus(422); }
        $this->act('POST', "/loans/{$loan->id}/repay", ['amount' => 'x', 'idempotency_key' => 'key-throttle-21-aaaa'])->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
    }
}
