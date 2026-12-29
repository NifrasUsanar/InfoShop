<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Opcodes\LogViewer\Facades\LogViewer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;
use App\Helpers\Pos;
use App\Models\Setting;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The connection to the master and the replication itself are one
        // pair for the whole installation.
        $this->app->singleton(\App\Services\Pos\MasterClient::class, fn () => \App\Services\Pos\MasterClient::make());

        $this->app->singleton(\App\Services\Pos\ClientSyncService::class, fn ($app) => new \App\Services\Pos\ClientSyncService(
            $app->make(\App\Services\Pos\MasterClient::class)
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        RateLimiter::for('installer-test', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('installer-step', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('installer-process', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        $this->checkPosMode();

        $this->watchTheJournal();

        // Initialize analytics tracking
        Blade::directive('init', function () {
            return config('init');
        });

        LogViewer::auth(function ($request) {
            /** @var \App\Models\User */
            $user = Auth::user();
            return $user && $user->hasRole('super-admin');
        });

        // Load mail settings from database (if table exists)
        // Skip during console commands and if table doesn't exist yet
        try {
            if (!App::runningInConsole() && Schema::hasTable('settings')) {
                $mailSetting = Setting::where('meta_key', 'mail_settings')->first();

                if ($mailSetting) {
                    $mailSettings = json_decode($mailSetting->meta_value);
                    Config::set(['mail.driver' => 'smtp']);
                    Config::set(['mail.host' => $mailSettings->mail_host]);
                    Config::set(['mail.port' => $mailSettings->mail_port]);
                    Config::set(['mail.username' => $mailSettings->mail_username]);
                    Config::set(['mail.password' => $mailSettings->mail_password]);
                    Config::set(['mail.encryption' => $mailSettings->mail_encryption]);
                    Config::set(['mail.from.address' => $mailSettings->mail_from_address]);
                    Config::set(['mail.from.name' => $mailSettings->mail_from_name]);
                }
            }
        } catch (\Exception $e) {
            // Silently fail if settings table doesn't exist (e.g., during fresh installation)
            \Illuminate\Support\Facades\Log::debug('Settings table not available: ' . $e->getMessage());
        }
    }

    /**
     * Writes every change of a mirrored row down in the journal.
     *
     * The watchers are set on the model events themselves, so a model that
     * is added to the journal later is covered without touching anything
     * else. A counter has no master to serve, so it keeps no journal.
     */
    protected function watchTheJournal(): void
    {
        if (! Pos::isMaster()) {
            return;
        }

        Event::listen('eloquent.saved: *', function ($eventName, $payload) {
            $model = $payload[0] ?? null;

            if (! $model instanceof \Illuminate\Database\Eloquent\Model) {
                return;
            }

            try {
                app(\App\Services\Replica\Journal::class)->handleSaved($model);
            } catch (\Exception $e) {
                Log::warning('Pos journal: a saved row could not be noted: '.$e->getMessage());
            }
        });

        Event::listen('eloquent.deleted: *', function ($eventName, $payload) {
            $model = $payload[0] ?? null;

            if (! $model instanceof \Illuminate\Database\Eloquent\Model) {
                return;
            }

            try {
                app(\App\Services\Replica\Journal::class)->handleDeleted($model);
            } catch (\Exception $e) {
                Log::warning('Pos journal: a deleted row could not be noted: '.$e->getMessage());
            }
        });
    }

    /**
     * A client without a master cannot sync - but it must still sell, so an
     * incomplete configuration is a warning, not a refusal to boot.
     */
    protected function checkPosMode(): void
    {
        if (! Pos::isClient()) {
            return;
        }

        $missing = [];

        if (Pos::masterUrl() === null) {
            $missing[] = 'POS_MASTER_URL';
        }

        if (Pos::token() === null) {
            $missing[] = 'POS_API_TOKEN';
        }

        if ($missing) {
            Log::warning(
                'POS client mode is missing '.implode(', ', $missing).'. '
                .'The counter sells offline, but it cannot sync until the launcher settings are completed.'
            );
        }

        // The counter needs the row of the series it invoices under, even
        // before the first sync: the invoice numbers may not start over.
        try {
            if (App::runningInConsole() || Schema::hasTable('registers')) {
                app(\App\Services\Pos\ClientSyncService::class)->ensureOwnRegister();
            }
        } catch (\Exception $e) {
            Log::debug('The register of this counter could not be prepared: '.$e->getMessage());
        }
    }
}
