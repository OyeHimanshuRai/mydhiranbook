<?php
namespace Tests\Feature\Dhiran;

use App\Models\Customer;
use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Models\Dhiran\DhiranSettings;
use App\Models\User;
use App\Services\Dhiran\DhiranOldLoans;
use App\Services\Dhiran\LoanPreview;
use App\Services\Dhiran\SettingsSaver;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoanRatePrecisionTest extends TestCase
{
    use RefreshDatabase;
    private $shop;
    private User $owner;
    private Customer $customer;
    private DhiranSettings $settings;
    private string $token;
    private const HOST = 'http://127.0.0.1:8787';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', 'Asia/Kolkata'));
        $this->shop = self::createDhiranShop(['name' => 'Synthetic Rate QA']);
        $this->settings = DhiranSettings::getForShop($this->shop->id);
        $this->settings->update(['is_enabled' => true, 'advance_interest_enabled' => true, 'processing_fee_value' => 0]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'Synthetic QA', 'email' => 'rate@qa.test', 'password' => 'Synthetic-qa-12345', 'email_verified_at' => now()]);
        $this->customer = TenantContext::runFor($this->shop->id, fn () => Customer::create(['first_name' => 'Synthetic Rate QA', 'mobile' => '9000077708']));
        $this->token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => $this->owner->email, 'password' => 'Synthetic-qa-12345', 'device_id' => 'rate-precision-test', 'platform' => 'android'])->assertOk()->json('data.token');
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function body(array $over = []): array
    {
        return $over + ['customer_id' => $this->customer->id, 'principal_amount' => 20000, 'gold_rate_on_date' => 6000,
            'interest_rate_monthly' => '2.35', 'penalty_rate_monthly' => '0.50', 'interest_type' => 'flat', 'tenure_months' => 12,
            'advance_interest_months' => 1, 'idempotency_key' => 'rate-' . uniqid(),
            'items' => [['description' => 'Synthetic chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]]];
    }

    private function requestAs(bool $mobile, string $method, string $path, array $body)
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization');
        if ($mobile) $this->withHeader('Authorization', 'Bearer ' . $this->token);
        else $this->actingAs($this->owner, 'web');
        return $this->json($method, self::HOST . ($mobile ? '/api/mobile/v1' : '') . $path, $body);
    }

    public function test_web_and_mobile_previews_reject_extra_rate_decimals(): void
    {
        foreach ([false, true] as $mobile) foreach (['2.345', '0.001'] as $rate) {
            $r = $this->requestAs($mobile, 'POST', $mobile ? '/loans/preview' : '/dhiran/preview', $this->body(['interest_rate_monthly' => $rate]));
            $r->assertStatus(422);
            if ($mobile) $r->assertJsonPath('errors.0.field', 'interest_rate_monthly');
            else $r->assertJsonValidationErrors('interest_rate_monthly');
        }
        $this->assertDatabaseCount('dhiran_loans', 0);
    }

    public function test_web_and_mobile_saves_reject_extra_decimals_without_financial_records(): void
    {
        foreach ([false, true] as $mobile) foreach (['interest_rate_monthly' => '2.345', 'penalty_rate_monthly' => '0.001'] as $field => $rate) {
            $r = $this->requestAs($mobile, 'POST', $mobile ? '/loans' : '/dhiran', $this->body([$field => $rate]));
            $r->assertStatus(422);
            if ($mobile) $r->assertJsonPath('errors.0.field', $field);
            else $r->assertJsonValidationErrors($field);
        }
        foreach (['dhiran_loans', 'dhiran_payments', 'dhiran_cash_entries', 'dhiran_ledger_entries', 'idempotency_keys'] as $table) $this->assertDatabaseCount($table, 0);
    }

    public function test_two_decimal_rate_keeps_preview_saved_terms_and_receipt_identical(): void
    {
        foreach ([false, true] as $mobile) {
            $body = $this->body();
            $r = $this->requestAs($mobile, 'POST', $mobile ? '/loans/preview' : '/dhiran/preview', $body)->assertOk();
            $p = $mobile ? $r->json('data') : $r->json();
            $this->assertEquals(470, $p['monthlyInterest']);
            $this->assertEquals(485.67, $p['advanceInterest']);
            $this->assertEquals(19514.33, $p['cashToHandOver']);
            $r = $this->requestAs($mobile, 'POST', $mobile ? '/loans' : '/dhiran', $body);
            if ($mobile) $r->assertStatus(201); else $r->assertRedirect()->assertSessionHasNoErrors();
            $loan = DhiranLoan::withoutGlobalScopes()->latest('id')->firstOrFail();
            $this->assertSame('2.35', $loan->interest_rate_monthly);
            $this->assertSame('0.50', $loan->penalty_rate_monthly);
            $this->assertEquals($p['advanceInterest'], (float) $loan->interest_prepaid);
            $this->assertEquals($p['monthlyInterest'], (float) $loan->principal_amount * (float) $loan->interest_rate_monthly / 100);
            $receipt = $this->requestAs($mobile, 'GET', $mobile ? "/loans/{$loan->id}/documents/pledge_receipt" : "/dhiran/loans/{$loan->id}/receipt", [])->assertOk()->getContent();
            foreach (['2.35%', '485.67', '19,514.33'] as $value) $this->assertStringContainsString($value, $receipt);
        }
    }

    public function test_renewal_rejects_extra_precision_before_changing_the_old_loan(): void
    {
        $loan = TenantContext::runFor($this->shop->id, fn () => app(DhiranService::class)->createLoan($this->shop, $this->customer, $this->body()['items'], $this->body()));
        $loan->forceFill(['status' => 'active'])->saveQuietly();
        $counts = [DhiranLoan::withoutGlobalScopes()->count(), DhiranPayment::withoutGlobalScopes()->count(), DhiranCashEntry::withoutGlobalScopes()->count()];
        foreach ([false, true] as $mobile) foreach (['preview', 'save'] as $action) {
            $path = ($mobile ? '/loans/' : '/dhiran/loans/') . $loan->id . ($action === 'preview' ? '/renew-preview' : '/renew');
            $r = $this->requestAs($mobile, $mobile && $action === 'preview' ? 'GET' : 'POST', $path, ['interest_rate_monthly' => '2.345', 'tenure_months' => 6, 'idempotency_key' => 'renew-precision-' . uniqid()]);
            $r->assertStatus(422);
        }
        $this->assertSame('active', $loan->fresh()->status);
        $this->assertSame($counts, [DhiranLoan::withoutGlobalScopes()->count(), DhiranPayment::withoutGlobalScopes()->count(), DhiranCashEntry::withoutGlobalScopes()->count()]);
    }

    public function test_defaults_and_old_loan_validation_reject_extra_rate_precision(): void
    {
        foreach (['default_interest_rate_monthly', 'default_penalty_rate_monthly'] as $field) {
            $data = $this->settings->attributesToArray(); $data[$field] = '2.345';
            foreach ([false, true] as $mobile) {
                $r = $this->requestAs($mobile, $mobile ? 'PUT' : 'PATCH', $mobile ? '/settings/loan' : '/dhiran/settings', $data);
                $r->assertStatus(422);
                if ($mobile) $r->assertJsonPath('errors.0.field', $field); else $r->assertJsonValidationErrors($field);
            }
        }
        foreach (['interest_rate_monthly', 'penalty_rate_monthly'] as $field) {
            $v = Validator::make([$field => '2.345'], DhiranOldLoans::rules([], $this->shop->id));
            $this->assertTrue($v->errors()->has($field));
        }
    }

    public function test_supported_rates_survive_preview_and_storage_without_changing(): void
    {
        foreach (['0', '0.01', '.5', '1', '1.5', '2.35', '10'] as $rate) {
            $body = $this->body(['interest_rate_monthly' => $rate, 'advance_interest_months' => 0]);
            $preview = app(LoanPreview::class)->create($this->settings, $body);
            $loan = TenantContext::runFor($this->shop->id, fn () => app(DhiranService::class)->createLoan($this->shop, $this->customer, $body['items'], $body));
            $this->assertSame(number_format((float) $rate, 2, '.', ''), $loan->fresh()->interest_rate_monthly);
            $this->assertEquals($preview['monthlyInterest'], (float) $loan->principal_amount * (float) $loan->interest_rate_monthly / 100);
            $this->assertEquals(0, (float) $loan->interest_prepaid);
        }
    }

    public function test_direct_renewal_and_its_quote_reject_precision_before_accrual_or_payments(): void
    {
        $service = app(DhiranService::class);
        $loan = TenantContext::runFor($this->shop->id, fn () => $service->createLoan($this->shop, $this->customer, $this->body()['items'], $this->body()));
        $loan->forceFill(['status' => 'active'])->saveQuietly();
        $original = $loan->fresh()->getAttributes();
        $payments = DhiranPayment::withoutGlobalScopes()->count();
        foreach (['quote', 'save'] as $action) {
            try {
                TenantContext::runFor($this->shop->id, fn () => $action === 'quote'
                    ? $service->renewalAdvance($loan, 2.345, 6, 20000)
                    : $service->renewLoan($loan, 6, 2.345));
                $this->fail('Direct renewal accepted extra rate precision.');
            } catch (ValidationException $e) { $this->assertArrayHasKey('interest_rate_monthly', $e->errors()); }
        }
        $this->assertSame($original, $loan->fresh()->getAttributes());
        $this->assertSame($payments, DhiranPayment::withoutGlobalScopes()->count());
        $this->assertDatabaseCount('dhiran_loans', 1);
    }

    public function test_direct_calculation_and_write_paths_cannot_bypass_precision_validation(): void
    {
        $service = app(DhiranService::class);
        foreach (['interest_rate_monthly', 'penalty_rate_monthly'] as $field) {
            try {
                TenantContext::runFor($this->shop->id, fn () => $service->createLoan($this->shop, $this->customer, $this->body()['items'], $this->body([$field => '2.345'])));
                $this->fail('Direct loan creation accepted extra rate precision.');
            } catch (ValidationException $e) { $this->assertArrayHasKey($field, $e->errors()); }
        }
        try {
            app(LoanPreview::class)->create($this->settings, $this->body(['interest_rate_monthly' => '0.001']));
            $this->fail('Direct preview accepted extra rate precision.');
        } catch (ValidationException $e) { $this->assertArrayHasKey('interest_rate_monthly', $e->errors()); }
        $this->assertDatabaseCount('dhiran_loans', 0);
    }
}
