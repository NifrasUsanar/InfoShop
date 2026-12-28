<?php

namespace Tests\Feature\Database;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The backup automation token is generated in the admin panel.
 *
 * cron.org (or cron) carries the URL with the token; the master accepts the
 * current token, refuses an old or revoked one, and only an administrator
 * of the master may manage it.
 */
class BackupAutomationTokenTest extends TestCase
{
    protected string $databaseFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseFile = tempnam(sys_get_temp_dir(), 'infoshop-backup-');

        config([
            'database.connections.sqlite_backup' => array_merge(config('database.connections.sqlite'), [
                'driver' => 'sqlite',
                'database' => $this->databaseFile,
                'prefix' => '',
            ]),
            'database.default' => 'sqlite_backup',
            'pos.mode' => 'master',
        ]);

        DB::purge('sqlite_backup');

        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite_backup');

        foreach ([$this->databaseFile, $this->databaseFile . '-wal', $this->databaseFile . '-shm'] as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $user = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function cashier(): User
    {
        $role = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'user',
        ]);

        $user->assignRole($role);

        return $user;
    }

    public function test_an_admin_generates_a_token_and_the_endpoint_accepts_it(): void
    {
        Storage::fake('local');

        $this->actingAs($this->admin());

        $generated = $this->postJson('/api/backups/automation-token')
            ->assertOk()
            ->assertJson(['enabled' => true])
            ->json();

        $token = $generated['token'];
        $this->assertNotEmpty($token);
        $this->assertStringContainsString('token=' . $token, $generated['url']);

        // Kept encrypted at rest, not as the plain token.
        $stored = DB::table('settings')->where('meta_key', 'backup_token')->value('meta_value');
        $this->assertNotSame($token, $stored);

        $this->getJson('/api/backups/automation-token')
            ->assertOk()
            ->assertJson(['enabled' => true, 'token' => $token]);

        $this->get('/automation/backup/run?token=' . $token)
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertCount(1, Storage::disk('local')->files('backups'));
    }

    public function test_the_endpoint_refuses_a_missing_or_unknown_token(): void
    {
        $this->get('/automation/backup/run')->assertForbidden();
        $this->get('/automation/backup/run?token=not-the-token')->assertForbidden();

        $this->actingAs($this->admin());
        $this->postJson('/api/backups/automation-token')->assertOk();

        $this->get('/automation/backup/run?token=not-the-token')->assertForbidden();
    }

    public function test_regenerating_rotates_the_token(): void
    {
        Storage::fake('local');

        $this->actingAs($this->admin());

        $first = $this->postJson('/api/backups/automation-token')->assertOk()->json('token');
        $second = $this->postJson('/api/backups/automation-token')->assertOk()->json('token');

        $this->assertNotSame($first, $second);

        $this->get('/automation/backup/run?token=' . $first)->assertForbidden();
        $this->get('/automation/backup/run?token=' . $second)->assertOk();
    }

    public function test_revoking_disables_the_endpoint(): void
    {
        $this->actingAs($this->admin());

        $token = $this->postJson('/api/backups/automation-token')->assertOk()->json('token');

        $this->deleteJson('/api/backups/automation-token')
            ->assertOk()
            ->assertJson(['enabled' => false, 'token' => null, 'url' => null]);

        $this->assertNull(Setting::getBackupToken());
        $this->get('/automation/backup/run?token=' . $token)->assertForbidden();
    }

    public function test_only_an_admin_manages_the_token(): void
    {
        $this->actingAs($this->cashier());
        $this->getJson('/api/backups/automation-token')->assertForbidden();
        $this->postJson('/api/backups/automation-token')->assertForbidden();
        $this->deleteJson('/api/backups/automation-token')->assertForbidden();
    }

    public function test_an_admin_of_a_counter_can_manage_and_use_the_token(): void
    {
        Storage::fake('local');
        config(['pos.mode' => 'client']);

        $this->actingAs($this->admin());

        $token = $this->postJson('/api/backups/automation-token')
            ->assertOk()
            ->assertJson(['enabled' => true])
            ->json('token');

        $this->assertNotEmpty($token);
        $this->getJson('/api/backups/automation-token')
            ->assertOk()
            ->assertJson(['enabled' => true, 'token' => $token]);

        $this->get('/automation/backup/run?token=' . $token)
            ->assertOk()
            ->assertJson(['success' => true]);
    }
}
