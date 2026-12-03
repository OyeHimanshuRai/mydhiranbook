<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranLoan;
use App\Services\Dhiran\DhiranListFilters;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;

/** Loans for the phone app. Same filters, tenant scope and ordering as the web list (DhiranListFilters); the app only displays what the server worked out. */
class LoanController
{
    public function index(Request $request)
    {
        $filters = DhiranListFilters::fromRequest($request); // status, search, metal, period, amount, overdue ... exactly the web's query string
        $page = $filters->applyToLoans(DhiranLoan::where('shop_id', $request->user()->shop_id)) // explicit shop filter on top of the tenant scope, as the web list does
            ->with('customer.profilePhoto')->latest()->orderByDesc('id') // id breaks ties, so rows never shift between pages
            ->paginate(DhiranListFilters::perPage($request));

        return MobileApi::ok([
            'loans' => $page->getCollection()->map(fn (DhiranLoan $loan) => self::row($loan))->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'statuses' => DhiranListFilters::STATUSES,
        ]);
    }

    /** One loan as the list shows it. Money is sent both exact and formatted (Indian grouping); the app never does money arithmetic. */
    public static function row(DhiranLoan $loan): array
    {
        $outstanding = (float) $loan->total_outstanding;
        return [
            'id' => $loan->id,
            'number' => $loan->loan_number,
            'status' => $loan->status,
            'status_label' => DhiranListFilters::STATUSES[$loan->status] ?? ucfirst(str_replace('_', ' ', $loan->status)),
            'customer' => $loan->customer ? ['id' => $loan->customer->id, 'name' => $loan->customer->name, 'mobile' => $loan->customer->mobile, 'has_photo' => $loan->customer->profilePhoto !== null] : null,
            'principal' => number_format((float) $loan->principal_amount, 2, '.', ''),
            'principal_formatted' => IndianNumber::rupee($loan->principal_amount, 2),
            'outstanding' => number_format($outstanding, 2, '.', ''),
            'outstanding_formatted' => IndianNumber::rupee($outstanding, 2),
            'loan_date' => $loan->loan_date?->toDateString(),
            'maturity_date' => $loan->maturity_date?->toDateString(),
        ];
    }
}
