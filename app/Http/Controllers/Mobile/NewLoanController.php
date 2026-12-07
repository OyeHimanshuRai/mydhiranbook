<?php
namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\DhiranDraftController;
use App\Http\Controllers\DhiranPreviewController;
use App\Models\Customer;
use App\Models\Dhiran\DhiranSettings;
use App\Services\Dhiran\LoanRates;
use App\Services\Dhiran\DhiranCollateral;
use App\Services\Dhiran\FormDrafts;
use App\Services\Dhiran\LoanPreview;
use App\Services\DhiranService;
use App\Services\MetalRegistry;
use App\Support\AadhaarMask;
use App\Support\BusinessRule;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * New loan for the phone app. Preview, drafts, validation and DhiranService::createLoan are the web's own (the web controllers are called
 * as they are, never copied), so the numbers and rules cannot drift. The loan starts pending_evidence; photos and ID proof come after, from
 * AttachmentController. The routes put can:dhiran.create, a throttle and MobileSubmitOnce in front of the write.
 */
class NewLoanController
{
    public function __construct(private DhiranService $service, private LoanDetailController $detail) {}

    /** What the web New Loan page is built from: the purity choices and the shop's own loan defaults. */
    public function options(Request $request)
    {
        $settings = DhiranSettings::getForShop((int) $request->user()->shop_id);
        abort_unless($settings->is_enabled, 403, 'Pledge Loans is not enabled.');

        return MobileApi::ok([
            'purity' => array_map(fn (array $rows) => array_map(fn ($r) => ['value' => (string) $r['value'], 'label' => $r['label']], $rows), MetalRegistry::purityPresetTable()),
            'defaults' => [
                'interest_rate_monthly' => (string) (float) $settings->default_interest_rate_monthly,
                'interest_type' => $settings->default_interest_type ?: 'flat',
                'tenure_months' => (string) (int) $settings->default_tenure_months,
                'penalty_rate_monthly' => (string) (float) $settings->default_penalty_rate_monthly,
                'grace_period_days' => (string) (int) $settings->grace_period_days,
            ],
            'advance' => [
                'enabled' => (bool) $settings->advance_interest_enabled,
                'default_months' => max(1, min(3, (int) $settings->advance_interest_default_months)),
            ],
        ]);
    }

    /** The server's live numbers for the form being filled (same output as the web preview), plus ready-to-show rupee text. The app does no money maths. */
    public function preview(Request $request, LoanPreview $preview)
    {
        $out = app(DhiranPreviewController::class)->create($request, $preview)->getData(true);
        $rupee = fn ($v) => IndianNumber::rupee($v, 2);
        $out['formatted'] = [];
        foreach (['totalMarketValue', 'totalLoanValue', 'maxPrincipal', 'monthlyInterest', 'processingFee', 'advanceInterest', 'cashToHandOver', 'limitDifference'] as $k) {
            $out['formatted'][$k] = $rupee($out[$k] ?? 0);
        }
        $out['formatted']['principal'] = $rupee((float) $request->input('principal_amount'));
        foreach ($out['items'] as $n => $item) {
            $out['items'][$n]['market_value_formatted'] = $rupee($item['market_value']);
            $out['items'][$n]['loan_value_formatted'] = $rupee($item['loan_value']);
        }

        return MobileApi::ok($out);
    }

    /** Creates a pending_evidence loan for an existing, active customer of this shop (the web store, minus photos / ID / PAN / Aadhaar and the back-dating and fee overrides). */
    public function store(Request $request)
    {
        $user = $request->user();
        $shopId = (int) $user->shop_id;
        $items = (array) $request->input('items', []);
        $needsGold = DhiranCollateral::needsRate($items, 'gold');
        $needsSilver = DhiranCollateral::needsRate($items, 'silver');

        $data = $request->validate(['items' => 'required|array|min:1|max:100'] + DhiranCollateral::rules() + [
            'customer_id' => ['required', 'integer', Customer::activeExistsRule($shopId)], // another shop's (or an archived) customer is a 422 on this field
            'principal_amount' => 'required|numeric|min:1|max:999999999999.99',
            'gold_rate_on_date' => ($needsGold ? 'required' : 'nullable') . '|numeric|min:0',
            'silver_rate_on_date' => ($needsSilver ? 'required' : 'nullable') . '|numeric|min:0',
            'interest_rate_monthly' => ['nullable', ...LoanRates::RULES],
            'interest_type' => 'nullable|in:flat,daily,compound',
            'tenure_months' => 'nullable|integer|min:1|max:60',
            'penalty_rate_monthly' => ['nullable', ...LoanRates::RULES],
            'advance_interest_months' => 'nullable|integer|min:0|max:3',
            'payment_method' => 'nullable|in:cash,upi,card,bank_transfer', // how the money goes out; the service already takes it (the web form leaves it at cash)
            'notes' => 'nullable|string|max:1000',
        ]);
        if ($itemErrors = DhiranCollateral::errors($data['items'])) {
            throw ValidationException::withMessages($itemErrors);
        }

        $customer = Customer::where('shop_id', $shopId)->findOrFail($data['customer_id']);
        $params = [
            'principal_amount' => $data['principal_amount'],
            'gold_rate_on_date' => $data['gold_rate_on_date'] ?? 0,
            'silver_rate_on_date' => $data['silver_rate_on_date'] ?? null,
            'interest_rate_monthly' => $data['interest_rate_monthly'] ?? null,
            'interest_type' => $data['interest_type'] ?? null,
            'tenure_months' => $data['tenure_months'] ?? null,
            'penalty_rate_monthly' => $data['penalty_rate_monthly'] ?? null,
            'advance_interest_months' => $data['advance_interest_months'] ?? 0,
            'payment_method' => $data['payment_method'] ?? 'cash',
            'notes' => $data['notes'] ?? null,
            'created_by' => $user->id,
            // The loan keeps the borrower's KYC as on the web, read here so neither number ever travels to the phone.
            'kyc_pan' => filled($customer->pan) ? strtoupper(trim($customer->pan)) : null,
            'kyc_aadhaar' => AadhaarMask::mask(preg_match('/^[0-9Xx\- ]{4,20}$/D', trim((string) $customer->id_number)) ? $customer->id_number : null),
            'status' => 'pending_evidence', // evidence gate, as on the web
        ];

        try {
            $loan = $this->service->createLoan($user->shop, $customer, DhiranCollateral::normalise($data['items']), $params);
        } catch (\LogicException $e) {
            throw new BusinessRule($e->getMessage(), 0, $e);
        }
        try {
            FormDrafts::forget($user, 'new-loan'); // the saved draft has served its purpose
        } catch (\Throwable $e) {
            report($e); // never lose a created loan over draft housekeeping
        }
        $loan->refresh()->unsetRelations();

        return MobileApi::ok(['replayed' => false, 'loan' => $this->detail->payload($loan, $user)], 201);
    }

    /** Borrower picker: this shop's active customers matching name / mobile / address, 8 at most, only what the picker shows. */
    public function borrowers(Request $request)
    {
        $q = trim((string) $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');
        $rows = [];
        if (mb_strlen($q) >= 2) {
            $like = '%' . addcslashes(mb_substr($q, 0, 60), '\\%_') . '%';
            $rows = Customer::where('shop_id', $request->user()->shop_id)->active()
                ->where(fn ($w) => $w->whereRaw("(first_name || ' ' || COALESCE(last_name, '')) ILIKE ?", [$like])
                    ->orWhere('mobile', 'ilike', $like)->orWhere('address', 'ilike', $like))
                ->orderBy('first_name')->orderBy('last_name')->limit(8)
                ->withExists('profilePhoto as has_photo')
                ->get(['id', 'first_name', 'last_name', 'mobile', 'customer_code'])
                ->map(fn (Customer $c) => ['id' => $c->id, 'name' => $c->name, 'mobile' => $c->mobile, 'code' => $c->customer_code, 'has_photo' => (bool) $c->has_photo])->all();
        }

        return MobileApi::ok(['borrowers' => $rows]);
    }

    /* Drafts: the web controller as it is (it keeps only whitelisted raw form fields: never customer, PAN or ID), wrapped in the envelope. */

    public function showDraft(Request $request, string $form)
    {
        return MobileApi::ok(app(DhiranDraftController::class)->show($request, $form)->getData(true));
    }

    public function saveDraft(Request $request, string $form)
    {
        return MobileApi::ok(app(DhiranDraftController::class)->save($request, $form)->getData(true));
    }

    public function deleteDraft(Request $request, string $form)
    {
        return MobileApi::ok(app(DhiranDraftController::class)->destroy($request, $form)->getData(true));
    }
}
