<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\Installer\EnvFileWriter;
use App\Services\Installer\InstallerState;
use App\Support\CorePermissions;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class InstallerService
{
    /**
     * Check server requirements
     */
    public function checkRequirements(): array
    {
        $requirements = config('installer.requirements');
        $results = [];

        // Check PHP version
        $currentPhpVersion = PHP_VERSION;
        $requiredPhpVersion = $requirements['php_version'];
        $results['php'] = [
            'name' => 'PHP Version',
            'required' => '>= '.$requiredPhpVersion,
            'current' => $currentPhpVersion,
            'status' => version_compare($currentPhpVersion, $requiredPhpVersion, '>='),
        ];

        // Check PHP extensions
        foreach ($requirements['extensions'] as $extension) {
            $results['extensions'][$extension] = [
                'name' => $extension,
                'status' => extension_loaded($extension),
            ];
        }

        // Check MySQL version (best-effort — may not be connectable before DB setup)
        $requiredMysqlVersion = $requirements['mysql_version'] ?? '8.0';
        $mysqlVersion = null;
        if (extension_loaded('pdo_mysql')) {
            try {
                $pdo = new \PDO('mysql:host=127.0.0.1', '', '', [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT,
                    \PDO::ATTR_TIMEOUT => 2,
                ]);
                $mysqlVersion = $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
            } catch (\Throwable $e) {
                $mysqlVersion = null;
            }
        }
        $results['mysql'] = [
            'name' => 'MySQL Version',
            'required' => '>= '.$requiredMysqlVersion,
            'current' => $mysqlVersion ?? 'Not connected yet — verified during DB setup',
            'status' => $mysqlVersion
                ? version_compare(preg_replace('/[^0-9.].*/', '', $mysqlVersion), $requiredMysqlVersion, '>=')
                : null,
        ];

        // Check folder permissions
        $permissions = config('installer.permissions');
        foreach ($permissions as $folder => $permission) {
            $path = base_path($folder);
            $results['permissions'][$folder] = [
                'name' => $folder,
                'required' => $permission,
                'status' => is_writable($path),
            ];
        }

        return $results;
    }

    public function requirementsAreMet(array $requirements): bool
    {
        $mysqlOk = ($requirements['mysql']['status'] ?? null) !== false;

        return (bool) ($requirements['php']['status'] ?? false)
            && $mysqlOk
            && collect($requirements['extensions'] ?? [])->every(fn ($ext) => (bool) $ext['status'])
            && collect($requirements['permissions'] ?? [])->every(fn ($perm) => (bool) $perm['status']);
    }

    /**
     * Test database connection
     */
    public function testDatabaseConnection(array $credentials): array
    {
        try {
            $host     = $credentials['host']     ?? 'localhost';
            $port     = $credentials['port']     ?? '3306';
            $database = $credentials['database'];
            $username = $credentials['username'];
            $password = $credentials['password'] ?? '';

            if (! is_numeric($port) || (int) $port < 1 || (int) $port > 65535) {
                return [
                    'success' => false,
                    'message' => 'Port must be a number between 1 and 65535.',
                ];
            }

            if (preg_match('/[;\r\n\0]/', (string) $host)) {
                return [
                    'success' => false,
                    'message' => 'Invalid database host.',
                ];
            }

            $port = (int) $port;
            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
            $pdo = new \PDO($dsn, $username, $password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 5,
            ]);

            // Verify MySQL version
            $mysqlVersion     = $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
            $requiredVersion  = config('installer.requirements.mysql_version', '8.0');
            $cleanVersion     = preg_replace('/[^0-9.].*/', '', $mysqlVersion);
            if (! version_compare($cleanVersion, $requiredVersion, '>=')) {
                return [
                    'success' => false,
                    'message' => "MySQL {$requiredVersion}+ required. Your version: {$mysqlVersion}",
                ];
            }

            // Check InnoDB is available
            $stmt   = $pdo->query('SHOW ENGINES');
            $engines = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $innodb = collect($engines)->contains(function ($e) {
                $engine = strtolower((string) ($e['Engine'] ?? $e['ENGINE'] ?? ''));
                $support = strtolower((string) ($e['Support'] ?? $e['SUPPORT'] ?? ''));

                return $engine === 'innodb' && in_array($support, ['yes', 'default'], true);
            });

            if (! $innodb) {
                return [
                    'success' => false,
                    'message' => 'InnoDB storage engine is not available. InnoDB is required.',
                ];
            }

            return [
                'success' => true,
                'message' => "Connected! MySQL {$mysqlVersion} with InnoDB.",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Connection failed: '.$this->safeDatabaseError($e->getMessage()),
            ];
        }
    }

    private function safeDatabaseError(string $message): string
    {
        // Never echo passwords back through an error message.
        return trim($message);
    }

    /**
     * Step 3 — Write DB credentials to .env and reload the running process.
     * Called when user submits the Database step.
     */
    public function writeDatabaseEnv(array $data): void
    {
        $writer = $this->envWriter();
        $writer->setMany([
            'DB_CONNECTION' => 'mysql',
            'DB_HOST'       => $data['db_host'],
            'DB_PORT'       => (string) ($data['db_port'] ?? '3306'),
            'DB_DATABASE'   => $data['db_database'],
            'DB_USERNAME'   => $data['db_username'],
            'DB_PASSWORD'   => $data['db_password'] ?? '',
            'DB_ENGINE'     => 'InnoDB',
            'DB_FOREIGN_KEYS' => 'true',
        ]);

        // Clear cached config file immediately after writing .env
        $configCachePath = base_path('bootstrap/cache/config.php');
        if (File::exists($configCachePath)) {
            File::delete($configCachePath);
        }

        // Update in-memory config + OS env so the current process uses the new DB
        config([
            'database.default'                          => 'mysql',
            'database.connections.mysql.host'           => $data['db_host'],
            'database.connections.mysql.port'           => (int) ($data['db_port'] ?? 3306),
            'database.connections.mysql.database'       => $data['db_database'],
            'database.connections.mysql.username'       => $data['db_username'],
            'database.connections.mysql.password'       => $data['db_password'] ?? '',
            'database.connections.mysql.charset'        => 'utf8mb4',
            'database.connections.mysql.collation'      => 'utf8mb4_unicode_ci',
            'database.connections.mysql.prefix'         => '',
            'database.connections.mysql.prefix_indexes' => true,
            'database.connections.mysql.strict'         => true,
            'database.connections.mysql.engine'         => 'InnoDB',
        ]);

        DB::purge('mysql');
        DB::setDefaultConnection('mysql');

        foreach ([
            'DB_CONNECTION' => 'mysql',
            'DB_HOST'       => $data['db_host'],
            'DB_PORT'       => (string) ($data['db_port'] ?? '3306'),
            'DB_DATABASE'   => $data['db_database'],
            'DB_USERNAME'   => $data['db_username'],
            'DB_PASSWORD'   => $data['db_password'] ?? '',
        ] as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
    }

    /**
     * Step 4 — Write app settings (name, URL, timezone, environment) to .env.
     */
    public function writeAppEnv(array $data): void
    {
        $appEnv = ($data['app_env'] ?? 'production') === 'local' ? 'local' : 'production';
        $appDebug = $appEnv === 'local' ? 'true' : 'false';

        $secureCookies = str_starts_with(strtolower((string) ($data['app_url'] ?? '')), 'https://');

        $writer = $this->envWriter();
        $writer->setMany([
            'APP_NAME'     => $data['app_name'] ?? 'InfoShop',
            'APP_URL'      => $data['app_url'] ?? 'http://localhost',
            'APP_TIMEZONE' => $data['app_timezone'] ?? 'UTC',
            'APP_ENV'      => $appEnv,
            'APP_DEBUG'    => $appDebug,
            // The example env defaults to Secure cookies for HTTPS; on a
            // plain-HTTP local install that would make login impossible.
            'SESSION_SECURE_COOKIE' => $secureCookies ? 'true' : 'false',
            'SESSION_SAME_SITE'     => 'lax',
        ]);

        // Clear cached config file immediately after writing .env
        $configCachePath = base_path('bootstrap/cache/config.php');
        if (File::exists($configCachePath)) {
            File::delete($configCachePath);
        }

        config([
            'app.name'     => $data['app_name'],
            'app.url'      => $data['app_url'],
            'app.timezone' => $data['app_timezone'],
            'app.env'      => $appEnv,
            'app.debug'    => $appDebug === 'true',
        ]);
    }

    /**
     * Non-critical post-install tasks: storage link and cache clears.
     */
    private function finalizeInstallation(): void
    {
        if (config('installer.create_storage_link', true)) {
            try {
                Artisan::call('storage:link', ['--no-interaction' => true]);
            } catch (\Throwable $e) {
                logger()->warning('Failed to create storage link: '.$e->getMessage());
            }
        }

        foreach (['cache:clear', 'config:clear', 'route:clear', 'view:clear'] as $command) {
            try {
                Artisan::call($command, ['--no-interaction' => true]);
            } catch (\Throwable $e) {
                logger()->warning("Failed to run {$command}: ".$e->getMessage());
            }
        }
    }

    /**
     * Run installation process
     */
    public function runInstallation(array $data): array
    {
        set_time_limit(300);

        try {
            // Core data is always owned by this installation (a master), even
            // if a stale POS_MODE=client was present in the environment.
            config(['pos.mode' => 'master']);

            $this->ensureDatabaseIsEmpty();

            // Run migrations without fresh/drop: a non-empty database was
            // already refused above, so nothing can be lost here.
            $exitCode = Artisan::call('migrate', [
                '--force' => true,
                '--no-interaction' => true,
            ]);
            if ($exitCode !== 0) {
                throw new Exception('Database migration failed: '.trim(Artisan::output()));
            }

            $inTransaction = false;

            try {
                DB::beginTransaction();
                $inTransaction = true;

                $this->seedRolesAndPermissions();
                $this->createGuestContact();
                $store = $this->createStore($data['store']);
                $admin = $this->createAdminUser($data['admin'], $store->id);
                $this->seedDefaultSettings($data['store']['name'], $data['currency']);

                DB::commit();
                $inTransaction = false;
            } catch (\Throwable $e) {
                if ($inTransaction || DB::transactionLevel() > 0) {
                    DB::rollBack();
                }

                throw $e;
            }

            // Both markers are written only after the data is committed.
            try {
                $this->installerState()->markInstalled();
            } catch (\Throwable $e) {
                logger()->warning('Failed to write installer lock file: '.$e->getMessage());
            }

            $this->finalizeInstallation();

            return [
                'success' => true,
                'message' => 'Installation completed successfully!',
                'admin_email' => $admin->email,
            ];
        } catch (\Throwable $e) {
            throw new Exception('Installation failed: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Refuse to install into a database that already holds tables. This
     * replaces the old migrate:fresh behaviour, which silently wiped data
     * when the wrong database name was entered.
     */
    public function ensureDatabaseIsEmpty(): void
    {
        $tables = $this->existingTables();

        if ($tables !== []) {
            $preview = implode(', ', array_slice($tables, 0, 5));
            if (count($tables) > 5) {
                $preview .= ', …';
            }

            throw new Exception(
                'The selected database is not empty (found tables: '.$preview.'). '.
                'Use an empty database for a fresh installation; existing data was not modified.'
            );
        }
    }

    /**
     * @return array<int, string>
     */
    private function existingTables(): array
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return array_map(
                fn ($row) => $row->name,
                DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")
            );
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            return array_map(function ($row) {
                $values = array_values((array) $row);

                return (string) $values[0];
            }, DB::select('SHOW TABLES'));
        }

        if ($driver === 'pgsql') {
            return array_map(
                fn ($row) => $row->tablename,
                DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")
            );
        }

        return [];
    }

    /**
     * Seed roles and permissions
     */
    private function seedRolesAndPermissions(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = CorePermissions::permissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $superAdminRole = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $adminRole      = Role::firstOrCreate(['name' => 'admin',       'guard_name' => 'web']);
        $userRole       = Role::firstOrCreate(['name' => 'user',        'guard_name' => 'web']);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $superAdminRole->syncPermissions(Permission::all());
        $adminRole->syncPermissions(CorePermissions::adminPermissions());
        $userRole->syncPermissions(CorePermissions::userPermissions());

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Create guest contact
     */
    private function createGuestContact(): void
    {
        Contact::create([
            'id' => 1,
            'name' => 'Guest',
            'email' => null,
            'phone' => null,
            'address' => null,
            'balance' => 0.00,
            'loyalty_points' => null,
            'type' => 'customer',
        ]);
    }

    /**
     * Create store
     */
    private function createStore(array $data): Store
    {
        return Store::create([
            'name' => $data['name'],
            'address' => $data['address'],
            'contact_number' => $data['contact_number'],
            'sale_prefix' => $data['sale_prefix'],
            'current_sale_number' => 0,
        ]);
    }

    /**
     * Create admin user
     */
    private function createAdminUser(array $data, int $storeId): User
    {
        $password = $data['password_hash'] ?? null;

        if ($password === null) {
            $password = Hash::make($data['password']);
        }

        $user = User::create([
            'name' => $data['name'],
            'user_name' => $data['username'],
            'user_role' => 'super-admin',
            'email' => $data['email'],
            'store_id' => $storeId,
            'password' => $password,
            'is_active' => true,
        ]);

        $user->assignRole('super-admin');

        return $user;
    }

    /**
     * Seed default settings
     */
    private function seedDefaultSettings(string $shopName, array $currency): void
    {
        $defaults = config('installer.default_settings');

        $currencySettings = [
            'currency_symbol' => $currency['currency_symbol'],
            'currency_code' => $currency['currency_code'],
            'symbol_position' => $currency['symbol_position'],
            'decimal_separator' => $currency['decimal_separator'],
            'thousands_separator' => $currency['thousands_separator'],
            'decimal_places' => $currency['decimal_places'],
            'negative_format' => $currency['negative_format'],
            'show_currency_code' => $currency['show_currency_code'],
        ];

        $settings = [
            ['meta_key' => 'shop_name', 'meta_value' => $shopName],
            ['meta_key' => 'shop_logo', 'meta_value' => $defaults['shop_logo']],
            ['meta_key' => 'sale_receipt_note', 'meta_value' => $defaults['sale_receipt_note']],
            ['meta_key' => 'sale_print_padding_right', 'meta_value' => $defaults['sale_print_padding_right']],
            ['meta_key' => 'sale_print_padding_left', 'meta_value' => $defaults['sale_print_padding_left']],
            ['meta_key' => 'sale_print_font', 'meta_value' => $defaults['sale_print_font']],
            ['meta_key' => 'auto_open_print_dialog', 'meta_value' => $defaults['auto_open_print_dialog'] ?? '0'],
            ['meta_key' => 'show_barcode_store', 'meta_value' => $defaults['show_barcode_store']],
            ['meta_key' => 'show_barcode_product_price', 'meta_value' => $defaults['show_barcode_product_price']],
            ['meta_key' => 'show_barcode_product_name', 'meta_value' => $defaults['show_barcode_product_name']],
            ['meta_key' => 'product_code_increment', 'meta_value' => $defaults['product_code_increment']],
            ['meta_key' => 'modules', 'meta_value' => $defaults['modules']],
            ['meta_key' => 'misc_settings', 'meta_value' => json_encode($defaults['misc_settings'])],
            ['meta_key' => 'barcode_settings', 'meta_value' => json_encode($defaults['barcode_settings'])],
            ['meta_key' => 'currency_settings', 'meta_value' => json_encode($currencySettings)],
            ['meta_key' => 'installed_at', 'meta_value' => now()->toDateTimeString()],
        ];

        // Get barcode template from view
        $barcodeTemplatePath = config(
            'installer.barcode_template_path',
            resource_path('views/templates/barcode-template-simple.html')
        );
        if (! File::exists($barcodeTemplatePath)) {
            throw new Exception('Barcode template not found: '.$barcodeTemplatePath);
        }
        $settings[] = ['meta_key' => 'barcode_template', 'meta_value' => File::get($barcodeTemplatePath)];

        Setting::insert($settings);
    }

    /**
     * Check if application is already installed
     */
    public function isInstalled(): bool
    {
        return $this->installerState()->isInstalled();
    }

    private function envWriter(): EnvFileWriter
    {
        return app(EnvFileWriter::class);
    }

    private function installerState(): InstallerState
    {
        return app(InstallerState::class);
    }
}
