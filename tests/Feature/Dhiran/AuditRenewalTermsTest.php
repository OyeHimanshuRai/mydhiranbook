<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use App\Services\DhiranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

class AuditRenewalTermsTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    private function renew($loan, ?float $rate = null)
    {
        self::dueForRenewal($loan);

        return $this->in(fn (DhiranService $s) => $s->renewLoan($this->reload($loan), 12, $rate));
    }

    private function settings(array $set): void
    {
        DhiranSettings::getForShop($this->shop->id)->update($set);
    }

    public function test_a_renewal_cannot_be_priced_at_nothing(): void
    {
        $this->auditShop();
        $loan = $this->loan();
        self::dueForRenewal($loan);
        $this->refused(fn (DhiranService $s) => $s->renewLoan($this->reload($loan), 12, 0.0), 'at least');
        $this->assertSame('active', $this->reload($loan)->status);
    }

    public function test_the_owner_sets_the_lowest_renewal_rate(): void
    {
        $this->auditShop(['renewal_min_rate_monthly' => 1.5]);
        $loan = $this->loan();
        self::dueForRenewal($loan);
        $this->refused(fn (DhiranService $s) => $s->renewLoan($this->reload($loan), 12, 1.0), '1.5');
        $this->assertSame(1.5, (float) $this->renew($loan, 1.5)->interest_rate_monthly);
    }

    public function test_a_loan_cannot_be_renewed_past_the_shops_limit(): void
    {
        $this->auditShop(['max_renewals' => 1]);
        $first = $this->renew($this->loan());
        self::dueForRenewal($first);
        $this->refused(fn (DhiranService $s) => $s->renewLoan($this->reload($first), 12), 'renewed');
    }

    public function test_renewal_values_the_pledge_at_the_shops_rate_today(): void
    {
        $this->auditShop(['gold_rate_per_gram' => 7000]);
        $ok = $this->renew($this->loan());
        $this->assertEqualsWithDelta(7000, (float) $ok->gold_rate_on_date, 0.001);

        // the metal has fallen: 100 g of 22K is now worth less than the 100000 lent at the loan's ratio
        DhiranSettings::getForShop($this->shop->id)->update(['gold_rate_per_gram' => 1000]);
        $loan = $this->loan();
        self::dueForRenewal($loan);
        $this->refused(fn (DhiranService $s) => $s->renewLoan($this->reload($loan), 12), 'LTV');
    }

    public function test_the_renewed_loan_counts_only_what_is_still_pledged(): void
    {
        $this->auditShop();
        $loan = $this->loan();
        $row = (array) DB::table('dhiran_loan_items')->where('dhiran_loan_id', $loan->id)->first();
        unset($row['id']);
        DB::table('dhiran_loan_items')->insert(['status' => 'released'] + $row);
        $stale = ['total_collateral_value' => 2 * (float) $loan->total_collateral_value, 'total_fine_weight' => 2 * (float) $loan->total_fine_weight];
        DB::table('dhiran_loans')->where('id', $loan->id)->update($stale);

        $new = $this->renew($loan);

        $this->assertEqualsWithDelta((float) $loan->total_collateral_value, (float) $new->total_collateral_value, 0.01);
        $this->assertEqualsWithDelta((float) $loan->total_fine_weight, (float) $new->total_fine_weight, 0.001);
    }
}
