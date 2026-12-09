<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Customer;
use App\Services\CustomerProfilePhotoService;
use App\Services\Dhiran\CustomerWrites;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Add / edit a customer and set or read their photo from the phone. Same rules, service and audit row as the web; PAN / ID numbers are never sent back. */
class CustomerWriteController
{
    public function store(Request $request, CustomerWrites $writes)
    {
        $data = $request->validate(CustomerWrites::rules(), [], CustomerWrites::attributes());
        // A mobile already used in THIS shop answers with that customer, as the web's New Loan dialog does.
        if ($existing = $writes->reuse($data)) {
            return $this->profile($request, $existing, ['duplicate' => true, 'warning' => $warning = $writes->otherName($existing, $data), 'message' => $warning ?? 'A customer with this mobile already exists in your shop.']);
        }

        return $this->profile($request, $writes->create($data), ['duplicate' => false]);
    }

    /** A blank PAN or ID number keeps the stored one: the app never receives them, so blank is not a request to erase. */
    public function update(Request $request, Customer $customer, CustomerWrites $writes)
    {
        $this->own($request, $customer);
        $data = $request->validate(CustomerWrites::rules(), [], CustomerWrites::attributes());
        $changed = $writes->update($customer, $data, (int) $request->user()->id, $request->ip(), keepBlankPan: true);

        return $this->profile($request, $customer->refresh(), ['changed' => $changed]); // labels only ("name", "PAN"), never values
    }

    /** What the edit form fills in: the profile plus the separate first / last name (the read profile only has the joined name). PAN / ID stay masked. */
    public function edit(Request $request, Customer $customer)
    {
        $this->own($request, $customer);

        return $this->profile($request, $customer, []);
    }

    public function photoStore(Request $request, Customer $customer, CustomerProfilePhotoService $photos)
    {
        $this->own($request, $customer);
        $request->validate(['customer_photo' => ['required', 'file', 'max:5120']], ['customer_photo.max' => 'Choose an image no larger than 5 MB.']);
        // Last write wins from the phone: replace whatever is there now (the service still checks type, size and pixels).
        $photo = $photos->save($customer, $request->file('customer_photo'), (string) $customer->profilePhoto()->value('version'));

        return MobileApi::ok(['has_photo' => true, 'photo_version' => $photo->version]);
    }

    /** Removes the photo and its stored file (the service deletes the file after commit). No photo is already the wanted state: still 200. */
    public function photoDestroy(Request $request, Customer $customer, CustomerProfilePhotoService $photos)
    {
        $this->own($request, $customer);
        $version = (string) $customer->profilePhoto()->value('version');
        $photos->save($customer, null, $version);
        if ($version !== '') {
            \App\Models\AuditLog::create(['shop_id' => $customer->shop_id, 'user_id' => $request->user()->id, 'action' => 'customer_photo_removed', 'model_type' => 'Customer', 'model_id' => $customer->id,
                'description' => "Removed the photo of customer #{$customer->id} from the phone app", 'ip' => $request->ip()]);
        }

        return MobileApi::ok(['has_photo' => false, 'photo_version' => null]);
    }

    public function photoShow(Request $request, Customer $customer)
    {
        $this->own($request, $customer);
        $photo = $customer->profilePhoto;
        abort_unless($photo && Storage::disk('local')->exists($photo->file_path), 404);

        return Storage::disk('local')->response($photo->file_path, null, [
            'Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox', 'Content-Disposition' => 'inline',
        ]);
    }

    private function own(Request $request, Customer $customer): void
    {
        abort_unless((int) $customer->shop_id === (int) $request->user()->shop_id, 404);
    }

    /** The profile answer of the read endpoint (masked KYC only) plus a few extra fields. */
    private function profile(Request $request, Customer $customer, array $extra)
    {
        $response = app(CustomerController::class)->show($request, $customer);
        $payload = $response->getData(true);
        $payload['data'] += $extra;
        $payload['data']['customer'] += ['first_name' => $customer->first_name, 'last_name' => $customer->last_name];

        return $response->setData($payload);
    }
}
