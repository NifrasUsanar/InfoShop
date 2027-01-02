<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('custom_fields')) {
            Schema::create('custom_fields', function (Blueprint $table) {
                $table->id();
                $table->string('entity', 30)->index();
                $table->string('key', 60);
                $table->string('label', 100);
                $table->string('type', 20)->default('text');
                $table->json('options')->nullable();
                $table->string('placeholder', 150)->nullable();
                $table->string('help_text', 255)->nullable();
                $table->string('default_value', 255)->nullable();
                $table->boolean('is_required')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['entity', 'key']);
            });
        }

        foreach (['contacts', 'sales', 'purchases', 'expenses', 'employees'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'meta_data')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->json('meta_data')->nullable();
                });
            }
        }

        $this->ensurePermission();
    }

    public function down(): void
    {
        foreach (['contacts', 'sales', 'purchases', 'expenses', 'employees'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'meta_data')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('meta_data');
                });
            }
        }

        Schema::dropIfExists('custom_fields');
    }

    private function ensurePermission(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        try {
            $existingRoleIds = DB::table('roles')
                ->whereIn('name', ['super-admin', 'admin'])
                ->pluck('id');

            if ($existingRoleIds->isEmpty()) {
                return;
            }

            $permission = DB::table('permissions')
                ->where('name', 'custom_fields')
                ->where('guard_name', 'web')
                ->first();

            if (! $permission) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => 'custom_fields',
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $permissionId = $permission->id;
            }

            foreach ($existingRoleIds as $roleId) {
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
            // Fresh installs get this permission from CorePermissions.
        }
    }
};
