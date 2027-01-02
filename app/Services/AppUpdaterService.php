<?php

namespace App\Services;

use App\Support\DatabaseBackup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use RuntimeException;
use ZipArchive;

/**
 * Checks GitHub Releases for a new InfoShop app release and installs the
 * compact app-core ZIP (Laravel runtime folders only).
 *
 * The same install path is used by the manual ZIP upload in Maintenance.
 * User data (.env, storage, uploads, custom CSS, public/storage) is never
 * part of the release package and is preserved.
 */
class AppUpdaterService
{
    protected ?string $lastBackupPath = null;

    /** Optional alternate app root, used by tests so they never touch the real tree. */
    protected ?string $basePathRoot;

    public function __construct(?string $basePath = null)
    {
        $this->basePathRoot = $basePath !== null ? rtrim($basePath, '/\\') : null;
    }

    public function lastBackupPath(): ?string
    {
        return $this->lastBackupPath;
    }

    protected function appPath(string $path = ''): string
    {
        $root = $this->basePathRoot ?? base_path();
        $path = ltrim($path, '/\\');

        return $path === '' ? $root : $root . DIRECTORY_SEPARATOR . $path;
    }

    protected function publicPath(string $path = ''): string
    {
        if ($this->basePathRoot === null) {
            return public_path($path);
        }

        $path = ltrim($path, '/\\');

        return $path === '' ? $this->appPath('public') : $this->appPath('public') . DIRECTORY_SEPARATOR . $path;
    }

    protected function storagePath(string $path = ''): string
    {
        if ($this->basePathRoot === null) {
            return storage_path($path);
        }

        $path = ltrim($path, '/\\');

        return $path === '' ? $this->appPath('storage') : $this->appPath('storage') . DIRECTORY_SEPARATOR . $path;
    }

    /**
     * Checks the configured GitHub release manifest.
     *
     * @return array<string, mixed>
     */
    public function check(bool $force = false): array
    {
        $key = (string) config('update.cache_key', 'infoshop:update-check');

        if ($force) {
            Cache::forget($key);
        }

        $cached = $force ? null : Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $result = $this->fetchAndNormaliseManifest();

        $minutes = (int) config('update.cache_minutes', 360);
        if ($minutes > 0) {
            Cache::put($key, $result, now()->addMinutes($minutes));
        }

        return $result;
    }

    /**
     * Checks GitHub and installs the latest release when one is available.
     *
     * @return array<string, mixed>
     */
    public function installLatest(bool $forceCheck = true): array
    {
        $release = $this->check($forceCheck);

        if (empty($release['update_available'])) {
            throw new RuntimeException('InfoShop is already up to date (version ' . $release['current_version'] . ').');
        }

        if (empty($release['can_install'])) {
            throw new RuntimeException($release['blocked_reason'] ?: 'This update cannot be installed automatically.');
        }

        $url = $this->validateDownloadUrl((string) $release['download_url']);
        $tmpDir = $this->storagePath('app/tmp_updates');
        if (! File::exists($tmpDir)) {
            File::makeDirectory($tmpDir, 0755, true);
        }

        $zipPath = $tmpDir . '/app-' . $release['latest_version'] . '-' . bin2hex(random_bytes(4)) . '.zip';

        try {
            $this->downloadPackage($url, $zipPath, $release);
            $result = $this->installPackage($zipPath, [
                'version' => $release['latest_version'],
                'sync_protocol' => $release['sync_protocol'],
                'source' => 'github',
            ]);
            $result['version'] = $release['latest_version'];
            $result['release'] = $release;

            return $result;
        } finally {
            if (File::exists($zipPath)) {
                File::delete($zipPath);
            }
        }
    }

    /**
     * Installs a ZIP package (manual upload or downloaded GitHub release).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function installPackage(string $zipPath, array $options = []): array
    {
        $this->lastBackupPath = null;

        if (! is_file($zipPath)) {
            throw new RuntimeException('The update package could not be found.');
        }

        $stamp = date('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $workPath = $this->storagePath('app/tmp_updates/work_' . $stamp);
        $extractPath = $workPath . '/extracted';
        $backupPath = $this->storagePath('app/backups/update_' . $stamp);
        $backedUp = false;
        $maintenance = false;

        try {
            $this->performPreflightChecks();
            $this->enableMaintenanceMode();
            $maintenance = true;

            if (! File::exists($workPath)) {
                File::makeDirectory($workPath, 0755, true);
            }

            $this->validateZipArchive($zipPath);
            $this->extractZip($zipPath, $extractPath);

            $packageRoot = $this->resolvePackageRoot($extractPath);
            $this->validatePackageRoot($packageRoot);

            $this->backupDatabase($backupPath);
            $this->backupCurrentInstallation($backupPath);
            $backedUp = true;
            $this->lastBackupPath = $backupPath;

            $this->copyPackage($packageRoot, (string) ($options['source'] ?? 'manual'));
            $this->handleBuildFolder($packageRoot);

            if (! is_file($this->appPath('vendor/autoload.php'))) {
                throw new RuntimeException('The update package did not leave a working vendor/autoload.php.');
            }

            $this->writeVersionMetadata($options);

            try {
                Artisan::call('migrate', ['--force' => true]);
                $migrationOutput = Artisan::output();
                Log::info('Application update migrations ran successfully', [
                    'version' => $this->installedVersion(),
                ]);
            } catch (\Throwable $e) {
                Log::error('Application update migration failed: ' . $e->getMessage());
                throw new RuntimeException('Migration execution failed: ' . $e->getMessage(), 0, $e);
            }

            $this->clearApplicationCaches();

            File::deleteDirectory($workPath);
            $this->disableMaintenanceMode();
            $maintenance = false;

            Log::info('Application update completed', [
                'version' => $this->installedVersion(),
                'source' => $options['source'] ?? 'manual',
                'backup' => $backupPath,
            ]);

            return [
                'success' => true,
                'version' => $this->installedVersion(),
                'migrations_output' => $migrationOutput,
                'backup' => $backupPath,
            ];
        } catch (\Throwable $e) {
            Log::error('Application update failed: ' . $e->getMessage());

            if ($backedUp && is_dir($backupPath)) {
                $this->rollbackFromBackup($backupPath);
            }

            if (File::exists($workPath)) {
                File::deleteDirectory($workPath);
            }

            if ($maintenance) {
                $this->disableMaintenanceMode();
            }

            $message = 'Update failed: ' . $e->getMessage();
            if ($backedUp) {
                $message .= ' (backup kept at ' . $backupPath . ')';
            }

            throw new RuntimeException($message, 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function fetchAndNormaliseManifest(): array
    {
        $url = (string) config('update.manifest_url');

        if ($url === '') {
            throw new RuntimeException('The update manifest URL is not configured.');
        }

        try {
            $response = Http::connectTimeout((int) config('update.connect_timeout', 10))
                ->timeout(30)
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => 'InfoShop/' . config('version.version'),
                ])
                ->get($url);
        } catch (\Throwable $e) {
            throw new RuntimeException('Could not reach GitHub for update information: ' . $e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException('GitHub returned HTTP ' . $response->status() . ' for the update manifest.');
        }

        $manifest = json_decode($response->body(), true);

        if (! is_array($manifest)) {
            throw new RuntimeException('The update manifest from GitHub is not valid JSON.');
        }

        return $this->normaliseManifest($manifest);
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    protected function normaliseManifest(array $manifest): array
    {
        $currentVersion = (string) config('version.version');
        $currentSync = (string) config('version.sync_protocol');

        $latest = ltrim(trim((string) ($manifest['version'] ?? '')), 'vV');
        if ($latest === '') {
            throw new RuntimeException('The update manifest does not contain a version number.');
        }

        $app = is_array($manifest['app'] ?? null) ? $manifest['app'] : [];
        $downloadUrl = (string) ($app['url'] ?? $manifest['download_url'] ?? '');
        $sha256 = strtolower(trim((string) ($app['sha256'] ?? $manifest['sha256'] ?? '')));
        $size = (int) ($app['size'] ?? $manifest['size'] ?? 0);
        $minPhp = (string) ($manifest['min_php'] ?? '8.2');
        $syncProtocol = isset($manifest['sync_protocol']) ? trim((string) $manifest['sync_protocol']) : null;

        $updateAvailable = version_compare($latest, ltrim($currentVersion, 'vV'), '>');
        $syncCompatible = $syncProtocol === null || $syncProtocol === '' || $syncProtocol === $currentSync;
        $blockedReason = null;

        if ($updateAvailable) {
            if ($downloadUrl === '') {
                $blockedReason = 'The release manifest does not include an app download URL.';
            } elseif (! $this->isAllowedDownloadUrl($downloadUrl)) {
                $blockedReason = 'The release download URL is not from the configured GitHub repository.';
            } elseif ($sha256 === '') {
                $blockedReason = 'The release manifest does not include a SHA-256 checksum.';
            } elseif ($minPhp !== '' && version_compare(PHP_VERSION, $minPhp, '<')) {
                $blockedReason = 'This release needs PHP ' . $minPhp . ' or newer; this server runs PHP ' . PHP_VERSION . '.';
            } elseif (! $syncCompatible) {
                $blockedReason = 'This release changes the sync protocol ('
                    . $currentSync . ' to ' . $syncProtocol
                    . '). Update the master first, then refresh the counters.';
            }
        }

        return [
            'current_version' => $currentVersion,
            'current_sync_protocol' => $currentSync,
            'latest_version' => $latest,
            'update_available' => $updateAvailable,
            'released_at' => (string) ($manifest['released_at'] ?? ''),
            'min_php' => $minPhp,
            'sync_protocol' => $syncProtocol,
            'sync_compatible' => $syncCompatible,
            'can_install' => $updateAvailable && $blockedReason === null,
            'blocked_reason' => $blockedReason,
            'changelog' => (string) ($manifest['changelog'] ?? ''),
            'size' => $size,
            'sha256' => $sha256,
            'download_url' => $downloadUrl,
            'manifest_url' => (string) config('update.manifest_url'),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    protected function isAllowedDownloadUrl(string $url): bool
    {
        $prefixes = (array) config('update.allowed_download_prefixes', []);
        if (empty($prefixes)) {
            $prefixes = ['https://github.com/NifrasUsanar/InfoShop/releases/download/'];
        }

        foreach ($prefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($url, rtrim($prefix, '/'))) {
                return true;
            }
        }

        return false;
    }

    protected function validateDownloadUrl(string $url): string
    {
        if ($url === '' || ! $this->isAllowedDownloadUrl($url)) {
            throw new RuntimeException('The release download URL is not from the configured GitHub repository.');
        }

        return $url;
    }

    /**
     * Downloads a release ZIP with a size limit.
     *
     * @param  array<string, mixed>  $release
     */
    protected function downloadPackage(string $url, string $destination, array $release): void
    {
        $maxBytes = (int) config('update.max_download_bytes', 250 * 1024 * 1024);
        $timeout = (int) config('update.timeout', 600);

        try {
            $response = Http::connectTimeout((int) config('update.connect_timeout', 10))
                ->timeout($timeout)
                ->withHeaders([
                    'User-Agent' => 'InfoShop/' . config('version.version'),
                ])
                ->withOptions([
                    'sink' => $destination,
                ])
                ->get($url);
        } catch (\Throwable $e) {
            throw new RuntimeException('Could not download the release from GitHub: ' . $e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException('GitHub returned HTTP ' . $response->status() . ' while downloading the release.');
        }

        // Guzzle's sink writes the file directly. A fake response in tests
        // (and some HTTP streams) only carries the body in memory.
        if (! is_file($destination) || filesize($destination) === 0) {
            $body = $response->body();
            if ($body === '') {
                throw new RuntimeException('The downloaded release package is empty.');
            }
            if (strlen($body) > $maxBytes) {
                throw new RuntimeException('The downloaded release package is too large.');
            }
            File::put($destination, $body);
        }

        $actualSize = filesize($destination);
        if ($actualSize === false || $actualSize === 0) {
            throw new RuntimeException('The downloaded release package is empty.');
        }

        if ($actualSize > $maxBytes) {
            throw new RuntimeException('The downloaded release package is larger than the allowed limit.');
        }

        $expectedSize = (int) ($release['size'] ?? 0);
        if ($expectedSize > 0 && $actualSize !== $expectedSize) {
            throw new RuntimeException(
                'The downloaded release size does not match the manifest (expected '
                . $expectedSize . ' bytes, received ' . $actualSize . ').'
            );
        }

        $expectedHash = strtolower(trim((string) ($release['sha256'] ?? '')));
        if ($expectedHash === '') {
            throw new RuntimeException('The release manifest does not include a SHA-256 checksum.');
        }

        $actualHash = strtolower((string) hash_file('sha256', $destination));
        if (! hash_equals($expectedHash, $actualHash)) {
            throw new RuntimeException('The downloaded release failed the SHA-256 checksum check.');
        }
    }

    protected function performPreflightChecks(): void
    {
        $freeSpace = @disk_free_space($this->appPath());
        $minFree = (int) config('update.min_free_bytes', 100 * 1024 * 1024);
        if ($freeSpace !== false && $freeSpace < $minFree) {
            throw new RuntimeException('Insufficient disk space for an update. At least '
                . round($minFree / 1024 / 1024) . ' MB is required.');
        }

        $criticalFolders = ['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'storage'];
        foreach ($criticalFolders as $folder) {
            $path = $this->appPath($folder);
            if (! is_dir($path) || ! is_writable($path)) {
                throw new RuntimeException('Write permission denied on folder: ' . $folder);
            }
        }

        if (is_dir($this->appPath('vendor')) && ! is_writable($this->appPath('vendor'))) {
            throw new RuntimeException('Write permission denied on folder: vendor');
        }

        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Rejects ZIP entries that could escape the extraction directory.
     */
    protected function validateZipArchive(string $zipPath): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Failed to open the update ZIP file.');
        }

        try {
            if ($zip->numFiles === 0) {
                throw new RuntimeException('The update ZIP file is empty.');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $normalised = str_replace('\\', '/', $name);

                if ($normalised === '') {
                    continue;
                }

                if (str_starts_with($normalised, '/') || preg_match('/^[A-Za-z]:/', $normalised)) {
                    throw new RuntimeException('The update ZIP contains an unsafe absolute path: ' . $name);
                }

                foreach (explode('/', $normalised) as $segment) {
                    if ($segment === '..') {
                        throw new RuntimeException('The update ZIP contains an unsafe path: ' . $name);
                    }
                }
            }
        } finally {
            $zip->close();
        }
    }

    protected function extractZip(string $zipPath, string $extractPath): void
    {
        if (! File::exists($extractPath)) {
            File::makeDirectory($extractPath, 0755, true);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Failed to open the update ZIP file.');
        }

        $extracted = $zip->extractTo($extractPath);
        $zip->close();

        if (! $extracted) {
            throw new RuntimeException('Failed to extract the update ZIP file.');
        }
    }

    protected function resolvePackageRoot(string $extractPath): string
    {
        if (is_dir($extractPath . '/app')) {
            return $extractPath;
        }

        $directories = [];
        foreach (File::directories($extractPath) as $directory) {
            if (basename($directory) === '__MACOSX') {
                continue;
            }
            $directories[] = $directory;
        }

        if (count($directories) === 1 && is_dir($directories[0] . '/app')) {
            return $directories[0];
        }

        return $extractPath;
    }

    protected function validatePackageRoot(string $root): void
    {
        $required = (array) config('update.required_folders', [
            'app', 'bootstrap', 'config', 'database', 'resources', 'routes',
        ]);

        $missing = [];
        foreach ($required as $folder) {
            if (! is_dir($root . '/' . $folder)) {
                $missing[] = $folder;
            }
        }

        if (! empty($missing)) {
            throw new RuntimeException('Update package is incomplete. Missing required folders: ' . implode(', ', $missing));
        }

        if (is_dir($root . '/vendor') && ! is_file($root . '/vendor/autoload.php')) {
            throw new RuntimeException('Update package vendor folder is incomplete: vendor/autoload.php is missing.');
        }

        if (is_dir($root . '/public/build') && ! is_file($root . '/public/build/manifest.json')) {
            throw new RuntimeException('Update package public/build is incomplete: manifest.json is missing.');
        }
    }

    protected function backupDatabase(string $backupPath): void
    {
        if (! File::exists($backupPath)) {
            File::makeDirectory($backupPath, 0755, true);
        }

        $dbBackupDir = $backupPath . '/database';
        if (! File::exists($dbBackupDir)) {
            File::makeDirectory($dbBackupDir, 0755, true);
        }

        try {
            if (DatabaseBackup::isSqlite()) {
                $path = DatabaseBackup::sqlitePath();
                if ($path !== null && is_file($path)) {
                    DatabaseBackup::copySqliteTo($dbBackupDir . '/database.sqlite');
                }
                return;
            }

            if (in_array(DatabaseBackup::driver(), ['mysql', 'mariadb'], true)) {
                DatabaseBackup::dumpSqlToFile($dbBackupDir . '/database.sql');
                return;
            }
        } catch (\Throwable $e) {
            throw new RuntimeException('The database could not be backed up before the update: ' . $e->getMessage(), 0, $e);
        }
    }

    protected function backupCurrentInstallation(string $backupPath): void
    {
        foreach ((array) config('update.app_folders', []) as $folder) {
            $source = $this->appPath($folder);
            if (! is_dir($source)) {
                continue;
            }

            $destination = $backupPath . '/fs/' . $folder;
            $this->copyTree($source, $destination, $this->backupExcludeFor($folder));
            Log::info('Update backup: ' . $folder);
        }
    }

    /**
     * @return callable(string): bool
     */
    protected function backupExcludeFor(string $folder): callable
    {
        return function (string $relative) use ($folder): bool {
            $relative = str_replace('\\', '/', $relative);

            if ($folder === 'public') {
                return $this->pathMatches($relative, 'storage')
                    || $this->pathMatches($relative, 'hot');
            }

            if ($folder === 'bootstrap') {
                return $this->pathMatches($relative, 'cache');
            }

            if ($folder === 'database') {
                return (bool) preg_match('/\.sqlite(-wal|-shm)?$/i', $relative);
            }

            return false;
        };
    }

    protected function pathMatches(string $relative, string $prefix): bool
    {
        return $relative === $prefix || str_starts_with($relative, $prefix . '/');
    }

    protected function copyPackage(string $root, string $source): void
    {
        $replaceFolders = (array) config('update.replace_folders', []);

        foreach ((array) config('update.app_folders', []) as $folder) {
            $sourcePath = $root . '/' . $folder;
            if (! is_dir($sourcePath)) {
                continue;
            }

            $destination = $this->appPath($folder);

            if ($folder === 'public') {
                $this->copyPublicFolder($sourcePath, $destination);
                continue;
            }

            if ($folder === 'bootstrap') {
                $this->copyTree($sourcePath, $destination, fn (string $relative) => $this->pathMatches($relative, 'cache'));
                if (! is_dir($destination . '/cache')) {
                    File::makeDirectory($destination . '/cache', 0755, true);
                }
                continue;
            }

            if ($folder === 'database') {
                $this->copyTree($sourcePath, $destination, fn (string $relative) => (bool) preg_match('/\.sqlite(-wal|-shm)?$/i', $relative));
                continue;
            }

            if ($folder === 'resources') {
                // Replace the folders the package ships (views, email-templates)
                // and keep source-only folders such as resources/js.
                foreach (File::directories($sourcePath) as $directory) {
                    $name = basename($directory);
                    $target = $destination . '/' . $name;
                    if (is_dir($target)) {
                        File::deleteDirectory($target);
                    }
                    $this->copyTree($directory, $target);
                }
                foreach (File::files($sourcePath) as $file) {
                    $target = $destination . '/' . $file->getFilename();
                    File::ensureDirectoryExists(dirname($target));
                    File::copy($file->getPathname(), $target);
                }
                continue;
            }

            if (in_array($folder, $replaceFolders, true)) {
                if (is_dir($destination)) {
                    File::deleteDirectory($destination);
                }
                $this->copyTree($sourcePath, $destination);
                continue;
            }

            $this->copyTree($sourcePath, $destination);
        }
    }

    protected function copyPublicFolder(string $source, string $destination): void
    {
        if (! is_dir($destination)) {
            File::makeDirectory($destination, 0755, true);
        }

        $preservePaths = (array) config('update.preserve_public_paths', ['storage', 'hot', 'build']);
        $preserveFiles = array_map(
            fn ($path) => ltrim(str_replace('\\', '/', (string) $path), '/'),
            (array) config('update.preserve_public_files', [])
        );

        $exclude = function (string $relative) use ($preservePaths, $preserveFiles): bool {
            $relative = ltrim(str_replace('\\', '/', $relative), '/');
            foreach ($preservePaths as $path) {
                if ($this->pathMatches($relative, trim($path, '/'))) {
                    return true;
                }
            }
            foreach ($preserveFiles as $file) {
                if ($relative === $file) {
                    return true;
                }
            }
            return false;
        };

        $this->copyTree($source, $destination, $exclude);
    }

    protected function handleBuildFolder(string $packageRoot): void
    {
        $newBuild = $packageRoot . '/public/build';
        if (! is_dir($newBuild)) {
            Log::warning('Update package has no public/build folder; keeping existing built assets.');
            return;
        }

        $existing = $this->publicPath('build');
        if (is_dir($existing)) {
            File::deleteDirectory($existing);
        }

        $this->copyTree($newBuild, $existing);
        Log::info('Update replaced public/build');
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function writeVersionMetadata(array $options): void
    {
        $version = (string) ($options['version'] ?? '');
        $sync = (string) ($options['sync_protocol'] ?? '');

        [$fileVersion, $fileSync] = $this->readVersionFile($this->appPath('config/version.php'));
        if ($version === '') {
            $version = $fileVersion ?: (string) config('version.version');
        }
        if ($sync === '') {
            $sync = $fileSync ?: (string) config('version.sync_protocol');
        }

        $path = $this->appPath('version.json');
        $existing = [];
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        $existing['version'] = $version;
        $existing['app_version'] = $version;
        $existing['sync_protocol'] = $sync;
        $existing['updated_at'] = now()->toIso8601String();
        $existing['updated_from'] = $options['source'] ?? 'manual';

        File::put($path, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function readVersionFile(string $path): array
    {
        if (! is_file($path)) {
            return [null, null];
        }

        $contents = (string) file_get_contents($path);
        $version = null;
        $sync = null;

        if (preg_match("/'version'\\s*=>\\s*'([^']+)'/", $contents, $match)) {
            $version = $match[1];
        }
        if (preg_match("/'sync_protocol'\\s*=>\\s*'([^']+)'/", $contents, $match)) {
            $sync = $match[1];
        }

        return [$version, $sync];
    }

    protected function installedVersion(): string
    {
        [$version] = $this->readVersionFile($this->appPath('config/version.php'));

        return $version ?: (string) config('version.version');
    }

    protected function rollbackFromBackup(string $backupPath): void
    {
        $backupFs = $backupPath . '/fs';

        try {
            foreach ((array) config('update.app_folders', []) as $folder) {
                $source = $backupFs . '/' . $folder;
                if (! is_dir($source)) {
                    continue;
                }

                $destination = $this->appPath($folder);

                if ($folder === 'public') {
                    $this->restorePublicFolder($source, $destination);
                    continue;
                }

                if ($folder === 'database' || $folder === 'resources') {
                    $this->copyTree($source, $destination);
                    continue;
                }

                if (is_dir($destination)) {
                    File::deleteDirectory($destination);
                }
                $this->copyTree($source, $destination);
                if ($folder === 'bootstrap' && ! is_dir($destination . '/cache')) {
                    File::makeDirectory($destination . '/cache', 0755, true);
                }
                Log::info('Update rollback restored: ' . $folder);
            }

            Log::info('Update rollback completed from ' . $backupPath);
        } catch (\Throwable $e) {
            Log::error('Update rollback failed: ' . $e->getMessage());
        }
    }

    protected function restorePublicFolder(string $source, string $destination): void
    {
        if (! is_dir($destination)) {
            File::makeDirectory($destination, 0755, true);
        }

        foreach (File::directories($destination) as $directory) {
            $name = basename($directory);
            if ($name === 'storage' || $name === 'hot') {
                continue;
            }
            File::deleteDirectory($directory);
        }
        foreach (File::files($destination) as $file) {
            File::delete($file->getPathname());
        }

        $this->copyTree($source, $destination);
    }

    /**
     * Recursive copy with an optional exclusion callback on relative paths.
     *
     * @param  callable(string): bool|null  $exclude
     */
    protected function copyTree(string $source, string $destination, ?callable $exclude = null): void
    {
        if (! is_dir($source)) {
            return;
        }

        if (! is_dir($destination)) {
            File::makeDirectory($destination, 0755, true);
        }

        $sourceLength = strlen(rtrim($source, '/\\')) + 1;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = str_replace('\\', '/', substr($item->getPathname(), $sourceLength));

            if ($exclude !== null && $exclude($relative)) {
                continue;
            }

            $target = $destination . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

            if ($item->isDir()) {
                if (! is_dir($target)) {
                    File::makeDirectory($target, 0755, true);
                }
            } else {
                File::ensureDirectoryExists(dirname($target));
                File::copy($item->getPathname(), $target);
            }
        }
    }

    protected function clearApplicationCaches(): void
    {
        foreach (['cache:clear', 'config:clear', 'route:clear', 'view:clear', 'event:clear', 'optimize:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (\Throwable $e) {
                Log::warning('Could not clear cache with ' . $command . ': ' . $e->getMessage());
            }
        }
    }

    protected function enableMaintenanceMode(): void
    {
        try {
            Artisan::call('down', [
                '--render' => 'errors::503',
                '--retry' => 60,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to enable maintenance mode: ' . $e->getMessage());
        }
    }

    protected function disableMaintenanceMode(): void
    {
        try {
            Artisan::call('up');
        } catch (\Throwable $e) {
            Log::warning('Failed to disable maintenance mode: ' . $e->getMessage());
        }
    }
}
