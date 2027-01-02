<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\BackupArchive;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BackupController extends Controller
{
    public function download(string $file)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $fileName = $this->sanitizeBackupName($file);
        $relativePath = "backups/{$fileName}";

        if (! Storage::disk('local')->exists($relativePath)) {
            abort(404, 'Backup file not found.');
        }

        return response()->download($this->absoluteStoragePath($relativePath), $fileName);
    }

    public function downloadBackupZip()
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        [$storagePath, $zipFileName] = $this->generateAndStoreBackup();

        return response()->download($this->absoluteStoragePath($storagePath), $zipFileName);
    }

    public function automation(Request $request)
    {
        $this->guardAutomationToken($request);

        $lock = Cache::lock('backups.automation', 1800);

        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'A backup is already running.',
            ], 409);
        }

        try {
            [$storagePath, $zipFileName] = $this->generateAndStoreBackup();

            return response()->json([
                'success' => true,
                'filename' => $zipFileName,
                'path' => $storagePath,
                'download_url' => route('backups.download', ['file' => $zipFileName], false),
                'generated_at' => now()->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Automated backup failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'The backup could not be created.',
            ], 500);
        } finally {
            $lock->release();
        }
    }

    /**
     * The backup automation state for the admin panel.
     */
    public function automationToken()
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        return response()->json($this->automationState());
    }

    /**
     * Generates a fresh backup token. The previous URL stops working at once.
     */
    public function generateAutomationToken()
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $token = bin2hex(random_bytes(32));

        Setting::setBackupToken($token);

        return response()->json($this->automationState() + [
            'message' => 'A new backup token was generated.',
        ]);
    }

    /**
     * Disables the automated backup URL.
     */
    public function revokeAutomationToken()
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        Setting::setBackupToken(null);

        return response()->json($this->automationState() + [
            'message' => 'The backup token was revoked.',
        ]);
    }

    /**
     * @return array{enabled: bool, token: ?string, url: ?string}
     */
    protected function automationState(): array
    {
        $token = Setting::getBackupToken();

        return [
            'enabled' => $token !== null,
            'token' => $token,
            'url' => $token !== null
                ? url('/automation/backup/run') . '?token=' . rawurlencode($token)
                : null,
        ];
    }

    public function listBackups()
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists('backups')) {
            return response()->json(['files' => []]);
        }

        $files = collect($disk->files('backups'))
            ->filter(fn ($path) => Str::endsWith($path, '.zip'))
            ->map(function ($path) use ($disk) {
                $name = basename($path);
                $size = $disk->size($path);
                $modified = $disk->lastModified($path);

                return [
                    'name' => $name,
                    'size' => $size,
                    'size_human' => $this->formatBytes($size),
                    'last_modified' => Carbon::createFromTimestamp($modified)->toIso8601String(),
                    'download_url' => route('backups.download', ['file' => $name]),
                ];
            })
            ->sortByDesc('last_modified')
            ->values();

        return response()->json(['files' => $files]);
    }

    public function deleteBackup(string $file)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $fileName = $this->sanitizeBackupName($file);
        $path = "backups/{$fileName}";
        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            abort(404, 'Backup file not found.');
        }

        $disk->delete($path);

        return response()->json(['success' => true]);
    }

    protected function guardAutomationToken(Request $request): void
    {
        $expected = Setting::getBackupToken();
        $provided = (string) ($request->header('X-Infoshop-Token') ?? $request->query('token'));

        if (empty($expected) || empty($provided) || ! hash_equals($expected, $provided)) {
            abort(403, 'Invalid automation token.');
        }
    }

    /**
     * Generate a database backup ZIP and return [temporary_path, filename].
     *
     * MySQL/MariaDB gets the SQL dump it always had; SQLite gets a copy of
     * the database file itself (the documented restore path) after the
     * write-ahead log has been merged. Uploads ride along in both cases.
     */
    protected function createBackupZip(): array
    {
        return BackupArchive::create();
    }

    protected function generateAndStoreBackup(): array
    {
        return BackupArchive::createAndStore();
    }

    protected function absoluteStoragePath(string $relativePath): string
    {
        return Storage::disk('local')->path($relativePath);
    }

    protected function sanitizeBackupName(string $file): string
    {
        $fileName = basename($file);
        if (! preg_match('/^[A-Za-z0-9._-]+$/', $fileName)) {
            abort(422, 'Invalid backup name.');
        }

        return $fileName;
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $bytes = $bytes / 1024;
        foreach ($units as $unit) {
            if ($bytes < 1024) {
                return round($bytes, 2) . ' ' . $unit;
            }
            $bytes /= 1024;
        }

        return round($bytes, 2) . ' PB';
    }

}
