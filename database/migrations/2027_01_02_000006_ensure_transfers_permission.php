<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        try {
            $roleIds = DB::table('roles')
                ->whereIn('name', ['super-admin', 'admin'])
                ->pluck('id');

            if ($roleIds->isEmpty()) {
                return;
            }

            $permission = DB::table('permissions')
                ->where('name', 'transfers')
                ->where('guard_name', 'web')
                ->first();

            if (! $permission) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => 'transfers',
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $permissionId = $permission->id;
            }

            foreach ($roleIds as $roleId) {
                $exists = DB::table('role_has_permissions')
                    ->where('permission_id', $permissionId)
                    ->where('role_id', $roleId)
                    ->exists();

                if (! $exists) {
                    DB::table('role_has_permissions')->insert([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // Fresh installs receive the permission from CorePermissions.
        }
    }

    public function down(): void
    {
        // Permissions are left in place on rollback so existing role grants
        // do not disappear unexpectedly.
    }
};
