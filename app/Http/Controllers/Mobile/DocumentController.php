<?php
namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\DhiranController;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Support\BusinessRule;
use App\Support\MobileApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Receipts and certificates for the phone app. No PDF engine here: each document is the web's own printable page, produced by the web
 * controller method itself (same shop check, same data, same "document.printed" line in the loan's log) and rendered with $mobile = true,
 * which only hides the print / back / edit controls and inlines the stylesheet. The phone turns the HTML into a PDF and shares it.
 */
class DocumentController
{
    /** What can be opened for this loan, under the same conditions as the buttons on the web loan page. */
    public function index(Request $request, DhiranLoan $loan)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);

        $docs = [
            ['key' => 'pledge_receipt', 'label' => 'Pledge receipt', 'available' => true],
            ['key' => 'item_tag', 'label' => 'Item tag', 'available' => $loan->items()->where('status', 'pledged')->exists(), 'reason' => 'No pledged items'],
            ['key' => 'closure_certificate', 'label' => 'Closure certificate', 'available' => $loan->status === 'closed', 'reason' => 'Loan is not closed'],
            ['key' => 'forfeiture_notice', 'label' => 'Forfeiture notice', 'available' => $loan->forfeitureNoticeSent(), 'reason' => 'No notice sent'],
        ];
        foreach ($docs as &$d) {
            if ($d['available']) { unset($d['reason']); }
        }
        unset($d);

        foreach ($loan->payments()->orderBy('payment_date')->orderBy('id')->get() as $p) {
            $what = trim(($p->payment_date?->format('d M Y') ?? '') . ' ' . (LoanDetailController::payment($p)['type_label'] ?? ''));
            $docs[] = ['key' => 'payment_receipt', 'label' => 'Payment receipt' . ($what !== '' ? " ($what)" : ''), 'payment_id' => $p->id, 'available' => true];
        }

        return MobileApi::ok(['documents' => $docs]);
    }

    public function show(Request $request, DhiranLoan $loan, string $key)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);
        $request->validate(['w' => ['nullable', 'in:58,80']]); // item tag: bill roll width in mm

        $web = app(DhiranController::class);
        $view = match ($key) {
            'pledge_receipt' => $web->receipt($loan)->with(['customerPhotoUrl' => null, 'itemPhotos' => collect()]), // the web's photo links need a web login; the PDF carries none
            'item_tag' => $web->tag($loan),
            'closure_certificate' => $web->closureCertificate($loan),
            'forfeiture_notice' => $web->forfeitureNotice($loan),
        };
        // The web answers "not yet" with a redirect back to the loan page.
        if (! $view instanceof View) {
            throw new BusinessRule('A forfeiture notice can be issued only after the loan matures and its grace period ends.');
        }

        return $this->html($view);
    }

    public function paymentReceipt(Request $request, DhiranLoan $loan, DhiranPayment $payment)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);

        return $this->html(app(DhiranController::class)->paymentReceipt($loan, $payment)); // 404 when the payment belongs to another loan
    }

    private function html(View $view)
    {
        return response($view->with('mobile', true)->render(), 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store, private']);
    }
}
