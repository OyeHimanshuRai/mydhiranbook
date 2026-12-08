<?php
namespace App\Http\Controllers\Mobile;

use App\Models\AuditLog;
use App\Models\Dhiran\DhiranSettings;
use App\Services\Dhiran\Notices;
use App\Services\Dhiran\SettingsSaver;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Settings for the phone: loan defaults, receipt options and notifications, read and saved with the SAME rules and save as the website
 * (App\Services\Dhiran\SettingsSaver, DhiranNoticeSettingsController). Every route is behind can:dhiran.settings, the web's permission.
 * Saves replace the same values every time (not record-creating), so they need no idempotency key; the phone writes one audit line (changed keys only, old and new) for loan and receipt saves.
 */
class SettingsController
{
    public function show(Request $request)
    {
        return MobileApi::ok($this->payload((int) $request->user()->shop_id));
    }

    /** Loan defaults: the web's fields and rules. The two switches must be sent (the web's unchecked box is "absent"; a phone says it out loud). */
    public function updateLoan(Request $request)
    {
        $shopId = (int) $request->user()->shop_id;
        $rules = Arr::except(SettingsSaver::loanRules(is_string($request->input('processing_fee_type')) ? $request->input('processing_fee_type') : null), ['sms_reminders_enabled', 'reminder_days_before_due']);
        $rules['advance_interest_enabled'] = 'required|boolean';
        $rules['advance_interest_default_months'] = 'required|integer|min:1|max:3';
        $rules['loan_number_digits'] = 'required|integer|min:1|max:8';
        // the phone form has no SMS switch, and saveLoan treats a missing checkbox as "off": keep what the shop has instead of silently turning reminders off
        $request->merge(['sms_reminders_enabled' => \App\Models\Dhiran\DhiranSettings::getForShop($shopId)->sms_reminders_enabled]);
        $this->audit($request, 'settings_loan_updated', 'Loan defaults', SettingsSaver::saveLoan($shopId, $request->validate($rules), $request));

        return MobileApi::ok($this->payload($shopId));
    }

    /** Receipts: the switches that stay printed (`show`, always sent, may be empty) and the two printed texts, as on the web form. */
    public function updateReceipt(Request $request)
    {
        $shopId = (int) $request->user()->shop_id;
        $rules = SettingsSaver::receiptRules();
        $rules['show'] = 'present|array';
        $this->audit($request, 'settings_receipt_updated', 'Receipt settings', SettingsSaver::saveReceipt($shopId, $request->validate($rules)));

        return MobileApi::ok($this->payload($shopId));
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

    /** One audit line per real change, holding only the keys that changed (old -> new). These settings hold no secrets; long texts are cut. */
    private function audit(Request $request, string $action, string $label, DhiranSettings $saved): void
    {
        $after = Arr::except($saved->getChanges(), ['updated_at']);
        if (! $after) { return; }
        $cut = fn ($v) => is_string($v) ? Str::limit($v, 500) : $v;
        $before = array_map($cut, Arr::only($saved->getPrevious(), array_keys($after)));
        $after = array_map($cut, $after);
        AuditLog::create(['shop_id' => $saved->shop_id, 'user_id' => $request->user()->id, 'action' => $action, 'model_type' => 'DhiranSettings', 'model_id' => $saved->id,
            'description' => "$label changed from the phone app: " . implode(', ', array_keys($after)), 'before' => $before, 'after' => $after, 'ip' => $request->ip()]);
    }

    private function payload(int $shopId): array
    {
        $s = DhiranSettings::getForShop($shopId);
        $rupee = fn ($v) => IndianNumber::rupee((float) $v, 2);
        $dec = fn ($v) => number_format((float) $v, 2, '.', '');
        $printed = array_fill_keys($s->printedReceiptFields(), true);

        return [
            'loan' => [
                'interest_rate_monthly' => $dec($s->default_interest_rate_monthly), 'interest_type' => $s->default_interest_type,
                'penalty_rate_monthly' => $dec($s->default_penalty_rate_monthly), 'min_interest_months' => $s->default_min_interest_months,
                'ltv_ratio' => $dec($s->default_ltv_ratio), 'high_value_threshold' => $dec($s->high_value_threshold), 'high_value_threshold_formatted' => $rupee($s->high_value_threshold),
                'high_value_ltv_ratio' => $dec($s->high_value_ltv_ratio),
                'min_loan_amount' => $dec($s->min_loan_amount), 'min_loan_amount_formatted' => $rupee($s->min_loan_amount),
                'max_loan_amount' => $dec($s->max_loan_amount), 'max_loan_amount_formatted' => $rupee($s->max_loan_amount),
                'processing_fee_type' => $s->processing_fee_type, 'processing_fee_value' => $dec($s->processing_fee_value),
                'processing_fee_formatted' => $s->processing_fee_type === 'percent' ? number_format((float) $s->processing_fee_value, 2) . '%' : $rupee($s->processing_fee_value),
                'tenure_months' => $s->default_tenure_months, 'min_lock_months' => $s->default_min_lock_months, 'grace_period_days' => $s->grace_period_days,
                'forfeiture_notice_days' => $s->forfeiture_notice_days, 'loan_number_prefix' => $s->loan_number_prefix, 'loan_number_digits' => (int) ($s->loan_number_digits ?: 6),
                'advance_interest_enabled' => (bool) $s->advance_interest_enabled, 'advance_interest_default_months' => (int) ($s->advance_interest_default_months ?: 1),
                'sms_reminders_enabled' => (bool) $s->sms_reminders_enabled, 'reminder_days_before_due' => $s->reminder_days_before_due,
            ],
            'receipt' => [
                'header_text' => $s->receipt_header_text, 'footer_text' => $s->receipt_footer_text, 'terms_text' => $s->receipt_terms_text, 'closure_text' => $s->closure_certificate_text,
                'customer_photo' => (bool) $s->receipt_customer_photo, 'item_photos' => (bool) $s->receipt_item_photos, 'hidden_fields' => count((array) $s->hidden_receipt_fields),
                'documents' => collect(DhiranSettings::RECEIPT_FIELDS)->map(fn ($doc, $receipt) => [
                    'key' => $receipt, 'label' => $doc['label'],
                    'groups' => collect($doc['groups'])->map(fn ($fields, $group) => [
                        'label' => $group,
                        'fields' => collect($fields)->map(fn ($label, $key) => ['key' => "$receipt.$key", 'label' => $label, 'on' => isset($printed["$receipt.$key"])])->values(),
                    ])->values(),
                ])->values(),
            ],
            'notifications' => $this->notifications($shopId),
        ];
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
