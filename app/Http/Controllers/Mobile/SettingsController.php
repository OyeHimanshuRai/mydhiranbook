<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranSettings;
use App\Services\Dhiran\Notices;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Settings for the phone. Loan defaults and receipt options are READ-ONLY here (change them on the website); only the notification settings can be
 * saved, with the same validation as the web DhiranNoticeSettingsController. Behind can:dhiran.settings.
 */
class SettingsController
{
    public function show(Request $request)
    {
        $shopId = (int) $request->user()->shop_id;
        $s = DhiranSettings::getForShop($shopId);
        $rupee = fn ($v) => IndianNumber::rupee((float) $v, 2);

        return MobileApi::ok([
            'loan' => [
                'interest_rate_monthly' => number_format((float) $s->default_interest_rate_monthly, 2, '.', ''), 'interest_type' => $s->default_interest_type,
                'penalty_rate_monthly' => number_format((float) $s->default_penalty_rate_monthly, 2, '.', ''), 'min_interest_months' => $s->default_min_interest_months,
                'ltv_ratio' => number_format((float) $s->default_ltv_ratio, 2, '.', ''), 'high_value_threshold_formatted' => $rupee($s->high_value_threshold),
                'high_value_ltv_ratio' => number_format((float) $s->high_value_ltv_ratio, 2, '.', ''),
                'min_loan_amount_formatted' => $rupee($s->min_loan_amount), 'max_loan_amount_formatted' => $rupee($s->max_loan_amount),
                'processing_fee_type' => $s->processing_fee_type,
                'processing_fee_formatted' => $s->processing_fee_type === 'percent' ? number_format((float) $s->processing_fee_value, 2) . '%' : $rupee($s->processing_fee_value),
                'tenure_months' => $s->default_tenure_months, 'min_lock_months' => $s->default_min_lock_months, 'grace_period_days' => $s->grace_period_days,
                'forfeiture_notice_days' => $s->forfeiture_notice_days, 'loan_number_prefix' => $s->loan_number_prefix,
                'advance_interest_enabled' => (bool) $s->advance_interest_enabled, 'advance_interest_default_months' => $s->advance_interest_default_months,
                'sms_reminders_enabled' => (bool) $s->sms_reminders_enabled, 'reminder_days_before_due' => $s->reminder_days_before_due,
            ],
            'receipt' => [
                'header_text' => $s->receipt_header_text, 'footer_text' => $s->receipt_footer_text, 'terms_text' => $s->receipt_terms_text, 'closure_text' => $s->closure_certificate_text,
                'customer_photo' => (bool) $s->receipt_customer_photo, 'item_photos' => (bool) $s->receipt_item_photos, 'hidden_fields' => count((array) $s->hidden_receipt_fields),
            ],
            'notifications' => $this->notifications($shopId),
        ]);
    }

    public function updateNotifications(Request $request)
    {
        $shopId = (int) $request->user()->shop_id;
        $keys = array_keys(Notices::toggles(Notices::options($shopId)));
        $d = $request->validate([
            'popup'        => ['required', 'boolean'],
            'days'         => ['required', 'array:0,1,2', 'size:3'],
            'days.*'       => ['required', 'integer', 'min:1', 'max:90'],
            'forfeit_days' => ['required', 'integer', 'min:1', 'max:90'],
            'show'         => ['nullable', 'array'],
            'show.*'       => ['string', Rule::in($keys)],
        ]);
        $days = array_map('intval', $d['days']);
        if ($days[0] >= $days[1] || $days[1] >= $days[2]) {
            throw ValidationException::withMessages(['days' => 'Each window must be longer than the one before (for example 3, 7, 30).']);
        }

        DhiranSettings::getForShop($shopId)->update([
            'notices_popup' => $request->boolean('popup'),
            'notices_off' => array_values(array_diff($keys, $d['show'] ?? [])),
            'notices_forfeit_days' => (int) $d['forfeit_days'],
            'notices_interest_days' => $days,
        ]);
        Notices::forget();

        return MobileApi::ok(['notifications' => $this->notifications($shopId)]);
    }

    private function notifications(int $shopId): array
    {
        $o = Notices::options($shopId);
        return [
            'popup' => $o['popup'], 'days' => $o['days'], 'forfeit_days' => $o['forfeit_days'],
            'toggles' => collect(Notices::toggles($o))->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'on' => ! in_array($key, $o['off'], true)])->values(),
        ];
    }
}
