<?php
namespace App\Http\Controllers\Mobile;

use App\Models\MobileDeviceSession;
use App\Models\Role;
use App\Models\User;
use App\Services\StaffAdmin;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Staff management for the phone (More > Staff). The same permissions, validation, guards and audit lines as the web (StaffAdmin), plus:
 * a person of another shop is a 404, a deactivated person's phone sessions and tokens end at once, and a password is only ever received
 * (the owner sets it, exactly as on the web) and never returned, logged or kept in the idempotency record.
 */
class StaffController
{
    /** Staff list (staff.view): masked contact details, role, state, last seen; plus what the caller may do. */
    public function index(Request $request)
    {
        $me = $request->user();
        $manage = $me->hasPermission('staff.manage');
        $roles = Role::where('shop_id', $me->shop_id)->with('permissions')->orderBy('id')->get();
        $byId = $roles->keyBy('id');
        $seen = MobileDeviceSession::where('shop_id', $me->shop_id)->groupBy('user_id')->selectRaw('user_id, max(last_seen_at) as seen')->pluck('seen', 'user_id');
        $rows = User::where('shop_id', $me->shop_id)->orderBy('id')->get()->map(function (User $u) use ($me, $manage, $byId, $seen) {
            $role = $byId->get($u->role_id);
            $owner = $role?->name === 'owner';
            return $this->row($u, $role) + [
                'last_seen_at' => ($s = $seen->get($u->id)) ? \Illuminate\Support\Carbon::parse($s)->toIso8601String() : null,
                'is_self' => $u->id === $me->id, 'is_owner' => $owner,
                'can_manage' => $manage && $u->id !== $me->id && ! $owner && $me->canGrant($role?->permissions->pluck('id') ?? []),
            ];
        });
        $limit = $me->shop->staffLimit();

        return MobileApi::ok([
            'staff' => $rows->values(), 'roles' => $manage ? $this->assignable($me, $roles) : [],
            'limit' => $limit === -1 ? null : $limit, 'count' => $me->shop->currentStaffCount(),
            'can_add' => $manage && $me->shop->canAddStaff(), 'can_manage' => $manage,
        ]);
    }

    /** One person for the edit form (staff.manage): the unmasked mobile and email the owner is editing. Never the owner account. */
    public function show(Request $request, int $id)
    {
        $me = $request->user();
        $staff = $this->target($me, $id);
        StaffAdmin::guardTarget($me, $staff);

        return MobileApi::ok([
            'staff' => $this->row($staff, $staff->assignedRole) + ['mobile_number' => $staff->mobile_number, 'email' => $staff->email],
            'roles' => $this->assignable($me, Role::where('shop_id', $me->shop_id)->with('permissions')->orderBy('id')->get()),
        ]);
    }

    /** Add a person (staff.manage). The owner sets the password, as on the web; it is never returned. */
    public function store(Request $request)
    {
        $me = $request->user();
        if (! $me->shop->canAddStaff()) { return MobileApi::error('staff_limit', StaffAdmin::blockedMessage($me->shop), 422); }

        $request->merge(StaffAdmin::canonical($request->input('email'), $request->input('mobile_number')));
        $in = $request->validate(StaffAdmin::rules((int) $me->shop_id), StaffAdmin::MESSAGES);
        try {
            $user = StaffAdmin::create($me, $in);
        } catch (\App\Services\StaffLimitReached $e) { // a parallel add took the last place
            return MobileApi::error('staff_limit', $e->getMessage(), 422);
        }

        return MobileApi::ok(['staff' => $this->row($user, $user->assignedRole)], 201);
    }

    /** Edit name, mobile, email and role (staff.manage). A password cannot be set here: it is not in the rules, so it is dropped. */
    public function update(Request $request, int $id)
    {
        $me = $request->user();
        $staff = $this->target($me, $id);
        StaffAdmin::guardTarget($me, $staff);

        $request->merge(StaffAdmin::canonical($request->input('email'), $request->input('mobile_number')));
        $in = $request->validate(Arr::except(StaffAdmin::rules((int) $me->shop_id, $staff), 'password'), StaffAdmin::MESSAGES);
        $staff = StaffAdmin::update($me, $staff, $in);

        return MobileApi::ok(['staff' => $this->row($staff, $staff->assignedRole()->first())]);
    }

    /** Remove (deactivate) a person: login off, record kept, recoverable. All their phone sessions and tokens end at once. */
    public function deactivate(Request $request, int $id)
    {
        $me = $request->user();
        $staff = $this->target($me, $id);
        StaffAdmin::guardTarget($me, $staff);
        if ($staff->id === $me->id) { return MobileApi::error('business_rule', 'You cannot remove your own account.', 422); }

        // Already removed (here or on the web): a quiet repeat, but any phone session left over is still ended.
        DB::transaction(fn () => $staff->employment_status !== 'terminated' ? StaffAdmin::terminate($me, $staff) : StaffAdmin::endPhoneSessions($staff));

        return MobileApi::ok(['staff' => $this->row($staff->fresh(), $staff->assignedRole()->first())]);
    }

    /** Recover a removed person (staff.manage); counts toward the staff limit again. */
    public function reactivate(Request $request, int $id)
    {
        $me = $request->user();
        $staff = $this->target($me, $id);
        StaffAdmin::guardTarget($me, $staff);
        if ($error = StaffAdmin::reactivateBlock($staff)) { return MobileApi::error('business_rule', $error, 422); }

        StaffAdmin::reactivate($me, $staff);

        return MobileApi::ok(['staff' => $this->row($staff->fresh(), $staff->assignedRole()->first())]);
    }

    /** Only people of the caller's own shop exist here; another shop's id is a 404 (never the web's 403). */
    private function target(User $me, int $id): User
    {
        return User::where('shop_id', $me->shop_id)->findOrFail($id);
    }

    /** Roles the caller may give: this shop's, never owner, and only ones whose permissions the caller holds. */
    private function assignable(User $me, $roles): array
    {
        return $roles->filter(fn (Role $r) => $r->name !== 'owner' && $me->canGrant($r->permissions->pluck('id')))
            ->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->name, 'display_name' => $r->display_name])->values()->all();
    }

    /** The list-safe view of a person: masked mobile and email, role, state. No password, no tokens, no ids of other records. */
    private function row(User $u, ?Role $role): array
    {
        $removed = $u->employment_status === 'terminated';
        return [
            'id' => $u->id, 'name' => $u->name, 'mobile_masked' => self::maskMobile($u->mobile_number), 'email_masked' => self::maskEmail($u->email),
            "role" => $role ? ['id' => $role->id, 'name' => $role->name, 'display_name' => $role->display_name] : null,
            'active' => (bool) $u->is_active, 'removed' => $removed, 'removed_on' => $removed ? $u->terminated_at?->toDateString() : null,
            'joined' => $u->created_at?->toDateString(),
        ];
    }

    private static function maskMobile(?string $m): ?string
    {
        return $m !== null && strlen($m) >= 6 ? substr($m, 0, 2) . str_repeat('*', strlen($m) - 4) . substr($m, -2) : null;
    }

    private static function maskEmail(?string $e): ?string
    {
        return $e !== null && str_contains($e, '@') ? substr($e, 0, 1) . '***@' . explode('@', $e, 2)[1] : null;
    }
}
