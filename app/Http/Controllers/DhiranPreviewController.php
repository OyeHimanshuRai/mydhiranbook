<?php

namespace App\Http\Controllers;

use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Services\Dhiran\DhiranCollateral;
use App\Services\Dhiran\LoanPreview;
use App\Services\DhiranService;
use App\Support\IndianNumber;
use Illuminate\Http\Request;

class DhiranPreviewController extends Controller
{
    public function create(Request $request, LoanPreview $preview)
    {
        $rules = DhiranCollateral::rules();
        $rules['items'] = 'nullable|array|max:100';
        $rules['items.*'] = 'array';
        $rules['items.*.description'] = 'nullable|string|max:255';
        $rules['items.*.purity'] = 'nullable|numeric|min:0|max:1000';
        $rules['items.*.purityPick'] = 'nullable|string|max:20';
        $input = $request->validate($rules + [
            'principal_amount' => 'nullable|numeric|min:0|max:999999999.99',
            'interest_rate_monthly' => 'nullable|numeric|min:0|max:10',
            'tenure_months' => 'nullable|integer|min:0|max:120',
            'advance_interest_months' => 'nullable|integer|min:0|max:3',
            'apply_gold_rate' => 'nullable|boolean',
            'gold_rate_on_date' => 'nullable|numeric|min:0|max:999999.9999',
            'previous_gold_rate' => 'nullable|numeric|min:0|max:999999.9999',
        ]);
        $input['items'] = array_values($input['items'] ?? []);

        return response()->json($preview->create(DhiranSettings::getForShop($request->user()->shop_id), $input))
            ->header('Cache-Control', 'no-store');
    }

    public function renew(Request $request, DhiranLoan $loan, DhiranService $service)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);
        $input = $request->validate(['interest_rate_monthly' => 'nullable|numeric|min:0|max:10']);
        $settings = DhiranSettings::getForShop($loan->shop_id);
        $months = $loan->status === 'active' && $settings->advance_interest_enabled ? min((int) $loan->advance_interest_months, 3) : 0;
        $amount = round($service->coverInterest((float) ($input['interest_rate_monthly'] ?? $loan->interest_rate_monthly),
            today(), today()->addMonthsNoOverflow($months), (float) $loan->outstanding_principal), 2);

        return response()->json(['amount' => $amount, 'formatted' => IndianNumber::rupee($amount, 2)])
            ->header('Cache-Control', 'no-store');
    }
}
