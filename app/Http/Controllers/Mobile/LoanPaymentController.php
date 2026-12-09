<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Services\DhiranService;
use App\Support\BusinessRule;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;

/**
 * Money actions for the phone app. Every rule (interest, minimum interest, lock period, settlement, period locks) lives in DhiranService and is
 * called exactly as the web controller calls it; this class only validates, calls, and returns the loan's new state. The routes put
 * can:dhiran.pay, a throttle and MobileSubmitOnce (idempotency) in front of every write.
 */
class LoanPaymentController
{
    public function __construct(private DhiranService $service, private LoanDetailController $detail) {}

    public function payInterest(Request $request, DhiranLoan $loan)
    {
        $data = $this->validated($request, $loan, amount: true);
        return $this->done($request, $loan, fn () => $this->service->recordInterestPayment($loan, (float) $data['amount'], $data['payment_method'] ?? 'cash'));
    }

    /** Paid-in-advance loans: the next month's installment (the service decides the amount and refuses it when it is not due within 7 days). */
    public function payInstallment(Request $request, DhiranLoan $loan)
    {
        $data = $this->validated($request, $loan, amount: false);
        return $this->done($request, $loan, fn () => $this->service->payInstallment($loan, $data['payment_method'] ?? 'cash'));
    }

    public function repay(Request $request, DhiranLoan $loan)
    {
        $data = $this->validated($request, $loan, amount: true);
        return $this->done($request, $loan, fn () => $this->service->recordPayment($loan, (float) $data['amount'], $data['payment_method'] ?? 'cash'));
    }

    public function preClose(Request $request, DhiranLoan $loan)
    {
        $data = $this->validated($request, $loan, amount: false);
        return $this->done($request, $loan, fn () => $this->service->preCloseLoan($loan, $data['payment_method'] ?? 'cash'));
    }

    /** What closing would collect right now (the server's number, same as the web dialog); nothing is recorded. */
    public function preClosePreview(Request $request, DhiranLoan $loan)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);
        $active = $loan->status === 'active';
        $allowed = $active && $loan->canPreClose();
        if ($active) { $this->service->accrueInterest($loan); $loan->refresh(); } // up to today, as preCloseLoan does before it takes the money
        $unused = $active ? $this->service->unusedAdvance($loan) : 0.0;
        $collect = $active ? round((float) $loan->outstanding_principal + $this->service->renewalDue($loan), 2) : 0.0;

        return MobileApi::ok([
            'collect' => number_format($collect, 2, '.', ''), 'collect_formatted' => IndianNumber::rupee($collect, 2),
            'through_date' => today()->toDateString(), 'allowed' => $allowed,
            'unused_advance' => number_format($unused, 2, '.', ''), 'unused_advance_formatted' => IndianNumber::rupee($unused, 2),
            'unused_advance_note' => $unused > 0 ? \App\Models\Dhiran\DhiranLoan::ADVANCE_KEPT : null,
            'reason' => $allowed ? null : ($active ? 'Loan cannot be pre-closed during the lock period.' : 'Only an active loan can be pre-closed.'),
        ]);
    }

    /** Penalty and interest due today, as recordInterestPayment sees them after it accrues (the stored loan only books nightly). Books owed interest like the other previews, never cash. */
    public function interestPreview(Request $request, DhiranLoan $loan)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);
        $active = $loan->status === 'active';
        if ($active) { $this->service->accrueInterest($loan); $loan->refresh(); }
        $interest = $active ? round((float) $loan->outstanding_interest, 2) : 0.0;
        $penalty = $active ? round((float) $loan->outstanding_penalty, 2) : 0.0;

        return MobileApi::ok([
            'allowed' => $active, 'through_date' => today()->toDateString(),
            'interest_due' => number_format($interest, 2, '.', ''), 'interest_due_formatted' => IndianNumber::rupee($interest, 2),
            'penalty_due' => number_format($penalty, 2, '.', ''), 'penalty_due_formatted' => IndianNumber::rupee($penalty, 2),
        ]);
    }

    private function validated(Request $request, DhiranLoan $loan, bool $amount): array
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);
        return $request->validate(
            ($amount ? ['amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99', 'decimal:0,2']] : [])
            + ['payment_method' => ['nullable', 'in:cash,upi,card,bank_transfer']]
        );
    }

    /** Runs the service call; its own rule sentences become business_rule 422 (and roll the idempotency claim back); answers the new state. */
    private function done(Request $request, DhiranLoan $loan, \Closure $call)
    {
        try {
            $payment = $call();
        } catch (\LogicException $e) {
            throw new BusinessRule($e->getMessage(), 0, $e);
        }
        $loan->refresh()->unsetRelations();

        return MobileApi::ok([
            'replayed' => false,
            'payment' => $payment instanceof DhiranPayment ? self::summary($payment) : null,
            'loan' => $this->detail->payload($loan, $request->user()),
        ]);
    }

    private static function summary(DhiranPayment $p): array
    {
        return ['id' => $p->id, 'type_label' => LoanDetailController::payment($p)['type_label'], 'amount_formatted' => IndianNumber::rupee($p->amount, 2), 'date' => $p->payment_date?->toDateString()];
    }
}
