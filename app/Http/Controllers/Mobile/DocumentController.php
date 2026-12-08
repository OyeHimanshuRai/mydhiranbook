<?php
namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\DhiranController;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Support\BusinessRule;
use App\Services\Dhiran\DhiranAttachmentService;
use App\Support\MobileApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Receipts and certificates for the phone app. No PDF engine here: each document is the web's own printable page, produced by the web
 * controller method itself (same shop check, same data, same "document.printed" line in the loan's log) and rendered with $mobile = true,
 * which only hides the print / back / edit controls and inlines the stylesheet. The phone turns the HTML into a PDF and shares it.
 */
class DocumentController
{
    private const PHOTO_SIDE = 300;          // longest side of an inlined photo, px
    private const PHOTO_MAX_COUNT = 12;      // item photos inlined into one receipt
    private const PHOTO_BUDGET = 900_000;    // total characters of inlined data (about 650 KB of images) per receipt

    /** What can be opened for this loan, under the same conditions as the buttons on the web loan page. */
    public function index(Request $request, DhiranLoan $loan)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);

        $pledged = $loan->items()->where('status', 'pledged')->get();
        $docs = [
            ['key' => 'pledge_receipt', 'label' => 'Pledge receipt', 'available' => true],
            ['key' => 'item_tag', 'label' => 'Item tag', 'available' => $pledged->isNotEmpty(), 'reason' => 'No pledged items', 'height_pt' => $this->tagHeight($loan, $pledged)],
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
            'pledge_receipt' => $this->inlinePhotos($web->receipt($loan)), // the web's photo links need a web login; the PDF carries the photos itself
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

    /** Swap the receipt's web photo links for small inline copies (only the photos the shop's receipt settings already show). */
    private function inlinePhotos(View $view): View
    {
        $data = $view->getData();
        $left = self::PHOTO_BUDGET;
        $inline = function (?string $path) use (&$left): ?string {
            $uri = $path !== null && $left > 0 ? $this->dataUri($path) : null;
            $left -= strlen((string) $uri);

            return $uri;
        };
        $customer = $inline($data['customerPhotoPath'] ?? null);
        $items = collect($data['itemPhotos'] ?? [])->take(self::PHOTO_MAX_COUNT)
            ->map(fn ($p) => ['url' => $inline($p['path'] ?? null)] + $p)->filter(fn ($p) => $p['url'] !== null)->values();

        return $view->with(['customerPhotoUrl' => $customer, 'itemPhotos' => $items]);
    }

    /** A private-disk image as a small JPEG data: URI, or null (missing, unreadable, or too large to decode safely). */
    private function dataUri(string $path): ?string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($path) || $disk->size($path) > 10_000_000) {
            return null;
        }
        $bytes = (string) $disk->get($path);
        $size = @getimagesizefromstring($bytes);
        if (! $size || $size[0] * $size[1] > DhiranAttachmentService::MAX_PIXELS || ! ($img = @imagecreatefromstring($bytes))) {
            return null;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, self::PHOTO_SIDE / max($w, $h));
        [$tw, $th] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $small = imagecreatetruecolor($tw, $th);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255)); // transparent PNG areas become white
        imagecopyresampled($small, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start();
        imagejpeg($small, null, 70);
        $jpeg = (string) ob_get_clean();
        imagedestroy($img);
        imagedestroy($small);

        return $jpeg === '' ? null : 'data:image/jpeg;base64,' . base64_encode($jpeg);
    }

    /**
     * Page height in points for the 58 mm item tag, so the PDF is as tall as the slip: fixed parts plus each wrapped line, in the slip's own CSS
     * sizes (dhiran/_tag-styles) with a little slack. Wrapping is estimated from character counts. The phone app clamps it and falls back to a default.
     */
    private function tagHeight(DhiranLoan $loan, $items): int
    {
        $lines = fn (int $chars, int $perLine) => max(1, (int) ceil($chars / $perLine));
        $px = 150                                                                                // padding, borders, number, date/maturity/principal lines, signature boxes, page margin
            + 10 * $lines(mb_strlen((string) $loan->shop?->name), 26)                            // shop name (8 px, spaced capitals)
            + 14 * $lines(mb_strlen((string) $loan->customer?->name) + 9, 38)                    // borrower line
            + 26;                                                                                // totals line (bold, two lines)
        foreach ($items as $i => $item) {
            $px += 5 + 13 * $lines(mb_strlen(($i + 1) . ". " . $item->description), 38)
                + 12 * $lines(44 + ($item->huid ? 8 + mb_strlen((string) $item->huid) : 0), 43); // metal, purity, weights, HUID (9 px)
        }

        return (int) min(1600, max(220, ceil($px * 1.1)));
    }

    private function html(View $view)
    {
        return response($view->with('mobile', true)->render(), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ]);
    }
}
