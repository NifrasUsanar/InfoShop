<?php

namespace App\Http\Controllers;

use App\Services\InstallerService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class InstallerController extends Controller
{
    protected $installer;

    public function __construct(InstallerService $installer)
    {
        $this->installer = $installer;
    }

    /**
     * Show welcome page
     */
    public function welcome()
    {
        return view('installer.welcome');
    }

    /**
     * Show requirements page
     */
    public function requirements()
    {
        try {
            $requirements = $this->installer->checkRequirements();

            return view('installer.requirements', compact('requirements'));
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to check requirements: '.$e->getMessage());
        }
    }

    /**
     * Show database configuration page
     */
    public function database()
    {
        $database = $this->wizard()['database'] ?? [];

        // Never echo a stored password back into the HTML.
        unset($database['password']);

        return view('installer.database', compact('database'));
    }

    /**
     * Save DB credentials to .env (called when user clicks Next on step 3)
     */
    public function saveDatabase(Request $request)
    {
        $validator = $this->databaseValidator($request);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except('password'));
        }

        try {
            $requirements = $this->installer->checkRequirements();
            if (! $this->installer->requirementsAreMet($requirements)) {
                return back()
                    ->with('db_error', 'Server requirements are not met. Please fix them before continuing.')
                    ->withInput($request->except('password'));
            }
        } catch (\Throwable $e) {
            return back()
                ->with('db_error', 'Failed to check server requirements: '.$e->getMessage())
                ->withInput($request->except('password'));
        }

        $credentials = [
            'host'     => $request->input('host'),
            'port'     => (string) $request->input('port', '3306'),
            'database' => $request->input('database'),
            'username' => $request->input('username'),
            'password' => (string) $request->input('password', ''),
        ];

        $existingPassword = $this->wizard()['database']['password'] ?? null;
        if ($credentials['password'] === '' && $existingPassword !== null) {
            $credentials['password'] = $existingPassword;
        }

        // Verify connection is actually working before saving
        $test = $this->installer->testDatabaseConnection($credentials);
        if (! $test['success']) {
            return back()
                ->with('db_error', $test['message'])
                ->withInput($request->except('password'));
        }

        try {
            $this->installer->writeDatabaseEnv([
                'db_host'     => $credentials['host'],
                'db_port'     => $credentials['port'],
                'db_database' => $credentials['database'],
                'db_username' => $credentials['username'],
                'db_password' => $credentials['password'],
            ]);
        } catch (\Throwable $e) {
            return back()
                ->with('db_error', 'Failed to save database config: '.$e->getMessage())
                ->withInput($request->except('password'));
        }

        $wizard = $this->wizard();
        $wizard['database'] = $credentials;
        $wizard['database_completed'] = true;
        $this->putWizard($wizard);

        return redirect()->route('installer.settings');
    }

    /**
     * Test database connection (AJAX)
     */
    public function testDatabase(Request $request)
    {
        try {
            $validator = $this->databaseValidator($request);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $existingPassword = $this->wizard()['database']['password'] ?? null;
            $password = (string) $request->input('password', '');
            if ($password === '' && $existingPassword !== null) {
                $password = $existingPassword;
            }

            $result = $this->installer->testDatabaseConnection([
                'host'     => $request->input('host'),
                'port'     => (string) $request->input('port', '3306'),
                'database' => $request->input('database'),
                'username' => $request->input('username'),
                'password' => $password,
            ]);

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Database test failed: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show application settings page
     */
    public function settings()
    {
        if ($redirect = $this->guardStep('database_completed', 'installer.database')) {
            return $redirect;
        }

        $timezones = DateTimeZone::listIdentifiers();
        $app = $this->wizard()['app'] ?? [];

        return view('installer.settings', compact('timezones', 'app'));
    }

    /**
     * Save app settings to .env (called when user clicks Next on step 4)
     */
    public function saveSettings(Request $request)
    {
        if ($redirect = $this->guardStep('database_completed', 'installer.database')) {
            return $redirect;
        }

        $validator = Validator::make($request->all(), [
            'app_name'     => ['required', 'string', 'max:255'],
            'app_url'      => ['required', 'url:http,https', 'max:255'],
            'app_env'      => ['required', Rule::in(['production', 'local'])],
            'app_timezone' => ['required', 'string', 'timezone'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $data = [
            'app_name'     => $request->input('app_name'),
            'app_url'      => $request->input('app_url'),
            'app_env'      => $request->input('app_env'),
            'app_timezone' => $request->input('app_timezone'),
        ];

        try {
            $this->installer->writeAppEnv($data);
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to save app settings: '.$e->getMessage())->withInput();
        }

        $wizard = $this->wizard();
        $wizard['app'] = $data;
        $wizard['app_completed'] = true;
        $this->putWizard($wizard);

        return redirect()->route('installer.store');
    }

    /**
     * Show store and currency configuration page
     */
    public function store()
    {
        if ($redirect = $this->guardStep('app_completed', 'installer.settings')) {
            return $redirect;
        }

        $defaultCurrency = config('installer.default_currency');
        $store = $this->wizard()['store'] ?? [];

        return view('installer.store', compact('defaultCurrency', 'store'));
    }

    /**
     * Save store and currency values into the wizard session.
     */
    public function saveStore(Request $request)
    {
        if ($redirect = $this->guardStep('app_completed', 'installer.settings')) {
            return $redirect;
        }

        $validator = Validator::make($request->all(), $this->storeRules());

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $wizard = $this->wizard();
        $wizard['store'] = $validator->validated();
        $wizard['store_completed'] = true;
        $this->putWizard($wizard);

        return redirect()->route('installer.admin');
    }

    /**
     * Show admin account creation page
     */
    public function admin()
    {
        if ($redirect = $this->guardStep('store_completed', 'installer.store')) {
            return $redirect;
        }

        $admin = $this->wizard()['admin'] ?? [];
        unset($admin['password_hash']);

        return view('installer.admin', compact('admin'));
    }

    /**
     * Validate the admin account and keep only its hash in the session.
     */
    public function saveAdmin(Request $request)
    {
        if ($redirect = $this->guardStep('store_completed', 'installer.store')) {
            return $redirect;
        }

        $validator = Validator::make($request->all(), [
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_username' => ['required', 'string', 'max:255', 'alpha_dash'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except(['admin_password', 'admin_password_confirmation']));
        }

        $wizard = $this->wizard();
        $wizard['admin'] = [
            'name' => $request->input('admin_name'),
            'username' => $request->input('admin_username'),
            'email' => $request->input('admin_email'),
            'password_hash' => Hash::make($request->input('admin_password')),
        ];
        $wizard['admin_completed'] = true;
        $this->putWizard($wizard);

        return redirect()->route('installer.install');
    }

    /**
     * Show installation page
     */
    public function install()
    {
        if ($redirect = $this->guardStep('admin_completed', 'installer.admin')) {
            return $redirect;
        }

        $wizard = $this->wizard();

        return view('installer.install', [
            'store' => $wizard['store'] ?? [],
            'admin' => $wizard['admin'] ?? [],
            'app' => $wizard['app'] ?? [],
        ]);
    }

    /**
     * Process installation
     */
    public function processInstallation(Request $request)
    {
        if ($this->installer->isInstalled()) {
            return redirect('/login')->with('error', 'Application is already installed.');
        }

        $wizard = $this->wizard();

        foreach ([
            'database_completed' => 'installer.database',
            'app_completed' => 'installer.settings',
            'store_completed' => 'installer.store',
            'admin_completed' => 'installer.admin',
        ] as $flag => $route) {
            if (empty($wizard[$flag])) {
                return redirect()->route($route)->with('error', 'Please complete the earlier installation steps first.');
            }
        }

        $store = $wizard['store'] ?? [];
        $admin = $wizard['admin'] ?? [];

        try {
            $result = $this->installer->runInstallation([
                'store' => [
                    'name' => $store['store_name'],
                    'address' => $store['store_address'],
                    'contact_number' => $store['store_contact'],
                    'sale_prefix' => $store['sale_prefix'],
                ],
                'currency' => [
                    'currency_symbol' => $store['currency_symbol'],
                    'currency_code' => $store['currency_code'],
                    'symbol_position' => $store['symbol_position'],
                    'decimal_separator' => $store['decimal_separator'],
                    'thousands_separator' => $store['thousands_separator'],
                    'decimal_places' => $store['decimal_places'],
                    'negative_format' => $store['negative_format'],
                    'show_currency_code' => $store['show_currency_code'],
                ],
                'admin' => [
                    'name' => $admin['name'],
                    'username' => $admin['username'],
                    'email' => $admin['email'],
                    'password_hash' => $admin['password_hash'],
                ],
            ]);

            logger()->info('Installation completed successfully', [
                'admin_email' => $result['admin_email'] ?? null,
            ]);

            session()->forget('installer');
            session(['installer_completed_email' => $result['admin_email'] ?? null]);

            return redirect()
                ->route('installer.complete')
                ->with('success', 'Installation completed successfully!');
        } catch (\Throwable $e) {
            logger()->error('Installation: Failed during installation process', [
                'error' => $e->getMessage(),
            ]);

            return back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Show completion page
     */
    public function complete()
    {
        try {
            if (! $this->installer->isInstalled()) {
                return redirect()->route('installer.welcome');
            }

            return view('installer.complete');
        } catch (\Throwable $e) {
            return back()->with('error', 'Installation verification failed: '.$e->getMessage());
        }
    }

    private function databaseValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'host' => ['required', 'string', 'max:255', 'not_regex:/[;\r\n\0]/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function storeRules(): array
    {
        return [
            'store_name' => ['required', 'string', 'max:255'],
            'store_address' => ['required', 'string', 'max:2000'],
            'store_contact' => ['required', 'string', 'max:20'],
            'sale_prefix' => ['required', 'string', 'max:10'],

            'currency_symbol' => ['required', 'string', 'max:10'],
            'currency_code' => ['required', 'string', 'max:10'],
            'symbol_position' => ['required', Rule::in(['before', 'after'])],
            'decimal_separator' => ['required', Rule::in(['.', ','])],
            'thousands_separator' => ['required', Rule::in([',', '.', ' '])],
            'decimal_places' => ['required', Rule::in(['0', '2', '3'])],
            'negative_format' => ['required', Rule::in(['minus', 'parentheses'])],
            'show_currency_code' => ['required', Rule::in(['yes', 'no'])],
        ];
    }

    private function wizard(): array
    {
        $wizard = session('installer', []);

        return is_array($wizard) ? $wizard : [];
    }

    private function putWizard(array $wizard): void
    {
        session(['installer' => $wizard]);
    }

    private function guardStep(string $flag, string $route): ?RedirectResponse
    {
        if (! empty($this->wizard()[$flag])) {
            return null;
        }

        return redirect()->route($route)->with('error', 'Please complete the earlier installation steps first.');
    }
}
