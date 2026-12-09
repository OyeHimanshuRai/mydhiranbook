<?php

namespace App\Services\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Loan-default and receipt settings: ONE set of rules and one save, shared by the website (DhiranController::updateSettings,
 * DhiranReceiptSettingsController::update) and the phone (Mobile\SettingsController), so both validate and store identically.
 * Only the keys returned by validate() reach the model: no shop_id or other column can be mass-assigned from a request.
 */
class SettingsSaver
{
    /** Exactly the fields the loan settings page sends; each is a setting that new loans read. */
    public static function loanRules(?string $feeType): array
    {
        return [
            'default_interest_rate_monthly' => ['required', ...LoanRates::RULES],
            'default_interest_type'         => 'required|in:flat,daily,compound',
            'default_penalty_rate_monthly'  => ['required', ...LoanRates::RULES],
            'default_min_interest_months'   => 'required|integer|min:0|max:12',
            'default_ltv_ratio'             => 'required|numeric|min:1|max:100',
            'high_value_threshold'          => 'required|numeric|min:0|max:999999999999.99', // decimal(14,2)
            'high_value_ltv_ratio'          => 'required|numeric|min:1|max:100',
            'min_loan_amount'               => 'required|numeric|min:0|max:999999999999.99',
            'max_loan_amount'               => 'required|numeric|gte:min_loan_amount|max:999999999999.99',
            'processing_fee_type'           => 'required|in:flat,percent',
            'processing_fee_value'          => ['required', 'numeric', 'min:0', 'max:' . ($feeType === 'percent' ? 100 : 99999999.99)], // decimal(10,2); a percentage is at most 100
            'default_tenure_months'         => 'required|integer|min:1|max:60',
            'default_min_lock_months'       => 'required|integer|min:0|max:60',
            'grace_period_days'             => 'required|integer|min:0|max:90',
            'forfeiture_notice_days'        => 'required|integer|min:0|max:365',
            'loan_number_prefix'            => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-_]{1,10}$/'],
            'sms_reminders_enabled'         => 'nullable|boolean',
            'reminder_days_before_due'      => 'nullable|integer|min:1|max:30',
            'advance_interest_enabled'      => 'nullable|boolean',
            'advance_interest_default_months' => 'nullable|integer|min:1|max:3',
            'loan_number_digits'            => 'nullable|integer|min:1|max:8',
            'gold_rate_per_gram'            => 'nullable|numeric|min:0|max:999999.9999',
            'silver_rate_per_gram'          => 'nullable|numeric|min:0|max:999999.9999',
            'rate_tolerance_percent'        => 'nullable|numeric|min:0|max:50',
            'renewal_min_rate_monthly'      => 'nullable|numeric|min:0|max:100',
            'max_renewals'                  => 'nullable|integer|min:1|max:100',
        ];
    }

    /** @param array $data the validated result of loanRules(); $request supplies the checkbox-style booleans (absent = off) */
    public static function saveLoan(int $shopId, array $data, Request $request): DhiranSettings
    {
        if (! empty($data['loan_number_prefix'])) { $data['loan_number_prefix'] = strtoupper($data['loan_number_prefix']); } // DH-1 and dh-1 are one prefix
        $data['sms_reminders_enabled'] = $request->boolean('sms_reminders_enabled');
        $data['advance_interest_enabled'] = $request->boolean('advance_interest_enabled');
        $data['advance_interest_default_months'] = $data['advance_interest_default_months'] ?? 1;
        $settings = DhiranSettings::getForShop($shopId);
        $data['loan_number_digits'] = $data['loan_number_digits'] ?? $settings->loan_number_digits ?? 6;
        if (($data['rate_tolerance_percent'] ?? null) === null) { unset($data['rate_tolerance_percent']); } // blank keeps the stored tolerance
        if (($data['renewal_min_rate_monthly'] ?? null) === null) { unset($data['renewal_min_rate_monthly']); } // blank keeps the stored floor; max_renewals blank = no limit
        $settings->update($data);

        return $settings;
    }

    public static function receiptRules(): array
    {
        return [
            'show'   => 'nullable|array',
            'show.*' => ['string', Rule::in(DhiranSettings::receiptKeys())],
            'receipt_terms_text' => 'nullable|string|max:5000',
            'closure_certificate_text' => 'nullable|string|max:5000',
        ];
    }

    /** The form posts the fields that stay printed (checked switches); everything else listed is stored as hidden. */
    public static function saveReceipt(int $shopId, array $data): DhiranSettings
    {
        $keys = DhiranSettings::receiptKeys();
        $photos = [];
        foreach (DhiranSettings::RECEIPT_PHOTO_OPTIONS as $key => $column) {
            $photos[$column] = in_array($key, $data['show'] ?? [], true);
        }
        $settings = DhiranSettings::getForShop($shopId);
        $settings->update(['hidden_receipt_fields' => array_values(array_diff($keys, $data['show'] ?? []))] + $photos + Arr::except($data, 'show')); // text fields are saved only when posted

        return $settings;
    }
}
