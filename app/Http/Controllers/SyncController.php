<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Contact;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Charge;
use App\Models\Collection;
use App\Support\Charges\ChargePresenter;
use App\Support\Charges\SaleAdjustmentPresenter;
use App\Models\CustomField;
use App\Models\PaymentMethod;
use App\Models\Register;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * SyncController - Mobile sync contract
 *
 * This controller provides normalized pull and push endpoints consumed by the
 * infoshop mobile POS apps (originally infoshop-rnexpo; now also infoshop_flutter).
 * All endpoints are gated by Sanctum (auth:sanctum) — no static API key.
 * Only includes endpoints actively used by the mobile apps for optimal performance.
 *
 * Endpoints:
 * - GET /api/sync/health - Health check
 * - GET /api/sync?table=products - Product master data
 * - GET /api/sync?table=batches - Batch pricing/cost data
 * - GET /api/sync?table=stocks&store_id=1 - Store-specific stock quantities
 * - GET /api/sync?table=contacts - Customer/vendor contacts
 * - GET /api/sync?table=settings - Application settings
 * - GET /api/sync?table=stores - Store information
 * - GET /api/sync?table=charges - Taxes/fees/discounts
 * - GET /api/sync?table=collections - Collections (categories, brands, tags)
 * - GET /api/sync?table=collection_product - Collection-Product pivot table
 */
class SyncController extends Controller
{
    /**
     * Settings that point at an uploaded picture on the public disk.
     *
     * They are stored as `storage/<path>` in the settings table and synced to
     * the counters with the settings; the files themselves ride along in the
     * file list so the counters can show them.
     */
    private const IMAGE_SETTINGS = ['shop_logo', 'app_icon'];

    /**
     * Allowed tables for sync endpoints
     * Only includes tables actively used by RN Expo app
     */
    private const ALLOWED_TABLES = [
        'unit_types', // Product/inventory units of measure
        'products',   // Product master data
        'batches',    // Batch pricing/cost
        'stocks',     // Store quantities
        'contacts',   // Customers/vendors
        'settings',   // Application settings
        'stores',     // Store information
        'charges',    // Taxes/fees/discounts
        'payment_methods', // Configurable payment methods
        'custom_fields', // Configurable custom fields
        'sales',      // Sales/invoices (read-only for display)
        'collections', // Collections (categories, brands, tags)
        'collection_product', // Collection-Product pivot table
        'registers',   // The invoice series (one per counter)
        'users',       // The staff of the shop (a counter logs them in)
        'roles',       // The roles of the staff
        'permissions', // The permissions the navigation checks
        'role_has_permissions', // What each role is allowed to do
        'model_has_roles', // Which role a member of the staff has
        'shifts',      // Cashier shift sessions and their reports
        'held_carts',  // Parked carts shared across counters of a store
        'loyalty_point_transactions', // Loyalty earn/redeem ledger
    ];

    /**
     * Health check endpoint
     * GET /api/sync/health
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function healthCheck()
    {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
            // The clock of the shop. A counter compares it with its own: the
            // two must agree, or the same sale falls on different days in
            // their reports.
            'timezone' => \App\Helpers\Pos::timezone(),
            'version' => config('version.version'),
            'sync_protocol' => config('version.sync_protocol'),
        ]);
    }

    /**
     * Verify sync configuration endpoint
     * GET /api/sync/verify
     *
     * This endpoint is used by mobile apps to verify that the sync URL is correct
     * and that the server is reachable before saving configuration.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function verify(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'status' => 'success',
            'message' => 'Sync API is reachable and working correctly',
            // Who the token belongs to, so a client can say "token valid
            // (as <user>)" instead of only "token valid".
            'user' => [
                'name' => $user?->name,
                'user_name' => $user?->user_name,
                'email' => $user?->email,
            ],
            'client_id' => $user?->currentAccessToken()?->getAttribute('client_id'),
            'server_time' => now()->toIso8601String(),
            'timestamp' => (int) (now()->getTimestamp() * 1000),
            'timezone' => \App\Helpers\Pos::timezone(),
            'version' => config('version.version'),
            'sync_protocol' => config('version.sync_protocol'),
        ]);
    }

    /**
     * Main fetch endpoint - routes to specific data handlers
     * GET /api/sync?table={products|batches|stocks|contacts|settings|stores|charges}&last_sync={timestamp}&store_id={id}
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function fetch(Request $request)
    {
        $table = $request->query('table');

        if (!$table || !in_array($table, self::ALLOWED_TABLES)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid table. Allowed: ' . implode(', ', self::ALLOWED_TABLES),
            ], 400);
        }

        return match($table) {
            'unit_types' => $this->getUnitTypes(),
            'products' => $this->getProductsOnly($request),
            'batches' => $this->getBatches($request),
            'stocks' => $this->getStocksOnly($request),
            'contacts' => $this->getContacts($request),
            'settings' => $this->getSettings($request),
            'stores' => $this->getStores($request),
            'charges' => $this->getCharges($request),
            'payment_methods' => $this->getPaymentMethods($request),
            'custom_fields' => $this->getCustomFields($request),
            'sales' => $this->getSales($request),
            'collections' => $this->getCollections($request),
            'collection_product' => $this->getCollectionProduct($request),
            'registers' => $this->getRegisters($request),
            'users' => $this->getUsers($request),
            'roles' => $this->getRoles($request),
            'permissions' => $this->getPermissions($request),
            'role_has_permissions' => $this->getRoleHasPermissions($request),
            'model_has_roles' => $this->getModelHasRoles($request),
            'shifts' => $this->getShifts($request),
            'held_carts' => $this->getHeldCarts($request),
            'loyalty_point_transactions' => $this->getLoyaltyTransactions($request),
        };
    }

    /**
     * Get products only (normalized - master data without batches/stocks)
     * Returns core product information without pricing or inventory
     * 
     * Query params:
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getUnitTypes()
    {
        $rows = \App\Models\UnitType::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn ($unit) => [
                'id' => $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
                'allow_decimal' => (bool) $unit->allow_decimal,
                'is_active' => (bool) $unit->is_active,
                'sort_order' => (int) $unit->sort_order,
                'created_at' => $unit->created_at?->toIso8601String(),
                'updated_at' => $unit->updated_at?->toIso8601String(),
            ]);

        return response()->json([
            'status' => 'success',
            'data' => $rows,
            'count' => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    private function getProductsOnly(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = Product::query()
            ->select([
                'id', 'name', 'description', 'sku', 'barcode', 'image_url',
                'unit', 'unit_type_id', 'brand_id', 'category_id', 'product_type', 'quantity',
                'alert_quantity', 'is_stock_managed', 'is_active', 'is_featured',
                'discount', 'meta_data', 'attachment_id', 'updated_at',
            ])
            ->where('is_active', 1);

        if ($lastSync) {
            $query->where('updated_at', '>=', $lastSync);
        }

        $products = $query->get()->map(fn ($product) => [
            'id'              => $product->id,
            'name'            => $product->name,
            'description'     => $product->description,
            'sku'             => $product->sku,
            'barcode'         => $product->barcode,
            'image_url'       => $product->image_url ? Storage::url($product->image_url) : null,
            // The path as it is stored, for a client that keeps its own copy
            // of the data: the url above points at this master.
            'image_path'      => $product->image_url,
            'unit'            => $product->unit,
            'unit_type_id'    => $product->unit_type_id,
            'brand_id'        => $product->brand_id,
            'category_id'     => $product->category_id,
            'product_type'    => $product->product_type,
            'quantity'        => (float) $product->quantity,
            'alert_quantity'  => (int) $product->alert_quantity,
            'is_stock_managed' => (bool) $product->is_stock_managed,
            'is_active'       => (bool) $product->is_active,
            'is_featured'     => (bool) $product->is_featured,
            'discount'        => (float) $product->discount,
            'meta_data'       => $product->meta_data,
            'attachment_id'   => $product->attachment_id,
            'updated_at'      => $product->updated_at->toIso8601String(),
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $products,
            'count'     => count($products),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get batches only (normalized - batch pricing/cost data)
     * Returns pricing, cost, and batch-specific information
     * 
     * Query params:
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getBatches(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = ProductBatch::query()
            ->select([
                'id AS batch_id', 'product_id', 'contact_id', 'batch_number',
                'expiry_date', 'cost', 'price', 'discount', 'discount_percentage',
                'is_active', 'is_featured', 'updated_at',
            ])
            ->where('is_active', 1);

        if ($lastSync) {
            $query->where('updated_at', '>=', $lastSync);
        }

        $batches = $query->get()->map(fn ($batch) => [
            'batch_id'            => $batch->batch_id,
            'product_id'          => $batch->product_id,
            'contact_id'          => $batch->contact_id,
            'batch_number'        => $batch->batch_number,
            'expiry_date'         => $batch->expiry_date ? Carbon::parse($batch->expiry_date)->toIso8601String() : null,
            'cost'                => (float) $batch->cost,
            'price'               => (float) $batch->price,
            'discount'            => (float) $batch->discount,
            'discount_percentage' => (float) $batch->discount_percentage,
            'is_active'           => (bool) $batch->is_active,
            'is_featured'         => (bool) $batch->is_featured,
            'updated_at'          => $batch->updated_at->toIso8601String(),
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $batches,
            'count'     => count($batches),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get stocks only (normalized - store-level quantities)
     * Returns quantity information per batch per store
     * 
     * Query params:
     * - store_id (optional): Filter stocks by specific store
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getStocksOnly(Request $request)
    {
        $storeId = $request->query('store_id');
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = ProductStock::query()
            ->select(['id', 'batch_id', 'product_id', 'store_id', 'quantity', 'updated_at']);

        if ($storeId) {
            $query->where('store_id', $storeId);
        }

        if ($lastSync) {
            $query->where('updated_at', '>=', $lastSync);
        }

        $stocks = $query->get()->map(fn ($stock) => [
            'id'         => $stock->id,
            'batch_id'   => $stock->batch_id,
            'product_id' => $stock->product_id,
            'store_id'   => $stock->store_id,
            'quantity'   => (float) $stock->quantity,
            'updated_at' => $stock->updated_at->toIso8601String(),
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $stocks,
            'count'     => count($stocks),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get contacts (customers and vendors)
     * Returns contact information including balance and loyalty points
     * 
     * Query params:
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getContacts(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = Contact::query();

        if ($lastSync) {
            $query->whereRaw('updated_at >= ?', [$lastSync->toDateTimeString()]);
        }

        $contacts = $query->get()->map(function ($contact) {
            return [
                'id' => (string) $contact->id,
                'name' => $contact->name,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'type' => $contact->type ?? 'customer',
                'address' => $contact->address,
                'balance' => (float) ($contact->balance ?? 0),
                'loyalty_points' => $contact->loyalty_points ?? null,
                'whatsapp' => $contact->whatsapp ?? null,
                'meta_data' => $contact->meta_data,
                // A counter that created this contact itself carries its sync id
                // along, so the counter can recognise its own copy.
                'sync_id' => $contact->sync_id ?? null,
                'updated_at' => $contact->updated_at instanceof Carbon
                    ? $contact->updated_at->toIso8601String()
                    : Carbon::parse($contact->updated_at)->toIso8601String(),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $contacts,
            'count' => $contacts->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get settings (application settings)
     * Returns all application settings including store-specific configurations
     *
     * Query params:
     * - store_id (optional): Filter settings by specific store
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getSettings(Request $request)
    {
        $storeId = $request->query('store_id');
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = Setting::query();

        // Filter by store if provided
        if ($storeId) {
            $query->where(function($q) use ($storeId) {
                $q->where('store_id', $storeId)
                  ->orWhereNull('store_id');
            });
        }

        if ($lastSync) {
            $query->whereRaw('updated_at >= ?', [$lastSync->toDateTimeString()]);
        }

        $settings = $query->get()->map(function ($setting) {
            // Parse JSON meta_value if it's a string
            $metaValue = $setting->meta_value;
            if (is_string($metaValue)) {
                $decoded = json_decode($metaValue, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $metaValue = $decoded;
                }
            }

            return [
                'id' => $setting->id,
                'meta_key' => $setting->meta_key,
                'meta_value' => $metaValue,
                'store_id' => $setting->store_id,
                'updated_at' => $setting->updated_at instanceof Carbon
                    ? $setting->updated_at->toIso8601String()
                    : Carbon::parse($setting->updated_at)->toIso8601String(),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $settings,
            'count' => $settings->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get stores (branch/location information)
     * Returns all store/location information
     *
     * Query params:
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getStores(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = Store::query();

        if ($lastSync) {
            $query->whereRaw('updated_at >= ?', [$lastSync->toDateTimeString()]);
        }

        $stores = $query->get()->map(function ($store) {
            return [
                'id' => $store->id,
                'name' => $store->name,
                'address' => $store->address,
                'contact_number' => $store->contact_number,
                'sale_prefix' => $store->sale_prefix,
                'current_sale_number' => $store->current_sale_number,
                'updated_at' => $store->updated_at instanceof Carbon
                    ? $store->updated_at->toIso8601String()
                    : Carbon::parse($store->updated_at)->toIso8601String(),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $stores,
            'count' => $stores->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get charges (taxes, fees, discounts)
     * Returns charge information for POS calculations
     *
     * Query params:
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getCharges(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = Charge::query()->where('is_active', 1);

        if ($lastSync) {
            $query->where('updated_at', '>=', $lastSync);
        }

        $charges = $query->get()->map(fn (Charge $charge) => ChargePresenter::sync($charge));

        return response()->json([
            'status'    => 'success',
            'data'      => $charges,
            'count'     => count($charges),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get payment methods.
     *
     * All methods, including inactive ones, are sent so a counter can still
     * display historical transaction labels and know what is active.
     */
    private function getPaymentMethods(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));

        $query = PaymentMethod::query()->ordered();

        if ($lastSync) {
            $query->where('updated_at', '>=', $lastSync);
        }

        $methods = $query->get()->map(fn (PaymentMethod $method) => [
            'id' => $method->id,
            'key' => $method->key,
            'name' => $method->name,
            'behavior' => $method->behavior,
            'requires_reference' => (bool) $method->requires_reference,
            'reference_label' => $method->reference_label,
            'icon' => $method->icon,
            'color' => $method->color,
            'is_active' => (bool) $method->is_active,
            'show_in_pos' => (bool) $method->show_in_pos,
            'sort_order' => (int) $method->sort_order,
            'is_system' => (bool) $method->is_system,
            'updated_at' => $method->updated_at?->toIso8601String(),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $methods,
            'count' => $methods->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get the custom field definitions.
     *
     * The master owns the builder. Every definition goes to the counter so
     * its forms ask for the same fields and its receipts/pages can label them.
     */
    private function getCustomFields(Request $request)
    {
        $fields = CustomField::query()->ordered()->get()->map(fn (CustomField $field) => [
            'id' => $field->id,
            'entity' => $field->entity,
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type,
            'options' => is_array($field->options) ? array_values($field->options) : [],
            'placeholder' => $field->placeholder,
            'help_text' => $field->help_text,
            'default_value' => $field->default_value,
            'is_required' => (bool) $field->is_required,
            'is_active' => (bool) $field->is_active,
            'sort_order' => (int) $field->sort_order,
            'updated_at' => $field->updated_at?->toIso8601String(),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $fields,
            'count' => $fields->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get collections (categories, brands, tags)
     * Returns collection information including hierarchical structure
     *
     * Query params:
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     * - collection_type (optional): Filter by type (category, brand, tag)
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getCollections(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));
        $collectionType = $request->query('collection_type');

        $query = Collection::query();

        if ($lastSync) {
            $query->where('updated_at', '>=', $lastSync);
        }

        if ($collectionType) {
            $query->where('collection_type', $collectionType);
        }

        $collections = $query->get()->map(fn ($collection) => [
            'id'              => $collection->id,
            'collection_type' => $collection->collection_type,
            'name'            => $collection->name,
            'slug'            => $collection->slug,
            'description'     => $collection->description,
            'parent_id'       => $collection->parent_id,
            'updated_at'      => $collection->updated_at->toIso8601String(),
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $collections,
            'count'     => count($collections),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get collection-product pivot table
     * Returns many-to-many relationships between collections and products
     *
     * Query params:
     * - last_sync (optional): Unix timestamp in milliseconds for incremental sync
     * - collection_id (optional): Filter by specific collection
     * - product_id (optional): Filter by specific product
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getCollectionProduct(Request $request)
    {
        $lastSync = $this->parseTimestamp($request->query('last_sync'));
        $collectionId = $request->query('collection_id');
        $productId = $request->query('product_id');

        $query = DB::table('collection_product');

        if ($lastSync) {
            $query->whereRaw('updated_at >= ?', [$lastSync->toDateTimeString()]);
        }

        if ($collectionId) {
            $query->where('collection_id', $collectionId);
        }

        if ($productId) {
            $query->where('product_id', $productId);
        }

        $collectionProducts = $query->get()->map(function ($pivot) {
            return [
                'id' => $pivot->id,
                'collection_id' => $pivot->collection_id,
                'product_id' => $pivot->product_id,
                'updated_at' => $pivot->updated_at instanceof Carbon
                    ? $pivot->updated_at->toIso8601String()
                    : Carbon::parse($pivot->updated_at)->toIso8601String(),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $collectionProducts,
            'count' => $collectionProducts->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get the invoice counters (one per counter)
     *
     * A counter needs the counter it invoices under, and the number it has
     * handed out so far: a reinstalled counter continues where it left off.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getRegisters(Request $request)
    {
        $registerNo = $request->query('register_no');

        $query = Register::query();

        if ($registerNo) {
            $query->where('register_no', $registerNo);
        }

        $registers = $query->get()->map(fn ($register) => [
            'id'             => $register->id,
            'register_no'    => (int) $register->register_no,
            'code'           => $register->invoiceCode(),
            'store_id'       => $register->store_id,
            'label'          => $register->label,
            'prefix'         => $register->prefix,
            'current_serial' => (int) $register->current_serial,
            'status'         => $register->status,
            'sync_uuid'      => $register->sync_uuid,
            'updated_at'     => $register->updated_at->toIso8601String(),
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $registers,
            'count'     => $registers->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get the staff of the shop
     *
     * A counter logs the shop's staff in, so it needs their accounts - the
     * password hash travels with them, the counter never invents a user of its
     * own.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getUsers(Request $request)
    {
        $users = \App\Models\User::query()->get()->map(fn ($user) => [
            'id' => $user->id,
            'name' => $user->name,
            'user_name' => $user->user_name,
            'email' => $user->email,
            'password' => $user->password,
            'store_id' => $user->store_id,
            'user_role' => $user->user_role,
            'is_active' => (bool) $user->is_active,
            'updated_at' => $user->updated_at->toIso8601String(),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $users,
            'count' => $users->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get the roles the staff has
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getModelHasRoles(Request $request)
    {
        $rows = DB::table('model_has_roles')->get()->map(fn ($row) => [
            'role_id' => $row->role_id,
            'model_id' => $row->model_id,
            'model_type' => $row->model_type,
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $rows,
            'count' => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get the roles of the staff
     *
     * A counter needs the roles as well: the roles decide what a member of the
     * staff is allowed to do, and the roles of the staff point at them.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getRoles(Request $request)
    {
        $rows = DB::table('roles')->get()->map(fn ($row) => [
            'id'         => $row->id,
            'name'       => $row->name,
            'guard_name' => $row->guard_name,
            'requires_open_shift' => (bool) ($row->requires_open_shift ?? false),
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $rows,
            'count'     => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get the permissions the roles point at.
     */
    private function getPermissions(Request $request)
    {
        $rows = DB::table('permissions')->get()->map(fn ($row) => [
            'id'         => (int) $row->id,
            'name'       => $row->name,
            'guard_name' => $row->guard_name,
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $rows,
            'count'     => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get what each role is allowed to do.
     */
    private function getRoleHasPermissions(Request $request)
    {
        $rows = DB::table('role_has_permissions')->get()->map(fn ($row) => [
            'permission_id' => (int) $row->permission_id,
            'role_id'       => (int) $row->role_id,
        ]);

        return response()->json([
            'status'    => 'success',
            'data'      => $rows,
            'count'     => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Get sales (invoices/transactions) - read-only for display
     * Returns sales with items and payment transactions
     *
     * Query params:
     * - page (optional): Page number (default: 1)
     * - per_page (optional): Items per page (default: 50, max: 100)
     * - store_id (optional): Filter by specific store
     * - date_from (optional): Filter sales from date (ISO 8601 or timestamp)
     * - date_to (optional): Filter sales to date (ISO 8601 or timestamp)
     * - status (optional): Filter by status (completed, pending, cancelled)
     * - sync_id (optional): Filter by mobile sync_id (for deduplication)
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    private function getShifts(Request $request)
    {
        $storeId = $request->query('store_id');

        $rows = \App\Models\Shift::withTrashed()
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->orderBy('id')
            ->get()
            ->map(fn ($shift) => [
                'sync_id' => $shift->sync_id,
                'user_id' => $shift->user_id,
                'store_id' => $shift->store_id,
                'register_id' => $shift->register_id,
                'opened_at' => $shift->opened_at?->toDateTimeString(),
                'closed_at' => $shift->closed_at?->toDateTimeString(),
                'opening_float' => (float) $shift->opening_float,
                'expected_cash' => $shift->expected_cash !== null ? (float) $shift->expected_cash : null,
                'counted_cash' => $shift->counted_cash !== null ? (float) $shift->counted_cash : null,
                'variance' => $shift->variance !== null ? (float) $shift->variance : null,
                'closing_note' => $shift->closing_note,
                'status' => $shift->status,
                'created_at' => $shift->created_at?->toDateTimeString(),
                'updated_at' => $shift->updated_at?->toDateTimeString(),
                'deleted_at' => $shift->deleted_at?->toDateTimeString(),
            ]);

        return response()->json([
            'status' => 'success',
            'data' => $rows,
            'count' => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    private function getHeldCarts(Request $request)
    {
        $storeId = $request->query('store_id');

        $rows = \App\Models\HeldCart::withTrashed()
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->orderBy('id')
            ->get()
            ->map(fn ($cart) => [
                'sync_id' => $cart->sync_id,
                'store_id' => $cart->store_id,
                'register_id' => $cart->register_id,
                'user_id' => $cart->user_id,
                'contact_id' => $cart->contact_id,
                'label' => $cart->label,
                'note' => $cart->note,
                'items' => $cart->items,
                'charges' => $cart->charges ?? [],
                'discount' => (float) ($cart->discount ?? 0),
                'item_count' => (int) $cart->item_count,
                'total' => (float) $cart->total,
                'deposit' => (float) $cart->deposit,
                'status' => $cart->status,
                'expires_at' => $cart->expires_at?->toDateTimeString(),
                'resumed_at' => $cart->resumed_at?->toDateTimeString(),
                'created_at' => $cart->created_at?->toDateTimeString(),
                'updated_at' => $cart->updated_at?->toDateTimeString(),
                'deleted_at' => $cart->deleted_at?->toDateTimeString(),
            ]);

        return response()->json([
            'status' => 'success',
            'data' => $rows,
            'count' => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    private function getLoyaltyTransactions(Request $request)
    {
        $storeId = $request->query('store_id');

        $rows = \App\Models\LoyaltyPointTransaction::query()
            ->whereNotNull('sync_id')
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->orderBy('id')
            ->get()
            ->map(fn ($transaction) => [
                'sync_id' => $transaction->sync_id,
                'contact_id' => (int) $transaction->contact_id,
                'store_id' => (int) $transaction->store_id,
                'points' => (float) $transaction->points,
                'type' => $transaction->type,
                'description' => $transaction->description,
                'expires_at' => $transaction->expires_at?->toDateTimeString(),
                'created_by' => $transaction->created_by,
                'created_at' => $transaction->created_at?->toDateTimeString(),
                'updated_at' => $transaction->updated_at?->toDateTimeString(),
            ]);

        return response()->json([
            'status' => 'success',
            'data' => $rows,
            'count' => $rows->count(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function pushLoyaltyTransactions(Request $request)
    {
        $transactions = $request->input('loyalty_transactions', []);
        $synced = [];
        $errors = [];

        foreach ($transactions as $data) {
            $syncId = $data['sync_id'] ?? null;

            try {
                if (empty($syncId)) {
                    $errors[] = ['sync_id' => null, 'error' => 'The loyalty transaction carries no sync id.'];
                    continue;
                }

                $existing = \App\Models\LoyaltyPointTransaction::where('sync_id', $syncId)->first();

                if ($existing) {
                    $synced[] = [
                        'sync_id' => $syncId,
                        'transaction_id' => $existing->id,
                        'duplicate' => true,
                    ];
                    continue;
                }

                $contact = \App\Models\Contact::whereKey($data['contact_id'] ?? 0)->lockForUpdate()->first();

                if (! $contact || (int) $contact->id === 1) {
                    $errors[] = ['sync_id' => $syncId, 'error' => 'The customer of this loyalty transaction is not on the master.'];
                    continue;
                }

                $transaction = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $syncId, $contact) {
                    $points = (float) ($data['points'] ?? 0);

                    $transaction = \App\Models\LoyaltyPointTransaction::create([
                        'contact_id' => $contact->id,
                        'store_id' => $data['store_id'] ?? 1,
                        'points' => $points,
                        'type' => $data['type'] ?? 'manual_adjustment',
                        'description' => $data['description'] ?? null,
                        'expires_at' => ! empty($data['expires_at']) ? \Carbon\Carbon::parse($data['expires_at']) : null,
                        'reference_id' => null,
                        'sync_id' => $syncId,
                        'created_by' => $data['created_by'] ?? auth()->id() ?? 1,
                    ]);

                    $newBalance = max(0, (float) $contact->loyalty_points + $points);
                    $contact->loyalty_points = $newBalance;
                    $contact->loyalty_points_balance = $newBalance;
                    $contact->save();

                    return $transaction;
                });

                $synced[] = [
                    'sync_id' => $syncId,
                    'transaction_id' => $transaction->id,
                    'duplicate' => false,
                ];
            } catch (\Throwable $e) {
                \Log::error('SyncController pushLoyaltyTransactions error', [
                    'sync_id' => $data['sync_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                $errors[] = ['sync_id' => $data['sync_id'] ?? null, 'error' => $e->getMessage()];
            }
        }

        return response()->json([
            'status' => 'success',
            'synced' => $synced,
            'errors' => $errors,
            'synced_count' => count($synced),
            'error_count' => count($errors),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function pushShifts(Request $request)
    {
        $shifts = $request->input('shifts', []);
        $synced = [];
        $errors = [];

        foreach ($shifts as $data) {
            $syncId = $data['sync_id'] ?? null;

            try {
                if (empty($syncId)) {
                    $errors[] = ['sync_id' => null, 'error' => 'The shift carries no sync id.'];
                    continue;
                }

                $shift = \App\Models\Shift::withTrashed()->where('sync_id', $syncId)->first()
                    ?? new \App\Models\Shift();

                $shift->fill([
                    'user_id' => $data['user_id'] ?? null,
                    'store_id' => $data['store_id'] ?? null,
                    'register_id' => $data['register_id'] ?? null,
                    'opened_at' => $data['opened_at'] ?? now(),
                    'closed_at' => $data['closed_at'] ?? null,
                    'opening_float' => $data['opening_float'] ?? 0,
                    'expected_cash' => $data['expected_cash'] ?? null,
                    'counted_cash' => $data['counted_cash'] ?? null,
                    'variance' => $data['variance'] ?? null,
                    'closing_note' => $data['closing_note'] ?? null,
                    'status' => $data['status'] ?? 'open',
                ]);
                $shift->sync_id = $syncId;
                $shift->synced_at = now();
                $shift->deleted_at = ! empty($data['deleted_at']) ? \Illuminate\Support\Carbon::parse($data['deleted_at']) : null;
                $shift->saveQuietly();

                $synced[] = [
                    'sync_id' => $syncId,
                    'shift_id' => $shift->id,
                    'duplicate' => false,
                ];
            } catch (\Throwable $e) {
                \Log::error('SyncController pushShifts error', [
                    'sync_id' => $data['sync_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                $errors[] = ['sync_id' => $data['sync_id'] ?? null, 'error' => $e->getMessage()];
            }
        }

        return response()->json([
            'status' => 'success',
            'synced' => $synced,
            'errors' => $errors,
            'synced_count' => count($synced),
            'error_count' => count($errors),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function pushHeldCarts(Request $request)
    {
        $carts = $request->input('held_carts', []);
        $synced = [];
        $errors = [];

        foreach ($carts as $data) {
            $syncId = $data['sync_id'] ?? null;

            try {
                if (empty($syncId)) {
                    $errors[] = ['sync_id' => null, 'error' => 'The held cart carries no sync id.'];
                    continue;
                }

                $cart = \App\Models\HeldCart::withTrashed()->where('sync_id', $syncId)->first()
                    ?? new \App\Models\HeldCart();

                $cart->fill([
                    'store_id' => $data['store_id'] ?? null,
                    'register_id' => $data['register_id'] ?? null,
                    'user_id' => $data['user_id'] ?? null,
                    'contact_id' => $data['contact_id'] ?? null,
                    'label' => $data['label'] ?? null,
                    'note' => $data['note'] ?? null,
                    'items' => $data['items'] ?? [],
                    'charges' => $data['charges'] ?? [],
                    'discount' => $data['discount'] ?? 0,
                    'item_count' => $data['item_count'] ?? 0,
                    'total' => $data['total'] ?? 0,
                    'deposit' => $data['deposit'] ?? 0,
                    'status' => $data['status'] ?? 'held',
                    'expires_at' => $data['expires_at'] ?? null,
                    'resumed_at' => $data['resumed_at'] ?? null,
                ]);
                $cart->sync_id = $syncId;
                $cart->synced_at = now();
                $cart->deleted_at = ! empty($data['deleted_at']) ? \Illuminate\Support\Carbon::parse($data['deleted_at']) : null;
                $cart->saveQuietly();

                $synced[] = [
                    'sync_id' => $syncId,
                    'held_cart_id' => $cart->id,
                    'duplicate' => false,
                ];
            } catch (\Throwable $e) {
                \Log::error('SyncController pushHeldCarts error', [
                    'sync_id' => $data['sync_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                $errors[] = ['sync_id' => $data['sync_id'] ?? null, 'error' => $e->getMessage()];
            }
        }

        return response()->json([
            'status' => 'success',
            'synced' => $synced,
            'errors' => $errors,
            'synced_count' => count($synced),
            'error_count' => count($errors),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    private function getSales(Request $request)
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(1, (int) $request->query('per_page', 50)));
        $storeId = $request->query('store_id');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $status = $request->query('status');
        $syncId = $request->query('sync_id');

        $query = \App\Models\Sale::query()
            ->select([
                'id', 'reference_id', 'invoice_number', 'sync_id', 'store_id',
                'contact_id', 'register_id', 'created_at', 'updated_at', 'total_amount',
                'total_charge_amount', 'discount', 'amount_received',
                'profit_amount', 'status', 'payment_status', 'note', 'meta_data',
            ])
            ->with(['items.product', 'transactions', 'adjustments'])
            ->orderBy('created_at', 'desc');

        // A counter sees its own book: the sales it is invoiced under. It has
        // no use for the sales of the other counters - it would be carrying a
        // copy of the whole shop to show what it already sold itself. A
        // member of the staff (the owner's phone, the shop's report) has no
        // register and keeps the whole view.
        $register = \App\Helpers\Pos::registerForCurrentToken();

        if ($register) {
            $query->where('register_id', $register->id);
        }

        if ($storeId) {
            $query->where('store_id', $storeId);
        }

        if ($dateFrom) {
            $parsed = $this->parseTimestamp($dateFrom);
            if ($parsed) $query->where('created_at', '>=', $parsed);
        }

        if ($dateTo) {
            $parsed = $this->parseTimestamp($dateTo);
            if ($parsed) $query->where('created_at', '<=', $parsed);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($syncId) {
            $query->where('sync_id', $syncId);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $sales = $paginator->getCollection()->map(fn ($sale) => [
            'sale_id'             => $sale->id,
            'reference_id'        => $sale->reference_id,
            'invoice_number'      => $sale->invoice_number,
            'sync_id'             => $sale->sync_id,
            'store_id'            => $sale->store_id,
            'contact_id'          => $sale->contact_id,
            'sale_date'           => $sale->created_at->toIso8601String(),
            'sale_time'           => $sale->created_at->format('H:i:s'),
            'total_amount'        => (float) $sale->total_amount,
            'total_charge_amount' => (float) ($sale->total_charge_amount ?? 0),
            'discount'            => (float) ($sale->discount ?? 0),
            'amount_received'     => (float) ($sale->amount_received ?? 0),
            'profit_amount'       => (float) ($sale->profit_amount ?? 0),
            'status'              => $sale->status,
            'payment_status'      => $sale->payment_status,
            'note'                => $sale->note,
            'meta_data'           => $sale->meta_data,
            'updated_at'          => $sale->updated_at->toIso8601String(),
            'items'               => $sale->items->map(fn ($item) => [
                'sale_item_id'  => $item->id,
                'sale_id'       => $item->sale_id,
                'item_type'     => $item->item_type ?? 'product',
                'product_id'    => $item->product_id,
                'batch_id'      => $item->batch_id,
                'charge_id'     => $item->charge_id,
                'description'   => $item->description ?? $item->product?->name,
                'quantity'      => (float) ($item->quantity ?? 0),
                'free_quantity' => (float) ($item->free_quantity ?? 0),
                'is_free'       => (bool) ($item->is_free ?? false),
                'unit_price'    => (float) ($item->unit_price ?? 0),
                'unit_cost'     => (float) ($item->unit_cost ?? 0),
                'discount'      => (float) ($item->discount ?? 0),
                'flat_discount' => (float) ($item->flat_discount ?? 0),
                'charge_type'   => $item->charge_type,
                'rate_value'    => $item->rate_value ? (float) $item->rate_value : null,
                'rate_type'     => $item->rate_type,
                'base_amount'   => $item->base_amount ? (float) $item->base_amount : null,
            ]),
            'adjustments'         => $sale->adjustments
                ->map(fn ($adjustment) => SaleAdjustmentPresenter::forSale($adjustment))
                ->values(),
            'transactions'        => $sale->transactions->map(fn ($txn) => [
                'transaction_id'   => $txn->id,
                'sales_id'         => $txn->sales_id,
                'store_id'         => $txn->store_id,
                'contact_id'       => $txn->contact_id,
                'transaction_date' => $txn->created_at->toIso8601String(),
                'amount'           => (float) $txn->amount,
                'payment_method'   => $txn->payment_method,
                'transaction_type' => $txn->transaction_type,
                'note'             => $txn->note,
                'reference'        => $txn->reference ?? null,
            ]),
        ]);

        return response()->json([
            'status'     => 'success',
            'data'       => $sales,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'last_page'    => $paginator->lastPage(),
                'has_more'     => $paginator->hasMorePages(),
            ],
            'timestamp'  => now()->toIso8601String(),
        ]);
    }

    /**
     * Push sales from mobile POS to backend
     * Creates sales one by one using POSController::checkout()
     *
     * POST /api/sync/sales
     * Body: {
     *   "store_id": 1,
     *   "sales": [
     *     { ...sale payload... }
     *   ]
     * }
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function pushSales(Request $request)
    {
        $storeId = $request->input('store_id');
        $sales = $request->input('sales', []);

        $this->rememberTillClock($request);

        $synced = [];
        $errors = [];

        foreach ($sales as $saleData) {
            try {
                $syncId = $saleData['sync_id'] ?? null;

                // Check if sale with this sync_id already exists (deduplication)
                if ($syncId) {
                    $existingSale = \App\Models\Sale::where('sync_id', $syncId)->first();

                    if ($existingSale) {
                        // Already synced - return existing info (idempotent)
                        $synced[] = [
                            'sync_id' => $syncId,
                            'sale_id' => $existingSale->id,
                            'invoice_number' => $existingSale->invoice_number,
                            'message' => 'Sale already exists (duplicate sync)'
                        ];
                        continue; // Skip to next sale
                    }
                }

                // A return points at the sale it returns, and the master has
                // to point at its own copy of it: the charges of the
                // original sale are reversed against it, and the report has
                // to show which sale was returned.
                if (! empty($saleData['return_sale'])) {
                    $referenceId = $this->masterSaleIdForReturn($saleData);

                    if (! $referenceId) {
                        // The sale it returns is not on the master (yet).
                        $errors[] = [
                            'sync_id' => $syncId,
                            'error' => 'The sale it returns is not on the master yet.',
                            'code' => 'return_reference_missing',
                        ];

                        continue;
                    }

                    $saleData['return_sale_id'] = $referenceId;
                }

                // A sale pushed from a counter already handled loyalty on the
                // counter. The master copies the figures and does not redeem
                // or award the points a second time.
                if (! empty($saleData['shift_sync_id'])) {
                    $shift = \App\Models\Shift::where('sync_id', $saleData['shift_sync_id'])->first();
                    if ($shift) {
                        $saleData['shift_id'] = $shift->id;
                    }
                }

                // Create new request with sale data
                $saleRequest = new Request($saleData);
                $saleRequest->merge(['store_id' => $storeId, 'from_sync' => true]);

                // REUSE POSController::checkout() - NO REDUNDANCY!
                $posController = new \App\Http\Controllers\POSController();
                $response = $posController->checkout($saleRequest);

                $responseData = $response->getData(true);

                if (isset($responseData['status']) && $responseData['status'] === 'success') {
                    $saleId = $responseData['sale_id'] ?? null;

                    // Fetch the server-generated invoice_number from the DB
                    $invoiceNumber = null;
                    if ($saleId) {
                        $saleRecord = \App\Models\Sale::find($saleId);
                        $invoiceNumber = $saleRecord?->invoice_number;
                    }

                    $synced[] = [
                        'sync_id' => $syncId,
                        'sale_id' => $saleId,
                        'invoice_number' => $invoiceNumber,
                        'duplicate' => (bool) ($responseData['duplicate'] ?? false),
                        'message' => $responseData['message'] ?? 'Sale created successfully'
                    ];
                } else {
                    // POSController returns {'error': '...'} on failure (not 'message')
                    $errMsg = $responseData['error']
                        ?? $responseData['message']
                        ?? json_encode($responseData);

                    \Log::warning('SyncController pushSales: checkout returned non-success', [
                        'sync_id' => $syncId,
                        'response' => $responseData,
                    ]);

                    $errors[] = [
                        'sync_id' => $syncId,
                        'error' => $errMsg,
                        // A machine-readable reason, when there is one: the
                        // client tells a permanent refusal from a transient
                        // failure. A sale is never refused for want of stock.
                        'code' => $responseData['code'] ?? null,
                        'status' => $response->getStatusCode(),
                    ];
                }

            } catch (\Exception $e) {
                \Log::error('SyncController pushSales error', [
                    'sync_id' => $saleData['sync_id'] ?? null,
                    'error' => $e->getMessage(),
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                    'saleData' => $saleData, // Log the actual data for debugging
                ]);

                $errors[] = [
                    'sync_id' => $saleData['sync_id'] ?? null,
                    'error' => $e->getMessage() ?: 'Unknown error: ' . get_class($e)
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'synced' => $synced,
            'errors' => $errors,
            'synced_count' => count($synced),
            'error_count' => count($errors),
            'timestamp' => now()->toIso8601String()
        ]);
    }

    /**
     * Push the contacts a counter created itself to the master.
     *
     * A counter may add a customer while the master cannot be reached. The
     * contact is created locally and pushed later; the master keeps the sync
     * id, so a retried push never creates the customer twice.
     *
     * POST /api/sync/contacts
     * Body: { "contacts": [ { "sync_id": "...", "name": "...", ... } ] }
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function pushContacts(Request $request)
    {
        $contacts = $request->input('contacts', []);

        $this->rememberTillClock($request);

        $synced = [];
        $errors = [];

        foreach ($contacts as $contactData) {
            $syncId = $contactData['sync_id'] ?? null;

            try {
                if (empty($syncId)) {
                    $errors[] = [
                        'sync_id' => null,
                        'error' => 'The contact carries no sync id.',
                    ];

                    continue;
                }

                // The counter names the contact it means when it knows it: the id
                // the master gave the contact when it first took it, or the
                // id the master keeps for a customer the counter took over.
                $contact = null;
                $namedId = (int) ($contactData['contact_id'] ?? 0);

                if ($namedId > 0) {
                    $contact = Contact::find($namedId);
                }

                // A contact the counter created carries its sync id, so the
                // master finds it without being told.
                if (! $contact) {
                    $contact = Contact::where('sync_id', $syncId)->first();
                }

                $values = [
                    'name' => $contactData['name'] ?? 'Customer',
                    'email' => $contactData['email'] ?? null,
                    'phone' => $contactData['phone'] ?? null,
                    'whatsapp' => $contactData['whatsapp'] ?? null,
                    'address' => $contactData['address'] ?? null,
                    'type' => in_array($contactData['type'] ?? null, ['customer', 'vendor'], true)
                        ? $contactData['type']
                        : 'customer',
                ];

                // A counter that carries custom field values sends them along.
                // An older counter sends none and must not wipe the master's.
                if (array_key_exists('meta_data', $contactData)) {
                    $metaData = $contactData['meta_data'];

                    if (is_string($metaData)) {
                        $decoded = json_decode($metaData, true);
                        $metaData = is_array($decoded) ? $decoded : null;
                    }

                    $values['meta_data'] = is_array($metaData) ? $metaData : null;
                }

                if ($contact) {
                    // The balance belongs to the counter that sells on account:
                    // the master keeps its own, the sales adjust it there.
                    // So an update of a customer never touches it.
                    $contact->fill($values);
                    $contact->sync_id = $syncId;
                    $contact->save();

                    $synced[] = [
                        'sync_id' => $syncId,
                        'contact_id' => $contact->id,
                        'duplicate' => true,
                        'message' => 'Contact updated successfully',
                    ];

                    continue;
                }

                $newContact = [
                    ...$values,
                    // The balance belongs to the counter that sells on account;
                    // the master keeps its own, the sales adjust it there.
                    'balance' => 0,
                    'sync_id' => $syncId,
                ];

                // The member of the staff who took the customer down on the
                // counter. Without it the master's own stamp names the counter's
                // token owner, not the cashier who did the work.
                if (! empty($contactData['created_by'])) {
                    $newContact['created_by'] = (int) $contactData['created_by'];
                }

                $contact = Contact::create($newContact);

                $synced[] = [
                    'sync_id' => $syncId,
                    'contact_id' => $contact->id,
                    'duplicate' => false,
                    'message' => 'Contact created successfully',
                ];
            } catch (\Exception $e) {
                \Log::error('SyncController pushContacts error', [
                    'sync_id' => $contactData['sync_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);

                $errors[] = [
                    'sync_id' => $syncId,
                    'error' => $e->getMessage() ?: 'Unknown error',
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'synced' => $synced,
            'errors' => $errors,
            'synced_count' => count($synced),
            'error_count' => count($errors),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * The change feed of the master.
     *
     * A counter that already pulled the whole table does not have to pull it
     * again: it asks for the changes that came after the last entry it
     * applied. The watermark is the id of the journal entry, so nothing
     * depends on the clocks of the two machines agreeing.
     *
     * GET /api/sync/changes?since={journal id}&limit=500
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function changes(Request $request)
    {
        $since = max(0, (int) $request->query('since', 0));
        $limit = min(500, max(1, (int) $request->query('limit', 200)));

        $rows = DB::table('sync_changes')
            ->where('id', '>', $since)
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);

        $changes = $rows->map(fn ($row) => [
            'id' => (int) $row->id,
            'table_name' => $row->table_name,
            'row_id' => (int) $row->row_id,
            'op' => $row->op,
            'payload' => $row->payload ? json_decode($row->payload, true) : null,
            'changed_at' => (string) $row->changed_at,
            'client_id' => $row->client_id,
        ])->all();

        $next = $changes === [] ? $since : (int) end($changes)['id'];

        // The newest entry of the journal. A counter that has just pulled
        // everything may jump straight to it.
        $current = (int) (DB::table('sync_changes')->max('id') ?? 0);

        // The oldest entry that is still here. A counter that stands before it
        // missed entries that were pruned, so it has to pull everything
        // again.
        $oldest = (int) (DB::table('sync_changes')->min('id') ?? 0);

        return response()->json([
            'status' => 'success',
            'data' => $changes,
            'changes' => $changes,
            'count' => count($changes),
            'next' => $next,
            'current' => $current,
            'oldest' => $oldest,
            'has_more' => $hasMore,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * The files the master keeps.
     *
     * A counter needs the pictures of the products it sells. This is the list of
     * them: the counter fetches the ones it does not have and deletes the ones
     * the master does not keep any more.
     *
     * GET /api/sync/files
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function files(Request $request)
    {
        $files = \App\Models\Attachment::query()
            ->where('attachment_type', 'image')
            ->orderBy('id')
            ->get()
            ->map(fn ($attachment) => [
                'path' => $attachment->path,
                'file_name' => $attachment->file_name,
                'size' => $attachment->size,
                'updated_at' => $attachment->updated_at?->toIso8601String(),
            ]);

        // The shop logo and the app icon are settings, not attachments: their
        // pictures are listed here as well, or the counter would hold a path
        // without the file behind it.
        $disk = Storage::disk('public');

        foreach (Setting::query()->whereIn('meta_key', self::IMAGE_SETTINGS)->get() as $setting) {
            $path = $this->settingImagePath($setting->meta_value);

            if ($path === null || ! $disk->exists($path)) {
                continue;
            }

            if ($files->contains(fn ($file) => ($file['path'] ?? null) === $path)) {
                continue;
            }

            $files->push([
                'path' => $path,
                'file_name' => basename($path),
                'size' => $disk->size($path),
                'updated_at' => $setting->updated_at?->toIso8601String(),
            ]);
        }

        $files = $files->unique('path')->values()->all();

        return response()->json([
            'status' => 'success',
            'data' => $files,
            'count' => count($files),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * One file of the master.
     *
     * The counter asks for the picture it is missing. The file is served through
     * the api and not as a public link, so a counter without a token cannot walk
     * through the master's storage.
     *
     * GET /api/sync/file?path=products/cola.jpg
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function file(Request $request)
    {
        $path = (string) $request->query('path', '');

        // A path that tries to leave the storage is refused.
        if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/')) {
            return response()->json([
                'status' => 'error',
                'message' => 'The file was not named.',
            ], 400);
        }

        if (! Storage::disk('public')->exists($path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The master does not keep that file.',
            ], 404);
        }

        return Storage::disk('public')->response($path);
    }

    /**
     * The public-disk path of a picture setting, or null when it is not one.
     *
     * Uploaded logos are saved as `storage/uploads/...` for the browser; the
     * public disk knows the file as `uploads/...`. The bundled default logo
     * lives in the public root and ships with every installation, so it needs
     * no transfer.
     */
    private function settingImagePath(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $path = ltrim(trim($value), '/');

        if (! str_starts_with($path, 'storage/')) {
            return null;
        }

        $path = substr($path, strlen('storage/'));

        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        return $path;
    }

    /**
     * Push the cash movements a counter made to the master.
     *
     * A counter that cannot reach the master keeps taking cash in and out. Those
     * movements are written down locally with a sync id of their own and
     * pushed here; the master keeps the sync id, so a retried push never
     * books the same movement twice.
     *
     * The cash a counter takes for a sale is not pushed: the master books the
     * sale and writes the cash movement down itself.
     *
     * POST /api/sync/cash-logs
     * Body: { "cash_logs": [ { "sync_id": "...", "amount": 10, ... } ] }
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function pushCashLogs(Request $request)
    {
        $logs = $request->input('cash_logs', []);

        $this->rememberTillClock($request);

        $synced = [];
        $errors = [];

        foreach ($logs as $logData) {
            $syncId = $logData['sync_id'] ?? null;

            try {
                if (empty($syncId)) {
                    $errors[] = [
                        'sync_id' => null,
                        'error' => 'The cash movement carries no sync id.',
                    ];

                    continue;
                }

                $existing = \App\Models\CashLog::where('sync_id', $syncId)->first();

                if ($existing) {
                    $synced[] = [
                        'sync_id' => $syncId,
                        'cash_log_id' => $existing->id,
                        'duplicate' => true,
                        'message' => 'Cash movement already exists (duplicate sync)',
                    ];

                    continue;
                }

                $type = $logData['transaction_type'] ?? 'cash_in';

                $register = null;
                $registerNo = $logData['register_no'] ?? null;

                if ($registerNo !== null && $registerNo !== '') {
                    $register = \App\Models\Register::where('register_no', (int) $registerNo)->first();
                }

                if (! $register && ! empty($logData['register_code'])) {
                    $code = \App\Models\Register::normaliseCode($logData['register_code']);

                    if ($code) {
                        $register = \App\Models\Register::whereRaw('UPPER(code) = ?', [$code])->first();
                    }
                }

                $shiftId = null;
                if (! empty($logData['shift_sync_id'])) {
                    $shiftId = \App\Models\Shift::where('sync_id', $logData['shift_sync_id'])->value('id');
                }

                $log = \App\Models\CashLog::create([
                    'transaction_date' => $logData['transaction_date'] ?? now()->toDateString(),
                    'transaction_type' => in_array($type, ['cash_in', 'cash_out'], true) ? $type : 'cash_in',
                    'contact_id' => $logData['contact_id'] ?? null,
                    // The counter points at rows of its own; the master books the
                    // movement on its own rows.
                    'reference_id' => null,
                    'amount' => (float) ($logData['amount'] ?? 0),
                    'source' => $logData['source'] ?? 'counter',
                    'description' => $logData['description'] ?? null,
                    'store_id' => $logData['store_id'] ?? null,
                    'register_id' => $register?->id,
                    'shift_id' => $shiftId,
                    'created_by' => $logData['created_by'] ?? null,
                    'sync_id' => $syncId,
                ]);

                $synced[] = [
                    'sync_id' => $syncId,
                    'cash_log_id' => $log->id,
                    'duplicate' => false,
                    'message' => 'Cash movement booked',
                ];
            } catch (\Exception $e) {
                \Log::error('SyncController pushCashLogs error', [
                    'sync_id' => $logData['sync_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);

                $errors[] = [
                    'sync_id' => $logData['sync_id'] ?? null,
                    'error' => $e->getMessage() ?: 'Unknown error',
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'synced' => $synced,
            'errors' => $errors,
            'synced_count' => count($synced),
            'error_count' => count($errors),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * The master's id of the sale a pushed return points at.
     *
     * A return names the sale it returns twice over: the id it carries is the
     * id of the *counter's* copy, and when that sale was the counter's own, it also
     * carries the sync id the master booked it under. The sync id is the
     * reliable one; the bare id is only used when the sale is one the master
     * made itself - a counter mirrors the master's ids, so those are the same
     * number on both machines.
     */
    private function masterSaleIdForReturn(array $saleData): ?int
    {
        $syncId = $saleData['return_sync_id'] ?? null;

        if ($syncId) {
            $sale = \App\Models\Sale::where('sync_id', $syncId)->first();

            if ($sale) {
                return (int) $sale->id;
            }

            // The counter named a sync id the master does not know: the sale it
            // returns has not arrived here (yet).
            return null;
        }

        $id = (int) ($saleData['return_sale_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Remembers the clock a counter reported with its push.
     *
     * The master cannot see a counter's clock except when the counter talks to it.
     * The push carries the timezone and the time in the headers, so the
     * Counters page can say that the two machines disagree before the daily
     * reports do.
     *
     * Nothing here throws: a clock that cannot be noted is not a broken
     * push.
     */
    private function rememberTillClock(Request $request): void
    {
        try {
            $register = \App\Helpers\Pos::registerForCurrentToken();

            if (! $register) {
                return;
            }

            $timezone = trim((string) $request->header('X-Timezone', ''));
            $sentAt = trim((string) $request->header('X-Clock-Time', ''));

            // How far the counter's clock is from the master's, in seconds. A
            // positive number says the counter is ahead.
            $skew = null;

            if ($sentAt !== '') {
                try {
                    $skew = now()->getTimestamp() - Carbon::parse($sentAt)->getTimestamp();
                } catch (\Throwable $e) {
                    $skew = null;
                }
            }

            \Illuminate\Support\Facades\Cache::put(
                'pos.till_health.'.$register->sync_uuid,
                [
                    'timezone' => $timezone !== '' ? $timezone : null,
                    'clock_skew_seconds' => $skew,
                    'checked_at' => now()->toIso8601String(),
                ],
                now()->addDays(30)
            );
        } catch (\Throwable $e) {
            \Log::debug('Pos sync: the clock of the counter could not be noted: '.$e->getMessage());
        }
    }

    /**
     * Parse timestamp - handles milliseconds from JavaScript
     * Converts JavaScript timestamps (milliseconds) to Carbon instances
     *
     * @param mixed $timestamp Unix timestamp in milliseconds or date string
     * @return Carbon|null
     */
    private function parseTimestamp($timestamp)
    {
        if (!$timestamp) {
            return null;
        }

        // If numeric and > 10 digits, it's milliseconds - convert to seconds
        if (is_numeric($timestamp) && $timestamp > 9999999999) {
            $timestamp = intval($timestamp / 1000);
        }

        // If still numeric, create from Unix timestamp and convert to server timezone
        if (is_numeric($timestamp)) {
            return Carbon::createFromTimestamp($timestamp)->timezone(config('app.timezone'));
        }

        // Otherwise parse as date string in server timezone
        return Carbon::parse($timestamp)->timezone(config('app.timezone'));
    }
}
