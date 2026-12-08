<?php

namespace App\Http\Controllers;

use App\Http\Concerns\RespondsDynamically;
use App\Models\User;
use App\Services\StaffAdmin;
use App\Models\Role;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    use RespondsDynamically;

    private function staffBlockedMessage(\App\Models\Shop $shop, string $hint = ''): string
    {
        return StaffAdmin::blockedMessage($shop, $hint);
    }

    public function index()
    {
        return redirect()->route('settings.edit', ['tab' => 'staff']);
    }
    
    public function create()
    {
        $shop = auth()->user()->shop;

        if (!$shop->canAddStaff()) {
            return redirect()->route('settings.edit', ['tab' => 'staff'])
                ->with('error', $this->staffBlockedMessage($shop, 'Remove an existing member or contact us to raise this limit.'));
        }

        // Scope roles to this shop only, exclude owner
        $roles = Role::where('shop_id', auth()->user()->shop_id)
            ->where('name', '!=', 'owner')
            ->get();

        return view('staff.create', compact('roles', 'shop'));
    }

    /** Same canonical forms as sign-up: lower-case email, ten-digit mobile (login looks both up that way). Non-strings are left for validation to refuse. */
    private function canonicalise(Request $request): void
    {
        $request->merge(StaffAdmin::canonical($request->input('email'), $request->input('mobile_number')));
    }

    public function store(Request $request)
    {
        $shop = auth()->user()->shop;

        // Re-check limit at store time (prevents race condition / direct POST bypass)
        if (!$shop->canAddStaff()) {
            return back()->with('error', $this->staffBlockedMessage($shop));
        }

        $shopId = auth()->user()->shop_id;
        $this->canonicalise($request);

        $validated = $request->validate(StaffAdmin::rules($shopId), StaffAdmin::MESSAGES);

        try {
            StaffAdmin::create(auth()->user(), $validated);
        } catch (\App\Services\StaffLimitReached $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('settings.edit', ['tab' => 'staff'])
            ->with('success', 'Staff member added successfully.');
    }
    
    /**
     * Guard every per-staff action against two attacks that route-model binding
     * cannot stop on its own (User has no BelongsToShop global scope):
     *
     *   1. Cross-shop access — the {staff} id could belong to another shop.
     *   2. Owner targeting — the owner must never be editable/removable through
     *      staff management, no matter who holds `staff.manage`. Today the
     *      permission is owner-only, but it is grantable to managers from the
     *      Roles UI; without this guard a manager could then demote, lock out,
     *      or reset the password of the shop owner. The owner's account is
     *      managed only via Profile (self) — never via staff management.
     *
     * Aborts 403/404 on violation; returns normally when the target is safe.
     */
    private function guardStaffTarget(User $staff): void
    {
        StaffAdmin::guardTarget(auth()->user(), $staff);
    }

    public function edit(User $staff)
    {
        $this->guardStaffTarget($staff);

        // Scope roles to this shop only, exclude owner (can't promote to owner)
        $roles = Role::where('shop_id', auth()->user()->shop_id)
            ->where('name', '!=', 'owner')
            ->get();

        return view('staff.edit', compact('staff', 'roles'));
    }

    public function update(Request $request, User $staff)
    {
        $this->guardStaffTarget($staff);

        $shopId = auth()->user()->shop_id;
        $this->canonicalise($request);

        $validated = $request->validate(StaffAdmin::rules($shopId, $staff), StaffAdmin::MESSAGES);

        StaffAdmin::update(auth()->user(), $staff, $validated);

        return redirect()->route('settings.edit', ['tab' => 'staff'])
            ->with('success', 'Staff member updated successfully.');
    }
    
    public function destroy(User $staff)
    {
        $this->guardStaffTarget($staff);

        // Cannot remove yourself
        if ($staff->id === auth()->id()) {
            return $this->dynamicRedirect('settings.edit', ['tab' => 'staff'], 'You cannot remove your own account.', 'error');
        }

        // Soft removal: TERMINATE the employment rather than hard-deleting the
        // user. A hard delete is irreversible and orphans the staff member's
        // attribution on past invoices/cash/audit (FK set-null). Termination
        // preserves the record, disables login (observer forces is_active=false
        // for 'terminated'), and is fully recoverable via reactivate(). See StaffAdmin::terminate().
        StaffAdmin::terminate(auth()->user(), $staff);

        return $this->dynamicRedirect('settings.edit', ['tab' => 'staff'], 'Staff member removed. You can recover them anytime from the staff list.');
    }

    /**
     * Recover a previously-removed (terminated) staff member — restores login
     * access and re-counts them against the plan's staff limit.
     */
    public function reactivate(User $staff)
    {
        $this->guardStaffTarget($staff);

        if ($error = StaffAdmin::reactivateBlock($staff)) {
            return $this->dynamicRedirect('settings.edit', ['tab' => 'staff'], $error, 'error');
        }

        StaffAdmin::reactivate(auth()->user(), $staff);

        return $this->dynamicRedirect('settings.edit', ['tab' => 'staff'], 'Staff member recovered successfully.');
    }
}
