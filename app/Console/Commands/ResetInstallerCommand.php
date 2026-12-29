<?php

namespace App\Console\Commands;

use App\Services\Installer\EnvFileWriter;
use App\Services\Installer\InstallerState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ResetInstallerCommand extends Command
{
    protected $signature = 'install:reset
                            {--force : Do not ask for confirmation}
                            {--reset-env : Replace .env with .env.example and generate a new APP_KEY}';

    protected $description = 'Clear the installed state so the web installer can run again';

    public function handle(InstallerState $state, EnvFileWriter $env): int
    {
        if (! $this->option('force') && ! $this->confirm('Clear the installed marker and allow the installer to run again?')) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        $state->clear();

        if ($this->option('reset-env')) {
            if (File::exists($env->examplePath())) {
                File::copy($env->examplePath(), $env->path());
            }

            $env->set('APP_KEY', '');
            $key = $env->ensureAppKey();
            if ($key !== null) {
                config(['app.key' => $key]);
            }
        }

        $configCache = base_path('bootstrap/cache/config.php');
        if (File::exists($configCache)) {
            File::delete($configCache);
        }

        $this->info('Installed state cleared. Visit /install to run the web installer.');

        return self::SUCCESS;
    }
}
