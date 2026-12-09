<?php

namespace Tests\Feature\Dhiran;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ServerPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected const HOST = 'http://127.0.0.1:8787';
    protected $shop;
    protected User $owner;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2028-01-31 10:00', 'Asia/Kolkata'));
        $this->shop = self::createDhiranShop([
            'name' => 'Preview Shop', 'shop_type' => 'dhiran', 'phone' => '9390019100',
            'owner_first_name' => 'O', 'owner_last_name' => 'W', 'owner_mobile' => '9390019100',
            'country' => 'India', 'gst_rate' => 3.0, 'wastage_recovery_percent' => 0,
        ]);
        DhiranSettings::getForShop($this->shop->id)->update([
            'is_enabled' => true, 'advance_interest_enabled' => true, 'processing_fee_type' => 'percent',
            'processing_fee_value' => 1.25, 'default_ltv_ratio' => 75, 'high_value_ltv_ratio' => 65,
            'high_value_threshold' => 200000, 'min_loan_amount' => 1000, 'max_loan_amount' => 900000,
        ]);
        $role = new Role();
        $role->forceFill(['name' => 'owner', 'display_name' => 'Owner', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::pluck('id'));
        $this->owner = User::create([
            'mobile_number' => '9390019100', 'password' => bcrypt('x'), 'realm' => 'dhiran',
            'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id,
        ]);
        $this->customer = TenantContext::runFor($this->shop->id, fn () => Customer::create([
            'shop_id' => $this->shop->id, 'first_name' => 'Preview', 'mobile' => '9815590011',
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function as(callable $fn)
    {
        return TenantContext::runFor($this->shop->id, fn () => $fn($this->actingAs($this->owner)));
    }

    protected function input(array $over = []): array
    {
        return $over + [
            'customer_id' => $this->customer->id, 'principal_amount' => 100000.01, 'gold_rate_on_date' => 6000, 'silver_rate_on_date' => 100,
            'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6,
            'advance_interest_months' => 1, 'idempotency_key' => 'preview-' . uniqid(),
            'items' => [
                ['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22.5, 'gross_weight' => 100.123456,
                    'stone_weight' => .123451, 'rate_per_gram_at_pledge' => 6000],
                ['description' => 'Anklet', 'metal_type' => 'silver', 'purity' => 925.5, 'gross_weight' => 10.111111,
                    'stone_weight' => .111112, 'rate_per_gram_at_pledge' => 100],
                ['description' => 'Watch', 'metal_type' => 'other', 'value_mode' => 'appraised', 'market_value' => 12345.67],
            ],
        ];
    }

    public function test_preview_and_saved_loan_agree_without_preview_writing_financial_records(): void
    {
        $input = $this->input();
        $generation = $this->as(fn ($t) => $t->getJson(self::HOST . '/dhiran/drafts/new-loan'))->json('generation');
        $this->as(fn ($t) => $t->putJson(self::HOST . '/dhiran/drafts/new-loan', ['generation' => $generation, 'fields' => [['n' => 'principal_amount', 'v' => '100000.01']]]))->assertOk();
        $preview = $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', $input))->assertOk()->json();
        $this->assertSame(0, DhiranLoan::withoutGlobalScopes()->count());
        $this->assertEquals(1933.33, $preview['advanceInterest']); // Jan 31 -> leap-day Feb 29: 29 days
        $this->assertSame('29 Feb 2028', $preview['nextInstallmentLabel']);
        // Calculated fee and metal values supplied by the browser cannot override the server.
        $input['processing_fee'] = 0;
        $input['items'][0]['market_value'] = 1;
        $input['items'][0]['loan_value'] = 999999999;
        $this->as(fn ($t) => $t->post(self::HOST . '/dhiran', $input))->assertSessionHasNoErrors();
        $this->as(fn ($t) => $t->getJson(self::HOST . '/dhiran/drafts/new-loan'))->assertJsonPath('draft', null);
        $loan = TenantContext::runFor($this->shop->id, fn () => DhiranLoan::with('items')->firstOrFail());
        $this->assertCount(count($input['items']), $loan->items);
        $this->assertEquals($preview['processingFee'], (float) $loan->processing_fee);
        $this->assertEquals($preview['advanceInterest'], (float) $loan->interest_prepaid);
        foreach ($loan->items->values() as $i => $item) {
            foreach (['net_metal_weight', 'fine_weight', 'market_value', 'loan_value'] as $field) {
                $this->assertEquals($preview['items'][$i][$field], (float) $item->$field, "$i.$field");
            }
        }
    }

    public function test_tier_limits_and_live_settings_are_server_owned(): void
    {
        $input = $this->input(['principal_amount' => 200000, 'items' => [
            ['description' => 'Watch', 'metal_type' => 'other', 'market_value' => 280000],
        ], 'ltvPercent' => 100, 'maxPrincipal' => 999999999]);
        $p = $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', $input))->assertOk()->json();
        $this->assertEquals(199999.99, $p['maxPrincipal']);
        $this->assertTrue($p['principalProblem']);
        $this->assertEquals(182000, $p['totalLoanValue']);
        DhiranSettings::getForShop($this->shop->id)->update(['high_value_ltv_ratio' => 80]);
        $p = $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', $input))->assertOk()->json();
        $this->assertEquals(224000, $p['maxPrincipal']);
        $this->assertFalse($p['principalProblem']);
    }

    public function test_preview_accepts_partial_inputs_but_rejects_invalid_shapes(): void
    {
        $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', ['items' => [[]], 'principal_amount' => '']))
            ->assertOk()->assertJsonPath('totalMarketValue', 0)->assertJsonPath('principalProblem', false);
        $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', ['items' => 'bad']))->assertUnprocessable();
        $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', ['items' => [['purity' => []]]]))->assertUnprocessable();
        $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', ['items' => [['metal_type' => 'platinum']]]))->assertUnprocessable();
    }

    public function test_gold_rate_shortcut_is_decided_by_server_and_keeps_item_overrides_even_before_preview_returns(): void
    {
        $input = $this->input(['gold_rate_on_date' => 7000, 'previous_gold_rate' => 6000, 'apply_gold_rate' => true,
            'items' => [
                ['description' => 'Auto', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000],
                ['description' => 'Override', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6500],
            ]]);
        $p = $this->as(fn ($t) => $t->postJson(self::HOST . '/dhiran/preview', $input))->assertOk()->json();
        $this->assertEquals(7000, $p['items'][0]['rate_per_gram_at_pledge']);
        $this->assertEquals(6500, $p['items'][1]['rate_per_gram_at_pledge']);
        $this->as(fn ($t) => $t->post(self::HOST . '/dhiran', $input))->assertSessionHasNoErrors();
        $loan = TenantContext::runFor($this->shop->id, fn () => DhiranLoan::with('items')->firstOrFail());
        $this->assertCount(count($input['items']), $loan->items);
        $this->assertEquals(7000, (float) $loan->items->values()[0]->rate_per_gram_at_pledge);
        $this->assertEquals(6500, (float) $loan->items->values()[1]->rate_per_gram_at_pledge);
    }

    // Review 2026-12-01: the preview ignored the new tenure, so "collect 3 months" was shown when a 1-month renewal charged 1 month.
    public function test_renewal_preview_follows_the_new_tenure_like_the_real_renewal(): void
    {
        $this->as(fn ($t) => $t->post(self::HOST . '/dhiran', $this->input()))->assertSessionHasNoErrors();
        $loan = DhiranLoan::withoutGlobalScopes()->firstOrFail();
        DhiranLoan::withoutGlobalScopes()->whereKey($loan->id)->update(['status' => 'active', 'advance_interest_months' => 3]);
        $this->dueForRenewal($loan);
        $url = self::HOST . "/dhiran/loans/{$loan->id}/renew-preview";
        $long = $this->as(fn ($t) => $t->postJson($url, ['interest_rate_monthly' => 3, 'tenure_months' => 6]))->assertOk()->json('amount');
        $short = $this->as(fn ($t) => $t->postJson($url, ['interest_rate_monthly' => 3, 'tenure_months' => 1]))->assertOk()->json('amount');
        $this->assertGreaterThan($short, $long, 'a 1-month tenure takes one month of advance, not three');
        $this->as(fn ($t) => $t->post(self::HOST . "/dhiran/loans/{$loan->id}/renew", [
            'interest_rate_monthly' => 3, 'tenure_months' => 1, 'payment_method' => 'cash', 'idempotency_key' => 'preview-renew-0002',
        ]))->assertSessionHasNoErrors();
        $new = DhiranLoan::withoutGlobalScopes()->orderByDesc('id')->firstOrFail();
        $this->assertEquals($short, (float) $new->interest_prepaid, 'the figure shown is the figure charged');
        $this->as(fn ($t) => $t->postJson($url, ['interest_rate_monthly' => 3, 'tenure_months' => 0]))->assertUnprocessable();
    }

    public function test_renewal_preview_matches_renewed_advance_and_cannot_read_another_shop(): void
    {
        $this->as(fn ($t) => $t->post(self::HOST . '/dhiran', $this->input()))->assertSessionHasNoErrors();
        $loan = DhiranLoan::withoutGlobalScopes()->firstOrFail();
        DhiranLoan::withoutGlobalScopes()->whereKey($loan->id)->update(['status' => 'active']);
        $this->dueForRenewal($loan);
        $p = $this->as(fn ($t) => $t->postJson(self::HOST . "/dhiran/loans/{$loan->id}/renew-preview", ['interest_rate_monthly' => 3]))
            ->assertOk()->json();
        $this->assertEquals(2900, $p['amount']);
        $this->as(fn ($t) => $t->post(self::HOST . "/dhiran/loans/{$loan->id}/renew", [
            'interest_rate_monthly' => 3, 'tenure_months' => 6, 'payment_method' => 'cash', 'idempotency_key' => 'preview-renew-0001',
        ]))->assertSessionHasNoErrors();
        $new = DhiranLoan::withoutGlobalScopes()->orderByDesc('id')->firstOrFail();
        $this->assertEquals($p['amount'], (float) $new->interest_prepaid);
        $other = self::createDhiranShop(['name' => 'Other', 'shop_type' => 'dhiran', 'phone' => '9390019101',
            'owner_first_name' => 'O', 'owner_last_name' => 'W', 'owner_mobile' => '9390019101',
            'country' => 'India', 'gst_rate' => 3, 'wastage_recovery_percent' => 0]);
        $this->owner->update(['shop_id' => $other->id]);
        DhiranSettings::getForShop($other->id)->update(['is_enabled' => true]);
        TenantContext::runFor($other->id, fn () => $this->actingAs($this->owner)
            ->postJson(self::HOST . "/dhiran/loans/{$loan->id}/renew-preview", ['interest_rate_monthly' => 3]))->assertNotFound();
    }
}
