<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logic audit 2026-12-08: cancelling, importing old loans, reversing a payment, back-dating and selling forfeited items
 * get their own permissions. Existing shops: owners get all, managers all but selling; managers also lose forfeiture,
 * which is the owner's decision.
 */
return new class extends Migration
{
    private const NEW = [
        'dhiran.cancel' => 'Cancel a loan', 'dhiran.import' => 'Bring in old loans', 'dhiran.reverse_payment' => 'Reverse a wrong payment',
        'dhiran.backdate' => 'Give a loan a past date', 'dhiran.sell' => 'Sell forfeited items',
    ];

    public function up(): void
    {
        foreach (self::NEW as $name => $label) {
            DB::table('permissions')->updateOrInsert(['name' => $name], ['display_name' => $label, 'group' => 'dhiran', 'created_at' => now(), 'updated_at' => now()]);
        }
        $ids = DB::table('permissions')->whereIn('name', array_keys(self::NEW))->pluck('id', 'name');
        foreach (DB::table('roles')->whereIn('name', ['owner', 'manager'])->get(['id', 'name']) as $role) {
            foreach ($ids as $name => $id) {
                if ($role->name === 'manager' && $name === 'dhiran.sell') {
                    continue;
                }
                DB::table('role_permission')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('role_permission')->whereIn('role_id', DB::table('roles')->where('name', 'manager')->select('id'))
            ->whereIn('permission_id', DB::table('permissions')->where('name', 'dhiran.forfeit')->select('id'))->delete();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', array_keys(self::NEW))->delete();
    }
};
