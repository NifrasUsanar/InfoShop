<?php

namespace App\Console\Commands;

use App\Support\BackupArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Creates the same backup archive as the Maintenance tab (database + uploads).
 *
 * The launcher runs this with --if-due every hour, so a local master or
 * counter gets a daily backup without needing an external scheduler or a
 * public URL. A manual backup from the Maintenance tab counts as the most
 * recent one, so the launcher does not take a second copy right after it.
 */
class BackupRunCommand extends Command
{
    protected $signature = 'backup:run
                            {--if-due : Only create a backup when the newest one is older than the interval}
                            {--interval=24 : Hours between backups when --if-due is given}';

    protected $description = 'Create a backup ZIP (database and uploads) in storage/app/backups';

    public function handle(): int
    {
        if ($this->option('if-due')) {
            $intervalHours = max(1, (int) $this->option('interval'));
            $latest = BackupArchive::latestBackupTimestamp();

            if ($latest !== null && (time() - $latest) < $intervalHours * 3600) {
                $this->line('The next backup is not due yet.');

                return self::SUCCESS;
            }
        }

        try {
            $started = microtime(true);
            [$storagePath, $zipFileName] = BackupArchive::createAndStore();
            $bytes = Storage::disk('local')->size($storagePath);
            $seconds = round(microtime(true) - $started, 2);

            $this->info(sprintf(
                'Backup %s saved to storage/app/%s (%.2f MB, %ss).',
                $zipFileName,
                $storagePath,
                $bytes / 1048576,
                $seconds
            ));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('The backup failed: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
