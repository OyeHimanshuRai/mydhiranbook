<?php
namespace App\Http\Controllers;
use App\Models\{Role,Permission,AuditLog};
use Illuminate\Http\Request;
class StaffSettingsController extends Controller
{
    public function index(Request $request)
    {
        $activeTab=$request->query('tab') === 'roles' ? 'roles' : 'staff';
        if ($activeTab === 'roles') { abort_unless($request->user()->can('settings.edit'),403); }
        $shop=$request->user()->shop;
        $roles=Role::with('permissions')->get();
        $permissionGroups=Permission::all()->groupBy('group');
        $staff=$shop->users()->with('assignedRole')->orderBy('id')->get();
        $staffLimit=$shop->staffLimit(); $staffCount=$shop->currentStaffCount();
        return view('staff.settings',compact('activeTab','roles','permissionGroups','staff','staffLimit','staffCount'));
    }
    public function updateRolePermissions(Request $request, Role $role)
    {
        // Owner role cannot be modified. This `if` is the ONLY guard — there is
        // no owner short-circuit in Gate::before, so the owner's all-access comes
        // solely from its synced permission set. Never remove this check.
        if ($role->name === 'owner') {
            return redirect()->route('settings.edit', ['tab' => 'roles'])
                ->with('error', \App\Services\StaffAdmin::OWNER_ROLE_LOCKED);
        }

        // A user cannot widen or narrow the permissions of the role they hold themselves.
        \App\Services\StaffAdmin::guardRoleEdit($request->user(), $role);

        $validated = $request->validate([
            'permissions' => 'array',
            'permissions.*' => ['bail', 'integer', 'exists:permissions,id'],
        ]);

        \App\Services\StaffAdmin::syncRole($request->user(), $role, $validated['permissions'] ?? []);

        return redirect()->route('settings.edit', ['tab' => 'roles'])
            ->with('success', "Permissions for {$role->display_name} updated successfully.");
    }

}
