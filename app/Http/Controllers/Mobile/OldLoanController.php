<?php
namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\DhiranOldLoanController;
use App\Models\Dhiran\DhiranLoan;
use App\Services\Dhiran\DhiranCollateral;
use App\Services\Dhiran\DhiranListFilters;
use App\Services\Dhiran\DhiranOldLoans;
use App\Support\BusinessRule;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Old Loans (paper-book loans) for the phone: the same list, the same rules (DhiranOldLoans::rules / DhiranCollateral / bringIn) and the same
 * service call as the web form; this class validates, calls and answers. The spreadsheet import stays on the website. The route puts
 * can:dhiran.create (as the web does), a throttle and MobileSubmitOnce in front of the write.
 */
class OldLoanController
{
    public function __construct(private DhiranOldLoans $oldLoans, private LoanDetailController $detail) {}

    public function index(Request $request)
    {
        $input = $request->validate(['evidence' => 'nullable|string|in:missing,done']);
        $evidence = $input['evidence'] ?? '';
        $query = DhiranLoan::where('shop_id', $request->user()->shop_id)->whereRaw('brought_forward is true') // PostgreSQL: no 1 for a boolean
            ->select('dhiran_loans.*')->selectRaw(DhiranOldLoanController::evidenceSql() . ' as evidence_ok');
        if ($evidence !== '') {
            $query->whereRaw(($evidence === 'missing' ? 'not ' : '') . DhiranOldLoanController::evidenceSql());
        }
        $page = $query->with('customer.profilePhoto')->latest()->orderByDesc('id')->paginate(DhiranListFilters::perPage($request));

        return MobileApi::ok([
            'loans' => $page->getCollection()->map(fn (DhiranLoan $l) => LoanController::row($l) + ['evidence_ok' => (bool) $l->evidence_ok])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request)
    {
        $shopId = (int) $request->user()->shop_id;
        $data = $request->validate(DhiranOldLoans::rules((array) $request->input('items', []), $shopId), [], ['borrower.id_number' => 'Aadhaar card']);
        if ($itemErrors = DhiranCollateral::errors($data['items'])) {
            throw ValidationException::withMessages($itemErrors);
        }
        $writes = app(\App\Services\Dhiran\CustomerWrites::class);
        $holder = empty($data['customer_id']) ? $writes->existing($data['borrower']['mobile']) : null;
        try {
            $loan = $this->oldLoans->bringIn($data, $shopId);
        } catch (\LogicException $e) {
            throw new BusinessRule($e->getMessage(), 0, $e);
        }

        // Same shape the idempotent replay answers (payment is null: no money moved at entry).
        return MobileApi::ok(['replayed' => false, 'payment' => null, 'loan' => $this->detail->payload($loan->unsetRelations(), $request->user()),
            'warning' => $holder ? $writes->otherName($holder, $data['borrower']) : null]);
    }
}
