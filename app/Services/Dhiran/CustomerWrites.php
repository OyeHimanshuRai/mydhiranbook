<?php

namespace App\Services\Dhiran;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Rules\IndianMobileRule;
use App\Rules\PanFormatRule;
use App\Support\AadhaarMask;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Customer add / edit: ONE implementation shared by the web (DhiranController) and the phone API, so the two cannot drift. */
class CustomerWrites
{
    /** The customer fields, shared by "add" and "edit". */
    public static function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name'  => ['nullable', 'string', 'max:255'],
            'mobile'     => ['required', 'string', new IndianMobileRule()],
            'address'    => ['nullable', 'string', 'max:500'],
            'state_code' => ['nullable', 'string', 'max:5'], // customers.state_code is varchar(5): a 6-digit PIN code typed here used to be a 500
            'pan'        => ['nullable', new PanFormatRule],
            'id_number'  => ['nullable', 'string', 'regex:/^\d{4}[ -]?\d{4}[ -]?\d{4}$/D'],
            'notes'      => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** Attribute names for messages. */
    public static function attributes(): array
    {
        return ['id_number' => 'Aadhaar card'];
    }

    /** A customer of THIS shop (tenant scope) already holding the mobile, spelled any way. */
    public function existing(string $mobile): ?Customer
    {
        return Customer::resolveByMobile($mobile);
    }

    /** A warning when the mobile's holder goes by another name than the one just typed; null when it is the same person. */
    public function otherName(Customer $customer, array $data): ?string
    {
        $name = fn ($first, $last) => mb_strtolower(trim(preg_replace('/\s+/', ' ', "$first $last"))) . ' ';
        $typed = $name($data['first_name'], $data['last_name'] ?? '');
        $stored = $name($customer->first_name, $customer->last_name);

        return str_starts_with($typed, $stored) || str_starts_with($stored, $typed) ? null
            : "This mobile number belongs to {$customer->name}, so that customer was used. If this is another person, use their own number.";
    }

    /**
     * The customer already holding the mobile. For the same person, blank details are filled in from this entry (nothing
     * stored is overwritten); for another name nothing is copied across.
     */
    public function reuse(array $data): ?Customer
    {
        $customer = $this->existing($data['mobile']);
        if (! $customer || $this->otherName($customer, $data)) {
            return $customer;
        }

        $filled = [];
        foreach (['last_name', 'address', 'pan', 'id_number', 'notes', 'state_code'] as $field) {
            if (blank($customer->{$field}) && filled($data[$field] ?? null)) {
                $filled[$field] = $field === 'pan' ? strtoupper(trim($data[$field])) : $data[$field];
            }
        }
        if ($filled) {
            DB::transaction(function () use ($customer, $filled) {
                $customer->forceFill($filled)->save();
                AuditLog::create([
                    'shop_id' => $customer->shop_id, 'user_id' => auth()->id(), 'action' => 'customer_updated', 'model_type' => 'Customer', 'model_id' => $customer->id,
                    'description' => 'Added missing details for ' . $customer->name . ': ' . str_replace('_', ' ', implode(', ', array_keys($filled))), 'ip' => request()->ip(),
                ]);
            });
        }

        return $customer;
    }

    /** shop_id and customer_code come from the model hooks; state_code is not mass-assignable. The caller has already checked $this->existing(). */
    public function create(array $data): Customer
    {
        $customer = Customer::create([
            'first_name' => $data['first_name'],
            'last_name'  => $data['last_name'] ?? null,
            'mobile'     => $data['mobile'],
            'address'    => $data['address'] ?? null,
            'pan'        => isset($data['pan']) ? strtoupper(trim($data['pan'])) : null,
            'id_number'  => $data['id_number'] ?? null,
            'notes'      => $data['notes'] ?? null,
        ]);
        if (! empty($data['state_code'])) {
            $customer->forceFill(['state_code' => $data['state_code']])->save();
        }

        return $customer;
    }

    /**
     * Correct a customer's details. Another customer of this shop may not already hold the mobile number; a blank ID number keeps the
     * stored one (it is never shown, so a blank is not a request to erase it); the phone app also keeps the PAN on blank ($keepBlankPan).
     * One audit row names what changed: old and new name, mobile and address, and only "changed" for PAN, ID number and notes.
     *
     * @return list<string> what changed; empty = nothing saved
     */
    public function update(Customer $customer, array $data, ?int $userId, ?string $ip, bool $keepBlankPan = false): array
    {
        $other = Customer::resolveByMobile($data['mobile']);
        $taken = fn () => ValidationException::withMessages(['mobile' => 'Another customer of your shop already has this mobile number.']);
        if ($other && (int) $other->id !== (int) $customer->id) { throw $taken(); }

        $new = [
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'] ?? null, 'mobile' => Customer::storableMobile($data['mobile']),
            'address' => $data['address'] ?? null, 'notes' => $data['notes'] ?? null,
            'pan' => filled($data['pan'] ?? null) ? strtoupper(trim($data['pan'])) : ($keepBlankPan ? $customer->pan : null),
            'id_number' => filled($data['id_number'] ?? null) ? AadhaarMask::mask($data['id_number']) : $customer->id_number, // masked as stored, so the same last 4 is not a change
        ];
        $state = $data['state_code'] ?? null;
        $label = ['first_name' => 'name', 'last_name' => 'name', 'mobile' => 'mobile', 'address' => 'address', 'notes' => 'notes', 'pan' => 'PAN', 'id_number' => 'ID number'];
        $changed = [];
        foreach ($new as $field => $value) {
            // a number saved before canonicalising ('+91 98123 00099') is the same number as its canonical spelling: not a change
            $current = $field === 'mobile' ? Customer::storableMobile($customer->mobile) : (string) $customer->{$field};
            if ($current !== (string) $value) { $changed[$label[$field]] = true; }
        }
        if ((string) $customer->state_code !== (string) $state) { $changed['state'] = true; }
        $changed = array_keys($changed);
        if (! $changed) {
            return [];
        }

        $before = ['name' => $customer->name, 'mobile' => $customer->mobile, 'address' => $customer->address];
        try {
            DB::transaction(function () use ($customer, $new, $state, $changed, $before, $userId, $ip) {
                $customer->fill($new)->save();
                $customer->forceFill(['state_code' => $state])->save(); // not mass-assignable, as on create
                AuditLog::create([
                    'shop_id' => $customer->shop_id, 'user_id' => $userId, 'action' => 'customer_updated', 'model_type' => 'Customer', 'model_id' => $customer->id,
                    'description' => 'Edited customer ' . $customer->name . ': ' . implode(', ', $changed) . ' changed',
                    'before' => $before, 'after' => ['name' => $customer->name, 'mobile' => $customer->mobile, 'address' => $customer->address],
                    'ip' => $ip,
                ]);
            });
        } catch (QueryException $e) { // two people saving the same number at once: the unique index decides
            if (($e->errorInfo[0] ?? null) === '23505') { throw $taken(); }
            throw $e;
        }

        return $changed;
    }
}
