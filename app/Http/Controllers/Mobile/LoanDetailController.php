<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranLoanItem;
use App\Models\Dhiran\DhiranPayment;
use App\Models\Dhiran\LoanEvent;
use App\Services\Dhiran\DhiranListFilters;
use App\Services\DhiranService;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;

/** One loan for the phone app: what the web loan page shows, as a fixed whitelist of fields (never a raw model). The server decides which actions are possible; the app only shows them. */
class LoanDetailController
{
    public function __construct(private DhiranService $service) {}

    public function show(Request $request, DhiranLoan $loan)
    {
        return MobileApi::ok($this->payload($loan, $request->user()));
    }

    /** The loan as the app shows it. Also what every write endpoint returns, so the app never has to work out the new state itself. */
    public function payload(DhiranLoan $loan, \App\Models\User $user): array
    {
        abort_unless((int) $loan->shop_id === (int) $user->shop_id, 404); // binding already runs in the shop's tenant context; this is the second lock

        // Paid in advance: the server works out the next installment first (it brings the interest up to date), so the money below is current.
        $installment = null;
        if ($loan->status === 'active' && ($due = $loan->nextInstallmentDue())) {
            $installment = ['due' => $due, 'amount' => $this->service->installmentAmount($loan), 'days' => (int) today()->diffInDays($due, false)];
        }

        $loan->load(['customer.profilePhoto', 'items']); // both scoped to this loan / this shop by their relations and the tenant scope
        $payments = $loan->payments()->orderByDesc('payment_date')->orderByDesc('id')->get();
        $evidence = $this->service->evidenceStatus($loan);
        $actions = self::actions($loan, $payments->isEmpty(), $evidence['ok'], fn (string $p) => $user->can($p));

        return [
            'loan' => [
                'id' => $loan->id,
                'number' => $loan->loan_number,
                'status' => $loan->status,
                'status_label' => DhiranListFilters::STATUSES[$loan->status] ?? ucfirst(str_replace('_', ' ', $loan->status)),
                'loan_date' => $loan->loan_date?->toDateString(),
                'maturity_date' => $loan->maturity_date?->toDateString(),
                'interest_counted_to' => ($loan->interest_accrued_through ?? $loan->loan_date)?->toDateString(),
                'tenure_months' => (int) $loan->tenure_months,
                'interest_rate_monthly' => number_format((float) $loan->interest_rate_monthly, 2, '.', ''),
                'interest_type' => $loan->interest_type,
                'interest_type_label' => ucfirst((string) $loan->interest_type),
                'ltv_percent' => number_format((float) ($loan->ltv_percent ?? 0), 1, '.', ''),
                'brought_forward' => (bool) $loan->brought_forward,
                'notes' => $loan->notes,
            ] + self::money(array_filter(['gold_rate_at_pledge' => $loan->gold_rate_on_date, 'silver_rate_at_pledge' => $loan->silver_rate_on_date ?? 0], fn ($v) => (float) $v > 0)),
            'customer' => $loan->customer ? ['id' => $loan->customer->id, 'name' => $loan->customer->name, 'mobile' => $loan->customer->mobile, 'has_photo' => $loan->customer->profilePhoto !== null] : null, // never PAN / ID number / KYC
            'money' => self::money([
                'principal' => $loan->principal_amount,
                'outstanding_principal' => $loan->outstanding_principal ?? $loan->principal_amount,
                'outstanding_interest' => $loan->outstanding_interest ?? 0,
                'outstanding_penalty' => $loan->outstanding_penalty ?? 0,
                'total_outstanding' => $loan->total_outstanding,
            ]),
            'items' => $loan->items->map(fn (DhiranLoanItem $i) => self::item($i))->values(),
            'payments' => $payments->map(fn (DhiranPayment $p) => self::payment($p))->values(),
            'evidence' => ['item_photo' => (bool) $evidence['item_photo'], 'id_proof' => (bool) $evidence['id_proof'], 'ok' => (bool) $evidence['ok']],
            'installment' => $installment ? [
                'due_date' => $installment['due']->toDateString(),
                'days' => $installment['days'], // negative = late
                'late' => $installment['days'] < 0,
                'collectable' => $installment['days'] <= 7 && in_array('pay_interest', $actions, true), // the web enables the button from 7 days before
            ] + self::money(['amount' => $installment['amount']]) : null,
            'actions' => $actions,
            'activity' => $user->can('dhiran.audit') ? $this->activity($loan) : null, // null = not allowed to read it (an empty list = nothing logged)
        ];
    }

    /** The buttons the web loan page shows for this loan and this user (show.blade.php), as keys. The app never works this out itself. */
    private static function actions(DhiranLoan $loan, bool $noPayments, bool $evidenceOk, callable $can): array
    {
        $active = $loan->status === 'active';
        $pending = $loan->status === 'pending_evidence';
        $create = $can('dhiran.create');
        $pay = $active && $can('dhiran.pay');
        $forfeit = $active && $can('dhiran.forfeit');
        $removableOld = $loan->brought_forward && $active && $noPayments;

        return array_keys(array_filter([
            'activate' => $pending && $create && $evidenceOk,
            'cancel' => ($pending || $removableOld) && $create,
            'pay_interest' => $pay,
            'pay_installment' => $pay && ($due = $loan->nextInstallmentDue()) && $due->lte(today()->addDays(7)), // the web enables its button from 7 days before the due date
            'repay' => $pay,
            'release_item' => $active && $can('dhiran.release'),
            'renew' => $active && $can('dhiran.renew'),
            'pre_close' => $pay,
            'send_notice' => $forfeit && $loan->forfeitureNoticeDue(),
            'forfeit' => $forfeit && $loan->canExecuteForfeit(),
        ]));
    }

    /** Amounts as an exact 2-decimal string plus the Indian-grouped rupee text, like LoanController::row. */
    private static function money(array $values): array
    {
        $out = [];
        foreach ($values as $key => $v) {
            $out[$key] = number_format((float) $v, 2, '.', '');
            $out[$key . '_formatted'] = IndianNumber::rupee($v, 2);
        }
        return $out;
    }

    private static function item(DhiranLoanItem $i): array
    {
        $metal = $i->metal_type ?? 'gold';
        $purity = $metal === 'other' ? null : rtrim(rtrim((string) $i->purity, '0'), '.');
        return [
            'id' => $i->id,
            'description' => $i->description,
            'metal' => $metal,
            'gross_weight' => number_format((float) $i->gross_weight, 3, '.', ''),
            'net_weight' => number_format((float) $i->net_metal_weight, 3, '.', ''),
            'fine_weight' => number_format((float) $i->fine_weight, 3, '.', ''),
            'purity' => $purity,
            'purity_label' => $purity === null ? null : $purity . ($metal === 'silver' ? '' : 'K'),
            'status' => $i->status ?? 'pledged',
            'status_label' => ucfirst((string) ($i->status ?? 'pledged')),
            'huid' => $i->huid,
        ] + self::money(['market_value' => $i->market_value, 'loan_value' => $i->loan_value]);
    }

    public static function payment(DhiranPayment $p): array
    {
        $release = str_starts_with((string) $p->notes, 'Item release payment:'); // the web shows these as "Item Release"
        return [
            'id' => $p->id,
            'date' => $p->payment_date?->toDateString(),
            'type' => $p->type,
            'type_label' => $release ? 'Item Release' : ($p->type ? ucwords(str_replace('_', ' ', $p->type)) : null),
            'method' => $p->payment_method,
            'method_label' => DhiranPayment::methodLabel($p->payment_method),
        ] + self::money([
            'amount' => $p->amount,
            'principal' => $p->principal_component ?? 0,
            'interest' => $p->interest_component ?? 0,
            'penalty' => $p->penalty_component ?? 0,
        ]);
    }

    /** Newest 12 lines of people's actions (the daily system lines live on the full log). Only when the user holds dhiran.audit. */
    private function activity(DhiranLoan $loan): array
    {
        return LoanEvent::where('dhiran_loan_id', $loan->id)->where('category', '!=', 'system')
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(12)->get()
            ->map(fn (LoanEvent $e) => ['when' => $e->occurred_at?->toIso8601String(), 'who' => $e->actor_name, 'category' => $e->category, 'summary' => $e->summary])
            ->all();
    }
}
