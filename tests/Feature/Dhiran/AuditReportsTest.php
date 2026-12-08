<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranLedgerEntry;
use App\Services\DhiranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

class AuditReportsTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop();
    }

    private function owe($loan, float $interest, float $penalty): void
    {
        DB::table('dhiran_loans')->where('id', $loan->id)->update(['outstanding_interest' => $interest, 'outstanding_penalty' => $penalty]);
    }

    private function labels(int $paymentId): array
    {
        return $this->in(fn () => [
            DhiranCashEntry::where('dhiran_payment_id', $paymentId)->value('source_type'),
            DhiranLedgerEntry::where('dhiran_payment_id', $paymentId)->value('entry_type'),
        ]);
    }

    public function test_cash_and_ledger_are_named_after_what_the_money_paid(): void
    {
        $loan = $this->loan();
        $this->owe($loan, 500, 200);
        $penalty = $this->in(fn (DhiranService $s) => $s->recordInterestPayment($this->reload($loan), 200));
        $this->assertSame(['penalty_collection', 'penalty_collection'], $this->labels($penalty->id));

        $interest = $this->in(fn (DhiranService $s) => $s->recordPayment($this->reload($loan), 500));
        $this->assertSame(['interest_collection', 'interest_collection'], $this->labels($interest->id));

        $principal = $this->in(fn (DhiranService $s) => $s->recordPayment($this->reload($loan), 1000));
        $this->assertSame(['principal_collection', 'principal_repayment'], $this->labels($principal->id));

        $this->owe($loan, 300, 0);
        $mixed = $this->in(fn (DhiranService $s) => $s->recordPayment($this->reload($loan), 1300));
        $this->assertSame(['mixed_collection', 'mixed_collection'], $this->labels($mixed->id));
    }

    public function test_profitability_comes_from_money_that_moved(): void
    {
        // Renewed loan: one payout of 100000, not two. Cancelled loan: nothing lent, no fee kept.
        $old = $this->loan();
        $this->owe($old, 2000, 0);
        self::dueForRenewal($old);
        $this->in(fn (DhiranService $s) => $s->renewLoan($this->reload($old), 12));
        $this->loan(['processing_fee' => 750, 'status' => 'pending_evidence']);
        $cancelled = \App\Models\Dhiran\DhiranLoan::withoutGlobalScopes()->latest('id')->first();
        $this->in(fn (DhiranService $s) => $s->cancelPendingLoan($this->reload($cancelled), 'wrong'));
        // A reversed payment earned nothing.
        $third = $this->loan();
        $this->owe($third, 400, 0);
        $paid = $this->in(fn (DhiranService $s) => $s->recordInterestPayment($this->reload($third), 400));
        $this->in(fn (DhiranService $s) => $s->reversePayment($paid, 'typed twice'));

        $totals = $this->in(fn () => $this->get('http://127.0.0.1:8787/dhiran/reports/profitability')->assertOk()->viewData('totals'));

        $this->assertSame(200000.0, $totals['disbursed']);
        $this->assertSame(2000.0, $totals['interest']);
        $this->assertSame(0.0, $totals['fees']);
    }
}
