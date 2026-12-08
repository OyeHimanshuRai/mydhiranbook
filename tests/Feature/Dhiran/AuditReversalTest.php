<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

/** Logic audit 2026-12-08, P1-5 and P2-10: a wrong payment can be reversed; returning the items is recorded. */
class AuditReversalTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    private const HOST = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop();
    }

    private function net(int $loanId): float
    {
        return round((float) DhiranCashEntry::withoutGlobalScopes()->where('dhiran_loan_id', $loanId)->get()
            ->sum(fn ($e) => $e->type === 'in' ? (float) $e->amount : -(float) $e->amount), 2);
    }

    public function test_a_reversal_books_equal_opposite_rows_and_restores_the_balance(): void
    {
        $loan = $this->loan();
        $cashBefore = $this->net($loan->id);
        $paid = $this->in(fn ($s) => $s->recordPayment($this->reload($loan), 10000));

        $back = $this->in(fn ($s) => $s->reversePayment($paid, 'typed the wrong amount'));

        $l = $this->reload($loan);
        $this->assertEquals(100000, (float) $l->outstanding_principal);
        $this->assertEquals(0, (float) $l->total_principal_collected);
        $this->assertSame($cashBefore, $this->net($loan->id));
        $this->assertSame('out', $back->direction);
        $this->assertSame($paid->id, (int) $back->reverses_payment_id);
        $this->assertStringContainsString('typed the wrong amount', $back->notes);
        $this->refused(fn ($s) => $s->reversePayment($paid, 'again'), 'already reversed');
    }

    public function test_a_reversal_needs_a_reason_and_only_the_latest_payment_can_go(): void
    {
        $loan = $this->loan();
        $first = $this->in(fn ($s) => $s->recordPayment($this->reload($loan), 1000));
        $second = $this->in(fn ($s) => $s->recordPayment($this->reload($loan), 2000));

        $this->refused(fn ($s) => $s->reversePayment($second, '  '), 'reason');
        $this->refused(fn ($s) => $s->reversePayment($first, 'x'), 'latest');
        $this->in(fn ($s) => $s->reversePayment($second, 'x'));
        $this->in(fn ($s) => $s->reversePayment($first, 'x'));
        $this->assertEquals(100000, (float) $this->reload($loan)->outstanding_principal);
    }

    public function test_the_payout_cannot_be_reversed(): void
    {
        $loan = $this->loan();
        $payout = DhiranPayment::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('type', 'disbursement')->firstOrFail();

        $this->refused(fn ($s) => $s->reversePayment($payout, 'x'), 'cannot be reversed');
    }

    public function test_reversing_a_repayment_days_later_restores_the_interest_that_was_not_counted(): void
    {
        $control = $this->loan();
        $loan = $this->loan();
        $paid = $this->in(fn ($s) => $s->recordPayment($this->reload($loan), 50000));
        $this->travel(15)->days();
        $this->in(function ($s) use ($loan, $control) {
            $s->accrueInterest($this->reload($loan));
            $s->accrueInterest($this->reload($control));
        });

        $this->in(fn ($s) => $s->reversePayment($paid, 'wrong loan'));

        $this->assertEquals((float) $this->reload($control)->outstanding_interest, (float) $this->reload($loan)->outstanding_interest);
    }

    public function test_a_payment_that_closed_the_loan_can_be_reversed_until_the_items_are_handed_back(): void
    {
        $loan = $this->loan();
        $paid = $this->in(fn ($s) => $s->recordPayment($this->reload($loan), 100000));
        $this->assertSame('closed', $this->reload($loan)->status);

        $this->in(fn ($s) => $s->reversePayment($paid, 'wrong customer'));

        $l = $this->reload($loan);
        $this->assertSame('active', $l->status);
        $this->assertNull($l->closed_at);
        $this->assertSame('pledged', $l->items()->withoutGlobalScopes()->first()->status);

        $again = $this->in(fn ($s) => $s->recordPayment($this->reload($loan), 100000));
        $this->in(fn ($s) => $s->confirmHandover($this->reload($loan)));
        $this->assertNotNull($this->reload($loan)->items_handed_over_at);
        $this->refused(fn ($s) => $s->reversePayment($again, 'x'), 'handed back');
    }

    public function test_the_web_route_needs_the_permission(): void
    {
        $loan = $this->loan();
        $paid = $this->in(fn ($s) => $s->recordPayment($this->reload($loan), 1000));
        $url = self::HOST . "/dhiran/loans/{$loan->id}/payments/{$paid->id}/reverse";

        $this->in(fn () => $this->post($url, ['reason' => 'x']), $this->staff)->assertForbidden();
        $this->in(fn () => $this->get(self::HOST . "/dhiran/loans/{$loan->id}"), $this->manager)->assertSee($url, false);
        $this->in(fn () => $this->post($url, []), $this->manager)->assertSessionHasErrors('reason');
        $this->in(fn () => $this->post($url, ['reason' => 'wrong amount']), $this->manager)->assertSessionHas('success');
        $this->assertEquals(100000, (float) $this->reload($loan)->outstanding_principal);
    }

    public function test_a_closed_loan_asks_for_the_handover_once(): void
    {
        $loan = $this->loan();
        $this->in(fn ($s) => $s->preCloseLoan($this->reload($loan)));
        $url = self::HOST . "/dhiran/loans/{$loan->id}/handover";

        $this->in(fn () => $this->get(self::HOST . "/dhiran/loans/{$loan->id}"))->assertSee($url, false);
        $this->in(fn () => $this->post($url, []))->assertSessionHasErrors('confirm');
        $this->in(fn () => $this->post($url, ['confirm' => 1]))->assertSessionHas('success');
        $this->in(fn () => $this->get(self::HOST . "/dhiran/loans/{$loan->id}"))->assertDontSee($url, false);
        $this->refused(fn ($s) => $s->confirmHandover($this->reload($loan)), 'already');
    }
}
