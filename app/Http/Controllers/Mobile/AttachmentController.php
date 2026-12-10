<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Dhiran\DhiranAttachment;
use App\Models\Dhiran\DhiranLoan;
use App\Services\Dhiran\DhiranAttachmentService;
use App\Support\BusinessRule;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Evidence files for the phone app. Storage, type / size checks, compression and the activity-log line are DhiranAttachmentService (the web's own);
 * lists never carry a path; a file is streamed only to a signed-in person of the same shop. A wrongly added file can be removed only before the loan is approved.
 */
class AttachmentController
{
    /** Document types kept on the borrower (so later loans reuse them), as the web's loan form does. */
    private const CUSTOMER_TYPES = ['id_proof_front', 'id_proof_back', 'pan_card', 'address_proof', 'borrower_photo'];

    public function __construct(private DhiranAttachmentService $files) {}

    /** What the web loan page lists: files on the loan, on its pledged items and on its borrower. Metadata only. */
    public function index(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan->shop_id);
        $itemIds = $loan->items()->pluck('id')->all();
        $rows = DhiranAttachment::where('shop_id', $request->user()->shop_id)
            ->where(function ($q) use ($loan, $itemIds) {
                $q->where(fn ($w) => $w->where('owner_type', DhiranAttachment::OWNER_LOAN)->where('owner_id', $loan->id))
                    ->orWhere(fn ($w) => $w->where('owner_type', DhiranAttachment::OWNER_ITEM)->whereIn('owner_id', $itemIds ?: [0]));
                if ($loan->customer_id) {
                    $q->orWhere(fn ($w) => $w->where('owner_type', DhiranAttachment::OWNER_CUSTOMER)->where('owner_id', $loan->customer_id));
                }
            })->latest()->latest('id')->get();
        $labels = DhiranAttachment::ownerLabels($rows);

        $removable = $request->user()->can('dhiran.create') ? $this->files->removableIds($loan, $rows) : [];

        return MobileApi::ok(['attachments' => $rows->map(fn (DhiranAttachment $a) => self::row($a, $labels[$a->id] ?? null) + ['removable' => in_array((int) $a->id, $removable, true)])->values()]);
    }

    public function store(Request $request, DhiranLoan $loan)
    {
        $this->own($request, $loan->shop_id);
        $data = $request->validate([
            'document_type' => ['required', 'string', 'in:' . implode(',', DhiranAttachment::DOCUMENT_TYPES)],
            'item_id' => ['nullable', 'integer'],
            'file' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,pdf'], // 8 MB, the service re-checks the real content
        ]);
        $itemId = isset($data['item_id']) ? (int) $data['item_id'] : null;
        if ($itemId !== null && ! $loan->items()->whereKey($itemId)->exists()) {
            throw ValidationException::withMessages(['item_id' => 'This item does not belong to this loan.']);
        }

        // Where the file is kept: the item it is for, the borrower (ID papers), or the loan.
        [$ownerType, $ownerId] = match (true) {
            $itemId !== null => [DhiranAttachment::OWNER_ITEM, $itemId],
            in_array($data['document_type'], self::CUSTOMER_TYPES, true) => [DhiranAttachment::OWNER_CUSTOMER, (int) $loan->customer_id],
            default => [DhiranAttachment::OWNER_LOAN, (int) $loan->id],
        };
        if ($ownerId < 1) {
            throw new BusinessRule('This loan has no borrower to keep the document on.');
        }

        try {
            $attachment = $this->files->store($request->file('file'), (int) $loan->shop_id, $ownerType, $ownerId, $data['document_type'], $request->user()->id, (int) $loan->id);
        } catch (\LogicException $e) {
            throw new BusinessRule($e->getMessage(), 0, $e);
        }

        return MobileApi::ok(['attachment' => self::row($attachment, DhiranAttachment::ownerLabels([$attachment])[$attachment->id] ?? null)], 201);
    }

    /** Takes a wrongly added file off a loan that is not approved yet (same rule as the web). A second call is a 404. */
    public function destroy(Request $request, DhiranLoan $loan, DhiranAttachment $attachment)
    {
        $this->own($request, $loan->shop_id);
        abort_unless($this->files->onLoan($loan, $attachment), 404);

        try {
            $this->files->remove($loan, $attachment);
        } catch (\LogicException $e) {
            throw new BusinessRule($e->getMessage(), 0, $e);
        }

        return MobileApi::ok(['removed' => true]);
    }

    /** Streams the private file (or its small thumbnail with ?thumb=1). Never a public URL, never cached; another shop's file is a 404. */
    public function file(Request $request, DhiranAttachment $attachment)
    {
        $this->own($request, $attachment->shop_id);
        $disk = Storage::disk($attachment->file_disk);
        abort_unless($disk->exists($attachment->file_path), 404);

        $path = $attachment->file_path;
        $mime = $attachment->mime_type ?: 'application/octet-stream';
        if ($request->boolean('thumb') && ($thumb = $this->files->thumbnail($attachment))) {
            [$path, $mime] = [$thumb, 'image/jpeg'];
        }
        $response = $disk->response($path, $attachment->original_name, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff'] + ($mime === 'application/pdf' ? ['Cross-Origin-Resource-Policy' => 'same-origin'] : ['Content-Security-Policy' => 'sandbox']), 'inline');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function own(Request $request, mixed $shopId): void
    {
        abort_unless((int) $shopId === (int) $request->user()->shop_id, 404); // route binding is already tenant-scoped; this is the second lock
    }

    /** Metadata only: no path, no disk, no original file name. */
    private static function row(DhiranAttachment $a, ?string $owner): array
    {
        return [
            'id' => $a->id,
            'document_type' => $a->document_type,
            'type_label' => ucfirst(str_replace('_', ' ', $a->document_type)),
            'owner' => $owner,
            'item_id' => $a->owner_type === DhiranAttachment::OWNER_ITEM ? (int) $a->owner_id : null,
            'is_image' => $a->isImage(),
            'mime' => $a->mime_type,
            'size_bytes' => (int) $a->size_bytes,
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
