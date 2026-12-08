<?php

namespace App\Http\Controllers;

use App\Models\Dhiran\DhiranItemSale;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranLoanItem;
use App\Services\DhiranService;
use Illuminate\Http\Request;

/** Selling forfeited items: a review screen first, then a confirmation with the signed-in owner's password. */
class DhiranSaleController extends Controller
{
    public function __construct(private DhiranService $service) {}

    public function review(Request $request, DhiranLoan $loan, DhiranLoanItem $item)
    {
        $this->own($loan, $item->dhiran_loan_id);
        $value = (float) $request->validate(['sale_value' => 'required|numeric|min:0.01|max:999999999.99|decimal:0,2'])['sale_value'];

        try {
            $quote = $this->service->saleQuote($item, $value);
        } catch (\LogicException $e) {
            return redirect()->route('dhiran.show', $loan)->with('error', $e->getMessage());
        }

        return view('dhiran.sale-review', compact('loan', 'item', 'value', 'quote'));
    }

    public function store(Request $request, DhiranLoan $loan, DhiranLoanItem $item)
    {
        $this->own($loan, $item->dhiran_loan_id);
        $data = $request->validate([
            'sale_value' => 'required|numeric|min:0.01|max:999999999.99|decimal:0,2',
            'payment_method' => 'nullable|in:cash,upi,card,bank_transfer',
            'confirm' => 'accepted',
            'password' => ['required', 'current_password'],
        ]);

        try {
            $this->service->sellForfeitedItem($item, (float) $data['sale_value'], $data['payment_method'] ?? 'cash');
        } catch (\LogicException $e) {
            return redirect()->route('dhiran.show', $loan)->with('error', $e->getMessage());
        }

        return redirect()->route('dhiran.show', $loan)->with('success', 'Sale recorded.');
    }

    public function surplus(Request $request, DhiranLoan $loan, DhiranItemSale $sale)
    {
        $this->own($loan, $sale->dhiran_loan_id);
        $data = $request->validate(['confirm' => 'accepted', 'payment_method' => 'nullable|in:cash,upi,card,bank_transfer']);

        try {
            $this->service->paySaleSurplus($sale, $data['payment_method'] ?? 'cash');
        } catch (\LogicException $e) {
            return redirect()->route('dhiran.show', $loan)->with('error', $e->getMessage());
        }

        return redirect()->route('dhiran.show', $loan)->with('success', 'Surplus payment recorded.');
    }

    private function own(DhiranLoan $loan, int|string $childLoanId): void
    {
        abort_unless((int) $loan->shop_id === (int) auth()->user()->shop_id && (int) $childLoanId === (int) $loan->id, 404);
    }
}
