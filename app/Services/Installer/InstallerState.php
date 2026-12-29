<?php

namespace App\Services\Installer;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Canonical answer to "is this application installed?".
 *
 * New installations write both a lock file and the settings.installed_at row.
 * Older installations only have the database row, so that is still honoured.
 * If the database is unreachable the lock file keeps the installer closed
 * (fail closed) instead of exposing the wizard while the database is down.
 */
class InstallerState
{
    public function markerPath(): string
    {
        return config('installer.marker_path', storage_path('installed'));
    }

    public function isInstalled(): bool
    {
        if (File::exists($this->markerPath())) {
            return true;
        }

        try {
            return DB::table('settings')
                ->where('meta_key', 'installed_at')
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function markInstalled(): void
    {
        $path = $this->markerPath();
        $directory = dirname($path);

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        File::put($path, now()->toDateTimeString());
    }

    public function clear(): void
    {
        $path = $this->markerPath();
        if (File::exists($path)) {
            File::delete($path);
        }

        try {
            DB::table('settings')->where('meta_key', 'installed_at')->delete();
        } catch (\Throwable $e) {
            // The database may not exist or may be unreachable during a reset;
            // the lock file was still removed and the caller decides what's next.
        }
    }

    public function hasDatabaseMarker(): bool
    {
        try {
            return DB::table('settings')
                ->where('meta_key', 'installed_at')
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
