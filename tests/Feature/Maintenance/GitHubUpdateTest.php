<?php

namespace Tests\Feature\Maintenance;

use App\Models\User;
use App\Services\AppUpdaterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class GitHubUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const MANIFEST_URL = 'https://github.com/NifrasUsanar/InfoShop/releases/latest/download/version.json';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        $user = User::factory()->create(['user_role' => $role]);
        $user->assignRole($role);

        return $user;
    }

    private function manifest(array $overrides = []): array
    {
        return array_merge([
            'version' => '9.9.9',
            'tag' => 'v9.9.9',
            'released_at' => '2027-01-02',
            'min_php' => '8.2',
            'sync_protocol' => config('version.sync_protocol'),
            'changelog' => "- First change\n- Second change",
            'app' => [
                'url' => 'https://github.com/NifrasUsanar/InfoShop/releases/download/v9.9.9/infoshop-app-9.9.9.zip',
                'sha256' => str_repeat('a', 64),
                'size' => 12345,
            ],
        ], $overrides);
    }

    public function test_a_low_privileged_user_cannot_check_for_or_install_updates(): void
    {
        $cashier = $this->userWithRole('user');

        $this->actingAs($cashier)
            ->getJson('/api/maintenance/update/check')
            ->assertForbidden();

        $this->actingAs($cashier)
            ->postJson('/api/maintenance/update/install')
            ->assertForbidden();
    }

    public function test_a_super_admin_sees_an_available_github_update(): void
    {
        Http::fake([
            self::MANIFEST_URL => Http::response($this->manifest(), 200),
        ]);

        $admin = $this->userWithRole('super-admin');

        $response = $this->actingAs($admin)->getJson('/api/maintenance/update/check');

        $response->assertOk()
            ->assertJson([
                'current_version' => config('version.version'),
                'latest_version' => '9.9.9',
                'update_available' => true,
                'sync_compatible' => true,
                'can_install' => true,
                'blocked_reason' => null,
                'size' => 12345,
            ]);
    }

    public function test_an_incompatible_sync_protocol_blocks_automatic_install(): void
    {
        Http::fake([
            self::MANIFEST_URL => Http::response($this->manifest(['sync_protocol' => '2.0.0']), 200),
        ]);

        $admin = $this->userWithRole('super-admin');

        $response = $this->actingAs($admin)->getJson('/api/maintenance/update/check?force=1');

        $response->assertOk()
            ->assertJson([
                'update_available' => true,
                'sync_compatible' => false,
                'can_install' => false,
            ]);

        $this->assertStringContainsString('sync protocol', $response->json('blocked_reason'));
    }

    public function test_install_rejects_a_package_with_a_bad_checksum(): void
    {
        $body = 'not-a-real-update-zip';
        $manifest = $this->manifest([
            'app' => [
                'url' => 'https://github.com/NifrasUsanar/InfoShop/releases/download/v9.9.9/infoshop-app-9.9.9.zip',
                'sha256' => hash('sha256', 'something-else'),
                'size' => strlen($body),
            ],
        ]);

        Http::fake([
            self::MANIFEST_URL => Http::response($manifest, 200),
            'https://github.com/NifrasUsanar/InfoShop/releases/download/v9.9.9/infoshop-app-9.9.9.zip' => Http::response($body, 200),
        ]);

        $admin = $this->userWithRole('super-admin');

        $response = $this->actingAs($admin)->postJson('/api/maintenance/update/install');

        $response->assertStatus(500);
        $this->assertStringContainsString('SHA-256', (string) $response->json('error'));
    }

    public function test_check_reports_github_unreachable_without_crashing(): void
    {
        Http::fake([
            self::MANIFEST_URL => Http::response('upstream error', 503),
        ]);

        $admin = $this->userWithRole('super-admin');

        $response = $this->actingAs($admin)->getJson('/api/maintenance/update/check');

        $response->assertStatus(502);
        $this->assertStringContainsString('503', (string) $response->json('error'));
    }

    public function test_installing_a_package_replaces_runtime_files_and_preserves_user_data(): void
    {
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'infoshop-update-test-' . bin2hex(random_bytes(5));
        $packagePath = $root . '-package.zip';

        try {
            foreach (['app', 'bootstrap/cache', 'config', 'database/migrations', 'public/build', 'public/css', 'public/storage', 'resources/views', 'routes', 'storage', 'vendor', 'lang'] as $directory) {
                File::makeDirectory($root . '/' . $directory, 0755, true);
            }

            File::put($root . '/app/OldController.php', 'old');
            File::put($root . '/bootstrap/app.php', 'old-bootstrap');
            File::put($root . '/config/version.php', "<?php return ['version' => '1.0.0', 'sync_protocol' => '1.0.0'];");
            File::put($root . '/database/migrations/old_migration.php', 'old');
            File::put($root . '/public/index.php', 'old-index');
            File::put($root . '/public/build/manifest.json', '{"old":true}');
            File::put($root . '/public/build/old.js', 'old');
            File::put($root . '/public/css/custom.css', 'user-custom-css');
            File::put($root . '/public/storage/upload.txt', 'user-upload');
            File::put($root . '/resources/views/old.blade.php', 'old-view');
            File::put($root . '/routes/web.php', 'old-route');
            File::put($root . '/vendor/autoload.php', 'old-autoload');
            File::put($root . '/version.json', json_encode(['app_version' => '1.0.0', 'sync_protocol' => '1.0.0']));

            $zip = new ZipArchive();
            $this->assertTrue($zip->open($packagePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $entries = [
                'app/NewController.php' => 'new',
                'bootstrap/app.php' => 'new-bootstrap',
                'config/version.php' => "<?php return ['version' => '1.1.0', 'sync_protocol' => '1.0.0'];",
                'database/migrations/new_migration.php' => 'new',
                'lang/en.txt' => 'hello',
                'public/index.php' => 'new-index',
                'public/build/manifest.json' => '{"new":true}',
                'public/build/new.js' => 'new',
                'public/css/custom.css' => 'package-custom-css',
                'public/storage/should-not-copy.txt' => 'package-storage',
                'resources/views/new.blade.php' => 'new-view',
                'routes/web.php' => 'new-route',
                'vendor/autoload.php' => 'new-autoload',
            ];
            foreach ($entries as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->close();

            $updater = new class($root) extends AppUpdaterService {
                protected function enableMaintenanceMode(): void
                {
                }

                protected function disableMaintenanceMode(): void
                {
                }

                protected function clearApplicationCaches(): void
                {
                }

                protected function backupDatabase(string $backupPath): void
                {
                    if (! is_dir($backupPath . '/database')) {
                        mkdir($backupPath . '/database', 0755, true);
                    }
                }
            };

            $result = $updater->installPackage($packagePath, [
                'version' => '1.1.0',
                'sync_protocol' => '1.0.0',
                'source' => 'github',
            ]);

            $this->assertTrue($result['success']);
            $this->assertSame('1.1.0', $result['version']);
            $this->assertFileExists($root . '/app/NewController.php');
            $this->assertFileDoesNotExist($root . '/app/OldController.php');
            $this->assertSame('new-bootstrap', file_get_contents($root . '/bootstrap/app.php'));
            $this->assertFileExists($root . '/config/version.php');
            $this->assertStringContainsString("'1.1.0'", file_get_contents($root . '/config/version.php'));
            $this->assertFileExists($root . '/resources/views/new.blade.php');
            $this->assertFileDoesNotExist($root . '/resources/views/old.blade.php');
            $this->assertSame('new-route', file_get_contents($root . '/routes/web.php'));
            $this->assertSame('new-autoload', file_get_contents($root . '/vendor/autoload.php'));
            $this->assertSame('{"new":true}', file_get_contents($root . '/public/build/manifest.json'));
            $this->assertFileDoesNotExist($root . '/public/build/old.js');
            $this->assertSame('new-index', file_get_contents($root . '/public/index.php'));
            $this->assertSame('user-custom-css', file_get_contents($root . '/public/css/custom.css'));
            $this->assertSame('user-upload', file_get_contents($root . '/public/storage/upload.txt'));
            $this->assertFileDoesNotExist($root . '/public/storage/should-not-copy.txt');

            $metadata = json_decode((string) file_get_contents($root . '/version.json'), true);
            $this->assertSame('1.1.0', $metadata['app_version']);
            $this->assertSame('github', $metadata['updated_from']);
            $this->assertTrue(is_dir($result['backup'] . '/fs/app'));
            $this->assertFileExists($result['backup'] . '/fs/app/OldController.php');
            $this->assertFileExists($result['backup'] . '/fs/public/css/custom.css');
            $this->assertFileDoesNotExist($result['backup'] . '/fs/public/storage/upload.txt');
        } finally {
            if (is_dir($root)) {
                File::deleteDirectory($root);
            }
            if (is_file($packagePath)) {
                File::delete($packagePath);
            }
        }
    }
}
