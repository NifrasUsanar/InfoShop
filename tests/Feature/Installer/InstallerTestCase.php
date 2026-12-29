<?php

namespace Tests\Feature\Installer;

use App\Models\User;
use App\Services\Installer\InstallerState;
use App\Services\InstallerService;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

abstract class InstallerTestCase extends TestCase
{
    protected string $tmpDir;

    protected string $envPath;

    /** @var array<string, array{env: mixed, server: mixed, putenv: string|false}> */
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        foreach ($this->environmentKeys() as $key) {
            $this->originalEnvironment[$key] = [
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
                'putenv' => getenv($key),
            ];
        }

        $this->tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'infoshop-installer-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->tmpDir, 0755, true);

        $this->envPath = $this->tmpDir.DIRECTORY_SEPARATOR.'.env';
        File::copy(base_path('.env.example'), $this->tmpDir.DIRECTORY_SEPARATOR.'.env.example');

        $env = File::get(base_path('.env.example'));
        $env = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=base64:'.base64_encode(random_bytes(32)), $env);
        File::put($this->envPath, $env);

        config([
            'installer.env_path' => $this->envPath,
            'installer.env_example_path' => $this->tmpDir.DIRECTORY_SEPARATOR.'.env.example',
            'installer.marker_path' => $this->tmpDir.DIRECTORY_SEPARATOR.'installed',
            'installer.create_storage_link' => false,
            'installer.gate_in_tests' => false,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnvironment as $key => $original) {
            if ($original['env'] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $original['env'];
            }

            if ($original['server'] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $original['server'];
            }

            if ($original['putenv'] === false) {
                putenv($key);
            } else {
                putenv($key.'='.$original['putenv']);
            }
        }

        if (isset($this->tmpDir) && File::isDirectory($this->tmpDir)) {
            File::deleteDirectory($this->tmpDir);
        }

        parent::tearDown();
    }

    private function environmentKeys(): array
    {
        return [
            'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD',
            'DB_ENGINE', 'DB_FOREIGN_KEYS', 'APP_NAME', 'APP_URL', 'APP_TIMEZONE', 'APP_ENV',
            'APP_DEBUG', 'APP_KEY', 'SESSION_SECURE_COOKIE', 'SESSION_SAME_SITE',
        ];
    }

    protected function bindFakeDatabaseTester(): void
    {
        $this->app->instance(InstallerService::class, new class extends InstallerService
        {
            public function testDatabaseConnection(array $credentials): array
            {
                if (($credentials['host'] ?? '') === 'unreachable.test') {
                    return ['success' => false, 'message' => 'Connection failed: test host unreachable'];
                }

                return ['success' => true, 'message' => 'Connected! MySQL 8.0.36 with InnoDB.'];
            }
        });
    }

    protected function credentials(array $overrides = []): array
    {
        return array_merge([
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'infoshop_test',
            'username' => 'shop_user',
            'password' => 'p"a$s\\s #1',
        ], $overrides);
    }

    protected function appSettings(array $overrides = []): array
    {
        return array_merge([
            'app_name' => 'My Shop "Quoted" $1 \\ Path',
            'app_url' => 'http://localhost:8000',
            'app_env' => 'production',
            'app_timezone' => 'Asia/Colombo',
        ], $overrides);
    }

    protected function storeSettings(array $overrides = []): array
    {
        return array_merge([
            'store_name' => 'Test Store',
            'store_address' => '42 Galle Road, Colombo',
            'store_contact' => '0112345678',
            'sale_prefix' => 'TS',
            'currency_symbol' => 'Rs.',
            'currency_code' => 'LKR',
            'symbol_position' => 'before',
            'decimal_separator' => '.',
            'thousands_separator' => ',',
            'decimal_places' => '2',
            'negative_format' => 'minus',
            'show_currency_code' => 'no',
        ], $overrides);
    }

    protected function adminSettings(array $overrides = []): array
    {
        return array_merge([
            'admin_name' => 'Shop Owner',
            'admin_username' => 'owner',
            'admin_email' => 'owner@example.com',
            'admin_password' => 'Str0ng!Pass',
            'admin_password_confirmation' => 'Str0ng!Pass',
        ], $overrides);
    }

    protected function parsedEnv(): array
    {
        return Dotenv::parse(File::get($this->envPath));
    }

    protected function useSqliteAfterDatabaseStep(): void
    {
        config(['database.default' => 'sqlite']);
        DB::setDefaultConnection('sqlite');
    }

    /**
     * Walk the whole wizard through the HTTP routes.
     */
    protected function completeWizard(): void
    {
        $this->bindFakeDatabaseTester();

        $this->get('/install')->assertOk();
        $this->get('/install/requirements')->assertOk();

        $this->post('/install/database/test', $this->credentials())
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->post('/install/database/save', $this->credentials())
            ->assertRedirect(route('installer.settings'));

        // The production installer switches the live process to MySQL; tests
        // keep using their in-memory SQLite database for seeding.
        $this->useSqliteAfterDatabaseStep();

        $this->post('/install/settings/save', $this->appSettings())
            ->assertRedirect(route('installer.store'));

        $this->post('/install/store/save', $this->storeSettings())
            ->assertRedirect(route('installer.admin'));

        $this->post('/install/admin/save', $this->adminSettings())
            ->assertRedirect(route('installer.install'));

        $this->get('/install/install')->assertOk()->assertSee('Test Store');

        $this->post('/install/process')->assertRedirect(route('installer.complete'));
    }

    protected function assertInstalled(): void
    {
        $state = app(InstallerState::class);

        $this->assertTrue($state->isInstalled());
        $this->assertTrue(File::exists(config('installer.marker_path')));
        $this->assertDatabaseHas('settings', ['meta_key' => 'installed_at']);
    }

    protected function assertNotInstalled(): void
    {
        $state = app(InstallerState::class);

        $this->assertFalse($state->isInstalled());
        $this->assertFalse(File::exists(config('installer.marker_path')));
    }

    protected function adminUser(): ?User
    {
        return User::where('email', 'owner@example.com')->first();
    }
}
