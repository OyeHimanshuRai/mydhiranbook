<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranAttachment;
use App\Models\Dhiran\DhiranLoan;
use App\Services\Dhiran\DhiranListFilters;
use App\Support\AadhaarMask;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;

/** Read-only customers for the phone app. Same search, tenant scope and loan totals as the web borrowers list; KYC is a masked summary only. */
class CustomerController
{
    /** What a loan still owes; same expression as the web borrowers list. */
    private const OWED = 'COALESCE(outstanding_principal, 0) + COALESCE(outstanding_interest, 0) + COALESCE(outstanding_penalty, 0)';

    public function index(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:100']);
        $shopId = (int) $request->user()->shop_id;

        $query = Customer::query()->where('shop_id', $shopId) // explicit shop filter on top of the tenant scope
            ->select(['id', 'shop_id', 'first_name', 'last_name', 'mobile', 'customer_code', 'created_at']) // never loads the encrypted PAN / ID number
            ->withExists('profilePhoto as has_photo');
        if ($request->filled('search')) {
            $like = '%' . addcslashes((string) $request->input('search'), '%_\\') . '%'; // literal match: % _ \ are not wildcards
            $query->where(fn ($q) => $q->where('first_name', 'ilike', $like)->orWhere('last_name', 'ilike', $like)
                ->orWhere('mobile', 'ilike', $like)->orWhere('customer_code', 'ilike', $like)
                ->orWhereRaw("concat(first_name, ' ', last_name) ilike ?", [$like]));
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(DhiranListFilters::perPage($request)); // id breaks ties

        // Open-loan count and outstanding for the page's customers in ONE grouped query (no query per row).
        $totals = DhiranLoan::where('shop_id', $shopId)->whereIn('customer_id', $page->pluck('id'))->whereIn('status', DhiranLoan::OPEN)
            ->groupBy('customer_id')->selectRaw('customer_id, COUNT(*) as loans, SUM(' . self::OWED . ') as owed')->get()->toBase()->keyBy('customer_id');
        // Loan state, as the web's customer table words it (all statuses, so "never borrowed" and "nothing open" differ). One query for the page.
        $states = DhiranLoan::where('shop_id', $shopId)->whereIn('customer_id', $page->pluck('id'))
            ->groupBy('customer_id')->selectRaw("customer_id, COUNT(*) as loans, COUNT(*) FILTER (WHERE status = 'active') as active, COUNT(*) FILTER (WHERE status = 'pending_evidence') as pending")
            ->get()->toBase()->keyBy('customer_id');

        return MobileApi::ok([
            'customers' => $page->getCollection()->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'customer_code' => $c->customer_code,
                'mobile' => $c->mobile,
                'has_photo' => (bool) $c->has_photo,
                'loan_state' => self::loanState($states[$c->id] ?? null),
                'pending_evidence' => (int) ($states[$c->id]->pending ?? 0),
            ] + self::money($totals[$c->id]->loans ?? 0, $totals[$c->id]->owed ?? 0, 'active_loans'))->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Same order of checks as the web borrower table: evidence first, then active, then never borrowed, else nothing open. */
    private static function loanState(?object $row): string
    {
        return match (true) {
            (int) ($row->pending ?? 0) > 0 => 'evidence',
            (int) ($row->active ?? 0) > 0 => 'active',
            (int) ($row->loans ?? 0) === 0 => 'none',
            default => 'no_open',
        };
    }

    public function show(Request $request, Customer $customer)
    {
        $shopId = (int) $request->user()->shop_id;
        abort_unless((int) $customer->shop_id === $shopId, 404);

        // Loans by status in one grouped query; only open loans owe anything.
        $byStatus = DhiranLoan::where('shop_id', $shopId)->where('customer_id', $customer->id)->groupBy('status')
            ->selectRaw('status, COUNT(*) as loans, SUM(' . self::OWED . ') as owed')->get()->toBase()->keyBy('status');
        $counts = [];
        foreach (array_keys(DhiranListFilters::STATUSES) as $status) { $counts[$status] = (int) ($byStatus[$status]->loans ?? 0); }
        $open = $byStatus->only(DhiranLoan::OPEN);

        $loans = DhiranLoan::where('shop_id', $shopId)->where('customer_id', $customer->id)->with('customer.profilePhoto')
            ->latest()->orderByDesc('id')->limit(50)->get();

        return MobileApi::ok([
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'mobile' => $customer->mobile,
                'address' => $customer->address,
                'state_code' => $customer->state_code,
                'notes' => $customer->notes,
                'has_photo' => $customer->profilePhoto()->exists(),
                'kyc' => [
                    'has_pan' => filled($customer->pan),
                    'pan_masked' => filled($customer->pan) ? str_repeat('*', max(0, strlen($customer->pan) - 4)) . substr($customer->pan, -4) : null,
                    'has_id_number' => filled($customer->id_number),
                    'aadhaar_masked' => AadhaarMask::mask($customer->id_number),
                    // so New Loan can say the proof is already on file, as on the web
                    'has_id_proof' => DhiranAttachment::where('owner_type', DhiranAttachment::OWNER_CUSTOMER)->where('owner_id', $customer->id)
                        ->whereIn('document_type', ['id_proof_front', 'id_proof_back'])->exists(),
                ],
            ],
            'summary' => ['loans_by_status' => $counts, 'total_loans' => array_sum($counts)]
                + self::money((int) $open->sum('loans'), $open->sum(fn ($r) => (float) $r->owed), 'active_loans'),
            'loans' => $loans->map(fn (DhiranLoan $loan) => LoanController::row($loan))->values(),
        ]);
    }

    /** Open-loan count plus outstanding, exact and formatted (Indian grouping); the app never does money arithmetic. */
    private static function money(int|string $count, float|string $owed, string $countKey): array
    {
        return [$countKey => (int) $count, 'outstanding' => number_format((float) $owed, 2, '.', ''), 'outstanding_formatted' => IndianNumber::rupee((float) $owed, 2)];
    }
}
