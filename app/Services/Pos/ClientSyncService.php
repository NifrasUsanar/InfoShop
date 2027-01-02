<?php

namespace App\Services\Pos;

use App\Helpers\Pos;
use App\Models\Contact;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Services\InvoiceNumberService;
use App\Support\Charges\SaleAdjustmentPresenter;
use App\Support\DatabaseBackup;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * The replication between a counter and its master.
 *
 * The counter keeps its own copy of the shop's data and pushes its own sales up.
 * Pulling happens first (the counter needs the products it is about to sell),
 * pushing second (the master needs to know what was sold).
 *
 * Nothing here throws: a counter that cannot reach its master keeps selling and
 * tries again later.
 */
class ClientSyncService
{
    /**
     * The tables the counter mirrors, in the order they have to arrive in: a row
     * that points at another row may only be written once that row is there.
     */
    private const PULL_ORDER = [
        'stores',
        'settings',
        'charges',
        'payment_methods',
        'custom_fields',
        'collections',
        'unit_types',
        'products',
        'contacts',
        'batches',
        'stocks',
        'collection_product',
        'registers',
        'users',
        'roles',
        'permissions',
        'role_has_permissions',
        'model_has_roles',
        'shifts',
        'held_carts',
        'loyalty_point_transactions',
    ];

    /**
     * The tables that come through the change feed.
     *
     * These are the big ones. The first round pulls them whole, so the counter
     * has everything; the rounds after that take only the changes, which is
     * what keeps a shop with thousands of products from rewriting them every
     * few minutes.
     */
    private const FEED_TABLES = ['products', 'contacts', 'batches', 'stocks', 'collections', 'collection_product'];

    /**
     * How many pages of the change feed one round takes.
     *
     * A counter that fell behind a large import catches up over a few rounds
     * without holding the sync request open for minutes. The watermark moves
     * after every page, so the next round picks up where this one stopped.
     */
    private const FEED_PAGES_PER_ROUND = 10;

    /**
     * How the columns of the master are written into the local tables.
     *
     * The key is the column of the local table, the value the key the master
     * sends it under. The conflict key is the unique key the local table
     * knows the row by.
     */
    private const COLUMNS = [
        'stores' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'address' => 'address',
                'contact_number' => 'contact_number', 'sale_prefix' => 'sale_prefix',
                'current_sale_number' => 'current_sale_number',
            ],
        ],
        'settings' => [
            'conflict' => ['meta_key'],
            'columns' => [
                'id' => 'id', 'meta_key' => 'meta_key', 'meta_value' => 'meta_value',
                'store_id' => 'store_id',
            ],
        ],
        'charges' => [
            'conflict' => ['name'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'charge_type' => 'charge_type',
                'rate_value' => 'rate_value', 'rate_type' => 'rate_type',
                'description' => 'description', 'is_active' => 'is_active',
                'is_default' => 'is_default',
            ],
        ],
        'payment_methods' => [
            'conflict' => ['key'],
            'columns' => [
                'id' => 'id', 'key' => 'key', 'name' => 'name',
                'behavior' => 'behavior', 'requires_reference' => 'requires_reference',
                'reference_label' => 'reference_label', 'icon' => 'icon',
                'color' => 'color', 'is_active' => 'is_active',
                'show_in_pos' => 'show_in_pos', 'sort_order' => 'sort_order',
                'is_system' => 'is_system',
            ],
        ],
        'custom_fields' => [
            'conflict' => ['entity', 'key'],
            'columns' => [
                'id' => 'id', 'entity' => 'entity', 'key' => 'key',
                'label' => 'label', 'type' => 'type', 'options' => 'options',
                'placeholder' => 'placeholder', 'help_text' => 'help_text',
                'default_value' => 'default_value', 'is_required' => 'is_required',
                'is_active' => 'is_active', 'sort_order' => 'sort_order',
            ],
        ],
        'collections' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'collection_type' => 'collection_type', 'name' => 'name',
                'slug' => 'slug', 'description' => 'description', 'parent_id' => 'parent_id',
            ],
        ],
        'unit_types' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'code' => 'code',
                'allow_decimal' => 'allow_decimal', 'is_active' => 'is_active',
                'sort_order' => 'sort_order',
            ],
        ],
        'products' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'description' => 'description',
                'sku' => 'sku', 'barcode' => 'barcode',
                // The url of the master points at the master's own storage;
                // the counter keeps the path and serves it from its own disk.
                'image_url' => 'image_path',
                'unit' => 'unit', 'unit_type_id' => 'unit_type_id',
                'brand_id' => 'brand_id', 'category_id' => 'category_id',
                'product_type' => 'product_type', 'quantity' => 'quantity',
                'alert_quantity' => 'alert_quantity', 'is_stock_managed' => 'is_stock_managed',
                'is_active' => 'is_active', 'is_featured' => 'is_featured',
                'discount' => 'discount', 'meta_data' => 'meta_data',
                // The attachment stays with the master: the counter keeps the
                // picture in its own storage and points at it by path.
            ],
        ],
        'contacts' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'email' => 'email', 'phone' => 'phone',
                'whatsapp' => 'whatsapp', 'address' => 'address', 'balance' => 'balance',
                'loyalty_points' => 'loyalty_points', 'type' => 'type', 'sync_id' => 'sync_id',
                'meta_data' => 'meta_data',
            ],
        ],
        'batches' => [
            'conflict' => ['id'],
            'table' => 'product_batches',
            'columns' => [
                // The master sends the id of the batch under "batch_id": the
                // counter keeps it as the id of its own row.
                'id' => 'batch_id', 'product_id' => 'product_id', 'contact_id' => 'contact_id',
                'batch_number' => 'batch_number', 'expiry_date' => 'expiry_date',
                'cost' => 'cost', 'price' => 'price', 'discount' => 'discount',
                'discount_percentage' => 'discount_percentage', 'is_active' => 'is_active',
                'is_featured' => 'is_featured',
            ],
        ],
        'stocks' => [
            'conflict' => ['id'],
            'table' => 'product_stocks',
            'columns' => [
                'id' => 'id', 'batch_id' => 'batch_id', 'product_id' => 'product_id',
                'store_id' => 'store_id', 'quantity' => 'quantity',
            ],
        ],
        'collection_product' => [
            'conflict' => ['collection_id', 'product_id'],
            'columns' => [
                'id' => 'id', 'collection_id' => 'collection_id', 'product_id' => 'product_id',
            ],
        ],
        'registers' => [
            'conflict' => ['register_no'],
            'columns' => [
                'id' => 'id', 'register_no' => 'register_no', 'code' => 'code',
                'store_id' => 'store_id', 'label' => 'label', 'prefix' => 'prefix',
                // The counter is the counter's own: the counter counts in its own
                // sequence and never counts back. The master's copy is a
                // shadow of where that sequence stands, so it is a floor and
                // not a replacement - see storeRegisters().
                'status' => 'status', 'sync_uuid' => 'sync_uuid',
            ],
        ],
        'users' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'user_name' => 'user_name', 'email' => 'email',
                'password' => 'password', 'store_id' => 'store_id', 'user_role' => 'user_role',
                'is_active' => 'is_active',
            ],
        ],
        'roles' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'guard_name' => 'guard_name',
                'requires_open_shift' => 'requires_open_shift',
            ],
        ],
        'shifts' => [
            'conflict' => ['sync_id'],
            'columns' => [
                'sync_id' => 'sync_id', 'user_id' => 'user_id', 'store_id' => 'store_id',
                'register_id' => 'register_id', 'opened_at' => 'opened_at', 'closed_at' => 'closed_at',
                'opening_float' => 'opening_float', 'expected_cash' => 'expected_cash',
                'counted_cash' => 'counted_cash', 'variance' => 'variance',
                'closing_note' => 'closing_note', 'status' => 'status', 'created_at' => 'created_at',
                'updated_at' => 'updated_at', 'deleted_at' => 'deleted_at', 'synced_at' => 'updated_at',
            ],
        ],
        'held_carts' => [
            'conflict' => ['sync_id'],
            'columns' => [
                'sync_id' => 'sync_id', 'store_id' => 'store_id', 'register_id' => 'register_id',
                'user_id' => 'user_id', 'contact_id' => 'contact_id', 'label' => 'label',
                'note' => 'note', 'items' => 'items', 'charges' => 'charges',
                'discount' => 'discount', 'item_count' => 'item_count',
                'total' => 'total', 'deposit' => 'deposit', 'status' => 'status',
                'expires_at' => 'expires_at', 'resumed_at' => 'resumed_at',
                'created_at' => 'created_at', 'updated_at' => 'updated_at',
                'deleted_at' => 'deleted_at', 'synced_at' => 'updated_at',
            ],
        ],
        'loyalty_point_transactions' => [
            'conflict' => ['sync_id'],
            'columns' => [
                'sync_id' => 'sync_id', 'contact_id' => 'contact_id', 'store_id' => 'store_id',
                'points' => 'points', 'type' => 'type', 'description' => 'description',
                'expires_at' => 'expires_at', 'created_by' => 'created_by',
                'created_at' => 'created_at', 'updated_at' => 'updated_at', 'synced_at' => 'updated_at',
            ],
        ],
        'permissions' => [
            'conflict' => ['id'],
            'columns' => [
                'id' => 'id', 'name' => 'name', 'guard_name' => 'guard_name',
            ],
        ],
        'role_has_permissions' => [
            'conflict' => ['permission_id', 'role_id'],
            'columns' => [
                'permission_id' => 'permission_id', 'role_id' => 'role_id',
            ],
        ],
        'model_has_roles' => [
            'conflict' => ['model_id', 'role_id', 'model_type'],
            'columns' => [
                'role_id' => 'role_id', 'model_id' => 'model_id', 'model_type' => 'model_type',
            ],
        ],
    ];

    /**
     * The columns that carry a date.
     */
    private const DATES = [
        'created_at', 'updated_at', 'deleted_at', 'expiry_date',
        'opened_at', 'closed_at', 'expires_at', 'resumed_at', 'synced_at',
    ];

    /**
     * How far the counter's clock may be from the master's before it is worth a
     * warning, in seconds.
     */
    private const CLOCK_SKEW_SECONDS = 120;

    /**
     * Was the clock of the master already looked at in this run? A round
     * pulls and pushes in the same process, and one look is enough.
     */
    private bool $clockChecked = false;

    /**
     * The rows the current pull brought from the master.
     *
     * `$pulledKeys` holds the conflict key of every table (the key the table
     * is written by), `$pulledIds` the ids of the rows. A fresh resync uses
     * them to find the rows the master no longer has.
     *
     * @var array<string, array<string, true>>
     */
    private array $pulledKeys = [];

    /** @var array<string, array<string, true>> */
    private array $pulledIds = [];

    /**
     * The columns that carry a json value.
     */
    private const JSONS = ['meta_data', 'meta_value', 'items', 'charges'];

    /**
     * The last time each table changed on either side of the replication.
     */
    private const SYNC_TABLES_CACHE = 'pos.sync_tables';

    public function __construct(private readonly MasterClient $master)
    {
    }

    /**
     * Pull the master's data into the counter.
     *
     * @return array<string, mixed>
     */
    public function pull(): array
    {
        $result = [
            'ok' => false,
            'tables' => [],
            'counts' => [],
            'error' => null,
        ];

        if (! $this->master->isConfigured()) {
            $result['error'] = 'This counter is not registered with a master yet.';

            return $result;
        }

        $this->checkTheClock();

        // What this round brings from the master (a resync reads it after the
        // pull to know which local rows the master no longer has).
        $this->pulledKeys = [];
        $this->pulledIds = [];

        // The first round pulls everything. The rounds after it take the
        // big tables from the change feed and pull the small ones whole.
        $watermark = Cache::get('pos.sync_watermark');

        $useFeed = $watermark !== null;

        // Every round starts with a clean slate: the stock the master writes
        // in this round is the stock that may be adjusted.
        $this->writtenStockBatches = [];

        foreach (self::PULL_ORDER as $table) {
            if ($useFeed && in_array($table, self::FEED_TABLES, true)) {
                // The change feed brings these later on, in the order the
                // rows depend on each other.
                $result['tables'][$table] = 'changes';

                continue;
            }

            if ($this->pullTable($table, $result) === null) {
                // The master cannot be reached.
                return $result;
            }
        }

        // The change feed comes after the tables it points at, so a row
        // never lands before the row it belongs to.
        if ($useFeed) {
            $feed = $this->pullChanges((int) $watermark);

            if ($feed === null || ! empty($feed['behind'])) {
                // The master has no feed, or the counter fell behind it: the
                // big tables come whole.
                foreach (self::FEED_TABLES as $table) {
                    $this->pullTable($table, $result);
                }
            } else {
                foreach ($feed['counts'] as $table => $count) {
                    $result['counts'][$table] = ($result['counts'][$table] ?? 0) + $count;
                    $result['tables'][$table] = 'changes';
                }
            }

            if ($feed !== null) {
                Cache::put('pos.sync_watermark', $feed['watermark'], now()->addDays(365));
            }
        } else {
            // The first round: the counter stands at the newest entry of the
            // journal, because everything before it is already in the local
            // tables. An empty journal is a place too (zero): the next round
            // can take the feed instead of pulling the tables whole again.
            $current = $this->currentWatermark();

            if ($current !== null) {
                Cache::put('pos.sync_watermark', $current, now()->addDays(365));
            }
        }

        // The master does not know yet what this counter sold, so the stock it
        // sent does not have those sales taken off yet.
        $this->takeOffPendingSales();

        // The pictures of the master: the ones that changed and the ones the
        // counter is missing.
        $this->syncFiles();

        $failedTables = [];

        foreach ((array) ($result['tables'] ?? []) as $table => $state) {
            if (is_string($state) && str_starts_with($state, 'failed')) {
                $reason = trim(substr($state, strlen('failed:')));
                $failedTables[] = $table . ($reason !== '' ? ' (' . $reason . ')' : '');
            }
        }

        if ($failedTables !== []) {
            $result['error'] = 'Some tables could not be pulled: ' . implode('; ', $failedTables);
            Cache::put('pos.last_error', $result['error'], now()->addDays(7));
        } else {
            Cache::put('pos.last_error', null, now()->addDays(7));
        }

        // Keep ok true so the counter still pushes its sales; the error above
        // is what the sync page and the next resync show.
        $result['ok'] = true;

        Cache::put('pos.last_pull', now()->toIso8601String(), now()->addDays(30));

        $this->ensureOwnRegister();

        $this->rememberPulledTables($result);

        return $result;
    }

    /**
     * Push what the counter created to the master.
     *
     * @return array<string, mixed>
     */
    public function push(): array
    {
        $result = [
            'ok' => false,
            'contacts' => ['pushed' => 0, 'errors' => []],
            'cash_logs' => ['pushed' => 0, 'errors' => []],
            'sales' => ['pushed' => 0, 'errors' => []],
            'shifts' => ['pushed' => 0, 'errors' => []],
            'held_carts' => ['pushed' => 0, 'errors' => []],
            'loyalty_transactions' => ['pushed' => 0, 'errors' => []],
            'error' => null,
        ];

        if (! $this->master->isConfigured()) {
            $result['error'] = 'This counter is not registered with a master yet.';

            return $result;
        }

        $this->checkTheClock();

        // The contacts go first: a sale may point at a customer the master
        // has not heard of yet.
        $result['contacts'] = $this->pushContacts();

        // Shifts go up before the cash movements and sales that point at them.
        $result['shifts'] = $this->pushShifts();
        $result['held_carts'] = $this->pushHeldCarts();

        // The cash movements a counter made while the master was away.
        $result['cash_logs'] = $this->pushCashLogs();

        // A sale whose customer did not make it to the master waits: the
        // master would not know the customer.
        $result['sales'] = $this->pushSales();

        // Points from manual adjustments, expiries or other non-sale entries.
        // Sale loyalty entries are mirrored with the sale itself and this push
        // simply confirms them as duplicates.
        $result['loyalty_transactions'] = $this->pushLoyaltyTransactions();

        $result['ok'] = $result['error'] === null;

        $this->rememberPushedTables([
            'contacts' => (int) ($result['contacts']['pushed'] ?? 0),
            'cash_logs' => (int) ($result['cash_logs']['pushed'] ?? 0),
            'sales' => (int) ($result['sales']['pushed'] ?? 0),
            'shifts' => (int) ($result['shifts']['pushed'] ?? 0),
            'held_carts' => (int) ($result['held_carts']['pushed'] ?? 0),
            'loyalty_point_transactions' => (int) ($result['loyalty_transactions']['pushed'] ?? 0),
        ]);

        Cache::put('pos.last_push', now()->toIso8601String(), now()->addDays(30));

        return $result;
    }

    /**
     * Push shifts created or updated on the counter.
     */
    private function pushShifts(): array
    {
        $result = ['pushed' => 0, 'errors' => []];

        $shifts = \App\Models\Shift::withTrashed()
            ->whereNotNull('sync_id')
            ->whereNull('synced_at')
            ->limit(100)
            ->get();

        if ($shifts->isEmpty()) {
            return $result;
        }

        $payload = $shifts->map(fn (\App\Models\Shift $shift) => [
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
            'deleted_at' => $shift->deleted_at?->toDateTimeString(),
        ])->all();

        try {
            $answer = $this->master->pushShifts($payload);
        } catch (MasterUnreachableException $e) {
            $result['errors'][] = ['error' => $e->getMessage()];
            return $result;
        }

        foreach ($answer['synced'] ?? [] as $synced) {
            $shift = \App\Models\Shift::withTrashed()->where('sync_id', $synced['sync_id'] ?? null)->first();
            if ($shift) {
                $shift->synced_at = now();
                $shift->saveQuietly();
                $result['pushed']++;
            }
        }

        foreach ($answer['errors'] ?? [] as $error) {
            $result['errors'][] = $error;
        }

        return $result;
    }

    /**
     * Push held carts created, resumed or removed on the counter.
     */
    private function pushHeldCarts(): array
    {
        $result = ['pushed' => 0, 'errors' => []];

        $carts = \App\Models\HeldCart::withTrashed()
            ->whereNotNull('sync_id')
            ->whereNull('synced_at')
            ->limit(100)
            ->get();

        if ($carts->isEmpty()) {
            return $result;
        }

        $payload = $carts->map(fn (\App\Models\HeldCart $cart) => [
            'sync_id' => $cart->sync_id,
            'store_id' => $cart->store_id,
            'register_id' => $cart->register_id,
            'user_id' => $cart->user_id,
            'contact_id' => $cart->contact_id ? $this->masterContactId($cart->contact_id) : null,
            'label' => $cart->label,
            'note' => $cart->note,
            'items' => $cart->items ?? [],
            'charges' => $cart->charges ?? [],
            'discount' => (float) ($cart->discount ?? 0),
            'item_count' => (int) $cart->item_count,
            'total' => (float) $cart->total,
            'deposit' => (float) $cart->deposit,
            'status' => $cart->status,
            'expires_at' => $cart->expires_at?->toDateTimeString(),
            'resumed_at' => $cart->resumed_at?->toDateTimeString(),
            'deleted_at' => $cart->deleted_at?->toDateTimeString(),
        ])->all();

        try {
            $answer = $this->master->pushHeldCarts($payload);
        } catch (MasterUnreachableException $e) {
            $result['errors'][] = ['error' => $e->getMessage()];
            return $result;
        }

        foreach ($answer['synced'] ?? [] as $synced) {
            $cart = \App\Models\HeldCart::withTrashed()->where('sync_id', $synced['sync_id'] ?? null)->first();
            if ($cart) {
                $cart->synced_at = now();
                $cart->saveQuietly();
                $result['pushed']++;
            }
        }

        foreach ($answer['errors'] ?? [] as $error) {
            $result['errors'][] = $error;
        }

        return $result;
    }

    /**
     * Push loyalty point transactions created on the counter.
     */
    private function pushLoyaltyTransactions(): array
    {
        $result = ['pushed' => 0, 'errors' => []];

        $transactions = \App\Models\LoyaltyPointTransaction::whereNotNull('sync_id')
            ->whereNull('synced_at')
            ->orderBy('id')
            ->limit(100)
            ->get();

        if ($transactions->isEmpty()) {
            return $result;
        }

        $payload = [];
        $waiting = [];

        foreach ($transactions as $transaction) {
            $masterContactId = $this->masterContactId($transaction->contact_id);

            if ($transaction->contact_id && $masterContactId === null) {
                $waiting[] = ['error' => 'The customer of loyalty transaction #'.$transaction->id.' is not on the master yet.'];
                continue;
            }

            $payload[] = [
                'sync_id' => $transaction->sync_id,
                'contact_id' => $masterContactId,
                'store_id' => $transaction->store_id,
                'points' => (float) $transaction->points,
                'type' => $transaction->type,
                'description' => $transaction->description,
                'expires_at' => $transaction->expires_at?->toDateTimeString(),
                'created_by' => $transaction->created_by,
            ];
        }

        if ($payload === []) {
            $result['errors'] = $waiting;
            return $result;
        }

        try {
            $answer = $this->master->pushLoyaltyTransactions($payload);
        } catch (MasterUnreachableException $e) {
            $result['errors'] = array_merge($waiting, [['error' => $e->getMessage()]]);
            return $result;
        }

        foreach ($answer['synced'] ?? [] as $synced) {
            $transaction = \App\Models\LoyaltyPointTransaction::where('sync_id', $synced['sync_id'] ?? null)->first();
            if ($transaction) {
                $transaction->synced_at = now();
                $transaction->saveQuietly();
                $result['pushed']++;
            }
        }

        foreach ($answer['errors'] ?? [] as $error) {
            $result['errors'][] = $error;
        }

        $result['errors'] = array_merge($result['errors'], $waiting);

        return $result;
    }

    /**
     * Push the contacts that are waiting for the master, and nothing else.
     *
     * A customer the cashier created or changed goes up at once, without
     * waiting for the next round: the shop should not have to wait to see a
     * customer it has just taken.
     *
     * @return array<string, mixed>
     */
    public function pushWaitingContacts(): array
    {
        $result = [
            'ok' => false,
            'contacts' => ['pushed' => 0, 'errors' => []],
            'error' => null,
        ];

        if (! $this->master->isConfigured()) {
            $result['error'] = 'This counter is not registered with a master yet.';

            return $result;
        }

        $result['contacts'] = $this->pushContacts();
        $result['ok'] = true;

        if (($result['contacts']['pushed'] ?? 0) > 0) {
            $this->rememberTableUpdate('push', 'contacts', (int) $result['contacts']['pushed']);
        }

        Cache::put('pos.last_push', now()->toIso8601String(), now()->addDays(30));

        return $result;
    }

    /**
     * The tables that changed in the most recent rounds, newest first.
     *
     * @return array<int, array{table: string, direction: string, rows: int, at: string}>
     */
    public function recentTables(): array
    {
        $entries = Cache::get(self::SYNC_TABLES_CACHE, []);

        if (! is_array($entries)) {
            return [];
        }

        // The staff and permission tables are the master's bookkeeping, not
        // shop data the counter needs to watch on the sync page.
        $hidden = ['users', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles'];

        $entries = array_values(array_filter(
            $entries,
            fn ($entry) => ! in_array($entry['table'] ?? '', $hidden, true)
        ));

        usort($entries, fn ($a, $b) => strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? '')));

        return $entries;
    }

    /**
     * Remember the tables the pull actually changed.
     *
     * @param  array<string, mixed>  $result
     */
    private function rememberPulledTables(array $result): void
    {
        $counts = (array) ($result['counts'] ?? []);
        $tables = (array) ($result['tables'] ?? []);
        $at = now()->toIso8601String();

        foreach ($tables as $table => $state) {
            $rows = (int) ($counts[$table] ?? 0);

            if ($rows <= 0 || (is_string($state) && str_starts_with($state, 'failed'))) {
                continue;
            }

            $this->rememberTableUpdate('pull', (string) $table, $rows, $at);
        }
    }

    /**
     * Remember the tables the push sent.
     *
     * @param  array<string, int>  $pushed
     */
    private function rememberPushedTables(array $pushed): void
    {
        $at = now()->toIso8601String();

        foreach ($pushed as $table => $rows) {
            if ($rows > 0) {
                $this->rememberTableUpdate('push', (string) $table, (int) $rows, $at);
            }
        }
    }

    private function rememberTableUpdate(string $direction, string $table, int $rows, ?string $at = null): void
    {
        $entries = Cache::get(self::SYNC_TABLES_CACHE, []);

        if (! is_array($entries)) {
            $entries = [];
        }

        $entries[$direction.':'.$table] = [
            'table' => $table,
            'direction' => $direction,
            'rows' => $rows,
            'at' => $at ?? now()->toIso8601String(),
        ];

        Cache::put(self::SYNC_TABLES_CACHE, $entries, now()->addDays(30));
    }

    /**
     * Pull and push in one go.
     *
     * @return array<string, mixed>
     */
    public function sync(): array
    {
        $pull = $this->pull();

        $push = $pull['ok'] ? $this->push() : ['ok' => false, 'error' => $pull['error']];

        $this->rememberRound($pull, $push);

        return ['pull' => $pull, 'push' => $push];
    }

    /**
     * Download the master's data from scratch after sending what the counter made.
     *
     * The counter's own work must reach the master first: a sale the master has
     * never heard of may not disappear in a resync. When nothing is waiting,
     * the local database is backed up, every local data table is wiped and the
     * master's tables are pulled whole again. If the pull fails the wipe is
     * rolled back and the previous local data stays intact.
     *
     * @return array<string, mixed>
     */
    public function resync(): array
    {
        $result = [
            'ok' => false,
            'error' => null,
            'pushed' => null,
            'pull' => null,
            'backup' => null,
            'removed' => [],
            'revived' => [],
        ];

        if (! Pos::isClient()) {
            $result['error'] = 'This installation is a master - it has no master to resync with.';

            return $result;
        }

        if (! $this->master->isConfigured()) {
            $result['error'] = 'This counter is not registered with a master yet.';

            return $result;
        }

        $lock = Cache::lock('pos.resync_lock', 900);

        if (! $lock->get()) {
            $result['error'] = 'A fresh resync is already running.';

            return $result;
        }

        try {
            // 1. Everything the counter made goes up first.
            $push = $this->pushEverything();
            $result['pushed'] = $push;

            if (! empty($push['error'])) {
                $result['error'] = (string) $push['error'];

                return $result;
            }

            $waiting = $this->waitingForTheMaster();

            if (array_sum($waiting) > 0) {
                $result['error'] = sprintf(
                    'The resync did not run because some local work has not reached the master yet (sales waiting: %d, refused sales: %d, customers: %d, cash movements: %d). Solve those first; nothing was erased.',
                    $waiting['sales'],
                    $waiting['refused'],
                    $waiting['contacts'],
                    $waiting['cash_logs']
                );

                return $result;
            }

            // 2. A backup before anything is touched.
            try {
                $result['backup'] = $this->backupBeforeResync();
            } catch (\Throwable $e) {
                $result['error'] = 'The local database could not be backed up, so nothing was changed: ' . $e->getMessage();

                return $result;
            }

            // 3. Without a watermark the pull takes every table whole.
            Cache::forget('pos.sync_watermark');

            $pull = null;

            Schema::disableForeignKeyConstraints();

            try {
                DB::transaction(function () use (&$result, &$pull, $push) {
                    if (DB::getDriverName() === 'sqlite') {
                        DB::statement('PRAGMA defer_foreign_keys = ON');
                    }

                    // Wipe every local data table (migrations stay). The backup
                    // above protects the counter; a failed pull rolls this back.
                    $result['removed'] = $this->wipeLocalDataForResync();
                    $result['revived'] = [];

                    $pull = $this->pull();
                    $result['pull'] = $pull;

                    if (! $pull['ok']) {
                        throw new \RuntimeException(
                            $pull['error'] ?? 'The master could not be reached.'
                        );
                    }

                    $failedTables = [];

                    foreach ((array) ($pull['tables'] ?? []) as $table => $state) {
                        if (is_string($state) && str_starts_with($state, 'failed')) {
                            $reason = trim(substr($state, strlen('failed:')));
                            $failedTables[] = (string) $table . ($reason !== '' ? ' (' . $reason . ')' : '');
                        }
                    }

                    if ($failedTables !== []) {
                        throw new \RuntimeException(
                            'Some tables could not be pulled: '
                            . implode('; ', $failedTables)
                            . '; the local data was kept as it was.'
                        );
                    }
                });
            } finally {
                Schema::enableForeignKeyConstraints();
            }

            $this->rememberRound($pull, $push);

            $result['ok'] = true;

            return $result;
        } catch (\Throwable $e) {
            Log::error('Pos resync failed', ['error' => $e->getMessage()]);
            $result['error'] = $e->getMessage();

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Remove all rows from the local data tables, keeping the migrations.
     *
     * @return array<string, int>
     */
    private function wipeLocalDataForResync(): array
    {
        $counts = [];

        foreach (Schema::getTableListing() as $table) {
            if ($table === 'migrations' || str_starts_with($table, 'sqlite_')) {
                continue;
            }

            $counts[$table] = DB::table($table)->delete();
        }

        return $counts;
    }

    /**
     * Push until nothing more is waiting (a round takes a batch at a time).
     *
     * @return array<string, mixed>
     */
    private function pushEverything(): array
    {
        $last = [
            'ok' => false,
            'error' => null,
            'contacts' => ['pushed' => 0, 'errors' => []],
            'cash_logs' => ['pushed' => 0, 'errors' => []],
            'sales' => ['pushed' => 0, 'errors' => []],
        ];

        for ($round = 0; $round < 20; $round++) {
            $last = $this->push();

            $pushed = (int) ($last['contacts']['pushed'] ?? 0)
                + (int) ($last['cash_logs']['pushed'] ?? 0)
                + (int) ($last['sales']['pushed'] ?? 0);

            if (! empty($last['error']) || $pushed === 0) {
                break;
            }
        }

        return $last;
    }

    /**
     * What the counter made and the master has not taken yet.
     *
     * @return array{sales: int, refused: int, contacts: int, cash_logs: int}
     */
    private function waitingForTheMaster(): array
    {
        return [
            'sales' => Sale::whereNotNull('sync_id')
                ->whereNull('synced_at')
                ->where(function ($query) {
                    $query->whereNull('sync_state')->orWhere('sync_state', '!=', 'failed');
                })
                ->count(),
            'refused' => Sale::where('sync_state', 'failed')->count(),
            'contacts' => Contact::whereNull('synced_at')->count(),
            'cash_logs' => \App\Models\CashLog::whereNotNull('sync_id')
                ->whereNull('synced_at')
                ->where(function ($query) {
                    $query->whereNull('source')->orWhere('source', '!=', 'sales');
                })
                ->count(),
        ];
    }

    /**
     * Copies the local database next to the other backups before a resync.
     */
    private function backupBeforeResync(): ?string
    {
        $directory = storage_path('app/private/backups');

        if (! is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        $stamp = now()->format('Y-m-d_His');

        if (DatabaseBackup::isSqlite()) {
            if (DatabaseBackup::sqlitePath() === null) {
                // An in-memory database (the test run) has no file to copy.
                return null;
            }

            $path = $directory . DIRECTORY_SEPARATOR . 'pre-resync-' . $stamp . '.sqlite';

            return DatabaseBackup::copySqliteTo($path);
        }

        $path = $directory . DIRECTORY_SEPARATOR . 'pre-resync-' . $stamp . '.sql';

        try {
            DatabaseBackup::dumpSqlToFile($path);
        } catch (\Throwable $e) {
            throw new \RuntimeException('The SQL backup could not be written to ' . $path . ': ' . $e->getMessage(), 0, $e);
        }

        return $path;
    }

    /**
     * Removes the master-owned rows the master no longer has.
     *
     * Soft-deletable tables get a soft delete (so the rows stay for the local
     * sales that point at them) and the rows the master sent are revived.
     * Staff the counter keeps for itself, the counter's own customers, its
     * register and its sales are never touched.
     *
     * @return array{removed: array<string, int>, revived: array<string, int>}
     */
    private function reconcileWithMaster(): array
    {
        $removed = [];
        $revived = [];
        $now = now()->format('Y-m-d H:i:s');

        $ids = function (string $table): array {
            return array_map('intval', array_keys($this->pulledIds[$table] ?? []));
        };

        $keys = function (string $table): array {
            return array_keys($this->pulledKeys[$table] ?? []);
        };

        DB::transaction(function () use ($ids, $keys, $now, &$removed, &$revived) {
            foreach ([
                'products' => 'products',
                'batches' => 'product_batches',
                'stocks' => 'product_stocks',
            ] as $source => $table) {
                $rows = $ids($source);
                $query = DB::table($table)->whereNull('deleted_at');

                if ($source === 'stocks' && Pos::storeId() !== null) {
                    $query->where('store_id', Pos::storeId());
                }

                if ($rows !== []) {
                    $query->whereNotIn('id', $rows);
                }

                $removed[$table] = $query->update(['deleted_at' => $now]);

                if ($rows !== []) {
                    $revived[$table] = DB::table($table)
                        ->whereNotNull('deleted_at')
                        ->whereIn('id', $rows)
                        ->update(['deleted_at' => null]);
                }
            }

            // The master's own customers that vanished are soft-deleted; the
            // counter's own carry a sync id and stay.
            $contactIds = $ids('contacts');
            $query = DB::table('contacts')->whereNull('deleted_at')->whereNull('sync_id');

            if ($contactIds !== []) {
                $query->whereNotIn('id', $contactIds);
            }

            $removed['contacts'] = $query->update(['deleted_at' => $now]);

            if ($contactIds !== []) {
                $revived['contacts'] = DB::table('contacts')
                    ->whereNotNull('deleted_at')
                    ->whereIn('id', $contactIds)
                    ->update(['deleted_at' => null]);
            }

            // The staff that came from the master; the local admin stays.
            $userIds = $ids('users');
            $query = DB::table('users')->whereNull('deleted_at')->where(function ($query) {
                $query->whereNull('source')->orWhere('source', '!=', 'local');
            });

            if ($userIds !== []) {
                $query->whereNotIn('id', $userIds);
            }

            $removed['users'] = $query->update(['deleted_at' => $now]);

            if ($userIds !== []) {
                $revived['users'] = DB::table('users')
                    ->whereNotNull('deleted_at')
                    ->whereIn('id', $userIds)
                    ->update(['deleted_at' => null]);
            }

            // Settings: the master's keys are the settings of the store.
            $metaKeys = $keys('settings');
            $query = DB::table('settings');
            $storeId = Pos::storeId();

            if ($storeId !== null) {
                $query->where(function ($query) use ($storeId) {
                    $query->where('store_id', $storeId)->orWhereNull('store_id');
                });
            }

            if ($metaKeys !== []) {
                $query->whereNotIn('meta_key', $metaKeys);
            }

            $removed['settings'] = $query->delete();

            // Collection links: only what the master still has.
            $masterLinks = $this->pulledKeys['collection_product'] ?? [];
            $removedLinks = 0;

            foreach (DB::table('collection_product')->get(['id', 'collection_id', 'product_id']) as $link) {
                if (! isset($masterLinks[(int) $link->collection_id . '|' . (int) $link->product_id])) {
                    DB::table('collection_product')->where('id', $link->id)->delete();
                    $removedLinks++;
                }
            }

            $collectionIds = $ids('collections');
            $query = DB::table('collections');

            if ($collectionIds !== []) {
                $query->whereNotIn('id', $collectionIds);
            }

            $removed['collections'] = $query->delete();
            $removed['collection_product'] = $removedLinks;
        });

        return ['removed' => $removed, 'revived' => $revived];
    }

    /**
     * Notes a row the current pull brought from the master.
     *
     * @param  array<int, string>  $conflict  the columns the table is keyed by
     * @param  array<string, mixed>  $values  the row as it is written locally
     */
    private function rememberPulledRow(string $table, array $conflict, array $values): void
    {
        if (isset($values['id'])) {
            $this->pulledIds[$table][(string) (int) $values['id']] = true;
        }

        $parts = [];

        foreach ($conflict as $column) {
            $parts[] = (string) ($values[$column] ?? '');
        }

        $this->pulledKeys[$table][implode('|', $parts)] = true;
    }

    /**
     * Keep the last rounds, so the sync page can show what happened.
     *
     * A counter is unattended most of the day: the log is how an administrator
     * reads the story of the replication afterwards.
     */
    private function rememberRound(array $pull, array $push): void
    {
        $pulled = 0;

        foreach ((array) ($pull['counts'] ?? []) as $count) {
            $pulled += (int) $count;
        }

        $rounds = $this->rounds();

        $rounds[] = [
            'at' => now()->toIso8601String(),
            'pulled' => $pulled,
            'pushed' => (int) ($push['sales']['pushed'] ?? 0)
                + (int) ($push['contacts']['pushed'] ?? 0)
                + (int) ($push['cash_logs']['pushed'] ?? 0),
            'ok' => (bool) ($pull['ok'] ?? false)
                && empty($pull['error'])
                && (bool) ($push['ok'] ?? false)
                && empty($push['error']),
            'error' => $pull['error'] ?? $push['error'] ?? null,
        ];

        // The newest round first, and only the last twenty.
        $rounds = array_reverse(array_slice($rounds, -20));

        Cache::put('pos.sync_rounds', $rounds, now()->addDays(30));
    }

    /**
     * The rounds of the replication, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rounds(): array
    {
        return Cache::get('pos.sync_rounds', []) ?: [];
    }

    /**
     * Put the sales the master refused back in the queue.
     *
     * A refused sale is not lost - it is on the counter, it has an invoice
     * number and it has been sold. The administrator decides whether it
     * deserves another try.
     */
    public function retryFailed(): int
    {
        $failed = Sale::where('sync_state', 'failed')->get();

        foreach ($failed as $sale) {
            $sale->update([
                'sync_state' => 'pending',
                'sync_error' => null,
            ]);
        }

        return $failed->count();
    }

    /**
     * Compares the clock of this counter with the clock of its master.
     *
     * Two things have to be the same on both machines: the timezone (or the
     * same sale lands on a different day in the reports) and the time (or
     * the sale is booked before it happened). Neither is fatal - the shop
     * keeps selling - so the difference is written down and shown on the
     * sync page.
     */
    private function checkTheClock(): void
    {
        if ($this->clockChecked) {
            return;
        }

        $this->clockChecked = true;

        $clock = $this->master->clock();

        // An older master says nothing about its clock: there is nothing to
        // compare with.
        if ($clock['timezone'] === null) {
            return;
        }

        Cache::put('pos.master_timezone', $clock['timezone'], now()->addDays(30));
        Cache::put('pos.clock_skew_seconds', $clock['offset_seconds'], now()->addDays(30));

        if ($clock['timezone'] !== Pos::timezone()) {
            Log::warning('Pos sync: the timezone of this counter differs from the master', [
                'till' => Pos::timezone(),
                'master' => $clock['timezone'],
            ]);
        }

        $skew = $clock['offset_seconds'];

        if ($skew !== null && abs($skew) > self::CLOCK_SKEW_SECONDS) {
            Log::warning('Pos sync: the clock of this counter is off', [
                'seconds' => $skew,
                'master_time' => $clock['server_time'],
            ]);
        }
    }

    /**
     * What the sync page shows.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $configured = Pos::isConfigured();
        $lastPull = Cache::get('pos.last_pull');
        $lastPush = Cache::get('pos.last_push');
        $lastError = Cache::get('pos.last_error');

        $lastSuccess = null;

        foreach ([$lastPull, $lastPush] as $stamp) {
            if (! $stamp) {
                continue;
            }

            try {
                if ($lastSuccess === null || Carbon::parse($stamp)->gt(Carbon::parse($lastSuccess))) {
                    $lastSuccess = $stamp;
                }
            } catch (\Throwable) {
                // A malformed cache value is ignored here.
            }
        }

        $pendingSales = Sale::whereNull('synced_at')->whereNotNull('sync_id')
            // The refused ones are counted on their own - they are not
            // waiting for the master, they are waiting for the
            // administrator.
            ->where(function ($query) {
                $query->whereNull('sync_state')->orWhere('sync_state', '!=', 'failed');
            })
            ->count();

        $pendingContacts = Contact::whereNull('synced_at')->count();

        $pendingCashLogs = \App\Models\CashLog::whereNotNull('sync_id')
            ->whereNull('synced_at')
            ->where(function ($query) {
                $query->whereNull('source')->orWhere('source', '!=', 'sales');
            })
            ->count();

        $failedSales = Sale::where('sync_state', 'failed')->count();
        $pendingTotal = $pendingSales + $pendingContacts + $pendingCashLogs;

        $state = ! $configured
            ? 'not_configured'
            : ($failedSales > 0 || $lastError
                ? 'error'
                : ($pendingTotal > 0
                    ? 'pending'
                    : ($lastSuccess ? 'synced' : 'not_synced')));

        return [
            'mode' => Pos::mode(),
            'master_url' => Pos::masterUrl(),
            'configured' => $configured,
            'client_id' => Pos::clientId(),
            'register_no' => Pos::registerNo(),
            'store_id' => Pos::storeId(),
            'state' => $state,
            'last_success_at' => $lastSuccess,
            'last_pull' => $lastPull,
            'last_push' => $lastPush,
            'last_error' => $lastError,
            'sync_interval_minutes' => Pos::syncIntervalMinutes(),
            'pending_total' => $pendingTotal,
            // The clock of the shop: what this counter runs in, what the master
            // runs in, and how far the two clocks are apart.
            'timezone' => Pos::timezone(),
            'master_timezone' => Cache::get('pos.master_timezone'),
            'clock_skew_seconds' => Cache::get('pos.clock_skew_seconds'),
            'pending_sales' => $pendingSales,
            'pending_contacts' => $pendingContacts,
            'pending_cash_logs' => $pendingCashLogs,
            'failed_sales' => $failedSales,
            'watermark' => Cache::get('pos.sync_watermark'),
            'rounds' => $this->rounds(),
        ];
    }

    /**
     * Pull one table whole.
     *
     * @param  array<string, mixed>  $result
     * @return int|null the number of rows written, null when the master could
     *                  not be reached
     */
    private function pullTable(string $table, array &$result): ?int
    {
        try {
            $rows = $this->master->table($table, $this->queryFor($table));
        } catch (MasterUnreachableException $e) {
            $result['error'] = $e->getMessage();

            Cache::put('pos.last_error', $result['error'], now()->addDays(7));

            return null;
        }

        try {
            $rows = $this->rowsTheTillCanHold($table, $rows);
            $written = $this->store($table, $rows);
        } catch (\Throwable $e) {
            // One broken table must not stop the rest: the counter sells with
            // what it already has.
            Log::error('Pos sync: a table could not be written', [
                'table' => $table,
                'error' => $e->getMessage(),
            ]);

            $result['tables'][$table] = 'failed: '.$e->getMessage();

            return 0;
        }

        $result['tables'][$table] = 'ok';
        $result['counts'][$table] = $written;

        // The pictures of the products travel with the products: a counter
        // that cannot show a picture sells a product nobody recognises.
        if ($table === 'products') {
            $this->fetchImages($rows);
        }

        return $written;
    }

    /**
     * The query that goes with a table.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function queryFor(string $table): array
    {
        if ($table === 'stocks') {
            return ['store_id' => Pos::storeId()];
        }

        if ($table === 'registers') {
            // The counter only needs the counter it invoices under.
            return ['register_no' => Pos::registerNo()];
        }

        if ($table === 'settings' || $table === 'shifts' || $table === 'held_carts' || $table === 'loyalty_point_transactions') {
            return ['store_id' => Pos::storeId()];
        }

        return [];
    }

    /**
     * Write the rows of the master into the local tables.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function store(string $table, array $rows): int
    {
        // Custom fields are replaced whole: an empty list from the master
        // means the builder has no fields left, so local definitions go too.
        if ($table === 'custom_fields') {
            return $this->storeCustomFields($rows);
        }

        if ($rows === []) {
            return 0;
        }

        $spec = self::COLUMNS[$table];

        $target = $spec['table'] ?? $table;

        if ($table === 'contacts') {
            return $this->storeContacts($rows);
        }

        if ($table === 'registers') {
            return $this->storeRegisters($rows);
        }

        if ($table === 'roles') {
            return $this->storeRoles($rows);
        }

        if ($table === 'permissions') {
            return $this->storePermissions($rows);
        }

        if ($table === 'role_has_permissions') {
            return $this->storeRoleHasPermissions($rows);
        }

        if ($table === 'loyalty_point_transactions') {
            return $this->storeLoyaltyPointTransactions($rows);
        }

        if ($table === 'settings') {
            return $this->storeByNaturalKey($rows, 'settings', 'meta_key', [
                'meta_key', 'meta_value', 'store_id',
            ]);
        }

        if ($table === 'charges') {
            return $this->storeByNaturalKey($rows, 'charges', 'name', [
                'name', 'charge_type', 'rate_value', 'rate_type',
                'description', 'is_active', 'is_default',
            ]);
        }

        if ($table === 'payment_methods') {
            return $this->storePaymentMethods($rows);
        }

        if ($table === 'collection_product') {
            return $this->storeCollectionProducts($rows);
        }

        $now = now()->format('Y-m-d H:i:s');

        // Some tables are pivots without a time of their own.
        $hasTimestamps = Schema::hasColumns($target, ['created_at', 'updated_at']);

        $payload = [];

        // The rows the counter owns are the counter's own: the replication never
        // writes over them.
        $own = $table === 'users' ? $this->localUsers() : [];

        // A shift or held cart the counter changed locally but has not pushed
        // yet must survive the next pull. Otherwise the master's older copy
        // would overwrite a close/resume before the counter gets to push it.
        $pendingSyncIds = [];
        if (in_array($table, ['shifts', 'held_carts'], true)
            && Schema::hasColumn($target, 'sync_id')
            && Schema::hasColumn($target, 'synced_at')) {
            $pendingSyncIds = DB::table($target)
                ->whereNotNull('sync_id')
                ->whereNull('synced_at')
                ->pluck('sync_id')
                ->all();
        }

        foreach ($rows as $row) {
            if ($pendingSyncIds !== [] && ! empty($row['sync_id']) && in_array($row['sync_id'], $pendingSyncIds, true)) {
                continue;
            }

            $values = [];

            foreach ($spec['columns'] as $column => $source) {
                if (! array_key_exists($source, $row)) {
                    continue;
                }

                $value = $row[$source];

                if (in_array($column, self::DATES, true)) {
                    $value = $this->date($value);
                } elseif (in_array($column, self::JSONS, true) && is_array($value)) {
                    $value = json_encode($value);
                } elseif (is_string($value) && is_numeric($value) && ($column === 'id' || str_ends_with($column, '_id'))) {
                    // The master sends the ids as numbers, but a json answer
                    // may carry them as text.
                    $value = (int) $value;
                }

                $values[$column] = $value;
            }

            if ($values === []) {
                // The row holds none of the columns this table has: there is
                // nothing to write.
                continue;
            }

            $this->rememberPulledRow($table, $spec['conflict'], $values);

            if (isset($own[$values['id'] ?? 0])) {
                continue;
            }

            if ($hasTimestamps) {
                $values['created_at'] = $values['created_at'] ?? $now;
                $values['updated_at'] = $values['updated_at'] ?? $now;
            }

            // A row the master still has is alive on the counter, even when a
            // change feed delete had soft-deleted it here before. Tables such
            // as shifts and held carts send their own deleted_at explicitly,
            // so an explicit value from the master is kept.
            if (Schema::hasColumn($target, 'deleted_at') && ! array_key_exists('deleted_at', $values)) {
                $values['deleted_at'] = null;
            }

            $payload[] = $values;
        }

        if ($payload === []) {
            return 0;
        }

        if ($table === 'stocks') {
            foreach ($payload as $values) {
                $this->rememberStockBatch($values);
            }
        }

        $update = array_values(array_diff(array_keys($payload[0]), $spec['conflict']));

        // A row whose every column is part of its own key has nothing to
        // update: it either is there or it is not. Such a row is written
        // when it is missing and left alone when it is there, so a second
        // pull of the same rows does not stumble over its own first pull.
        if ($update === []) {
            foreach (array_chunk($payload, 200) as $chunk) {
                DB::table($target)->insertOrIgnore($chunk);
            }

            return count($payload);
        }

        if ($table === 'products') {
            DB::transaction(function () use ($target, $payload, $spec, $update) {
                // Products carry unique sku/barcode values. Existing local
                // rows under another id (bundle demo rows, or an older copy)
                // must not make the whole products pull fail.
                if (DB::table($target)->exists()) {
                    $this->clearConflictingProductKeys($payload);
                }

                foreach (array_chunk($payload, 200) as $chunk) {
                    DB::table($target)->upsert($chunk, $spec['conflict'], $update);
                }
            });

            return count($payload);
        }

        foreach (array_chunk($payload, 200) as $chunk) {
            DB::table($target)->upsert($chunk, $spec['conflict'], $update);
        }

        return count($payload);
    }

    /**
     * Store a table whose unique row identity is a business key, not its id.
     *
     * Settings and charges can have different ids on the master and on the
     * counter (bundle demo rows, re-created rows). Writing the master id over
     * a local row can collide with the primary key of another row, so the
     * local id is kept and the row is matched by its business key.
     */
    private function storeByNaturalKey(
        array $rows,
        string $table,
        string $key,
        array $columns
    ): int {
        $now = now()->format('Y-m-d H:i:s');
        $hasTimestamps = Schema::hasColumns($table, ['created_at', 'updated_at']);
        $written = 0;

        foreach ($rows as $row) {
            $keyValue = $row[$key] ?? null;

            if ($keyValue === null || $keyValue === '') {
                continue;
            }

            $values = [];

            foreach ($columns as $column) {
                if (! array_key_exists($column, $row)) {
                    continue;
                }

                $value = $row[$column];

                if (in_array($column, self::JSONS, true) && is_array($value)) {
                    $value = json_encode($value);
                }

                $values[$column] = $value;
            }

            if ($values === []) {
                continue;
            }

            $existing = DB::table($table)->where($key, $keyValue)->first();

            if ($existing) {
                if ($hasTimestamps) {
                    $values['updated_at'] = $now;
                }

                DB::table($table)->where($key, $keyValue)->update($values);
            } else {
                if ($hasTimestamps) {
                    $values['created_at'] = $now;
                    $values['updated_at'] = $now;
                }

                DB::table($table)->insert($values);
            }

            $this->rememberPulledRow($table, [$key], $values + [$key => $keyValue]);
            $written++;
        }

        return $written;
    }

    /**
     * Replace the collection-product links with the master's copy.
     *
     * The pivot is entirely owned by the master and its ids can differ from
     * local rows; replacing it also avoids primary-key/id collisions. Links
     * pointing at a product or collection the counter does not have are
     * skipped so foreign keys stay intact.
     */
    private function storeCollectionProducts(array $rows): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $hasTimestamps = Schema::hasColumns('collection_product', ['created_at', 'updated_at']);

        $collections = array_flip(
            DB::table('collections')->pluck('id')->map(fn ($id) => (int) $id)->all()
        );
        $products = array_flip(
            DB::table('products')
                ->whereNull('deleted_at')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all()
        );

        $payload = [];
        $seen = [];

        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $collectionId = (int) ($row['collection_id'] ?? 0);
            $productId = (int) ($row['product_id'] ?? 0);
            $pair = $collectionId.'|'.$productId;

            if ($id <= 0
                || ! isset($collections[$collectionId])
                || ! isset($products[$productId])
                || isset($seen[$pair])) {
                continue;
            }

            $seen[$pair] = true;

            $values = [
                'id' => $id,
                'collection_id' => $collectionId,
                'product_id' => $productId,
            ];

            if ($hasTimestamps) {
                $values['created_at'] = $now;
                $values['updated_at'] = $now;
            }

            $this->rememberPulledRow('collection_product', ['collection_id', 'product_id'], $values);
            $payload[] = $values;
        }

        DB::transaction(function () use ($payload) {
            DB::table('collection_product')->delete();

            if ($payload !== []) {
                DB::table('collection_product')->insert($payload);
            }
        });

        return count($payload);
    }

    /**
     * Clear sku/barcode values that the incoming products are about to own.
     *
     * @param  array<int, array<string, mixed>>  $payload
     */
    private function clearConflictingProductKeys(array $payload): void
    {
        $ids = [];
        $skus = [];
        $barcodes = [];

        foreach ($payload as $values) {
            if (isset($values['id'])) {
                $ids[] = (int) $values['id'];
            }

            if (! empty($values['sku'])) {
                $skus[] = $values['sku'];
            }

            if (! empty($values['barcode'])) {
                $barcodes[] = $values['barcode'];
            }
        }

        foreach (array_chunk(array_values(array_unique($ids)), 200) as $chunk) {
            DB::table('products')
                ->whereIn('id', $chunk)
                ->update(['sku' => null, 'barcode' => null]);
        }

        foreach (array_chunk(array_values(array_unique($skus)), 200) as $chunk) {
            DB::table('products')
                ->whereIn('sku', $chunk)
                ->update(['sku' => null]);
        }

        foreach (array_chunk(array_values(array_unique($barcodes)), 200) as $chunk) {
            DB::table('products')
                ->whereIn('barcode', $chunk)
                ->update(['barcode' => null]);
        }
    }

    /**
     * Store loyalty ledger rows from the master, resolving the master's
     * customer id to the counter's local customer row.
     */
    private function storeLoyaltyPointTransactions(array $rows): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $written = 0;

        foreach ($rows as $row) {
            $syncId = $row['sync_id'] ?? null;

            if (empty($syncId)) {
                continue;
            }

            // A counter change waiting to go up is not overwritten by the
            // master's older copy of the same transaction.
            $existing = DB::table('loyalty_point_transactions')->where('sync_id', $syncId)->first();
            if ($existing && $existing->synced_at === null) {
                continue;
            }

            $masterContactId = (int) ($row['contact_id'] ?? 0);
            $contact = Contact::where('master_id', $masterContactId)->first()
                ?? Contact::where('id', $masterContactId)->first();

            if (! $contact) {
                continue;
            }

            $values = [
                'sync_id' => $syncId,
                'contact_id' => $contact->id,
                'store_id' => (int) ($row['store_id'] ?? 1),
                'points' => (float) ($row['points'] ?? 0),
                'type' => $row['type'] ?? 'manual_adjustment',
                'description' => $row['description'] ?? null,
                'expires_at' => $this->date($row['expires_at'] ?? null),
                'created_by' => $row['created_by'] ?? 1,
                'created_at' => $this->date($row['created_at'] ?? null) ?? $now,
                'updated_at' => $this->date($row['updated_at'] ?? null) ?? $now,
                'synced_at' => $this->date($row['updated_at'] ?? null) ?? $now,
            ];

            DB::table('loyalty_point_transactions')->updateOrInsert(
                ['sync_id' => $syncId],
                $values
            );

            $written++;
        }

        return $written;
    }

    /**
     * Write the master's roles with the master's own ids.
     *
     * A counter seeds its roles independently, so the same role may already
     * be there under another id. Upserting by id would then trip over the
     * unique name of the local row. The roles are rewritten instead, and the
     * staff assignments are carried over by role name so no one loses access
     * to the pages the master still grants.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function storeRoles(array $rows): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $payload = [];

        foreach ($rows as $row) {
            if (empty($row['id']) || empty($row['name'])) {
                continue;
            }

            $payload[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'guard_name' => (string) ($row['guard_name'] ?? 'web'),
                'requires_open_shift' => (bool) ($row['requires_open_shift'] ?? false),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($payload === []) {
            return 0;
        }

        DB::transaction(function () use ($payload) {
            $nameKey = fn ($name, $guard) => $guard.'|'.$name;

            $oldKeys = [];
            foreach (DB::table('roles')->get(['id', 'name', 'guard_name']) as $role) {
                $oldKeys[(int) $role->id] = $nameKey($role->name, $role->guard_name);
            }

            $assignments = DB::table('model_has_roles')
                ->get(['role_id', 'model_id', 'model_type']);

            // The pivot is rebuilt from the master after the permissions; the
            // assignments are restored below so a user is never left roleless.
            DB::table('role_has_permissions')->delete();
            DB::table('roles')->delete();
            DB::table('roles')->insert(array_values($payload));

            $newIds = [];
            foreach (DB::table('roles')->get(['id', 'name', 'guard_name']) as $role) {
                $newIds[$nameKey($role->name, $role->guard_name)] = (int) $role->id;
            }

            $restored = [];
            foreach ($assignments as $assignment) {
                $key = $oldKeys[(int) $assignment->role_id] ?? null;

                if ($key === null || ! isset($newIds[$key])) {
                    continue;
                }

                $id = $newIds[$key].'|'.$assignment->model_id.'|'.$assignment->model_type;
                $restored[$id] = [
                    'role_id' => $newIds[$key],
                    'model_id' => $assignment->model_id,
                    'model_type' => $assignment->model_type,
                ];
            }

            if ($restored !== []) {
                DB::table('model_has_roles')->insertOrIgnore(array_values($restored));
            }
        });

        return count($payload);
    }

    /**
     * Write the master's permissions with the master's own ids.
     *
     * A counter seeds its permissions independently, so local ids need not
     * match the master's. Rewriting them makes the ids in the master's
     * role_has_permissions (and model_has_roles) pivot rows line up again.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function storePermissions(array $rows): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $payload = [];

        foreach ($rows as $row) {
            if (empty($row['id']) || empty($row['name'])) {
                continue;
            }

            $payload[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'guard_name' => (string) ($row['guard_name'] ?? 'web'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($payload === []) {
            return 0;
        }

        DB::transaction(function () use ($payload) {
            DB::table('role_has_permissions')->delete();
            DB::table('permissions')->delete();
            DB::table('permissions')->insert(array_values($payload));
        });

        return count($payload);
    }

    /**
     * Replace the role permissions with the master's picture.
     *
     * A permission taken away on the master has to disappear on the counter
     * too, so the whole pivot is rewritten from the master instead of upserted.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function storeRoleHasPermissions(array $rows): int
    {
        $payload = [];

        foreach ($rows as $row) {
            if (empty($row['role_id']) || empty($row['permission_id'])) {
                continue;
            }

            $payload[] = [
                'permission_id' => (int) $row['permission_id'],
                'role_id' => (int) $row['role_id'],
            ];
        }

        DB::transaction(function () use ($payload) {
            DB::table('role_has_permissions')->delete();

            if ($payload !== []) {
                DB::table('role_has_permissions')->insert($payload);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return count($payload);
    }

    /**
     * Get the pictures of the products from the master.
     *
     * A picture that is already on the counter is left alone: the counter keeps
     * working while the master is away.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function fetchImages(array $rows): void
    {
        foreach ($rows as $row) {
            $path = $row['image_path'] ?? null;

            if (! $path) {
                continue;
            }

            if (Storage::disk('public')->exists($path)) {
                continue;
            }

            $url = $this->master->assetUrl($row['image_url'] ?? $path);

            if (! $url) {
                continue;
            }

            try {
                $response = Http::timeout(30)->withOptions(Pos::httpOptions())->get($url);

                if ($response->successful()) {
                    Storage::disk('public')->put($path, $response->body());
                }
            } catch (\Throwable $e) {
                // A missing picture is not a reason to stop the sync.
                Log::warning('Pos sync: a picture could not be fetched', [
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Take the changes the master made since the entry the counter last applied.
     *
     * The watermark is the id of the journal entry, so the counter and the
     * master never have to agree on a clock.
     *
     * @return array<string, mixed>|null null when the master has no feed
     */
    private function pullChanges(int $since): ?array
    {
        $counts = [];
        $next = $since;

        for ($page = 0; $page < self::FEED_PAGES_PER_ROUND; $page++) {
            try {
                $answer = $this->master->changes($next);
            } catch (MasterUnreachableException $e) {
                Log::warning('Pos sync: the change feed could not be read', [
                    'since' => $next,
                    'error' => $e->getMessage(),
                ]);

                return $page === 0 ? null : ['counts' => $counts, 'watermark' => $next];
            }

            $changes = $answer['changes'] ?? (is_array($answer['data'] ?? null) ? $answer['data'] : []);

            if (! is_array($changes)) {
                $changes = [];
            }

            // A master that does not know the feed answers without a journal:
            // the counter falls back to pulling the tables whole.
            if (! array_key_exists('current', $answer)) {
                return $page === 0 ? null : ['counts' => $counts, 'watermark' => $next];
            }

            $current = (int) ($answer['current'] ?? 0);

            // The journal keeps the changes for a month. A counter that stood
            // before the oldest entry that is left has missed changes, so it
            // pulls everything again instead of learning half of it.
            if ($page === 0) {
                $oldest = (int) ($answer['oldest'] ?? 0);

                if ($oldest > 0 && $since < $oldest - 1) {
                    Log::info('Pos sync: the counter fell behind the journal and pulls everything again', [
                        'since' => $since,
                        'oldest' => $oldest,
                    ]);

                    return [
                        'counts' => [],
                        'watermark' => $current,
                        'behind' => true,
                    ];
                }
            }

            foreach ($changes as $change) {
                $id = (int) ($change['id'] ?? 0);

                if ($id > $next) {
                    $next = $id;
                }

                $table = $change['table_name'] ?? null;

                if (! in_array($table, self::FEED_TABLES, true)) {
                    continue;
                }

                try {
                    $written = $this->applyChange($change);
                } catch (\Throwable $e) {
                    Log::error('Pos sync: a change could not be applied', [
                        'table' => $table,
                        'row_id' => $change['row_id'] ?? null,
                        'error' => $e->getMessage(),
                    ]);

                    continue;
                }

                if ($written > 0) {
                    $counts[$table] = ($counts[$table] ?? 0) + $written;
                }
            }

            // Nothing came back: the counter stands where the master stands.
            if ($changes === []) {
                $next = max($next, $current);
                break;
            }

            $hasMore = (bool) ($answer['has_more'] ?? false);

            if (! $hasMore || $next <= $since || $next >= $current) {
                break;
            }
        }

        // Nothing changed at all: the counter stands where it stands.
        if ($next === $since) {
            $next = max($since, 0);
        }

        return ['counts' => $counts, 'watermark' => $next];
    }

    /**
     * The newest entry of the journal of the master.
     */
    private function currentWatermark(): ?int
    {
        try {
            $answer = $this->master->changes(0);
        } catch (MasterUnreachableException $e) {
            return null;
        }

        if (! array_key_exists('current', $answer)) {
            return null;
        }

        return (int) ($answer['current'] ?? 0);
    }

    /**
     * Write one change of the master into the local tables.
     *
     * The payload of a change is the row as the master holds it, so the
     * counter writes the columns it knows - the same names, the same values.
     *
     * @param  array<string, mixed>  $change
     */
    private function applyChange(array $change): int
    {
        $table = $change['table_name'];
        $rowId = (int) ($change['row_id'] ?? 0);

        if ($rowId <= 0) {
            return 0;
        }

        if (($change['op'] ?? 'upsert') === 'delete') {
            $this->removeRow($table, $rowId);

            return 1;
        }

        $payload = $change['payload'] ?? null;

        if (! is_array($payload) || $payload === []) {
            return 0;
        }

        // A customer the counter created itself keeps its own id.
        if ($table === 'contacts') {
            return $this->storeContacts([$payload]);
        }

        // A register is matched by its number and never by the master's id -
        // the same rule a whole pull follows.
        if ($table === 'registers') {
            return $this->storeRegisters([$payload]);
        }

        return $this->writeRow($table, $rowId, $payload);
    }

    /**
     * Write a row of the master into the local table.
     *
     * @param  array<string, mixed>  $payload
     */
    private function writeRow(string $table, int $rowId, array $payload): int
    {
        $spec = self::COLUMNS[$table];

        $target = $spec['table'] ?? $table;

        // Only the columns the counter really has.
        $columns = Schema::getColumnListing($target);

        $values = array_intersect_key($payload, array_flip($columns));

        // The attachments stay with the master: the counter keeps the picture in
        // its own storage and points at it by path.
        unset($values['attachment_id']);

        $values['id'] = $rowId;

        // A counter only holds the stock of its own store.
        if ($table === 'stocks' && (int) ($values['store_id'] ?? 0) !== (int) Pos::storeId()) {
            return 0;
        }

        if ($values === []) {
            return 0;
        }

        DB::table($target)->upsert(
            [$values],
            ['id'],
            array_values(array_diff(array_keys($values), ['id']))
        );

        $this->rememberStockBatch($values);

        return 1;
    }

    /**
     * Note that the master wrote the stock of a batch in this round.
     *
     * Only a batch the master wrote may have its number adjusted: the
     * number of a batch the master did not send is the number the counter
     * already holds, with the counter's own sales taken off.
     *
     * @param  array<string, mixed>  $values
     */
    private function rememberStockBatch(array $values): void
    {
        $batchId = (int) ($values['batch_id'] ?? 0);

        if ($batchId > 0) {
            $this->writtenStockBatches[$batchId] = true;
        }
    }

    /**
     * The members of the staff the counter keeps for itself.
     *
     * The local admin is the counter's own: the replication never writes over
     * it, however the master numbers its own staff.
     *
     * @return array<int, true>
     */
    private function localUsers(): array
    {
        return DB::table('users')
            ->where('source', 'local')
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    /**
     * Take a row of the master away from the counter.
     *
     * A table that keeps its rows after a delete gets a soft delete, the
     * others lose the row.
     */
    private function removeRow(string $table, int $rowId): void
    {
        $target = self::COLUMNS[$table]['table'] ?? $table;

        // The links of a collection go with it. The master drops them by the
        // cascade of its foreign key; the counter has to do it itself.
        if ($table === 'collections') {
            DB::table('collection_product')->where('collection_id', $rowId)->delete();
        }

        if (Schema::hasColumn($target, 'deleted_at')) {
            DB::table($target)->where('id', $rowId)->update(['deleted_at' => now()]);

            return;
        }

        DB::table($target)->where('id', $rowId)->delete();
    }

    /**
     * The pictures of the master.
     *
     * The master keeps the list of the pictures it has. The counter fetches the
     * ones it does not have yet and the ones that changed, and gives the ones
     * the master does not keep any more back.
     */
    private function syncFiles(): void
    {
        try {
            $files = $this->master->files();
        } catch (MasterUnreachableException $e) {
            // The pictures are not worth a broken round: the counter sells with
            // the pictures it already has.
            return;
        }

        $known = Cache::get('pos.sync_files', []);
        $current = [];

        foreach ($files as $file) {
            $path = $file['path'] ?? null;

            if (! $path) {
                continue;
            }

            $current[] = $path;

            $size = $file['size'] ?? null;

            if (Storage::disk('public')->exists($path)) {
                $local = Storage::disk('public')->size($path);

                if ($size === null || (int) $local === (int) $size) {
                    // The counter has this picture.
                    continue;
                }
            }

            $response = $this->master->file($path);

            if ($response === null || ! $response->successful()) {
                continue;
            }

            try {
                Storage::disk('public')->put($path, $response->body());
            } catch (\Throwable $e) {
                Log::warning('Pos sync: a picture could not be stored', [
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // The pictures the master does not keep any more.
        foreach ($known as $path) {
            if (! is_string($path) || in_array($path, $current, true)) {
                continue;
            }

            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable $e) {
                Log::warning('Pos sync: a picture could not be given back', [
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Cache::put('pos.sync_files', $current, now()->addDays(365));
    }

    /**
     * The rows the counter can hold.
     *
     * A stock can point at a batch the master does not send any more (a
     * batch that was put away keeps its leftover stock on the master). The
     * counter cannot hold such a row - it has no batch to point at - and the
     * master would not sell it either.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function rowsTheTillCanHold(string $table, array $rows): array
    {
        if ($table === 'batches') {
            $productIds = array_values(array_filter(array_column($rows, 'product_id')));
            $contactIds = array_values(array_filter(array_column($rows, 'contact_id')));

            $knownProducts = $productIds === []
                ? []
                : array_flip(
                    Product::whereIn('id', $productIds)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all()
                );

            $knownContacts = $contactIds === []
                ? []
                : array_flip(
                    Contact::whereIn('id', $contactIds)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all()
                );

            $result = [];

            foreach ($rows as $row) {
                $productId = (int) ($row['product_id'] ?? 0);

                if (! isset($knownProducts[$productId])) {
                    continue;
                }

                $contactId = (int) ($row['contact_id'] ?? 0);

                if ($contactId > 0 && ! isset($knownContacts[$contactId])) {
                    // The supplier was deleted on the master. Keep the batch
                    // (and its price/stock) without the missing reference.
                    $row['contact_id'] = null;
                }

                $result[] = $row;
            }

            return $result;
        }

        if ($table === 'stocks') {
            $batchIds = array_filter(array_column($rows, 'batch_id'));

            $known = $batchIds === []
                ? []
                : DB::table('product_batches')->whereIn('id', $batchIds)->pluck('id')->all();

            return array_values(array_filter($rows, fn ($row) => in_array($row['batch_id'] ?? null, $known, true)));
        }

        return $rows;
    }

    /**
     * The batches whose stock the master wrote in this round.
     *
     * The stock of a batch is only rewritten when the master sends that row.
     * A round that does not touch a batch must not touch its number either -
     * the counter has already taken its own sales off that number.
     *
     * @var array<int, true>
     */
    private array $writtenStockBatches = [];

    /**
     * Take the sales that have not reached the master yet off the stock.
     *
     * The master sends the stock as it knows it. The sales of this counter that
     * are still on their way are not part of that number yet, so they are
     * taken off here: the counter must not sell what the master has already
     * promised to somebody else.
     *
     * Only the batches the master wrote in this round are adjusted: the
     * number of a batch the master did not send is the number the counter
     * already holds, with its own sales taken off. Taking them off a second
     * time would count the same sale twice, and again in the round after.
     */
    private function takeOffPendingSales(): void
    {
        if ($this->writtenStockBatches === []) {
            return;
        }

        $saleIds = Sale::whereNull('synced_at')
            ->whereNotNull('sync_id')
            ->pluck('id');

        if ($saleIds->isEmpty()) {
            return;
        }

        $items = DB::table('sale_items')
            ->whereIn('sale_id', $saleIds)
            ->whereNotNull('batch_id')
            ->get(['product_id', 'batch_id', 'quantity', 'free_quantity']);

        if ($items->isEmpty()) {
            return;
        }

        $productIds = $items->pluck('product_id')->filter()->unique()->all();

        $managed = $productIds === []
            ? []
            : Product::whereIn('id', $productIds)->pluck('is_stock_managed', 'id')->all();

        $pending = [];

        foreach ($items as $item) {
            if (! (int) ($managed[$item->product_id] ?? 1)) {
                continue;
            }

            $quantity = (float) $item->quantity + (float) ($item->free_quantity ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            $pending[$item->batch_id] = ($pending[$item->batch_id] ?? 0) + $quantity;
        }

        foreach ($pending as $batchId => $quantity) {
            if (! isset($this->writtenStockBatches[$batchId])) {
                continue;
            }

            $stock = DB::table('product_stocks')
                ->where('batch_id', $batchId)
                ->where('store_id', Pos::storeId())
                ->first();

            if (! $stock) {
                continue;
            }

            DB::table('product_stocks')
                ->where('id', $stock->id)
                ->update(['quantity' => max(0, (float) $stock->quantity - $quantity)]);
        }
    }

    /**
     * Write the contacts of the master into the local table.
     *
     * A contact the counter created itself keeps its own id: the master knows
     * it under another one, and the sale that points at it has to keep
     * pointing at the right customer. Such a contact is recognised by its
     * sync id.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function storeContacts(array $rows): int
    {
        $own = Contact::whereNotNull('sync_id')->pluck('id', 'sync_id');

        $now = now()->format('Y-m-d H:i:s');

        $written = 0;

        foreach ($rows as $row) {
            $syncId = $row['sync_id'] ?? null;

            $values = [
                'name' => $row['name'] ?? 'Customer',
                'email' => $row['email'] ?? null,
                'phone' => $row['phone'] ?? null,
                'whatsapp' => $row['whatsapp'] ?? null,
                'address' => $row['address'] ?? null,
                'type' => in_array($row['type'] ?? null, ['customer', 'vendor'], true) ? $row['type'] : 'customer',
                'loyalty_points' => $row['loyalty_points'] ?? null,
                'updated_at' => $this->date($row['updated_at'] ?? null) ?? $now,
                'deleted_at' => null,
            ];

            if (array_key_exists('meta_data', $row)) {
                $metaData = $row['meta_data'];

                if (is_array($metaData)) {
                    $metaData = json_encode($metaData);
                }

                $values['meta_data'] = $metaData;
            }

            if ($syncId && $own->has($syncId)) {
                // The counter's own customer: everything but the balance belongs
                // to the master, the balance is the counter's own bookkeeping
                // until the sales have gone up.
                //
                // A change the counter has not pushed yet is left alone: the
                // cashier's work stands until the master has taken it.
                $localId = $own->get($syncId);
                $this->rememberPulledRow('contacts', ['id'], ['id' => (int) $localId]);

                $local = Contact::find($localId);

                if ($local && $local->synced_at === null) {
                    continue;
                }

                Contact::where('id', $localId)->update($values);

                $written++;

                continue;
            }

            $this->rememberPulledRow('contacts', ['id'], ['id' => (int) $row['id']]);

            $values['balance'] = (float) ($row['balance'] ?? 0);
            $values['sync_id'] = $syncId;
            $values['created_at'] = $now;

            // A customer the master keeps and the counter never touched: the
            // master has it, so there is nothing to push.
            $values['synced_at'] = $now;

            DB::table('contacts')->upsert(
                [$values + ['id' => (int) $row['id']]],
                ['id'],
                array_values(array_diff(array_keys($values), ['id']))
            );

            $written++;
        }

        return $written;
    }

    /**
     * Write the master's counter into the local table.
     *
     * The counter is the counter's own: the counter counts in its own sequence and
     * never counts back - a number it has handed out is gone for good. The
     * master's copy of that counter is a shadow of where the sequence stands,
     * so it is a floor and not a replacement: the counter keeps its own number
     * when it is ahead, and takes the master's when it is behind.
     *
     * A counter that was reinstalled has lost its counter - its disk was wiped
     * and the numbers it handed out are gone with it. The master still knows
     * how far the sequence went, so the counter picks the count up there and
     * carries on instead of handing out a number the master already holds.
     *
     * Only the counter's own counter is written: the counters of the other counters
     * are none of its business, and the master's row ids would fight with the
     * ids the counter keeps for itself.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    /**
     * Store payment methods from the master.
     *
     * The master owns this list. Rows removed on the master are removed here
     * as well; transactions keep their stored key/label strings.
     */
    /**
     * Store custom field definitions from the master.
     *
     * The master owns the builder. Definitions keyed by entity + key are
     * updated, missing ones inserted, and definitions the master removed are
     * removed here as well. Values already saved in meta_data stay untouched.
     */
    private function storeCustomFields(array $rows): int
    {
        $keys = [];
        $written = 0;
        $now = now()->format('Y-m-d H:i:s');

        foreach ($rows as $row) {
            if (empty($row['entity']) || empty($row['key'])) {
                continue;
            }

            $entity = (string) $row['entity'];
            $key = (string) $row['key'];
            $keys[$entity.'|'.$key] = true;

            $options = $row['options'] ?? null;

            if (is_array($options)) {
                $options = $options === [] ? null : json_encode(array_values($options));
            }

            $values = [
                'label' => $row['label'] ?? $key,
                'type' => $row['type'] ?? 'text',
                'options' => $options,
                'placeholder' => $row['placeholder'] ?? null,
                'help_text' => $row['help_text'] ?? null,
                'default_value' => $row['default_value'] ?? null,
                'is_required' => (bool) ($row['is_required'] ?? false),
                'is_active' => (bool) ($row['is_active'] ?? true),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'updated_at' => $now,
            ];

            $this->rememberPulledRow('custom_fields', ['entity', 'key'], [
                'entity' => $entity,
                'key' => $key,
            ]);

            $existing = DB::table('custom_fields')
                ->where('entity', $entity)
                ->where('key', $key)
                ->first();

            if ($existing) {
                DB::table('custom_fields')
                    ->where('entity', $entity)
                    ->where('key', $key)
                    ->update($values);
            } else {
                DB::table('custom_fields')->insert(array_merge($values, [
                    'entity' => $entity,
                    'key' => $key,
                    'created_at' => $now,
                ]));
            }

            $written++;
        }

        foreach (DB::table('custom_fields')->get(['id', 'entity', 'key']) as $existing) {
            if (! isset($keys[$existing->entity.'|'.$existing->key])) {
                DB::table('custom_fields')->where('id', $existing->id)->delete();
            }
        }

        return $written;
    }

    private function storePaymentMethods(array $rows): int
    {
        $keys = [];
        $written = 0;
        $now = now()->format('Y-m-d H:i:s');

        foreach ($rows as $row) {
            if (empty($row['key'])) {
                continue;
            }

            $keys[] = (string) $row['key'];
            $values = [
                'name' => $row['name'] ?? $row['key'],
                'behavior' => $row['behavior'] ?? 'standard',
                'requires_reference' => (bool) ($row['requires_reference'] ?? false),
                'reference_label' => $row['reference_label'] ?? null,
                'icon' => $row['icon'] ?? null,
                'color' => $row['color'] ?? null,
                'is_active' => (bool) ($row['is_active'] ?? true),
                'show_in_pos' => (bool) ($row['show_in_pos'] ?? true),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'is_system' => (bool) ($row['is_system'] ?? false),
                'updated_at' => $now,
            ];

            $existing = DB::table('payment_methods')->where('key', $row['key'])->first();

            if ($existing) {
                DB::table('payment_methods')->where('key', $row['key'])->update($values);
            } else {
                DB::table('payment_methods')->insert(array_merge($values, [
                    'key' => (string) $row['key'],
                    'created_at' => $now,
                ]));
            }

            $written++;
        }

        if ($keys !== []) {
            DB::table('payment_methods')->whereNotIn('key', $keys)->delete();
        }

        return $written;
    }

    private function storeRegisters(array $rows): int
    {
        $registerNo = Pos::registerNo();

        if ($registerNo === null) {
            return 0;
        }

        $now = now()->format('Y-m-d H:i:s');

        foreach ($rows as $row) {
            if ((int) ($row['register_no'] ?? 0) !== $registerNo) {
                continue;
            }

            $local = Register::query()->where('register_no', $registerNo)->first();

            // The counter's own count wins; the master's is the floor it rests
            // on, so a pull never counts the sequence back.
            $counter = (int) ($row['current_serial'] ?? 0);

            if ($local) {
                $counter = max($counter, (int) $local->current_serial);
            }

            $syncUuid = $row['sync_uuid'] ?? null;
            $syncUuid = is_string($syncUuid) && trim($syncUuid) !== '' ? trim($syncUuid) : null;

            // A register row left behind by an earlier pairing may still carry
            // this counter's uuid. Only the register the counter invoices under
            // owns it; the other rows keep their history but let the id go.
            if ($syncUuid !== null) {
                DB::table('registers')
                    ->where('register_no', '!=', $registerNo)
                    ->where('sync_uuid', $syncUuid)
                    ->update(['sync_uuid' => null, 'updated_at' => $now]);
            }

            $values = [
                'code' => $row['code'] ?? null,
                'store_id' => $row['store_id'] ?? null,
                'label' => $row['label'] ?? null,
                'prefix' => $row['prefix'] ?? null,
                'status' => $row['status'] ?? 'active',
                'sync_uuid' => $syncUuid,
                'current_serial' => $counter,
                'updated_at' => $now,
            ];

            // The code is unique on the counter. A register left over from an
            // earlier pairing may still carry the code the master now gives
            // this counter; move it to a harmless fallback first, and carry
            // its serial over so invoices already issued under that code are
            // never handed out a second time.
            if (! empty($values['code'])) {
                $conflicts = DB::table('registers')
                    ->where('code', $values['code'])
                    ->when($local, fn ($query) => $query->where('id', '!=', $local->id))
                    ->get(['id', 'register_no', 'current_serial']);

                foreach ($conflicts as $conflict) {
                    $counter = max($counter, (int) $conflict->current_serial);

                    $fallback = str_pad((string) $conflict->register_no, 2, '0', STR_PAD_LEFT);
                    $candidate = $fallback;
                    $suffix = 1;

                    while (DB::table('registers')
                        ->where('id', '!=', $conflict->id)
                        ->where('code', $candidate)
                        ->exists()) {
                        $candidate = substr($fallback, 0, 16).'-'.$suffix;
                        $suffix++;
                    }

                    DB::table('registers')
                        ->where('id', $conflict->id)
                        ->update(['code' => $candidate, 'updated_at' => $now]);
                }
            }

            // Invoices already issued under this code are a floor too, even
            // when the register row that issued them is gone.
            $invoiceCode = trim((string) ($values['code'] ?? ''))
                ?: str_pad((string) $registerNo, 2, '0', STR_PAD_LEFT);

            // Invoice numbers may use a custom format, so do not rely only on
            // the legacy slash shape when finding the highest serial already
            // issued under this register code.
            $numberingFormat = InvoiceNumberService::settings()['format'];
            $issuedQuery = DB::table('sales')->whereNotNull('invoice_number');

            if (str_contains($numberingFormat, '{register}') && $invoiceCode !== '') {
                $issuedQuery->where('invoice_number', 'like', '%'.$invoiceCode.'%');
            }

            $issued = $issuedQuery->pluck('invoice_number');

            foreach ($issued as $invoiceNumber) {
                $issuedCode = InvoiceNumberService::registerCodeFromInvoiceNumber($invoiceNumber);

                if (
                    $issuedCode !== null
                    && $issuedCode !== ''
                    && strtoupper($issuedCode) !== strtoupper($invoiceCode)
                ) {
                    continue;
                }

                $serial = Register::serialFromInvoiceNumber($invoiceNumber);

                if ($serial !== null) {
                    $counter = max($counter, $serial);
                }
            }

            $values['current_serial'] = $counter;

            // The primary key of the master means nothing on the counter: the
            // rows are matched by the register number, and the id the counter
            // already gave its row stays. Writing the master's id would let
            // MySQL update another local register (or clash with its uuid).
            if ($local) {
                DB::table('registers')->where('id', $local->id)->update($values);

                return 1;
            }

            DB::table('registers')->insert($values + [
                'register_no' => $registerNo,
                'created_at' => $now,
            ]);

            return 1;
        }

        return 0;
    }

    /**
     * Push the contacts the counter created or changed to the master.
     *
     * A contact the counter created waits for the master like a sale does, and
     * so does a contact the counter changed: the master has to hear about the
     * change, or its copy of the customer is a lie.
     *
     * @return array<string, mixed>
     */
    private function pushContacts(): array
    {
        $result = ['pushed' => 0, 'errors' => []];

        // Every contact the master has not taken yet.
        $contacts = Contact::whereNull('synced_at')->limit(100)->get();

        if ($contacts->isEmpty()) {
            return $result;
        }

        $payload = [];

        foreach ($contacts as $contact) {
            // A customer the counter took over from the master gets a sync id of
            // its own, so the master can recognise it from now on.
            if (empty($contact->sync_id)) {
                $contact->sync_id = (string) \Illuminate\Support\Str::uuid();
                $contact->saveQuietly();
            }

            $payload[] = [
                'sync_id' => $contact->sync_id,
                // The id the master knows this contact by. A customer the counter
                // made itself has none yet - the master has never heard of
                // it, so it creates it.
                'contact_id' => $this->masterContactIdFor($contact),
                'name' => $contact->name,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'whatsapp' => $contact->whatsapp,
                'address' => $contact->address,
                'type' => $contact->type,
                'meta_data' => $contact->meta_data,
                // The member of the staff who took the customer down.
                'created_by' => $contact->created_by,
            ];
        }

        try {
            $answer = $this->master->pushContacts($payload);
        } catch (MasterUnreachableException $e) {
            $result['errors'][] = ['error' => $e->getMessage()];

            return $result;
        }

        foreach ($answer['synced'] ?? [] as $synced) {
            $contact = Contact::where('sync_id', $synced['sync_id'] ?? null)->first();

            if ($contact && ! empty($synced['contact_id'])) {
                $contact->master_id = (int) $synced['contact_id'];
                $contact->synced_at = now();
                $contact->save();

                $result['pushed']++;
            }
        }

        foreach ($answer['errors'] ?? [] as $error) {
            $result['errors'][] = $error;
        }

        return $result;
    }

    /**
     * The id the master knows a contact under, or null when the master has
     * never heard of it.
     *
     * A customer the counter created itself has an id of its own until the
     * master has it, so the master names it - and the counter remembers the id
     * in master_id. A customer the counter took over from the master keeps the
     * master's id, because the counter mirrors the ids of the master - even
     * when the counter has changed it and the change is still on its way up.
     */
    private function masterContactIdFor(Contact $contact): ?int
    {
        if ($contact->master_id) {
            return (int) $contact->master_id;
        }

        if ((int) $contact->id < Pos::localIdBase()) {
            return (int) $contact->id;
        }

        return null;
    }

    /**
     * Push the cash movements the counter made while the master was away.
     *
     * The cash a counter takes for a sale is not pushed: the master books the
     * sale and writes the cash movement down itself. The movements that
     * belong to no sale - a cash drop, a handover - only exist on the counter
     * until they go up.
     *
     * @return array<string, mixed>
     */
    private function pushCashLogs(): array
    {
        $result = ['pushed' => 0, 'errors' => []];

        $logs = \App\Models\CashLog::with('register')
            ->whereNotNull('sync_id')
            ->whereNull('synced_at')
            ->where(function ($query) {
                $query->whereNull('source')->orWhere('source', '!=', 'sales');
            })
            ->limit(100)
            ->get();

        if ($logs->isEmpty()) {
            return $result;
        }

        $payload = $logs->map(function (\App\Models\CashLog $log) {
            $register = $log->register;

            return [
                'sync_id' => $log->sync_id,
                'transaction_date' => $log->transaction_date,
                'transaction_type' => $log->transaction_type,
                'contact_id' => $log->contact_id,
                'amount' => (float) ($log->amount ?? 0),
                'source' => $log->source,
                'description' => $log->description,
                'store_id' => $log->store_id,
                'register_no' => $register?->register_no ?? \App\Helpers\Pos::registerNo(),
                'register_code' => $register?->invoiceCode(),
                'shift_sync_id' => $log->shift?->sync_id,
                'created_by' => $log->created_by,
            ];
        })->all();

        try {
            $answer = $this->master->pushCashLogs($payload);
        } catch (MasterUnreachableException $e) {
            $result['errors'][] = ['error' => $e->getMessage()];

            return $result;
        }

        foreach ($answer['synced'] ?? [] as $synced) {
            $log = \App\Models\CashLog::where('sync_id', $synced['sync_id'] ?? null)->first();

            if ($log) {
                $log->synced_at = now();
                $log->save();

                $result['pushed']++;
            }
        }

        foreach ($answer['errors'] ?? [] as $error) {
            $result['errors'][] = $error;
        }

        return $result;
    }

    /**
     * Push the sales the counter made.
     *
     * @return array<string, mixed>
     */
    private function pushSales(): array
    {
        $result = ['pushed' => 0, 'errors' => []];

        $sales = Sale::whereNull('synced_at')
            ->whereNotNull('sync_id')
            ->orderBy('id')
            ->limit(50)
            ->get();

        if ($sales->isEmpty()) {
            return $result;
        }

        $payload = [];
        $waiting = [];

        foreach ($sales as $sale) {
            $contactId = $this->masterContactId($sale->contact_id);

            if ($sale->contact_id && $contactId === null) {
                // The customer of this sale has not reached the master yet.
                $waiting[] = ['sync_id' => $sale->sync_id, 'error' => 'The customer is not on the master yet.'];

                continue;
            }

            // A return needs the sale it returns: the master has to know that
            // sale before it can book the return against it. A sale the counter
            // made itself goes up first (the rounds push in id order, so it is
            // ahead of the return anyway); one the master made is already
            // there, because the counter mirrors the master's ids.
            if ($sale->sale_type === 'return' && $sale->reference_id) {
                $original = Sale::find($sale->reference_id);

                if ($original && $original->sync_id && $original->synced_at === null) {
                    $waiting[] = [
                        'sync_id' => $sale->sync_id,
                        'error' => 'The sale it returns is not on the master yet.',
                    ];

                    continue;
                }
            }

            $payload[] = $this->salePayload($sale, $contactId);
        }

        if ($payload === []) {
            $result['errors'] = $waiting;

            return $result;
        }

        try {
            $answer = $this->master->pushSales($payload, Pos::storeId());
        } catch (MasterUnreachableException $e) {
            $result['errors'] = array_merge($waiting, [['error' => $e->getMessage()]]);

            return $result;
        }

        $synced = [];

        foreach ($answer['synced'] ?? [] as $row) {
            $synced[$row['sync_id'] ?? ''] = $row;
        }

        foreach ($sales as $sale) {
            $row = $synced[$sale->sync_id] ?? null;

            if (! $row) {
                continue;
            }

            $sale->synced_at = now();
            $sale->sync_state = 'synced';
            $sale->sync_error = null;

            // The master may have numbered the sale differently; the counter
            // shows what the books carry.
            if (! empty($row['invoice_number'])) {
                $sale->invoice_number = $row['invoice_number'];
            }

            $sale->save();

            $result['pushed']++;
        }

        foreach ($answer['errors'] ?? [] as $error) {
            $result['errors'][] = $error;

            // The master refused this sale: the counter says why, instead of
            // trying again and again without a word.
            $failed = Sale::where('sync_id', $error['sync_id'] ?? null)->first();

            if ($failed) {
                $failed->sync_state = 'failed';
                $failed->sync_error = $error['error'] ?? 'The master did not take the sale.';
                $failed->sync_attempts = (int) $failed->sync_attempts + 1;
                $failed->save();
            }
        }

        $result['errors'] = array_merge($result['errors'], $waiting);

        return $result;
    }

    /**
     * The payload of a sale, in the shape the master expects.
     *
     * @return array<string, mixed>
     */
    private function salePayload(Sale $sale, ?int $masterContactId): array
    {
        $items = $sale->saleItems()->where(function ($query) {
            $query->where('item_type', '!=', 'charge')->orWhereNull('item_type');
        })->whereNull('charge_id')->get();

        $adjustments = $sale->adjustments()->orderBy('sort_order')->orderBy('id')->get();

        $transactions = $sale->transactions()->get();

        // What the counter knows about the products. The master has the last
        // word on them, but a counter that knows better should say so.
        $productIds = $items->pluck('product_id')->filter()->unique()->all();

        $managed = $productIds === []
            ? []
            : Product::whereIn('id', $productIds)->pluck('is_stock_managed', 'id')->all();

        // A return points at the sale it returns. The counter knows that sale by
        // its own id - and, when the sale was the counter's own, by its sync id,
        // which is how the master finds the sale it booked from that push.
        $isReturn = $sale->sale_type === 'return';
        $original = $isReturn && $sale->reference_id ? Sale::find($sale->reference_id) : null;

        return [
            'sync_id' => $sale->sync_id,
            'invoice_number' => $sale->invoice_number,
            'contact_id' => $masterContactId,
            'sale_date' => $sale->sale_date,
            'sale_time' => $sale->sale_time,
            // The moment the counter made the sale. The master keeps it, so
            // the receipt and the reports show when the sale happened rather
            // than when the round happened to reach the master.
            'created_at' => $sale->created_at?->toIso8601String(),
            'net_total' => (float) $sale->total_amount,
            'discount' => (float) ($sale->discount ?? 0),
            'loyalty_points_redeemed' => (float) ($sale->loyalty_points_redeemed ?? 0),
            'loyalty_discount' => (float) ($sale->loyalty_discount ?? 0),
            'loyalty_points_earned' => (float) ($sale->loyalty_points_earned ?? 0),
            'loyalty_transactions' => \App\Models\LoyaltyPointTransaction::where('reference_id', $sale->id)
                ->whereIn('type', ['earn', 'redeem'])
                ->get()
                ->map(fn ($transaction) => [
                    'sync_id' => $transaction->sync_id,
                    'contact_id' => $masterContactId,
                    'store_id' => $transaction->store_id,
                    'points' => (float) $transaction->points,
                    'type' => $transaction->type,
                    'description' => $transaction->description,
                    'expires_at' => $transaction->expires_at?->toDateTimeString(),
                    'created_by' => $transaction->created_by,
                ])
                ->all(),
            'shift_sync_id' => $sale->shift?->sync_id,
            'total_charge_amount' => (float) ($sale->total_charge_amount ?? 0),
            'amount_received' => (float) ($sale->amount_received ?? 0),
            'profit_amount' => (float) ($sale->profit_amount ?? 0),
            'payment_status' => $sale->payment_status,
            'note' => $sale->note,
            'meta_data' => $sale->meta_data,
            'created_by' => $sale->created_by,
            // What the sale is, and for a return which sale it returns.
            'sale_type' => $isReturn ? 'return' : 'sale',
            'return_sale' => $isReturn,
            'return_sale_id' => $isReturn ? (int) $sale->reference_id : null,
            'return_sync_id' => $original?->sync_id,
            'cartItems' => $items->map(fn ($item) => [
                'id' => $item->product_id,
                'batch_id' => $item->batch_id,
                'quantity' => (float) $item->quantity,
                'price' => (float) $item->unit_price,
                'cost' => (float) ($item->unit_cost ?? 0),
                'discount' => (float) ($item->discount ?? 0),
                'flat_discount' => (float) ($item->flat_discount ?? 0),
                'is_stock_managed' => (int) ($managed[$item->product_id] ?? ($item->is_free ? 0 : 1)),
                'free_quantity' => (float) ($item->free_quantity ?? 0),
                'is_free' => (bool) ($item->is_free ?? false),
            ])->all(),
            'adjustments' => $adjustments
                ->map(fn ($adjustment) => SaleAdjustmentPresenter::forCounterPush($adjustment))
                ->all(),
            // Older masters read `charges`; new masters prefer `adjustments`.
            'charges' => $adjustments
                ->map(fn ($adjustment) => SaleAdjustmentPresenter::legacyChargeForCounterPush($adjustment))
                ->all(),
            'payments' => $transactions->map(fn ($transaction) => [
                'payment_method' => $transaction->payment_method,
                'amount' => (float) $transaction->amount,
                'reference' => $transaction->reference,
            ])->all(),
        ];
    }

    /**
     * The id the master knows a customer under.
     */
    private function masterContactId($localId): ?int
    {
        if (! $localId) {
            return null;
        }

        $contact = Contact::find($localId);

        if (! $contact) {
            return null;
        }

        return $this->masterContactIdFor($contact);
    }

    /**
     * The register this counter invoices under.
     *
     * The master hands it out when the counter registers; a counter that has it
     * but no row of its own (a fresh install) gets one here, so the invoice
     * numbers keep running.
     */
    public function ensureOwnRegister(): void
    {
        $registerNo = Pos::registerNo();

        if ($registerNo === null) {
            return;
        }

        $register = \App\Models\Register::where('register_no', $registerNo)->first();

        if ($register) {
            return;
        }

        \App\Models\Register::create([
            'register_no' => $registerNo,
            'code' => str_pad((string) $registerNo, 2, '0', STR_PAD_LEFT),
            'store_id' => Pos::storeId(),
            'label' => 'Counter '.$registerNo,
            'prefix' => null,
            'current_serial' => 0,
            'status' => 'active',
            'sync_uuid' => Pos::clientId(),
        ]);
    }

    /**
     * A date of the master as the database wants it.
     */
    private function date($value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
