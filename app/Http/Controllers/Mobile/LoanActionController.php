<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranLoanItem;
use App\Models\Dhiran\DhiranPayment;
use App\Services\Dhiran\LoanRates;
use App\Services\DhiranService;
use App\Support\BusinessRule;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Loan actions for the phone app (release an item, renew, cancel, activate, forfeiture notice, forfeit). Mirrors DhiranController: the same
 * validation, the same DhiranService call, the same rule sentences (wrapped as business_rule 422, which also rolls the idempotency claim back).
 * The routes put can:dhiran.*, a throttle and MobileSubmitOnce in front of every write.
 */
class LoanActionController
{
    public function __construct(private DhiranService $service, private LoanDetailController $detail) {}

    public function releaseItem(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);
        $data = $request->validate([
            'item_id' => ['required', 'integer', Rule::exists('dhiran_loan_items', 'id')->where('dhiran_loan_id', $loan->id)],
            'payment_amount' => ['required', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'payment_method' => ['nullable', 'in:cash,upi,card,bank_transfer'],
            'condition_note' => ['nullable', 'string', 'max:500'],
        ]);
        $item = DhiranLoanItem::where('dhiran_loan_id', $loan->id)->where('shop_id', $loan->shop_id)->findOrFail($data['item_id']);

        return $this->done($request, $loan, fn () => $this->service->releaseItem($loan, $item, (float) $data['payment_amount'], $data['payment_method'] ?? 'cash', $data['condition_note'] ?? ''));
    }

    /** What releasing one item asks for right now (the engine's own minimum, as the web dialog shows); nothing is recorded. */
    public function releasePreview(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);
        $data = $request->validate(['item_id' => ['required', 'integer', Rule::exists('dhiran_loan_items', 'id')->where('dhiran_loan_id', $loan->id)]]);
        $item = DhiranLoanItem::where('dhiran_loan_id', $loan->id)->where('shop_id', $loan->shop_id)->findOrFail($data['item_id']);

        $min = null;
        if ($loan->status === 'active' && $item->status === 'pledged') {
            $this->service->accrueInterest($loan); // up to today, as releaseItem does before it takes the money
            $loan->refresh();
            try { $min = $this->service->releaseMinimum($loan, $item); } catch (\LogicException) {}
        }

        return MobileApi::ok(['minimum' => $min === null ? null : number_format($min, 2, '.', ''), 'minimum_formatted' => $min === null ? null : IndianNumber::rupee($min, 2)]);
    }

    public function renew(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);
        $data = $request->validate([
            'tenure_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'interest_rate_monthly' => ['nullable', ...LoanRates::RULES],
            'payment_method' => ['nullable', 'in:cash,upi,card,bank_transfer'],
        ]);

        try {
            $new = $this->service->renewLoan($loan, isset($data['tenure_months']) ? (int) $data['tenure_months'] : null,
                isset($data['interest_rate_monthly']) ? (float) $data['interest_rate_monthly'] : null, $data['payment_method'] ?? 'cash');
        } catch (\LogicException $e) {
            throw new BusinessRule($e->getMessage(), 0, $e);
        }
        // `payment` carries the new loan's id (the app opens it from there) next to the renewal-interest payment when one was taken. A replay (MobileSubmitOnce)
        // repeats `payment` and `renewed_from_id` and rebuilds `loan` fresh from this response's loan id.
        $paid = DhiranPayment::where('dhiran_loan_id', $loan->id)->where('type', 'renewal_interest')->latest('id')->first();
        $new->unsetRelations();

        return MobileApi::ok([
            'replayed' => false,
            'payment' => ($paid ? self::summary($paid) : []) + ['renewed_loan_id' => $new->id],
            'renewed_from_id' => $new->renewed_from_id,
            'loan' => $this->detail->payload($new, $request->user()),
        ]);
    }

    /** What renewing collects now, from the same helpers the renewal uses (interest and penalty due, topped up to the minimum interest, plus the advance months a paid-in-advance loan keeps). */
    public function renewPreview(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);
        $in = $request->validate(['interest_rate_monthly' => ['nullable', ...LoanRates::RULES], 'tenure_months' => ['nullable', 'integer', 'min:1', 'max:60']]);
        $active = $loan->status === 'active';
        $due = $advance = 0.0;
        $months = 0;
        if ($active) {
            $this->service->accrueInterest($loan); // renewLoan accrues to today before it charges
            $loan->refresh();
            $due = $this->service->renewalDue($loan);
            [$months, $advance] = $this->service->renewalAdvance($loan, (float) ($in['interest_rate_monthly'] ?? $loan->interest_rate_monthly),
                (int) ($in['tenure_months'] ?? $loan->tenure_months), (float) $loan->outstanding_principal);
        }
        $collect = round($due + $advance, 2);
        $m = fn (float $v) => [number_format($v, 2, '.', ''), IndianNumber::rupee($v, 2)];
        [$c, $cf] = $m($collect); [$d, $df] = $m($due); [$a, $af] = $m($advance);

        return MobileApi::ok(['allowed' => $active, 'collect_now' => $c, 'collect_now_formatted' => $cf, 'renewal_due' => $d, 'renewal_due_formatted' => $df,
            'advance_amount' => $a, 'advance_amount_formatted' => $af, 'advance_months' => (int) $months]);
    }

    public function cancel(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return $this->done($request, $loan, fn () => $this->service->cancelPendingLoan($loan, trim((string) ($data['reason'] ?? ''))));
    }

    public function activate(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);

        return $this->done($request, $loan, function () use ($loan) {
            if ($loan->status !== 'pending_evidence') { throw new \LogicException('This loan is not awaiting evidence.'); }
            $this->service->activateLoan($loan);
        });
    }

    public function sendNotice(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);

        return $this->done($request, $loan, fn () => $this->service->sendForfeitureNotice($loan));
    }

    public function forfeit(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan);

        return $this->done($request, $loan, fn () => $this->service->executeForfeit($loan));
    }

    private function own(Request $request, DhiranLoan $loan): void
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);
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
