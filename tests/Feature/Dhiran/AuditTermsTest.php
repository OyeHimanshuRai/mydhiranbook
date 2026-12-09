<?php

namespace Tests\Feature\Dhiran;

use App\Services\DhiranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

class AuditTermsTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_loan_states_how_interest_and_penalty_are_worked_out(): void
    {
        $this->auditShop(['default_penalty_rate_monthly' => 3]);
        $flat = $this->loan(['penalty_rate_monthly' => 3, 'grace_period_days' => 5]);
        $daily = $this->loan(['interest_type' => 'daily', 'penalty_rate_monthly' => 0]);
        $compound = $this->loan(['interest_type' => 'compound']);

        $this->assertStringContainsString('monthly rate ÷ 30', $flat->interestBasis());
        $this->assertStringContainsString('principal still owed', $flat->interestBasis());
        $this->assertStringContainsString('31-day month', $flat->interestBasis());
        $this->assertSame($flat->interestBasis(), $daily->interestBasis(), 'flat and daily are worked out the same way, so they are described the same way');
        $this->assertStringContainsString('month end', $compound->interestBasis());
        $this->assertStringContainsString('5 days after the maturity date', $flat->penaltyBasis());
        $this->assertStringContainsString('3% a month', $flat->penaltyBasis());
        $this->assertNull($daily->penaltyBasis());
    }

    public function test_the_receipt_and_the_loan_page_print_those_terms(): void
    {
        $this->auditShop();
        $loan = $this->loan(['penalty_rate_monthly' => 3]);

        foreach (['receipt', 'show'] as $page) {
            $url = $page === 'show' ? route('dhiran.show', $loan) : route('dhiran.receipt', $loan);
            $this->in(fn () => $this->get($url)->assertOk()->assertSee('monthly rate ÷ 30')->assertSee('Penalty starts only after the grace period'));
        }
    }

    public function test_unused_advance_interest_is_worked_out_without_booking_and_stays_with_the_shop(): void
    {
        $this->auditShop(['advance_interest_enabled' => true]);
        $loan = $this->loan(['advance_interest_months' => 1]);
        Carbon::setTestNow(now()->addDays(10));

        $paid = (float) $this->reload($loan)->interest_prepaid;
        $unused = $this->in(fn (DhiranService $s) => $s->unusedAdvance($this->reload($loan)));
        $this->assertEqualsWithDelta($paid - 10 * 100000 * 0.02 / 30, $unused, 0.02);
        $this->assertEqualsWithDelta($paid, (float) $this->reload($loan)->interest_prepaid, 0.001, 'a read books nothing');

        $this->in(fn () => $this->get(route('dhiran.show', $loan))->assertOk()->assertSee('not refunded'));

        $this->in(fn (DhiranService $s) => $s->preCloseLoan($this->reload($loan)));
        $kept = (float) $this->reload($loan)->interest_prepaid;
        $this->assertEqualsWithDelta($unused, $kept, 0.02);
        $this->in(fn () => $this->get(route('dhiran.closure-certificate', $loan))->assertOk()->assertSee('not refunded'));
    }
}
