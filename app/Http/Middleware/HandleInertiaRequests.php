<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Helpers\Pos;
use App\Models\Setting;
use App\Services\CustomFieldService;
use App\Services\PaymentMethodService;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): string|null
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $permissions = collect();
        if ($request->user()) {
            $user = $request->user();
            $role = Role::where('name', $user->user_role)->first();
            // A user whose role was removed must not break every page.
            $permissions = $role?->permissions ?? collect();
        }

        try {
            $shopNameMeta = Setting::where('meta_key', 'shop_name')->first();
            $currencySettingsMeta = Setting::where('meta_key', 'currency_settings')->first();

            // Parse currency settings JSON or use defaults
            $currencySettings = [];
            if ($currencySettingsMeta) {
                try {
                    $currencySettings = json_decode($currencySettingsMeta->meta_value, true) ?? [];
                } catch (\Exception $e) {
                    $currencySettings = [];
                }
            }

            $modules = Setting::getModules();
            $shopName = $shopNameMeta->meta_value ?? 'InfoShop';
        } catch (\Exception $e) {
            // If settings table doesn't exist, use defaults
            $currencySettings = [];
            $modules = [];
            $shopName = 'InfoShop';
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'settings'=>[
                'shop_name'=> $shopName ?? 'InfoShop',
                'currency_settings'=>$currencySettings,
            ],
            'modules'=> $modules ?? [],
            'paymentMethods' => PaymentMethodService::sharedPayload(),
            'paymentMethodLabels' => collect(PaymentMethodService::all())
                ->mapWithKeys(fn (array $method) => [$method['key'] => $method['name']])
                ->all(),
            'customFields' => CustomFieldService::groupedActive(),
            'userPermissions'=>$permissions->pluck('name'),
            // "master" or "client": on a client the master-owned sections are
            // read-only, and the counter may be missing its master.
            'posMode'=> Pos::mode(),
            'posConfigured'=> Pos::isConfigured(),
            'posMasterOnlySections'=> Pos::masterOnlySections(),
            // How the replication is doing: a counter shows it in its top bar.
            'posSync'=> Pos::isClient() ? $this->syncStatus() : null,
        ];
    }

    /**
     * The state of the replication of this counter.
     *
     * @return array<string, mixed>
     */
    protected function syncStatus(): array
    {
        try {
            return app(\App\Services\Pos\ClientSyncService::class)->status();
        } catch (\Throwable $e) {
            return [
                'configured' => false,
                'pending_sales' => 0,
                'pending_contacts' => 0,
                'pending_cash_logs' => 0,
                'failed_sales' => 0,
                'watermark' => null,
                'last_pull' => null,
                'last_push' => null,
                'last_error' => null,
            ];
        }
    }
}
