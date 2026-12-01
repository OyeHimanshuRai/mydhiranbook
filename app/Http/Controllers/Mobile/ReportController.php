<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranLoanItem;
use App\Models\Dhiran\DhiranPayment;
use App\Services\Dhiran\DhiranListFilters;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Reports for the phone (read-only, no export). Same filters, shop scope and totals as the web reports (DhiranController::report*); no PAN / ID / KYC
 * ever leaves. Behind can:dhiran.reports and the password unlock (ConfirmReportPassword's mobile branch reads the cache key set here).
 */
class ReportController
{
    public const KEYS = ['active' => 'Active loans', 'overdue' => 'Overdue loans', 'interest' => 'Interest collected', 'forfeiture' => 'Forfeited loans', 'cashbook' => 'Cash book', 'profitability' => 'Profitability'];
    private const UNLOCK_SECONDS = 3600; // same hour as the web (config auth.password_timeout)

    /** Re-checks the signed-in person's password (same hash check as the web); the unlock belongs to this device session only. */
    public function unlock(Request $request)
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']]);
        $sid = $request->attributes->get('mobile_session')->id;
        $fails = 'report-unlock-fails:' . $sid;
        if (RateLimiter::tooManyAttempts($fails, 5)) { throw new \Illuminate\Http\Exceptions\ThrottleRequestsException('Too many wrong passwords.'); } // 5 wrong guesses, then 15 minutes out
        if (! Hash::check($data['password'], (string) $request->user()->password)) {
            RateLimiter::hit($fails, 900);
            throw ValidationException::withMessages(['password' => 'This password is not correct.']);
        }
        RateLimiter::clear($fails);
        Cache::put('report_unlock:' . $sid, true, self::UNLOCK_SECONDS);

        return MobileApi::ok(['unlocked' => true, 'expires_in' => self::UNLOCK_SECONDS]);
    }

    public function index()
    {
        return MobileApi::ok(['reports' => collect(self::KEYS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()]);
    }

    public function show(Request $request, string $key)
    {
        abort_unless(isset(self::KEYS[$key]), 404);
        $filters = DhiranListFilters::fromRequest($request, in_array($key, ['interest', 'cashbook', 'profitability'], true) ? 'this_month' : null);
        $out = $this->{'report' . ucfirst($key)}($request, $filters);

        return MobileApi::ok(['report' => $key, 'label' => self::KEYS[$key], 'from' => $filters->from(), 'to' => $filters->to()] + $out);
    }

    private function reportActive(Request $request, DhiranListFilters $f): array
    {
        $query = $f->applyToLoans(DhiranLoan::where('shop_id', $request->user()->shop_id)->active());
        return $this->loans($request, $query, $f, 'loan_date');
    }

    private function reportOverdue(Request $request, DhiranListFilters $f): array
    {
        $query = $f->applyToLoans(DhiranLoan::where('shop_id', $request->user()->shop_id)->overdue(), null);
        return $this->loans($request, $query, $f, 'maturity_date', asc: true);
    }

    private function reportProfitability(Request $request, DhiranListFilters $f): array
    {
        $query = $f->applyToLoans(DhiranLoan::where('shop_id', $request->user()->shop_id));
        return $this->loans($request, $query, $f, 'loan_date');
    }

    private function reportForfeiture(Request $request, DhiranListFilters $f): array
    {
        $query = $f->applyToLoans(DhiranLoan::where('shop_id', $request->user()->shop_id)->where('status', 'forfeited'), 'forfeited_at');
        $out = $this->loans($request, $query, $f, 'forfeited_at');
        $out['totals']['items'] = DhiranLoanItem::whereIn('dhiran_loan_id', (clone $query)->reorder()->select('id'))->count();
        return $out;
    }

    private function reportInterest(Request $request, DhiranListFilters $f): array
    {
        $shopId = (int) $request->user()->shop_id;
        $period = fn () => $f->applyPeriod(DhiranPayment::where('shop_id', $shopId), 'payment_date')
            ->when($f->get('search'), fn ($q) => $q->whereHas('loan', fn ($l) => $f->applySearch($l)));
        $rows = fn () => $period()->where(fn ($q) => $q->where('interest_component', '>', 0)->orWhere('penalty_component', '>', 0));
        $page = $rows()->with(['loan', 'loan.customer'])->latest('payment_date')->orderByDesc('id')->paginate(DhiranListFilters::perPage($request));

        // Money paid back out (a cancelled loan returning advance interest) counts negative, so it nets off the interest it reverses (as the web does).
        $sgn = "(case when direction = 'out' then -1 else 1 end)";
        $t = (array) $rows()->toBase()->selectRaw("coalesce(sum(amount * {$sgn}), 0) as amount, coalesce(sum(interest_component * {$sgn}), 0) as interest,"
            . " coalesce(sum(penalty_component * {$sgn}), 0) as penalty, coalesce(sum(principal_component * {$sgn}), 0) as principal")->first();

        return [
            'rows' => $page->getCollection()->map(fn (DhiranPayment $p) => [
                'id' => $p->id, 'date' => $p->payment_date?->toDateString(), 'direction' => $p->direction,
                'loan_number' => $p->loan?->loan_number, 'customer' => $p->loan?->customer?->name, 'mobile' => $p->loan?->customer?->mobile,
            ] + self::money(['amount' => $p->amount, 'interest' => $p->interest_component, 'penalty' => $p->penalty_component, 'principal' => $p->principal_component]))->values(),
            'totals' => self::money($t),
            'page' => self::page($page),
        ];
    }

    private function reportCashbook(Request $request, DhiranListFilters $f): array
    {
        $shopId = (int) $request->user()->shop_id;
        $signed = DB::raw("CASE WHEN type = 'in' THEN amount ELSE -amount END");
        $all = fn () => DhiranCashEntry::where('shop_id', $shopId);
        $period = fn () => $f->applyPeriod($all(), 'entry_date');

        $opening = (float) $all()->where('entry_date', '<', $f->from())->sum($signed);
        $in = (float) $period()->where('type', 'in')->sum('amount');
        $out = (float) $period()->where('type', 'out')->sum('amount');
        $page = $period()->when($f->get('cash'), fn ($q, $t) => $q->where('type', $t)) // the in/out filter narrows the rows only; the balances stay the whole book's
            ->with('loan')->orderBy('entry_date')->orderBy('id')->paginate(DhiranListFilters::perPage($request, 50));

        $first = $page->first();
        $balance = $opening + ($first ? (float) $period()
            ->where(fn ($q) => $q->where('entry_date', '<', $first->entry_date)->orWhere(fn ($w) => $w->where('entry_date', $first->entry_date)->where('id', '<', $first->id)))
            ->sum($signed) : 0);

        return [
            'rows' => $page->getCollection()->map(function (DhiranCashEntry $e) use (&$balance) {
                $balance += $e->type === 'in' ? (float) $e->amount : -(float) $e->amount; // running balance worked out here, never in the app
                return [
                    'id' => $e->id, 'date' => $e->entry_date?->toDateString(), 'type' => $e->type, 'loan_number' => $e->loan?->loan_number,
                    'source' => ucfirst(str_replace('_', ' ', (string) ($e->source_type ?? ''))), 'method_label' => DhiranPayment::methodLabel($e->payment_method),
                    'description' => $e->description,
                ] + self::money(['amount' => $e->amount, 'balance' => $balance]);
            })->values(),
            'totals' => self::money(['opening' => $opening, 'in' => $in, 'out' => $out, 'net' => $in - $out, 'closing' => $opening + $in - $out]),
            'page' => self::page($page),
        ];
    }

    /** Loan-list reports: rows as the loans list shows them, cards over EVERY matching loan (not only the page). */
    private function loans(Request $request, Builder $query, DhiranListFilters $f, string $orderBy, bool $asc = false): array
    {
        $totals = $this->loanTotals($query);
        $page = (clone $query)->with('customer')->orderBy($orderBy, $asc ? 'asc' : 'desc')->orderBy('id', $asc ? 'asc' : 'desc')->paginate(DhiranListFilters::perPage($request));

        return [
            'rows' => $page->getCollection()->map(fn (DhiranLoan $l) => LoanController::row($l))->values(),
            'totals' => ['count' => $totals['count']] + self::money(array_diff_key($totals, ['count' => 0])),
            'page' => self::page($page),
        ];
    }

    /** Keep in sync with DhiranController::loanTotals (private there): count, principal, what is owed on open loans, interest / penalty collected, fees. */
    private function loanTotals(Builder $query): array
    {
        $row = (clone $query)->reorder()->toBase()->selectRaw(
            'count(*) as count, coalesce(sum(principal_amount), 0) as principal,'
            . " coalesce(sum(case when status in ('pending_evidence', 'active') then coalesce(outstanding_principal, 0) + coalesce(outstanding_interest, 0) + coalesce(outstanding_penalty, 0) end), 0) as outstanding,"
            . ' coalesce(sum(total_interest_collected), 0) as interest, coalesce(sum(total_penalty_collected), 0) as penalty,'
            . ' coalesce(sum(processing_fee), 0) as fees'
        )->first();

        return ['count' => (int) $row->count] + array_map('floatval', array_diff_key((array) $row, ['count' => 0]));
    }

    private static function page($p): array
    {
        return ['current' => $p->currentPage(), 'last' => $p->lastPage(), 'per_page' => $p->perPage(), 'total' => $p->total()];
    }

    private static function money(array $values): array
    {
        $out = [];
        foreach ($values as $k => $v) {
            $out[$k] = number_format((float) $v, 2, '.', '');
            $out[$k . '_formatted'] = IndianNumber::rupee((float) $v, 2);
        }
        return $out;
    }
}
