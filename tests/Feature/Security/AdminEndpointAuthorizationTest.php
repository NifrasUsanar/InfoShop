<?php

namespace Tests\Feature\Security;

use App\Models\Store;
use App\Models\User;
use App\Support\CorePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminEndpointAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function ensurePermissions(array $names): void
    {
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }

    private function makeRole(string $name, array $permissions = []): Role
    {
        $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

        if ($permissions !== []) {
            $this->ensurePermissions($permissions);
            $role->syncPermissions(
                Permission::whereIn('name', $permissions)->get()
            );
        }

        return $role;
    }

    private function makeUser(string $roleName, array $permissions = []): User
    {
        $role = $this->makeRole($roleName, $permissions);

        $user = User::factory()->create([
            'user_name' => $roleName.uniqid(),
            'user_role' => $roleName,
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function adminWithAllPermissions(): User
    {
        return $this->makeUser('admin', CorePermissions::permissions());
    }

    private function store(): Store
    {
        return Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);
    }

    public function test_cashier_is_forbidden_from_backup_and_maintenance_routes(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('backups/test.zip', 'backup');

        $cashier = $this->makeUser('user', ['products', 'pos']);
        $this->actingAs($cashier);

        $backupRequests = [
            ['GET', '/api/backups'],
            ['DELETE', '/api/backups/test.zip'],
            ['GET', '/download-backup/test.zip'],
            ['GET', '/backup-now'],
            ['GET', '/api/maintenance/database/backup'],
            ['GET', '/api/backups/automation-token'],
            ['POST', '/api/backups/automation-token'],
            ['DELETE', '/api/backups/automation-token'],
        ];

        foreach ($backupRequests as [$method, $url]) {
            $this->actingAs($cashier)->json($method, $url)->assertForbidden();
        }

        $maintenanceRequests = [
            ['GET', '/maintenance'],
            ['GET', '/api/maintenance/database/tables'],
            ['GET', '/api/maintenance/database/migrations'],
            ['POST', '/api/maintenance/database/migrate'],
            ['POST', '/api/maintenance/database/seed'],
            ['GET', '/clear-cache'],
            ['GET', '/link-storage'],
            ['POST', '/test-mail'],
            ['GET', '/update'],
            ['POST', '/upload'],
            ['POST', '/upload-v2'],
            ['GET', '/api/maintenance/update/check'],
            ['POST', '/api/maintenance/update/install'],
        ];

        foreach ($maintenanceRequests as [$method, $url]) {
            $this->actingAs($cashier)->json($method, $url)->assertForbidden();
        }
    }

    public function test_cashier_is_forbidden_from_user_and_role_routes(): void
    {
        config(['pos.mode' => 'master']);

        $cashier = $this->makeUser('user', ['products', 'pos']);
        $other = $this->makeUser('user', ['products', 'pos']);
        $role = $this->makeRole('editor', ['products']);

        $requests = [
            ['GET', '/users'],
            ['GET', '/user/role'],
            ['POST', '/user'],
            ['POST', '/user/role'],
            ['POST', "/user/{$role->id}/role"],
            ['POST', "/user/{$other->id}"],
            ['POST', "/users/{$other->id}/deactivate"],
        ];

        foreach ($requests as [$method, $url]) {
            $this->actingAs($cashier)->json($method, $url, [
                'name' => 'Escalated',
                'email' => 'escalated@example.test',
                'user_name' => 'escalated',
                'password' => 'password',
                'user_role' => 'super-admin',
                'permissions' => ['stores'],
            ])->assertForbidden();
        }
    }

    public function test_admin_can_manage_backups_and_automation_token(): void
    {
        Storage::fake('local');
        $admin = $this->adminWithAllPermissions();

        $this->actingAs($admin)->getJson('/api/backups')
            ->assertOk()
            ->assertJsonStructure(['files']);

        $this->actingAs($admin)->getJson('/api/backups/automation-token')
            ->assertOk()
            ->assertJson(['enabled' => false]);

        $token = $this->actingAs($admin)->postJson('/api/backups/automation-token')
            ->assertOk()
            ->json('token');
        $this->assertNotEmpty($token);

        $this->actingAs($admin)->deleteJson('/api/backups/automation-token')
            ->assertOk()
            ->assertJson(['enabled' => false]);
    }

    public function test_admin_cannot_assign_or_modify_super_admin_accounts(): void
    {
        config(['pos.mode' => 'master']);

        $admin = $this->adminWithAllPermissions();
        $target = $this->makeUser('user', ['products', 'pos']);
        $superAdmin = $this->makeUser('super-admin');
        $superAdminRole = Role::where('name', 'super-admin')->where('guard_name', 'web')->firstOrFail();

        $this->actingAs($admin)->postJson('/user', [
            'name' => 'New Super',
            'email' => 'new-super@example.test',
            'user_name' => 'new_super',
            'password' => 'password',
            'user_role' => 'super-admin',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'new-super@example.test']);

        $this->actingAs($admin)->postJson("/user/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'user_name' => $target->user_name,
            'user_role' => 'super-admin',
        ])->assertForbidden();

        $this->assertSame('user', $target->fresh()->user_role);

        $this->actingAs($admin)->postJson("/user/{$superAdmin->id}", [
            'name' => 'Changed',
            'email' => $superAdmin->email,
            'user_name' => $superAdmin->user_name,
            'password' => 'changed-password',
            'user_role' => 'admin',
        ])->assertForbidden();

        $superAdmin->refresh();
        $this->assertSame('super-admin', $superAdmin->user_role);
        $this->assertSame(1, (int) $superAdmin->is_active);

        $this->actingAs($admin)->postJson("/users/{$superAdmin->id}/deactivate")
            ->assertForbidden();

        $this->assertSame(1, (int) $superAdmin->fresh()->is_active);

        $this->actingAs($admin)->postJson("/user/{$superAdminRole->id}/role", [
            'user_role' => 'super-admin',
            'permissions' => ['products'],
        ])->assertForbidden();

        $this->assertFalse($superAdminRole->fresh()->hasPermissionTo('products'));
    }

    public function test_admin_cannot_grant_permissions_they_do_not_hold(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();

        // Admin account whose role only holds products and pos permissions.
        $this->makeRole('limited_admin', ['products', 'pos']);
        $limitedAdmin = User::factory()->create([
            'user_name' => 'limited'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
        $limitedAdmin->assignRole('limited_admin');

        $this->ensurePermissions(['secret_perm']);

        $this->actingAs($limitedAdmin)->postJson('/user/role', [
            'user_role' => 'new_editor',
            'permissions' => ['secret_perm'],
        ])->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'new_editor']);

        $this->actingAs($limitedAdmin)->postJson('/user/role', [
            'user_role' => 'shop_helper',
            'permissions' => ['products', 'pos'],
        ])->assertRedirect(route('user.role'));

        $helperRole = Role::where('name', 'shop_helper')->firstOrFail();
        $this->assertTrue($helperRole->hasPermissionTo('products'));
        $this->assertTrue($helperRole->hasPermissionTo('pos'));

        $existingRole = $this->makeRole('existing_role', ['products']);

        $this->actingAs($limitedAdmin)->postJson("/user/{$existingRole->id}/role", [
            'user_role' => 'existing_role',
            'permissions' => ['secret_perm'],
        ])->assertForbidden();

        $this->assertFalse($existingRole->fresh()->hasPermissionTo('secret_perm'));

        $this->actingAs($limitedAdmin)->postJson("/user/{$existingRole->id}/role", [
            'user_role' => 'existing_role',
            'permissions' => ['products'],
        ])->assertRedirect(route('user.role'));

        // A role that already holds a permission the caller lacks is out of bounds.
        $highRole = $this->makeRole('high_role', ['secret_perm', 'products']);

        $this->actingAs($limitedAdmin)->postJson("/user/{$highRole->id}/role", [
            'user_role' => 'high_role',
            'permissions' => ['products'],
        ])->assertForbidden();

        // An admin can still create an ordinary user within their own privileges.
        $this->actingAs($limitedAdmin)->postJson('/user', [
            'name' => 'Helper User',
            'email' => 'helper@example.test',
            'user_name' => 'helper_user',
            'password' => 'password',
            'user_role' => 'shop_helper',
            'store_id' => $store->id,
        ])->assertRedirect(route('users.index'));

        $helper = User::where('email', 'helper@example.test')->firstOrFail();
        $this->assertSame('shop_helper', $helper->user_role);
        $this->assertTrue($helper->hasRole('shop_helper'));
    }

    public function test_super_admin_can_manage_users_and_last_super_admin_is_protected(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $superAdmin = $this->makeUser('super-admin');
        $this->makeRole('admin', ['products', 'pos']);
        $this->makeRole('user', ['products', 'pos']);

        $this->actingAs($superAdmin)->postJson('/user', [
            'name' => 'Admin Two',
            'email' => 'admin-two@example.test',
            'user_name' => 'admin_two',
            'password' => 'password',
            'user_role' => 'admin',
            'store_id' => $store->id,
        ])->assertRedirect(route('users.index'));

        $created = User::where('email', 'admin-two@example.test')->firstOrFail();
        $this->assertSame('admin', $created->user_role);
        $this->assertTrue($created->hasRole('admin'));

        $this->actingAs($superAdmin)->postJson('/user/role', [
            'user_role' => 'reports_viewer',
            'permissions' => ['products'],
        ])->assertRedirect(route('user.role'));

        $this->assertDatabaseHas('roles', ['name' => 'reports_viewer']);

        // The only active super-admin cannot demote themselves.
        $this->actingAs($superAdmin)->postJson("/user/{$superAdmin->id}", [
            'name' => $superAdmin->name,
            'email' => $superAdmin->email,
            'user_name' => $superAdmin->user_name,
            'user_role' => 'admin',
            'store_id' => $store->id,
        ])->assertForbidden();

        $this->assertSame('super-admin', $superAdmin->fresh()->user_role);

        // A super-admin can create another super-admin.
        $this->actingAs($superAdmin)->postJson('/user', [
            'name' => 'Second Super',
            'email' => 'second-super@example.test',
            'user_name' => 'second_super',
            'password' => 'password',
            'user_role' => 'super-admin',
            'store_id' => $store->id,
        ])->assertRedirect(route('users.index'));

        $secondSuper = User::where('email', 'second-super@example.test')->firstOrFail();
        $this->assertSame('super-admin', $secondSuper->user_role);
        $this->assertTrue($secondSuper->hasRole('super-admin'));
    }
}
