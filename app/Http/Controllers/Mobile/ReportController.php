<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranLoanItem;
use App\Models\Dhiran\DhiranPayment;
use App\Services\Dhiran\DhiranExports;
use App\Services\Dhiran\DhiranListFilters;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Reports for the phone (read-only; CSV / printable-page export at /reports/{key}/export). Same filters, shop scope and totals as the web reports (DhiranController::report*); no PAN / ID / KYC
 * ever leaves. Behind can:dhiran.reports and the password unlock (ConfirmReportPassword's mobile branch reads the cache key set here).
 */
class ReportController
{
    public const KEYS = ['active' => 'Active loans', 'overdue' => 'Overdue loans', 'interest' => 'Interest collected', 'forfeiture' => 'Forfeited loans', 'cashbook' => 'Cash book', 'profitability' => 'Profitability'];
    private const UNLOCK_SECONDS = 3600; // same hour as the web (config auth.password_timeout)
    private const EXPORT_ROWS = 2000; // the printable page stops here (a PDF of tens of thousands of rows would hang the phone); the CSV has every row
    private const LOAN_ORDER = ['active' => ['loan_date', false], 'overdue' => ['maturity_date', true], 'forfeiture' => ['forfeited_at', false], 'profitability' => ['loan_date', false]];

    private bool $all = false; // export mode: one page holding up to EXPORT_ROWS rows

    /** Re-checks the signed-in person's password (same hash check as the web); the unlock belongs to this device session only. */
    public function unlock(Request $request)
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']]);
        $sid = $request->attributes->get('mobile_session')->id;
        $fails = 'pw-reverify:' . $request->user()->id;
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
        $filters = $this->filters($request, $key);

        return MobileApi::ok(['report' => $key, 'label' => self::KEYS[$key], 'from' => $filters->from(), 'to' => $filters->to()] + $this->data($request, $key, $filters));
    }

    /**
     * GET /reports/{key}/export?format=csv|html plus the screen's filters. csv = the web's own CSV export (every matching row); html = a
     * self-contained printable page the phone turns into a PDF (same rows and totals as the screen, first EXPORT_ROWS rows).
     * Nothing is stored server-side; both answer no-store.
     */
    public function export(Request $request, string $key)
    {
        abort_unless(isset(self::KEYS[$key]), 404);
        $format = $request->validate(['format' => ['required', 'in:csv,html']])['format'];
        $f = $this->filters($request, $key);

        return $format === 'csv' ? $this->csv($request, $key, $f) : $this->html($request, $key, $f);
    }

    private function filters(Request $request, string $key): DhiranListFilters
    {
        return DhiranListFilters::fromRequest($request, in_array($key, ['interest', 'cashbook', 'profitability'], true) ? 'this_month' : null);
    }

    private function data(Request $request, string $key, DhiranListFilters $f): array
    {
        return match ($key) {
            'interest' => $this->reportInterest($request, $f),
            'cashbook' => $this->reportCashbook($request, $f),
            default => $this->reportLoans($request, $key, $f),
        };
    }

    /** The loan-list reports' filtered query (shared by the screen and the CSV). */
    private function loanQuery(string $key, Request $request, DhiranListFilters $f): Builder
    {
        $shop = DhiranLoan::where('shop_id', $request->user()->shop_id);

        return match ($key) {
            'active' => $f->applyToLoans($shop->active()),
            'overdue' => $f->applyToLoans($shop->overdue(), null),
            'forfeiture' => $f->applyToLoans($shop->where('status', 'forfeited'), 'forfeited_at'),
            'profitability' => $f->applyToLoans($shop),
        };
    }

    private function reportLoans(Request $request, string $key, DhiranListFilters $f): array
    {
        $query = $this->loanQuery($key, $request, $f);
        [$col, $asc] = self::LOAN_ORDER[$key];
        $out = $this->loans($request, $query, $f, $col, $asc, $key === 'profitability');
        if ($key === 'forfeiture') {
            $out['totals']['items'] = DhiranLoanItem::whereIn('dhiran_loan_id', (clone $query)->reorder()->select('id'))->count();
        }

        return $out;
    }

    private function interestRows(Request $request, DhiranListFilters $f): Builder
    {
        return $f->applyPeriod(DhiranPayment::where('shop_id', (int) $request->user()->shop_id), 'payment_date')
            ->when($f->get('search'), fn ($q) => $q->whereHas('loan', fn ($l) => $f->applySearch($l)))
            ->where(fn ($q) => $q->where('interest_component', '>', 0)->orWhere('penalty_component', '>', 0));
    }

    private function reportInterest(Request $request, DhiranListFilters $f): array
    {
        $page = $this->interestRows($request, $f)->with(['loan', 'loan.customer.profilePhoto'])->latest('payment_date')->orderByDesc('id')->paginate($this->size($request), ['*'], 'page', $this->all ? 1 : null);

        // Money paid back out (a cancelled loan returning advance interest) counts negative, so it nets off the interest it reverses (as the web does).
        $sgn = "(case when direction = 'out' then -1 else 1 end)";
        $t = (array) $this->interestRows($request, $f)->toBase()->selectRaw("coalesce(sum(amount * {$sgn}), 0) as amount, coalesce(sum(interest_component * {$sgn}), 0) as interest,"
            . " coalesce(sum(penalty_component * {$sgn}), 0) as penalty, coalesce(sum(principal_component * {$sgn}), 0) as principal")->first();

        return [
            'rows' => $page->getCollection()->map(fn (DhiranPayment $p) => [
                'id' => $p->id, 'date' => $p->payment_date?->toDateString(), 'direction' => $p->direction,
                'loan_number' => $p->loan?->loan_number, 'customer' => $p->loan?->customer?->name, 'mobile' => $p->loan?->customer?->mobile,
                'customer_id' => $p->loan?->customer?->id, 'has_photo' => (bool) $p->loan?->customer?->profilePhoto,
            ] + self::money(['amount' => $p->amount, 'interest' => $p->interest_component, 'penalty' => $p->penalty_component, 'principal' => $p->principal_component]))->values(),
            'totals' => self::money($t),
            'page' => self::page($page),
        ];
    }

    private function cashPeriod(Request $request, DhiranListFilters $f): Builder
    {
        return $f->applyPeriod(DhiranCashEntry::where('shop_id', (int) $request->user()->shop_id), 'entry_date');
    }

    /** Whole-period balances (opening = every entry before it). The in/out filter never changes them. */
    private function cashTotals(Request $request, DhiranListFilters $f): array
    {
        $signed = DB::raw("CASE WHEN type = 'in' THEN amount ELSE -amount END");
        $opening = (float) DhiranCashEntry::where('shop_id', (int) $request->user()->shop_id)->where('entry_date', '<', $f->from())->sum($signed);
        $in = (float) $this->cashPeriod($request, $f)->where('type', 'in')->sum('amount');
        $out = (float) $this->cashPeriod($request, $f)->where('type', 'out')->sum('amount');

        return ['opening' => $opening, 'in' => $in, 'out' => $out, 'net' => $in - $out, 'closing' => $opening + $in - $out];
    }

    private function reportCashbook(Request $request, DhiranListFilters $f): array
    {
        $signed = DB::raw("CASE WHEN type = 'in' THEN amount ELSE -amount END");
        $totals = $this->cashTotals($request, $f);
        $page = $this->cashPeriod($request, $f)->when($f->get('cash'), fn ($q, $t) => $q->where('type', $t)) // the in/out filter narrows the rows only; the balances stay the whole book's
            ->with('loan')->orderBy('entry_date')->orderBy('id')->paginate($this->size($request, 50), ['*'], 'page', $this->all ? 1 : null);

        $first = $page->first();
        $balance = $totals['opening'] + ($first ? (float) $this->cashPeriod($request, $f)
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
            'totals' => self::money($totals),
            'page' => self::page($page),
        ];
    }

    private function size(Request $request, int $default = 20): int
    {
        return $this->all ? self::EXPORT_ROWS : DhiranListFilters::perPage($request, $default);
    }

    /** The web's CSV export (same queries, columns and formula-neutralising writer), with the shop's tenant context kept alive while it streams. */
    private function csv(Request $request, string $key, DhiranListFilters $f)
    {
        $x = app(DhiranExports::class);
        $day = now()->toDateString();
        if ($key === 'interest') {
            $resp = $x->payments($this->interestRows($request, $f)->latest('payment_date')->orderByDesc('id'), "interest-{$f->from()}-to-{$f->to()}");
        } elseif ($key === 'cashbook') {
            $resp = $x->cashbook($this->cashPeriod($request, $f)->when($f->get('cash'), fn ($q, $t) => $q->where('type', $t))->orderBy('entry_date')->orderBy('id'),
                $this->cashTotals($request, $f), ! $f->get('cash'), $f->from(), $f->to());
        } else {
            [$col, $asc] = self::LOAN_ORDER[$key];
            $name = ['active' => "active-loans-{$day}", 'overdue' => "overdue-loans-{$day}", 'forfeiture' => "forfeited-loans-{$day}", 'profitability' => "profitability-{$f->from()}-to-{$f->to()}"][$key];
            $resp = $x->loans($this->loanQuery($key, $request, $f)->orderBy($col, $asc ? 'asc' : 'desc')->orderBy('id', $asc ? 'asc' : 'desc'), $name);
        }
        // The rows are read when the response is sent, after the request left the tenant context: put it back around the stream.
        $shopId = (int) $request->user()->shop_id;
        $stream = $resp->getCallback();
        $resp->setCallback(fn () => TenantContext::runFor($shopId, $stream));
        $resp->headers->set('X-Content-Type-Options', 'nosniff');

        return $resp;
    }

    /** Self-contained printable page: inline styles, no scripts, links or tokens. Every value is escaped by the view. */
    private function html(Request $request, string $key, DhiranListFilters $f)
    {
        $this->all = true;
        $out = $this->data($request, $key, $f);
        $rows = collect($out['rows']);
        $t = $out['totals'];
        $cash = $key === 'cashbook';
        if ($key === 'interest') {
            $cols = ['Date', 'Loan', 'Customer', 'Received', 'Interest', 'Penalty', 'Principal'];
            $table = $rows->map(fn ($r) => [$r['date'] . ($r['direction'] === 'out' ? ' (paid out)' : ''), $r['loan_number'], $r['customer'], $r['amount_formatted'], $r['interest_formatted'], $r['penalty_formatted'], $r['principal_formatted']]);
            $totals = ['Received' => $t['amount_formatted'], 'Interest' => $t['interest_formatted'], 'Penalty' => $t['penalty_formatted'], 'Principal' => $t['principal_formatted']];
        } elseif ($cash) {
            $balance = ! $f->get('cash'); // with the in/out filter on, a per-row balance would be wrong (as on the web)
            $cols = array_merge(['Date', 'Loan', 'Type', 'Source', 'Method', 'Description', 'Amount'], $balance ? ['Balance'] : []);
            $table = $rows->map(fn ($r) => array_merge([$r['date'], $r['loan_number'], $r['type'] === 'in' ? 'In' : 'Out', $r['source'], $r['method_label'], $r['description'], $r['amount_formatted']], $balance ? [$r['balance_formatted']] : []));
            $totals = ['Opening balance' => $t['opening_formatted'], 'Money in' => $t['in_formatted'], 'Money out' => $t['out_formatted'], 'Closing balance' => $t['closing_formatted']];
        } else {
            $cols = ['Loan', 'Customer', 'Loan date', 'Maturity', 'Status', 'Principal', 'Outstanding'];
            $table = $rows->map(fn ($r) => [$r['number'], $r['customer']['name'] ?? null, $r['loan_date'], $r['maturity_date'], $r['status_label'], $r['principal_formatted'], $r['outstanding_formatted']]);
            $totals = ['Loans' => $t['count'], 'Principal' => $t['principal_formatted'], 'Outstanding' => $t['outstanding_formatted'], 'Interest collected' => $t['interest_formatted'],
                'Penalty collected' => $t['penalty_formatted'], 'Fees' => $t['fees_formatted']] + ($key === 'forfeiture' ? ['Items forfeited' => $t['items']] : []);
        }
        $period = $key === 'overdue' || ! $f->from() || ! $f->to() ? 'All dates' : $f->from() . ' to ' . $f->to();
        $html = view('dhiran.reports.mobile-print', [
            'shop' => (string) ($request->user()->shop?->name ?: 'MyDhiranBook'), 'title' => self::KEYS[$key], 'period' => $period, 'when' => now()->format('d M Y, h:i A'),
            'cols' => $cols, 'table' => $table->all(), 'totals' => $totals, 'shown' => $rows->count(), 'total' => (int) $out['page']['total'],
            'right' => ['Received', 'Interest', 'Penalty', 'Principal', 'Amount', 'Balance', 'Outstanding'],
        ])->render();

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    /** Loan-list reports: rows as the loans list shows them, cards over EVERY matching loan (not only the page). */
    private function loans(Request $request, Builder $query, DhiranListFilters $f, string $orderBy, bool $asc = false, bool $profitability = false): array
    {
        $totals = $this->loanTotals($query);
        if ($profitability) { // money paid out, not the face value: a renewal is not a second loan
            $totals['principal'] = $totals['disbursed'];
        }
        $page = (clone $query)->with('customer.profilePhoto')->orderBy($orderBy, $asc ? 'asc' : 'desc')->orderBy('id', $asc ? 'asc' : 'desc')->paginate($this->size($request), ['*'], 'page', $this->all ? 1 : null);

        return [
            'rows' => $page->getCollection()->map(fn (DhiranLoan $l) => LoanController::row($l))->values(),
            'totals' => ['count' => $totals['count']] + self::money(array_diff_key($totals, ['count' => 0])),
            'page' => self::page($page),
        ];
    }

    /** Keep in sync with DhiranController::loanTotals (private there): count, principal, what is owed on open loans, plus LoanEarnings. */
    private function loanTotals(Builder $query): array
    {
        $row = (clone $query)->reorder()->toBase()->selectRaw(
            'count(*) as count, coalesce(sum(principal_amount), 0) as principal,'
            . " coalesce(sum(case when status in ('pending_evidence', 'active') then coalesce(outstanding_principal, 0) + coalesce(outstanding_interest, 0) + coalesce(outstanding_penalty, 0) end), 0) as outstanding"
        )->first();

        return ['count' => (int) $row->count] + array_map('floatval', array_diff_key((array) $row, ['count' => 0]))
            + \App\Services\Dhiran\LoanEarnings::totals($query);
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
