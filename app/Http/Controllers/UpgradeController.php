<?php

namespace App\Http\Controllers;

use App\Services\AppUpdaterService;
use App\Support\DatabaseBackup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;

class UpgradeController extends Controller
{
    public function showUploadForm()
    {
        $this->ensureSuperAdmin();

        return Inertia::render('Update/Update',[
            'pageLabel'=>'Update',
        ]);
    }

    public function showUploadFormV2()
    {
        $this->ensureSuperAdmin();

        return Inertia::render('Update/UpdateV2',[
            'pageLabel'=>'Update V2',
        ]);
    }

    /**
     * Show Maintenance page with tabs
     */
    public function showMaintenance()
    {
        $this->ensureAdmin();

        return Inertia::render('Maintenance/Maintenance', [
            'pageLabel' => 'Maintenance',
            'currentVersion' => config('version.version'),
        ]);
    }

    /**
     * Get database tables information (driver-agnostic: MySQL, MariaDB, SQLite)
     */
    public function getDatabaseTables()
    {
        $this->ensureAdmin();

        try {
            $schema = DB::connection()->getSchemaBuilder();
            $tables = [];

            foreach ($schema->getTables() as $table) {
                $table = (array) $table;
                $tableName = $table['name'];

                try {
                    $columns = $schema->getColumns($tableName);
                    $keys = $this->columnKeys($schema->getIndexes($tableName));

                    // Format column details (same shape the maintenance page reads)
                    $columnDetails = array_map(function ($col) use ($keys) {
                        $col = (array) $col;
                        $nullable = $col['nullable'] ?? false;

                        return [
                            'name' => $col['name'],
                            'type' => $col['type'] ?? ($col['type_name'] ?? ''),
                            'null' => $nullable === true || $nullable === 1 || $nullable === '1' || $nullable === 'YES',
                            'key' => $keys[$col['name']] ?? '',
                            'default' => $col['default'] ?? null,
                            'extra' => is_string($col['extra'] ?? null) ? $col['extra'] : '',
                        ];
                    }, $columns);

                    $tables[] = [
                        'name' => $tableName,
                        'rows' => DB::table($tableName)->count(),
                        'columns' => count($columns),
                        'columnDetails' => $columnDetails,
                        'collation' => $table['collation'] ?? 'N/A',
                        'engine' => $table['engine'] ?? 'N/A',
                    ];
                } catch (\Exception $tableError) {
                    // Skip tables that can't be accessed
                    Log::warning("Could not read table info for: {$tableName} - " . $tableError->getMessage());
                    continue;
                }
            }

            // Sort by table name
            usort($tables, function($a, $b) {
                return strcmp($a['name'], $b['name']);
            });

            return response()->json(['tables' => $tables]);
        } catch (\Exception $e) {
            Log::error('Failed to get database tables: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to load database tables. Ensure you have proper database permissions.'], 500);
        }
    }

    /**
     * Maps each indexed column to the key label the maintenance page shows
     * (PRI / UNI / MUL), the way `SHOW COLUMNS` labels MySQL columns.
     *
     * @param  array<int, mixed>  $indexes
     * @return array<string, string>
     */
    protected function columnKeys(array $indexes): array
    {
        $keys = [];
        $rank = ['' => 0, 'MUL' => 1, 'UNI' => 2, 'PRI' => 3];

        foreach ($indexes as $index) {
            $index = (array) $index;
            $columns = (array) ($index['columns'] ?? []);

            $label = ! empty($index['primary'])
                ? 'PRI'
                : (! empty($index['unique']) ? 'UNI' : 'MUL');

            foreach ($columns as $column) {
                $column = (string) $column;
                $current = $keys[$column] ?? '';

                // A column keeps the strongest label when several indexes cover it.
                if ($rank[$label] > $rank[$current]) {
                    $keys[$column] = $label;
                }
            }
        }

        return $keys;
    }

    /**
     * Get migrations status with comparison (file system vs database)
     */
    public function getMigrationStatus()
    {
        $this->ensureAdmin();

        try {
            // Get file system migrations
            $migrationsPath = database_path('migrations');
            $fileSystemMigrations = [];

            if (File::exists($migrationsPath)) {
                $files = File::files($migrationsPath);
                foreach ($files as $file) {
                    $name = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                    $fileSystemMigrations[$name] = [
                        'name' => $name,
                        'file' => $file->getFilename(),
                        'status' => 'pending'
                    ];
                }
            }

            // Check if migrations table exists
            $hasTable = DB::connection()->getSchemaBuilder()->hasTable('migrations');
            $executedMigrations = [];

            if ($hasTable) {
                $executed = DB::table('migrations')
                    ->orderBy('batch', 'desc')
                    ->orderBy('migration', 'desc')
                    ->get();

                foreach ($executed as $migration) {
                    $executedMigrations[$migration->migration] = [
                        'name' => $migration->migration,
                        'batch' => $migration->batch,
                        'status' => 'executed'
                    ];
                }
            }

            // Compare and merge
            $allMigrations = [];

            // Add executed migrations
            foreach ($executedMigrations as $name => $migrationData) {
                $allMigrations[$name] = $migrationData;
                if (isset($fileSystemMigrations[$name])) {
                    $allMigrations[$name]['inFileSystem'] = true;
                } else {
                    $allMigrations[$name]['inFileSystem'] = false; // Executed but file missing
                }
            }

            // Add pending migrations (in filesystem but not executed)
            foreach ($fileSystemMigrations as $name => $migrationData) {
                if (!isset($allMigrations[$name])) {
                    $allMigrations[$name] = [
                        'name' => $name,
                        'status' => 'pending',
                        'inFileSystem' => true
                    ];
                }
            }

            // Sort by name descending
            krsort($allMigrations);

            return response()->json([
                'migrations' => array_values($allMigrations),
                'summary' => [
                    'total' => count($allMigrations),
                    'executed' => count($executedMigrations),
                    'pending' => count($fileSystemMigrations) - count($executedMigrations),
                    'missing' => count(array_filter($allMigrations, fn($m) => !$m['inFileSystem']))
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get migration status: ' . $e->getMessage());
            return response()->json(['migrations' => [], 'summary' => []], 200);
        }
    }

    /**
     * Run pending migrations
     */
    public function runMigrations()
    {
        $this->ensureAdmin();

        try {
            Artisan::call('migrate', ['--force' => true]);
            $output = Artisan::output();

            return response()->json([
                'message' => 'Migrations executed successfully',
                'output' => $output
            ]);
        } catch (\Exception $e) {
            Log::error('Migration execution failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Migration execution failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Run database seeders
     */
    public function runSeeders()
    {
        $this->ensureAdmin();

        try {
            Artisan::call('db:seed');
            $output = Artisan::output();

            return response()->json([
                'message' => 'Seeders executed successfully',
                'output' => $output
            ]);
        } catch (\Exception $e) {
            Log::error('Seeder execution failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Seeder execution failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Backup database (works on shared hosting: no mysqldump, no exec)
     */
    public function backupDatabase()
    {
        $this->ensureAdmin();

        try {
            // Create backups directory if not exists
            $backupDir = storage_path('app/backups');
            if (!File::exists($backupDir)) {
                File::makeDirectory($backupDir, 0755, true);
            }

            // SQLite is a file: the backup is a copy of it. Restore = stop the
            // app and put the file back.
            if (DatabaseBackup::isSqlite()) {
                $backupPath = $backupDir . '/db_' . date('Y-m-d_His') . '.sqlite';
                DatabaseBackup::copySqliteTo($backupPath);

                return response()->download($backupPath)->deleteFileAfterSend(true);
            }

            // MySQL/MariaDB: the dump is written in PHP (SHOW CREATE TABLE plus
            // a streamed SELECT), so it works where mysqldump/exec() is missing.
            $backupPath = $backupDir . '/db_' . date('Y-m-d_His') . '.sql';

            DatabaseBackup::dumpSqlToFile($backupPath);

            // Verify backup file was created and is not empty
            if (!File::exists($backupPath) || File::size($backupPath) === 0) {
                throw new \Exception('Backup file was not created or is empty');
            }

            // Download and delete after send
            return response()->download($backupPath)->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            Log::error('Database backup failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Database backup failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Replacing the application files is a super administrator's job.
     *
     * Both upload handlers write new PHP over app/, routes/, config/,
     * bootstrap/, database/ and public/ (and the V2 one runs migrations), so
     * an ordinary staff account must never reach them.
     */
    private function ensureSuperAdmin(?Request $request = null): void
    {
        $user = $request?->user() ?? Auth::user();

        abort_unless(
            $user?->isSuperAdmin(),
            403,
            'Only a super administrator may upload an update.'
        );
    }

    private function ensureAdmin(): void
    {
        abort_unless(
            Auth::user()?->isAdmin(),
            403,
            'Only an administrator may access maintenance tools.'
        );
    }

    public function handleUpload(Request $request)
    {
        $this->ensureSuperAdmin($request);

        // Validate the uploaded file
        $request->validate([
            'zip_file' => 'required|file|mimes:zip',
        ]);

        // Handle the uploaded ZIP file
        $zipFile = $request->file('zip_file');
        $temporaryPath = storage_path('app/tmp_zip');
        $extractPath = $temporaryPath . '/extracted';

        // Create the temporary directories for extraction
        if (!File::exists($temporaryPath)) {
            File::makeDirectory($temporaryPath, 0755, true);
        }

        // Move the uploaded ZIP file to the temporary location
        $zipFilePath = $temporaryPath . '/uploaded.zip';
        $zipFile->move($temporaryPath, 'uploaded.zip');

        // Initialize ZIP extraction
        $zip = new ZipArchive;
        if ($zip->open($zipFilePath) === true) {
            // Extract the contents to a temporary directory
            $zip->extractTo($extractPath);
            $zip->close();

            // Define the root folders that can be replaced (without removing the folders themselves)
            $rootFolders = ['app', 'routes', 'resources', 'config','public','vendor','bootstrap','lang','database'];
            foreach ($rootFolders as $folder) {
                $source = $extractPath . '/' . $folder;
                $destination = base_path($folder);

                // If the source folder exists, extract the contents directly into the destination folder
                if (File::exists($source)) {
                    // Extract and overwrite the files automatically when extracting
                    File::copyDirectory($source, $destination);
                }
            }

            // Handle the build folder within the public directory (replace only if build exists in the ZIP)
            $existingBuildPath = public_path('build');
            $newBuildPath = $extractPath . '/build';
            
            // Check if the 'build' folder exists in the ZIP file
            if (File::exists($newBuildPath)) {
                // Delete the existing build folder before replacing it
                if (File::exists($existingBuildPath)) {
                    File::deleteDirectory($existingBuildPath);
                }

                // Now copy the new build folder contents
                File::copyDirectory($newBuildPath, $existingBuildPath);
            }

            // Clean up temporary files
            File::deleteDirectory($temporaryPath);

            // Artisan::call('cache:clear');
            // Artisan::call('config:clear');
            // Artisan::call('route:clear');
            // Artisan::call('view:clear');
            // Artisan::call('event:clear');
            // Artisan::call('optimize:clear');

            return response()->json(['success' => 'Application upgrade applied successfully.'], 200);
        }

        return response()->json(['error' => 'Failed to extract the ZIP file.'], 500);
    }

    public function checkVersion()
    {
        return response()->json(['version' => config('version.version')]);
    }

    // ==================== GITHUB / V2 UPDATE METHODS ====================

    /**
     * Checks GitHub Releases for a newer app version.
     */
    public function checkUpdate(Request $request, AppUpdaterService $updater)
    {
        $this->ensureSuperAdmin($request);

        try {
            return response()->json($updater->check($request->boolean('force')));
        } catch (\Throwable $e) {
            Log::warning('Update check failed: ' . $e->getMessage());

            return response()->json(['error' => $e->getMessage()], 502);
        }
    }

    /**
     * Downloads and installs the latest GitHub release app-core package.
     */
    public function installUpdate(Request $request, AppUpdaterService $updater)
    {
        $this->ensureSuperAdmin($request);

        try {
            $result = $updater->installLatest(true);
            $message = 'Application updated successfully to version ' . $result['version'] . '.';

            return response()->json([
                'success' => $message,
                'version' => $result['version'],
                'migrations_output' => $result['migrations_output'] ?? '',
                'backup' => $result['backup'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('GitHub update install failed: ' . $e->getMessage());

            return response()->json([
                'error' => $e->getMessage(),
                'backup' => $updater->lastBackupPath(),
            ], 500);
        }
    }

    /**
     * Handles a manually uploaded update ZIP through the same shared updater.
     */
    public function handleUploadV2(Request $request, AppUpdaterService $updater)
    {
        $this->ensureSuperAdmin($request);

        $request->validate([
            'zip_file' => 'required|file|mimes:zip|max:51200', // 50MB max
        ]);

        $temporaryPath = storage_path('app/tmp_upgrade_v2');
        if (! File::exists($temporaryPath)) {
            File::makeDirectory($temporaryPath, 0755, true);
        }

        $zipFilePath = $temporaryPath . '/uploaded-' . bin2hex(random_bytes(4)) . '.zip';
        $request->file('zip_file')->move($temporaryPath, basename($zipFilePath));

        try {
            $result = $updater->installPackage($zipFilePath, [
                'source' => 'manual',
            ]);

            return response()->json([
                'success' => 'Application upgraded successfully.',
                'version' => $result['version'],
                'migrations_output' => $result['migrations_output'] ?? '',
                'backup' => $result['backup'] ?? null,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('Manual update failed: ' . $e->getMessage());

            return response()->json([
                'error' => $e->getMessage(),
                'backup' => $updater->lastBackupPath(),
            ], 500);
        } finally {
            if (File::exists($zipFilePath)) {
                File::delete($zipFilePath);
            }
        }
    }
}

