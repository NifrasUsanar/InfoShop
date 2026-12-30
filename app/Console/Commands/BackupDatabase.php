<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Backup database to a SQL file (MySQL/MariaDB) or a copy of the .sqlite file';

    public function handle()
    {
        $fileName = 'backups/db-backup-' . date('Y-m-d_H-i-s');

        if (DatabaseBackup::isSqlite()) {
            $fileName .= '.sqlite';
            $tmp = tempnam(sys_get_temp_dir(), 'infoshop-backup-');
            try {
                DatabaseBackup::copySqliteTo($tmp);
                $stream = fopen($tmp, 'r');
                Storage::disk('local')->put($fileName, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
            } finally {
                @unlink($tmp);
            }

            $this->info("SQLite database backed up to storage/app/{$fileName}");

            return self::SUCCESS;
        }

        $fileName .= '.sql';
        $tmp = tempnam(sys_get_temp_dir(), 'infoshop-dump-');
        try {
            DatabaseBackup::dumpSqlToFile($tmp);
            $stream = fopen($tmp, 'r');
            Storage::disk('local')->put($fileName, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            @unlink($tmp);
        }

        $this->info("Database backup saved to storage/app/{$fileName}");

        return self::SUCCESS;
    }
}
