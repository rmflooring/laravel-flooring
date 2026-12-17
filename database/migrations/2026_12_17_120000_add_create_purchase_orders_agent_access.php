<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** New agent action "create_purchase_orders": seeded from each role's "create purchase orders" permission. */
return new class extends Migration
{
    public function up(): void
    {
        $guard = config('auth.defaults.guard', 'web');
        $now = now();

        foreach (DB::table('roles')->where('name', '<>', 'admin')->get(['id', 'name']) as $role) {
            $has = DB::table('role_has_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('role_has_permissions.role_id', $role->id)
                ->where('permissions.guard_name', $guard)
                ->where('permissions.name', 'create purchase orders')
                ->exists();

            DB::table('agent_access')->updateOrInsert(
                ['role' => $role->name, 'action' => 'create_purchase_orders'],
                ['allowed' => $has, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        DB::table('agent_access')->where('action', 'create_purchase_orders')->delete();
    }
};
