<?php
namespace App\Services;

use App\Models\AuditLog;
use App\Models\MobileDeviceSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Rules\IndianMobileRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * The staff and role-permission rules, shared by the web (StaffController, StaffSettingsController) and the phone API.
 * Every method takes the acting user explicitly. Aborts (403) are the web's own; callers keep their own redirects / envelopes.
 */
final class StaffAdmin
{
    public const OWNER_ROLE_LOCKED = 'Owner role permissions cannot be modified.';

    public static function blockedMessage(Shop $shop, string $hint = ''): string
    {
        return trim("Staff limit reached ({$shop->staffLimit()} accounts allowed). {$hint}");
    }

    /** Same canonical forms as sign-up: lower-case email, ten-digit mobile (login looks both up that way). Non-strings are left for validation to refuse. */
    public static function canonical(mixed $email, mixed $mobile): array
    {
        return [
            'email' => is_string($email) ? strtolower(trim($email)) : $email,
            'mobile_number' => is_string($mobile) ? (\App\Support\Mobile::normalize($mobile) ?? $mobile) : $mobile,
        ];
    }

    public const MESSAGES = ['mobile_number.unique' => 'This mobile number is already registered. Each mobile number can belong to only one account.'];

    /**
     * Validation rules. $staff null = create (password required), else update (password optional, own row ignored for uniqueness).
     * Mobile is the global login identity, so uniqueness is global. The role must be in THIS shop and must not be the owner role: a chained
     * ->where('name','!=','owner') on the exists rule would not honour the operator form, so it is a closure.
     */
    public static function rules(int $shopId, ?User $staff = null): array
    {
        $mobile = ['bail', 'required', 'string', new IndianMobileRule(), $staff ? Rule::unique('users', 'mobile_number')->ignore($staff->id) : Rule::unique('users', 'mobile_number')];
        $email = ['nullable', 'string', 'email', 'max:255', $staff ? Rule::unique('users', 'email')->ignore($staff->id) : Rule::unique('users', 'email')];
        $role = ['bail', 'required', 'integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->where('shop_id', $shopId)->where('name', '!=', 'owner'))];
        $strong = Password::min(12)->mixedCase()->numbers();

        return $staff === null
            ? ['name' => 'required|string|max:255', 'mobile_number' => $mobile, 'email' => $email, 'password' => ['required', 'confirmed', $strong], 'role_id' => $role]
            : ['name' => 'required|string|max:255', 'mobile_number' => $mobile, 'email' => $email, 'role_id' => $role, 'password' => ['nullable', 'confirmed', $strong]];
    }

    /**
     * Guards every per-staff action: another shop's person, the shop owner (managed only via Profile, whoever holds staff.manage) and a person
     * whose current role holds permissions the actor does not have. Aborts 403 on violation.
     */
    public static function guardTarget(User $actor, User $staff): void
    {
        if ($staff->shop_id !== $actor->shop_id) {
            abort(403);
        }

        if ($staff->isShopOwner()) {
            abort(403, 'The shop owner account cannot be managed from staff management.');
        }

        abort_unless($actor->canGrant($staff->assignedRole?->permissions()->pluck('permissions.id') ?? []), 403, 'This staff member holds permissions you do not have.');
    }

    /** The plain-words permission name the web roles page shows (English; the same mapping as resources/views/staff/settings.blade.php). */
    public static function permissionLabel(Permission $perm): string
    {
        $words = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Remove', 'pay' => 'Record payments', 'renew' => 'Renew loans', 'release' => 'Release loans', 'forfeit' => 'Forfeit loans', 'settings' => 'Change loan settings', 'reports' => 'Open reports'];
        [$area, $verb] = array_pad(explode('.', $perm->display_name, 2), 2, null);
        if ($perm->display_name !== $perm->name || ! isset($words[$verb])) {
            return $perm->display_name;
        }
        return in_array($verb, ['view', 'create', 'edit', 'delete'], true) ? $words[$verb] . ' ' . ($area === 'dhiran' ? 'loans' : $area) : $words[$verb];
    }

    /** The roles a person can be given: this shop's, never the owner role. */
    public static function assignableRoles(int $shopId)
    {
        return Role::where('shop_id', $shopId)->where('name', '!=', 'owner')->get();
    }

    /** @throws StaffLimitReached when the plan limit is reached (re-checked under the shop row lock). */
    public static function create(User $actor, array $validated): User
    {
        $shopId = $actor->shop_id;
        $role = Role::where('shop_id', $shopId)->find($validated['role_id']);
        abort_unless($actor->canGrant($role->permissions()->pluck('permissions.id')), 403);

        // Two creates at once must not both pass the limit: take the shop row lock, then count again.
        return DB::transaction(function () use ($actor, $shopId, $validated, $role) {
            $shop = Shop::whereKey($shopId)->lockForUpdate()->first();
            if (! $shop->canAddStaff()) {
                throw new StaffLimitReached(self::blockedMessage($shop));
            }

            $user = User::create([
                'name' => $validated['name'],
                'mobile_number' => $validated['mobile_number'],
                // email is nullable+optional, so it may be absent from $validated.
                'email' => $validated['email'] ?? null,
                'password' => Hash::make($validated['password']),
                'shop_id' => $shopId,
                'role_id' => $validated['role_id'],
            ]);

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $actor->id,
                'action' => 'staff_created',
                'model_type' => 'User',
                'model_id' => $user->id,
                'description' => "Added staff: " . ($user->name ?? $user->mobile_number) . " ({$role->display_name})",
            ]);

            return $user;
        });
    }

    public static function update(User $actor, User $staff, array $validated): User
    {
        // No self-promotion, and no assigning a role stronger than your own.
        abort_if($staff->id === $actor->id && (int) $validated['role_id'] !== $staff->role_id, 403);
        abort_unless($actor->canGrant(Role::where('shop_id', $actor->shop_id)->findOrFail($validated['role_id'])->permissions()->pluck('permissions.id')), 403);

        $staff->name = $validated['name'];
        $staff->mobile_number = $validated['mobile_number'];
        // email is nullable+optional: saving without one clears it.
        $staff->email = $validated['email'] ?? null;
        $staff->role_id = $validated['role_id'];

        if (!empty($validated['password'])) {
            $staff->password = Hash::make($validated['password']);
        }

        $reauth = $staff->isDirty(['mobile_number', 'email', 'role_id', 'password']);
        $staff->save();
        if ($reauth) { self::endPhoneSessions($staff); }

        AuditLog::create([
            'shop_id' => $actor->shop_id,
            'user_id' => $actor->id,
            'action' => 'staff_updated',
            'model_type' => 'User',
            'model_id' => $staff->id,
            'description' => "Updated staff: " . ($staff->name ?? $staff->mobile_number),
        ]);

        return $staff;
    }

    /** Ends every live phone session of the person and deletes all their tokens, so the next request from any of their phones is refused. */
    public static function endPhoneSessions(User $staff): void
    {
        MobileDeviceSession::where('user_id', $staff->id)->where('shop_id', $staff->shop_id)->whereNull('ended_at')->get()->each(function (MobileDeviceSession $s) {
            Cache::forget("report_unlock:{$s->id}");
            $s->forceFill(['ended_at' => now(), 'ended_reason' => 'staff_deactivated', 'push_token' => null])->save();
        });
        $staff->tokens()->delete();
    }

    /** Soft removal: the employment is TERMINATED (login off, record kept, recoverable) rather than hard-deleted; their phone sessions end too. The caller refuses removing yourself. */
    public static function terminate(User $actor, User $staff): void
    {
        $name = $staff->name ?? $staff->mobile_number;

        $staff->forceFill([
            'employment_status'         => 'terminated',
            'terminated_at'             => now(),
            'terminated_by_user_id'     => $actor->id,
            'terminated_with_role_name' => $staff->assignedRole?->name,
            'is_active'                 => false,
        ])->save();

        AuditLog::create([
            'shop_id' => $actor->shop_id,
            'user_id' => $actor->id,
            'action' => 'staff_terminated',
            'model_type' => 'User',
            'model_id' => $staff->id,
            'description' => "Removed (terminated) staff: {$name}",
        ]);

        self::endPhoneSessions($staff);
    }

    /** Why this person cannot be recovered right now (already active / staff limit), or null when they can. */
    public static function reactivateBlock(User $staff): ?string
    {
        if ($staff->employment_status !== 'terminated') {
            return 'This staff member is already active.';
        }

        if ($staff->mobile_number === null && $staff->name === 'Deleted user') {
            return 'This login was deleted by its owner and cannot be recovered.';
        }

        // A recovered staff member counts toward the active-staff limit again.
        return $staff->shop->canAddStaff() ? null : self::blockedMessage($staff->shop, 'Remove another member before recovering this one.');
    }

    public static function reactivate(User $actor, User $staff): void
    {
        $name = $staff->name ?? $staff->mobile_number;
        $staff->forceFill([
            'employment_status' => 'active',
            'reactivated_at'    => now(),
            'is_active'         => true,
        ])->save();

        AuditLog::create([
            'shop_id' => $actor->shop_id,
            'user_id' => $actor->id,
            'action' => 'staff_reactivated',
            'model_type' => 'User',
            'model_id' => $staff->id,
            'description' => "Recovered staff: {$name}",
        ]);
    }

    /** First check of a role-permission edit (before validation): nobody edits the permissions of the role they hold themselves. */
    public static function guardRoleEdit(User $actor, Role $role): void
    {
        abort_if($role->id === $actor->role_id, 403);
    }

    /** Sets a role's permissions and audits the added / removed names. Delegation: a non-owner may only edit a role whose permissions they all hold, and only add permissions they hold. */
    public static function syncRole(User $actor, Role $role, array $permissionIds): void
    {
        // Snapshot the current permission set so we can audit the diff.
        $beforeIds = $role->permissions()->pluck('permissions.id')->sort()->values()->all();

        $afterIds = collect($permissionIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        abort_unless($actor->canGrant($beforeIds) && $actor->canGrant(array_diff($afterIds, $beforeIds)), 403);

        $role->permissions()->sync($afterIds);

        // Audit the change: added/removed permission names for accountability.
        $beforeSet = collect($beforeIds);
        $afterSet = collect($afterIds);
        $addedIds = $afterSet->diff($beforeSet)->all();
        $removedIds = $beforeSet->diff($afterSet)->all();
        $added = empty($addedIds) ? [] : Permission::whereIn('id', $addedIds)->pluck('name')->all();
        $removed = empty($removedIds) ? [] : Permission::whereIn('id', $removedIds)->pluck('name')->all();

        if (! empty($added) || ! empty($removed)) {
            AuditLog::create([
                'shop_id' => $actor->shop_id,
                'user_id' => $actor->id,
                'action' => 'role_permissions_updated',
                'model_type' => 'Role',
                'model_id' => $role->id,
                'description' => sprintf(
                    'Updated permissions for %s. Added: %s. Removed: %s.',
                    $role->display_name,
                    empty($added) ? 'none' : implode(', ', $added),
                    empty($removed) ? 'none' : implode(', ', $removed)
                ),
            ]);
        }
    }
}
