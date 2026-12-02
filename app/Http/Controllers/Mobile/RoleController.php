<?php
namespace App\Http\Controllers\Mobile;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\StaffAdmin;
use App\Support\MobileApi;
use Illuminate\Http\Request;

/** Role permissions for the phone (More > Roles, settings.edit like the web roles tab). Same guards as the web: owner role locked, never your own role, never beyond what you hold. */
class RoleController
{
    /** Every role of the shop with its permission ids, and the full permission catalogue grouped by area. `grantable` = the caller holds it (the server enforces it again on save). */
    public function index(Request $request)
    {
        $me = $request->user();
        $roles = Role::where('shop_id', $me->shop_id)->with('permissions')->orderBy('id')->get();
        $catalogue = Permission::orderBy('id')->get();

        return MobileApi::ok([
            'roles' => $roles->map(fn (Role $r) => $this->payload($me, $r))->values(),
            'permissions' => $catalogue->groupBy('group')->map(fn ($perms, $group) => [
                'group' => $group, 'label' => ['dhiran' => 'Loans'][$group] ?? ucfirst((string) $group),
                'items' => $perms->map(fn (Permission $p) => ['id' => $p->id, 'name' => $p->name, 'label' => StaffAdmin::permissionLabel($p), 'grantable' => $me->canGrant([$p->id])])->values(),
            ])->values(),
            'total' => $catalogue->count(),
        ]);
    }

    /** Replace a role's permissions. `permissions` must be sent (an empty list is a real "none"; a missing key is refused so a bad client cannot wipe a role). */
    public function update(Request $request, int $id)
    {
        $me = $request->user();
        $role = Role::where('shop_id', $me->shop_id)->findOrFail($id); // another shop's role: 404
        if ($role->name === 'owner') { return MobileApi::error('business_rule', StaffAdmin::OWNER_ROLE_LOCKED, 422); }
        StaffAdmin::guardRoleEdit($me, $role);

        $in = $request->validate([
            'permissions' => ['present', 'array', 'max:200'],
            'permissions.*' => ['bail', 'integer', 'exists:permissions,id'],
        ]);
        StaffAdmin::syncRole($me, $role, $in['permissions']);

        $role = $this->payload($me, $role->load('permissions'));
        return MobileApi::ok(compact('role'));
    }

    private function payload(User $me, Role $r): array
    {
        $owner = $r->name === 'owner';
        $mine = $r->id === $me->role_id;
        $ids = $r->permissions->pluck('id')->sort()->values();
        return [
            'id' => $r->id, 'name' => $r->name, 'display_name' => $r->display_name, 'is_owner' => $owner, 'is_mine' => $mine,
            'editable' => ! $owner && ! $mine && $me->canGrant($ids), 'permission_ids' => $ids,
        ];
    }
}
