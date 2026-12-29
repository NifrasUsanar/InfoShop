<?php

namespace Tests\Feature\Installer;

use App\Models\Contact;
use App\Models\Register;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\Installer\InstallerState;
use App\Services\InstallerService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

class InstallerFlowTest extends InstallerTestCase
{
    public function test_full_web_installer_flow_creates_a_working_installation(): void
    {
        $this->completeWizard();

        $this->assertInstalled();

        // Completion page and login are reachable after install.
        $this->get('/install/complete')->assertOk()->assertSee('Installation Complete');
        $this->get('/login')->assertOk();

        // Environment written with tricky characters intact.
        $env = $this->parsedEnv();
        $this->assertSame('infoshop_test', $env['DB_DATABASE']);
        $this->assertSame('shop_user', $env['DB_USERNAME']);
        $this->assertSame('p"a$s\\s #1', $env['DB_PASSWORD']);
        $this->assertSame('My Shop "Quoted" $1 \\ Path', $env['APP_NAME']);
        $this->assertSame('http://localhost:8000', $env['APP_URL']);
        $this->assertSame('Asia/Colombo', $env['APP_TIMEZONE']);
        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG']);
        $this->assertSame('false', $env['SESSION_SECURE_COOKIE']);
        $this->assertNotEmpty($env['APP_KEY']);
        $this->assertStringStartsWith('base64:', $env['APP_KEY']);

        // Store, register and guest contact.
        $store = Store::where('name', 'Test Store')->firstOrFail();
        $this->assertSame('42 Galle Road, Colombo', $store->address);
        $this->assertSame('0112345678', $store->contact_number);
        $this->assertSame('TS', $store->sale_prefix);
        $this->assertDatabaseHas('registers', ['store_id' => $store->id, 'prefix' => 'TS']);
        $this->assertSame(1, Register::where('store_id', $store->id)->count());

        $guest = Contact::find(1);
        $this->assertNotNull($guest);
        $this->assertSame('Guest', $guest->name);

        // Admin user, role and permissions (including the previously missing activity-log).
        $admin = $this->adminUser();
        $this->assertNotNull($admin);
        $this->assertSame('super-admin', $admin->user_role);
        $this->assertTrue((bool) $admin->is_active);
        $this->assertTrue(Hash::check('Str0ng!Pass', $admin->password));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $admin = $admin->fresh();
        $this->assertTrue($admin->hasRole('super-admin'));
        $this->assertTrue($admin->can('activity-log'));
        $this->assertTrue($admin->can('pos'));

        // Settings including currency and installed marker.
        $this->assertSame('Test Store', Setting::where('meta_key', 'shop_name')->value('meta_value'));
        $currency = json_decode(Setting::where('meta_key', 'currency_settings')->value('meta_value'), true);
        $this->assertSame('LKR', $currency['currency_code']);
        $this->assertSame('Rs.', $currency['currency_symbol']);
        $this->assertNotNull(Setting::where('meta_key', 'barcode_template')->value('meta_value'));

        // Admin password was never kept in plain text in the installer session.
        $this->assertNull(session('installer'));
    }

    public function test_database_step_rejects_invalid_input_and_failed_connection_without_touching_env(): void
    {
        $originalEnv = File::get($this->envPath);
        $this->bindFakeDatabaseTester();

        $this->postJson('/install/database/test', [
            'host' => '',
            'port' => '99999',
            'database' => '',
            'username' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['host', 'port', 'database', 'username']);

        $this->post('/install/database/save', $this->credentials(['host' => 'unreachable.test']))
            ->assertSessionHas('db_error');

        $this->assertSame($originalEnv, File::get($this->envPath));

        $this->post('/install/database/save', $this->credentials(['port' => '70000']))
            ->assertSessionHasErrors('port');

        $this->assertSame($originalEnv, File::get($this->envPath));
    }

    public function test_settings_validation_rejects_bad_url_environment_and_timezone(): void
    {
        $this->withSession(['installer' => ['database_completed' => true]])
            ->post('/install/settings/save', [
                'app_name' => '',
                'app_url' => 'not-a-url',
                'app_env' => 'staging',
                'app_timezone' => 'Mars/Olympus',
            ])
            ->assertSessionHasErrors(['app_name', 'app_url', 'app_env', 'app_timezone']);

        $env = $this->parsedEnv();
        $this->assertSame('Laravel', $env['APP_NAME']);
    }

    public function test_store_and_admin_validation_errors_stay_on_their_steps(): void
    {
        $this->withSession(['installer' => ['app_completed' => true]])
            ->post('/install/store/save', $this->storeSettings([
                'store_name' => '',
                'currency_code' => '',
                'symbol_position' => 'middle',
                'decimal_places' => '9',
                'negative_format' => 'brackets',
            ]))
            ->assertSessionHasErrors(['store_name', 'currency_code', 'symbol_position', 'decimal_places', 'negative_format']);

        $this->withSession(['installer' => ['store_completed' => true]])
            ->post('/install/admin/save', $this->adminSettings([
                'admin_username' => 'bad user!',
                'admin_email' => 'not-an-email',
                'admin_password' => 'short',
                'admin_password_confirmation' => 'different',
            ]))
            ->assertSessionHasErrors(['admin_username', 'admin_email', 'admin_password']);
    }

    public function test_step_guards_prevent_skipping_ahead(): void
    {
        $this->get('/install/settings')->assertRedirect(route('installer.database'));
        $this->post('/install/settings/save', $this->appSettings())->assertRedirect(route('installer.database'));
        $this->get('/install/store')->assertRedirect(route('installer.settings'));
        $this->post('/install/store/save', $this->storeSettings())->assertRedirect(route('installer.settings'));
        $this->get('/install/admin')->assertRedirect(route('installer.store'));
        $this->post('/install/admin/save', $this->adminSettings())->assertRedirect(route('installer.store'));
        $this->get('/install/install')->assertRedirect(route('installer.admin'));
        $this->post('/install/process')->assertRedirect(route('installer.database'));

        $this->assertFalse(File::exists(config('installer.marker_path')));
    }

    public function test_failure_during_seeding_rolls_back_and_does_not_mark_installed(): void
    {
        $this->bindFakeDatabaseTester();

        $this->post('/install/database/save', $this->credentials())->assertRedirect(route('installer.settings'));
        $this->useSqliteAfterDatabaseStep();
        $this->post('/install/settings/save', $this->appSettings())->assertRedirect(route('installer.store'));
        $this->post('/install/store/save', $this->storeSettings())->assertRedirect(route('installer.admin'));
        $this->post('/install/admin/save', $this->adminSettings())->assertRedirect(route('installer.install'));

        // Force a failure after roles/contact/store/admin were inserted.
        config(['installer.barcode_template_path' => $this->tmpDir.'/missing-template.html']);

        $this->post('/install/process')
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNotInstalled();
        $this->assertSame(0, User::count());
        $this->assertSame(0, Store::count());
        $this->assertSame(0, Contact::count());
        $this->assertDatabaseMissing('settings', ['meta_key' => 'installed_at']);
    }

    public function test_installer_refuses_a_non_empty_database(): void
    {
        Schema::create('existing_customer_data', function ($table) {
            $table->id();
        });

        $service = app(InstallerService::class);

        try {
            $service->runInstallation([
                'store' => [
                    'name' => 'Test Store',
                    'address' => 'Address',
                    'contact_number' => '0112345678',
                    'sale_prefix' => 'TS',
                ],
                'currency' => [
                    'currency_symbol' => 'Rs.',
                    'currency_code' => 'LKR',
                    'symbol_position' => 'before',
                    'decimal_separator' => '.',
                    'thousands_separator' => ',',
                    'decimal_places' => '2',
                    'negative_format' => 'minus',
                    'show_currency_code' => 'no',
                ],
                'admin' => [
                    'name' => 'Owner',
                    'username' => 'owner',
                    'email' => 'owner@example.com',
                    'password_hash' => Hash::make('Str0ng!Pass'),
                ],
            ]);
            $this->fail('Installation should have refused the non-empty database.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('not empty', $e->getMessage());
        }

        $this->assertTrue(Schema::hasTable('existing_customer_data'));
        $this->assertNotInstalled();
    }

    public function test_routes_are_gated_before_and_after_installation(): void
    {
        config(['installer.gate_in_tests' => true]);

        // Before install: app routes redirect to the wizard without DB errors.
        $this->get('/')->assertRedirect(route('installer.welcome'));
        $this->get('/login')->assertRedirect(route('installer.welcome'));
        $this->getJson('/dashboard')->assertStatus(503)->assertJson(['install_url' => route('installer.welcome')]);
        $this->get('/install')->assertOk();
        $this->get('/install/complete')->assertRedirect(route('installer.welcome'));

        // After marking installed, the wizard is locked and login works.
        app(InstallerState::class)->markInstalled();

        $this->get('/install')->assertRedirect(route('login'));
        $this->get('/install/settings')->assertRedirect(route('login'));
        $this->postJson('/install/database/test', $this->credentials())->assertStatus(403);
        $this->get('/')->assertRedirect('/login');

        $envBefore = File::get($this->envPath);
        $this->post('/install/database/save', $this->credentials())->assertRedirect(route('login'));
        $this->post('/install/settings/save', $this->appSettings())->assertRedirect(route('login'));
        $this->assertSame($envBefore, File::get($this->envPath));
    }

    public function test_reset_command_clears_file_and_database_markers(): void
    {
        $this->completeWizard();
        $this->assertInstalled();

        $this->artisan('install:reset', ['--force' => true])->assertSuccessful();

        $this->assertFalse(File::exists(config('installer.marker_path')));
        $this->assertDatabaseMissing('settings', ['meta_key' => 'installed_at']);
        $this->assertFalse(app(InstallerState::class)->isInstalled());

        // Reset-env replaces .env with .env.example and generates a fresh key.
        $this->artisan('install:reset', ['--force' => true, '--reset-env' => true])->assertSuccessful();
        $env = $this->parsedEnv();
        $this->assertSame('laravelreact', $env['DB_DATABASE']);
        $this->assertNotEmpty($env['APP_KEY']);
        $this->assertStringStartsWith('base64:', $env['APP_KEY']);
    }

    public function test_installer_bootstrap_generates_missing_app_key_for_first_request(): void
    {
        File::put($this->envPath, "APP_NAME=InfoShop\nAPP_KEY=\nAPP_ENV=local\nAPP_DEBUG=true\n");
        config(['app.key' => '']);

        $this->get('/install')->assertOk();

        $env = $this->parsedEnv();
        $this->assertNotEmpty($env['APP_KEY']);
        $this->assertStringStartsWith('base64:', $env['APP_KEY']);
        $this->assertSame($env['APP_KEY'], config('app.key'));
    }

    public function test_installer_uses_a_stable_session_cookie_name_when_app_name_changes(): void
    {
        $this->get('/install')->assertOk();

        $this->assertSame('infoshop_installer_session', config('session.cookie'));

        // Changing APP_NAME on the settings step must not rename the cookie
        // that carries the wizard state, otherwise the store step loses it.
        app(InstallerService::class)->writeAppEnv($this->appSettings(['app_name' => 'Renamed Shop']));

        $this->get('/install/database')->assertOk();
        $this->assertSame('infoshop_installer_session', config('session.cookie'));
    }
}
