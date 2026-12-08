<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

/** Logic audit 2026-12-08, P1-6: staff cannot inflate the metal rate or back-date; a loan always hands money over. */
class AuditStaffLimitsTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop(['gold_rate_per_gram' => 7000, 'silver_rate_per_gram' => 90, 'rate_tolerance_percent' => 5]);
    }

    private function give($as, array $params = [], array $item = [])
    {
        return $this->in(fn ($s) => $s->createLoan($this->shop, $this->customer, [$item + [
            'description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 100, 'rate_per_gram_at_pledge' => 7000,
        ]], $params + ['principal_amount' => 1000, 'gold_rate_on_date' => 7000]), $as);
    }

    private function assertRefusedFor($as, string $needle, array $params = [], array $item = []): void
    {
        try {
            $this->give($as, $params, $item);
        } catch (\LogicException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }
        $this->fail("Expected a refusal containing \"$needle\"");
    }

    public function test_staff_may_value_gold_only_within_the_shops_rate_and_tolerance(): void
    {
        $this->assertNotNull($this->give($this->staff, [], ['rate_per_gram_at_pledge' => 7350]));
        $this->assertRefusedFor($this->staff, "shop's gold rate", [], ['rate_per_gram_at_pledge' => 7351]);
        $this->assertNotNull($this->give($this->owner, [], ['rate_per_gram_at_pledge' => 9000]), 'the owner decides');
    }

    public function test_an_appraised_value_cannot_get_around_the_rate(): void
    {
        $this->assertRefusedFor($this->staff, "shop's gold rate", [], ['value_mode' => 'appraised', 'market_value' => 900000]);
        $this->assertRefusedFor($this->staff, 'weight', [], ['value_mode' => 'appraised', 'market_value' => 900000, 'gross_weight' => 0]);
    }

    public function test_with_no_shop_rate_set_nothing_is_checked(): void
    {
        DhiranSettings::getForShop($this->shop->id)->update(['gold_rate_per_gram' => null]);

        $this->assertNotNull($this->give($this->staff, [], ['rate_per_gram_at_pledge' => 9000]));
    }

    public function test_back_dating_needs_the_permission(): void
    {
        $past = ['loan_date' => today()->subDays(3)->toDateString()];

        $this->assertRefusedFor($this->staff, 'past date', $past);
        $this->assertNotNull($this->give($this->manager, $past));
    }

    public function test_the_fee_can_never_take_the_whole_loan(): void
    {
        $this->assertRefusedFor($this->owner, 'processing fee', ['processing_fee' => 1000]);
    }

    public function test_the_owner_sets_the_rate_on_the_settings_page(): void
    {
        $this->in(fn () => $this->get('http://localhost/dhiran/settings'))->assertOk()
            ->assertSee('name="gold_rate_per_gram"', false)->assertSee('name="rate_tolerance_percent"', false);
    }
}
