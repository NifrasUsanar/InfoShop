<?php

namespace App\Support;

use FilesystemIterator;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Builds the shop's backup archive: database dump (or SQLite copy) + uploads.
 *
 * Shared by the HTTP endpoints and the launcher's scheduled `backup:run`
 * command, so a backup taken from the admin panel and one taken by the
 * launcher are exactly the same archive.
 */
class BackupArchive
{
    /**
     * How many backup ZIPs the Maintenance tab keeps.
     */
    public const MAX_BACKUPS = 100;

    /**
     * Builds a backup ZIP in a temporary file.
     *
     * @return array{0: string, 1: string} [temporary path, zip filename]
     */
    public static function create(): array
    {
        $timestamp = date('Y-m-d_H-i-s');
        $zipFileName = 'infoshop-backup-' . $timestamp . '.zip';
        $tmpZipPath = storage_path(Str::random(16) . '.zip');

        $zip = new ZipArchive();
        if ($zip->open($tmpZipPath, ZipArchive::CREATE) !== true) {
            throw new \RuntimeException('Unable to create backup archive.');
        }

        // The SQL dump lands in a temporary file first: MySqlDump streams
        // the rows into it, so a large database does not have to fit in
        // memory. The zip reads the file when it is closed, so the temp file
        // is only removed after close().
        $tmpSqlPath = null;

        try {
            if (DatabaseBackup::isSqlite()) {
                self::addSqliteDatabaseToZip($zip, $timestamp);
            } else {
                $tmpSqlPath = storage_path(Str::random(16) . '.sql');
                DatabaseBackup::dumpSqlToFile($tmpSqlPath);
                $zip->addFile($tmpSqlPath, 'database-' . $timestamp . '.sql');
            }

            $uploadsPath = storage_path('app/public/uploads');
            if (is_dir($uploadsPath)) {
                self::addDirectoryToZip($zip, $uploadsPath, 'uploads');
            }

            $zip->close();
        } catch (\Throwable $e) {
            @$zip->close();
            @unlink($tmpZipPath);

            throw $e;
        } finally {
            if ($tmpSqlPath !== null) {
                @unlink($tmpSqlPath);
            }
        }

        return [$tmpZipPath, $zipFileName];
    }

    /**
     * Builds a backup ZIP and keeps it in storage/app/backups.
     *
     * @return array{0: string, 1: string} [storage path, zip filename]
     */
    public static function createAndStore(): array
    {
        [$tmpZipPath, $zipFileName] = self::create();
        $storagePath = self::storeBackupFile($tmpZipPath, $zipFileName);

        return [$storagePath, $zipFileName];
    }

    /**
     * The modification time of the newest backup ZIP, or null when none exist.
     */
    public static function latestBackupTimestamp(): ?int
    {
        $disk = Storage::disk('local');

        if (! $disk->exists('backups')) {
            return null;
        }

        $latest = null;

        foreach ($disk->files('backups') as $path) {
            if (! Str::endsWith($path, '.zip')) {
                continue;
            }

            $modified = $disk->lastModified($path);

            if ($latest === null || $modified > $latest) {
                $latest = $modified;
            }
        }

        return $latest;
    }

    /**
     * Adds the SQLite database file (and a pending WAL, if any) to the zip.
     */
    protected static function addSqliteDatabaseToZip(ZipArchive $zip, string $timestamp): void
    {
        DatabaseBackup::checkpoint();

        $files = DatabaseBackup::sqliteFiles();

        if ($files === []) {
            throw new \RuntimeException('The SQLite database file could not be found.');
        }

        $zip->addFile($files[0], 'database-' . $timestamp . '.sqlite');

        // A -wal file next to the copy belongs to it; the -shm file is only a
        // shared-memory index and is rebuilt on open, so it is not shipped.
        foreach (array_slice($files, 1) as $file) {
            if (Str::endsWith($file, '.sqlite-wal')) {
                $zip->addFile($file, 'database-' . $timestamp . '.sqlite-wal');
            }
        }
    }

    protected static function storeBackupFile(string $tmpZipPath, string $zipFileName): string
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('backups');
        $storagePath = "backups/{$zipFileName}";

        $stream = fopen($tmpZipPath, 'r');
        $disk->put($storagePath, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        @unlink($tmpZipPath);

        self::enforceBackupLimit($disk);

        return $storagePath;
    }

    protected static function enforceBackupLimit(FilesystemAdapter $disk): void
    {
        $files = collect($disk->files('backups'))
            ->filter(fn ($path) => Str::endsWith($path, '.zip'))
            ->sortBy(fn ($path) => $disk->lastModified($path))
            ->values();

        while ($files->count() > self::MAX_BACKUPS) {
            $oldest = $files->shift();
            if ($oldest) {
                $disk->delete($oldest);
            }
        }
    }

    protected static function addDirectoryToZip(ZipArchive $zip, string $directory, string $basePath): void
    {
        $normalizedBase = trim(str_replace('\\', '/', $basePath), '/');
        if ($normalizedBase !== '' && $zip->locateName($normalizedBase . '/') === false) {
            $zip->addEmptyDir($normalizedBase);
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $fileInfo) {
            if ($iterator->getDepth() === 0 && $fileInfo->isDir()) {
                continue;
            }

            $subPath = str_replace('\\', '/', $iterator->getSubPathName());
            if ($subPath === '') {
                $subPath = $fileInfo->getFilename();
            }

            $zipPath = $normalizedBase === '' ? $subPath : $normalizedBase . '/' . $subPath;

            if ($fileInfo->isDir()) {
                if ($zip->locateName($zipPath . '/') === false) {
                    $zip->addEmptyDir($zipPath);
                }
                continue;
            }

            $zip->addFile($fileInfo->getPathname(), $zipPath);
        }
    }
}
