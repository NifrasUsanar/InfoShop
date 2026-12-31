<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Who may upload an application update.
 *
 * POST /upload and POST /upload-v2 overwrite the PHP files of the application
 * (and the V2 one runs migrations), so only a super administrator may reach
 * them. A cashier or any other staff account gets a 403.
 */
class UpgradeUploadAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        $user = User::factory()->create(['user_role' => $role]);
        $user->assignRole($role);

        return $user;
    }

    public function test_a_low_privileged_user_cannot_upload_an_update(): void
    {
        $cashier = $this->userWithRole('user');

        foreach (['/upload', '/upload-v2'] as $route) {
            $response = $this->actingAs($cashier)->post($route, [
                'zip_file' => UploadedFile::fake()->create('update.zip', 10, 'application/zip'),
            ]);

            $response->assertForbidden();
        }
    }

    public function test_a_super_admin_reaches_the_upload_validation(): void
    {
        $superAdmin = $this->userWithRole('super-admin');

        foreach (['/upload', '/upload-v2'] as $route) {
            $response = $this->actingAs($superAdmin)->postJson($route, []);

            $response->assertStatus(422)->assertJsonValidationErrors('zip_file');
        }
    }
}
