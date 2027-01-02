<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_methods')) {
            Schema::create('payment_methods', function (Blueprint $table) {
                $table->id();
                $table->string('key', 50)->unique();
                $table->string('name', 100);
                $table->string('behavior', 20)->default('standard');
                $table->boolean('requires_reference')->default(false);
                $table->string('reference_label', 60)->nullable();
                $table->string('icon', 50)->nullable();
                $table->string('color', 30)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('show_in_pos')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_system')->default(false);
                $table->timestamps();
            });
        }

        $this->seedDefaults();

        if (Schema::hasTable('transactions') && ! Schema::hasColumn('transactions', 'reference')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('reference', 120)->nullable()->after('note');
            });
        }

        if (Schema::hasTable('purchase_transactions') && ! Schema::hasColumn('purchase_transactions', 'reference')) {
            Schema::table('purchase_transactions', function (Blueprint $table) {
                $table->string('reference', 120)->nullable()->after('note');
            });
        }

        $this->ensurePermission();
    }

    public function down(): void
    {
        if (Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'reference')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropColumn('reference');
            });
        }

        if (Schema::hasTable('purchase_transactions') && Schema::hasColumn('purchase_transactions', 'reference')) {
            Schema::table('purchase_transactions', function (Blueprint $table) {
                $table->dropColumn('reference');
            });
        }

        Schema::dropIfExists('payment_methods');
    }

    private function seedDefaults(): void
    {
        $defaults = [
            [
                'key' => 'Cash',
                'name' => 'Cash',
                'behavior' => 'cash',
                'requires_reference' => false,
                'reference_label' => null,
                'icon' => 'cash',
                'color' => '#2e7d32',
                'is_active' => true,
                'show_in_pos' => true,
                'sort_order' => 1,
                'is_system' => true,
            ],
            [
                'key' => 'Card',
                'name' => 'Card',
                'behavior' => 'standard',
                'requires_reference' => false,
                'reference_label' => 'Card Ref',
                'icon' => 'card',
                'color' => '#1565c0',
                'is_active' => true,
                'show_in_pos' => true,
                'sort_order' => 2,
                'is_system' => true,
            ],
            [
                'key' => 'Cheque',
                'name' => 'Cheque',
                'behavior' => 'standard',
                'requires_reference' => false,
                'reference_label' => 'Cheque No.',
                'icon' => 'cheque',
                'color' => '#455a64',
                'is_active' => true,
                'show_in_pos' => true,
                'sort_order' => 3,
                'is_system' => true,
            ],
            [
                'key' => 'Bank',
                'name' => 'Bank',
                'behavior' => 'standard',
                'requires_reference' => false,
                'reference_label' => 'Bank Ref',
                'icon' => 'bank',
                'color' => '#455a64',
                'is_active' => true,
                'show_in_pos' => false,
                'sort_order' => 4,
                'is_system' => true,
            ],
            [
                'key' => 'Credit',
                'name' => 'Credit',
                'behavior' => 'credit',
                'requires_reference' => false,
                'reference_label' => null,
                'icon' => 'credit',
                'color' => '#c62828',
                'is_active' => true,
                'show_in_pos' => true,
                'sort_order' => 5,
                'is_system' => true,
            ],
            [
                'key' => 'Account',
                'name' => 'Account',
                'behavior' => 'account',
                'requires_reference' => false,
                'reference_label' => null,
                'icon' => 'account',
                'color' => '#6a1b9a',
                'is_active' => true,
                'show_in_pos' => false,
                'sort_order' => 6,
                'is_system' => true,
            ],
        ];

        $now = now();

        foreach ($defaults as $default) {
            $exists = DB::table('payment_methods')->where('key', $default['key'])->exists();

            if ($exists) {
                continue;
            }

            DB::table('payment_methods')->insert(array_merge($default, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    private function ensurePermission(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        try {
            // An installation that has not seeded its roles yet (fresh
            // install / tests) gets the permission from CorePermissions when
            // the roles are created. Only add it to existing installations.
            $existingRoleIds = DB::table('roles')
                ->whereIn('name', ['super-admin', 'admin'])
                ->pluck('id');

            if ($existingRoleIds->isEmpty()) {
                return;
            }

            $permission = DB::table('permissions')
                ->where('name', 'payment_methods')
                ->where('guard_name', 'web')
                ->first();

            if (! $permission) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => 'payment_methods',
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $permissionId = $permission->id;
            }

            if (Schema::hasTable('role_has_permissions')) {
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
            }
        } catch (\Throwable $e) {
            // An installation that has not seeded its permissions yet will get
            // this permission from the installer/seeder.
        }
    }
};
