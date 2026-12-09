<?php

namespace Tests\Feature\Dhiran;

use App\Models\Customer;
use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Models\Dhiran\DhiranSettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner 2026-11-12 (smaller issues):
 *  - the same money form sent twice (double click, two tabs, browser retry) is recorded once; a key reused with
 *    different values is refused; a refused attempt frees its key; New Loan is covered too (no duplicate loan/payout);
 *  - PAN must be a real PAN (5 letters, 4 digits, 1 letter), saved in capitals;
 *  - renewal accepts card like every other Dhiran payment.
 */
class DhiranSubmitOnceTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private User $owner;
    private Customer $customer;
    private const HOST = 'http://127.0.0.1:8787';

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop([
            'name' => 'Pawn Co', 'shop_type' => 'dhiran', 'phone' => '9390016000',
            'owner_first_name' => 'O', 'owner_last_name' => 'W', 'owner_mobile' => '9390016000',
            'country' => 'India', 'gst_rate' => 3.0, 'wastage_recovery_percent' => 0,
        ]);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true, 'processing_fee_value' => 0, 'default_min_lock_months' => 0]);
        $role = new Role();
        $role->forceFill(['name' => 'owner', 'display_name' => 'Owner', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::query()->pluck('id'));
        $this->owner = User::create([
            'mobile_number' => '9390016000', 'password' => bcrypt('x'), 'realm' => 'dhiran', 'email' => 'o@example.com',
            'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id,
        ]);
        $this->customer = TenantContext::runFor($this->shop->id, fn () => Customer::create(['shop_id' => $this->shop->id, 'first_name' => 'Once', 'last_name' => 'Only', 'mobile' => '9815550001']));
    }

    private function send(string $path, array $data)
    {
        return TenantContext::runFor($this->shop->id, fn () => $this->actingAs($this->owner)->post(self::HOST . $path, $data));
    }

    private function loan(): DhiranLoan
    {
        return TenantContext::runFor($this->shop->id, fn () => app(DhiranService::class)->createLoan($this->shop, $this->customer, [[
            'description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000,
        ]], ['principal_amount' => 100000, 'gold_rate_on_date' => 6000, 'created_by' => $this->owner->id]));
    }

    private function paymentsIn(DhiranLoan $loan): int
    {
        return DhiranPayment::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('direction', 'in')->count();
    }

    public function test_the_same_payment_form_sent_twice_is_recorded_once(): void
    {
        $loan = $this->loan();
        $form = ['amount' => 5000, 'payment_method' => 'cash', 'idempotency_key' => 'form-key-0001'];

        $this->send("/dhiran/loans/{$loan->id}/repay", $form)->assertRedirect()->assertSessionHas('success');
        $this->send("/dhiran/loans/{$loan->id}/repay", $form)->assertRedirect()->assertSessionHas('success', 'Already recorded: this form was sent before.');

        $this->assertSame(1, $this->paymentsIn($loan));
        $this->assertSame(1, DhiranCashEntry::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('type', 'in')->count());

        // Same key, different amount: refused, nothing recorded.
        $this->send("/dhiran/loans/{$loan->id}/repay", ['amount' => 7000] + $form)->assertSessionHas('error');
        $this->assertSame(1, $this->paymentsIn($loan));
    }

    public function test_a_refused_attempt_frees_its_key(): void
    {
        $loan = $this->loan();
        $this->send("/dhiran/loans/{$loan->id}/repay", ['amount' => 999999, 'payment_method' => 'cash', 'idempotency_key' => 'form-key-0002'])->assertSessionHas('error');
        $this->assertSame(0, $this->paymentsIn($loan));
        $this->send("/dhiran/loans/{$loan->id}/repay", ['amount' => 1000, 'payment_method' => 'cash', 'idempotency_key' => 'form-key-0002'])->assertSessionHas('success');
        $this->assertSame(1, $this->paymentsIn($loan));
    }

    public function test_money_forms_need_a_key_and_every_form_carries_one(): void
    {
        $loan = $this->loan();
        $this->send("/dhiran/loans/{$loan->id}/pay-interest", ['amount' => 100])->assertSessionHasErrors('idempotency_key');

        $show = TenantContext::runFor($this->shop->id, fn () => $this->actingAs($this->owner)->get(self::HOST . "/dhiran/loans/{$loan->id}")->getContent());
        foreach (['pay-interest', 'repay', 'release-item', 'pre-close', 'renew'] as $action) {
            $this->assertMatchesRegularExpression('#action="[^"]*/loans/' . $loan->id . '/' . $action . '"[^>]*>.*?name="idempotency_key" value="[0-9a-f-]{36}"#s', $show, "{$action} form carries a key");
        }
    }

    public function test_new_loan_sent_twice_creates_one_loan(): void
    {
        $form = ['customer_id' => $this->customer->id, 'principal_amount' => 10000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'tenure_months' => 6, 'idempotency_key' => 'form-key-0003',
            'items' => [['description' => 'Ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]]];
        $this->send('/dhiran', $form)->assertRedirect();
        $this->send('/dhiran', $form)->assertRedirect();
        $this->assertSame(1, DhiranLoan::withoutGlobalScopes()->where('shop_id', $this->shop->id)->count());
    }

    public function test_pan_must_be_a_real_pan_and_is_saved_in_capitals(): void
    {
        $base = ['customer_id' => $this->customer->id, 'principal_amount' => 10000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'tenure_months' => 6,
            'items' => [['description' => 'Ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]]];
        $this->send('/dhiran', $base + ['pan' => 'HELLO', 'idempotency_key' => 'form-key-0004'])->assertSessionHasErrors('pan');
        $this->send('/dhiran', $base + ['pan' => 'abcde1234f', 'idempotency_key' => 'form-key-0005'])->assertRedirect();
        $this->assertSame('ABCDE1234F', DhiranLoan::withoutGlobalScopes()->where('shop_id', $this->shop->id)->first()->kyc_pan);
        $this->assertNotSame('ABCDE1234F', \Illuminate\Support\Facades\DB::table('dhiran_loans')->where('shop_id', $this->shop->id)->value('kyc_pan')); // encrypted at rest
    }

    public function test_renewal_accepts_card(): void
    {
        $loan = $this->dueForRenewal($this->loan());
        $show = TenantContext::runFor($this->shop->id, fn () => $this->actingAs($this->owner)->get(self::HOST . "/dhiran/loans/{$loan->id}")->getContent());
        $this->assertSame(5, substr_count($show, '<option value="card">Card</option>'), 'every payment dropdown offers card');

        $this->send("/dhiran/loans/{$loan->id}/renew", ['payment_method' => 'card', 'idempotency_key' => 'form-key-0006'])->assertSessionHasNoErrors();
        $this->assertSame('renewed', $loan->refresh()->status);
    }

    // UI audit: no money dialog picks a method for the clerk, forfeiture needs a typed loan number, cancelling needs a reason.
    public function test_every_money_dialog_makes_the_clerk_choose_the_payment_method(): void
    {
        $loan = $this->loan();
        $forms = ['pay-interest' => ['amount' => 100], 'repay' => ['amount' => 100], 'pay-installment' => [], 'pre-close' => []];
        foreach ($forms as $action => $data) {
            $this->send("/dhiran/loans/{$loan->id}/{$action}", $data + ['idempotency_key' => "nomethod-{$action}"])->assertSessionHasErrors('payment_method');
        }
        $item = TenantContext::runFor($this->shop->id, fn () => $loan->items()->value('id'));
        $this->send("/dhiran/loans/{$loan->id}/release-item", ['item_id' => $item, 'payment_amount' => 0, 'idempotency_key' => 'nomethod-rel'])->assertSessionHasErrors('payment_method');
        $this->assertSame(0, $this->paymentsIn($loan));
    }

    public function test_forfeiting_needs_the_box_ticked_and_the_loan_number_typed(): void
    {
        $loan = $this->loan();
        $this->send("/dhiran/loans/{$loan->id}/forfeit", ['idempotency_key' => 'forf-key-0001'])->assertSessionHasErrors(['confirm', 'confirm_loan_number']);
        $this->send("/dhiran/loans/{$loan->id}/forfeit", ['confirm' => 1, 'confirm_loan_number' => 'DH-WRONG', 'idempotency_key' => 'forf-key-0002'])->assertSessionHasErrors('confirm_loan_number');
        $this->assertSame('active', $loan->refresh()->status);
    }

    public function test_cancelling_a_loan_needs_a_reason(): void
    {
        $loan = $this->loan();
        $loan->forceFill(['status' => 'pending_evidence'])->save();
        $this->send("/dhiran/loans/{$loan->id}/cancel", ['reason' => '  ', 'idempotency_key' => 'cancel-noreason'])->assertSessionHasErrors('reason');
        $this->assertSame('pending_evidence', $loan->refresh()->status);
    }

    // Owner 2026-12-09: interest rate and tenure must be given on a new loan; penalty stays optional.
    public function test_a_new_loan_needs_interest_rate_and_tenure_but_not_penalty(): void
    {
        $base = ['customer_id' => $this->customer->id, 'principal_amount' => 10000, 'interest_rate_monthly' => 2, 'tenure_months' => 6, 'gold_rate_on_date' => 6000, 'interest_type' => 'flat',
            'items' => [['description' => 'Ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]]];
        $this->send('/dhiran', $base + ['tenure_months' => 6, 'idempotency_key' => 'req-key-0001'])->assertSessionHasErrors('interest_rate_monthly');
        $this->send('/dhiran', $base + ['interest_rate_monthly' => 2, 'idempotency_key' => 'req-key-0002'])->assertSessionHasErrors('tenure_months');
        $this->send('/dhiran', $base + ['interest_rate_monthly' => 2, 'tenure_months' => 6, 'idempotency_key' => 'req-key-0003'])->assertSessionHasNoErrors();
    }
}
