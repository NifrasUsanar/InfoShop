<?php

namespace App\Http\Controllers;

use App\Models\CashLog;
use App\Helpers\Pos;
use App\Models\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Transaction;
use App\Models\Contact;
use App\Models\ProductStock;
use App\Models\Product;
use App\Models\Register;
use App\Models\Store;
use App\Models\ReloadAndBillMeta;
use App\Services\ReceiptDataService;
use App\Models\Setting;
use App\Notifications\SaleCreated;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use App\Models\Charge;
use App\Models\Shift;
use App\Models\LoyaltyPointTransaction;
use App\Services\LoyaltyService;

class POSController extends Controller
{
    public function getProducts($filters = [])
    {
        $allProducts = $filters['all_products'] ?? false;

        $query = Product::query();
        $query->select(
            'products.id',
            'products.image_url',
            'products.name',
            'products.is_stock_managed',
            DB::raw("COALESCE(pb.batch_number, 'N/A') AS batch_number"),
            DB::raw("COALESCE(product_stocks.quantity, 0) AS quantity"),
            DB::raw("COALESCE(product_stocks.quantity, 0) AS stock_quantity"),
            'pb.cost',
            'pb.price',
            'pb.id AS batch_id',
            'products.meta_data',
            'products.product_type',
            'products.alert_quantity',
            'pb.discount',
            'pb.discount_percentage'
        )
            ->leftJoin('product_batches AS pb', 'products.id', '=', 'pb.product_id') // Join with product_batches using product_id
            ->leftJoin('product_stocks', 'pb.id', '=', 'product_stocks.batch_id') // Join with product_stocks using batch_id
            ->where('product_stocks.store_id', session('store_id', Auth::user()->store_id ?? 1))
            ->where('pb.is_active', 1);

        // Apply category filter if set
        // Apply collection filter if set (supports categories, tags, brands via pivot)
        if (isset($filters['collection_id'])) {
            $query->join('collection_product', 'products.id', '=', 'collection_product.product_id')
                  ->where('collection_product.collection_id', $filters['collection_id']);
        } 
        // Apply category filter if set (legacy/direct column)
        else if (isset($filters['category_id'])) {
            $query->where('products.category_id', $filters['category_id']);
        } else if (!isset($filters['all_products'])) {
            $query->where('pb.is_featured', 1);
        }

        $productsQuery = $query->groupBy(
            'products.id',
            'products.image_url',
            'products.name',
            'products.discount',
            'products.is_stock_managed',
            DB::raw("COALESCE(pb.batch_number, 'N/A')"),
            'pb.cost',
            'pb.price',
            'pb.id',
            'product_stocks.quantity',
            'products.product_type',
            'products.meta_data',
            'products.alert_quantity',
            'pb.discount',
            'pb.discount_percentage'
        );

        if (!isset($allProducts)) {
            $productsQuery->limit(20);
        }

        $products = $productsQuery->get();

        // Convert image_url to proper storage URLs
        $products = $products->map(function ($item) {
            if (!empty($item->image_url)) {
                $item->image_url = Storage::url($item->image_url);
            }
            return $item;
        });

        return $products;
    }

    public function getProductsByFilter(Request $request)
    {
        $categoryId = $request->input('category_id');
        $collectionId = $request->input('collection_id');
        $allProducts = $request->input('all_products');

        $filters = [];

        if ($collectionId) {
            $filters['collection_id'] = $collectionId;
        } elseif ($categoryId != 0) {
            $filters['category_id'] = $categoryId;
        }

        //Return all products
        if ($allProducts == 'true') {
            $filters['all_products'] = true;
        }

        $products = $this->getProducts($filters);

        return response()->json($products);
    }

    /**
     * Props for the loyalty redemption controls in the checkout dialogs.
     */
    private function loyaltyProps(): array
    {
        $settings = LoyaltyService::settings();

        return [
            'loyalty' => [
                'enabled' => $settings['amount_per_point'] > 0,
                'amount_per_point' => $settings['amount_per_point'],
                'max_points_per_purchase' => $settings['max_points_per_purchase'],
                'points_expiration_days' => $settings['points_expiration_days'],
                'min_points_for_redeem' => $settings['min_points_for_redeem'],
            ],
        ];
    }

    /**
     * Props describing the active shift of the signed-in cashier.
     */
    private function shiftProps(?int $storeId): array
    {
        $active = Shift::activeForUser(Auth::id(), $storeId);

        return [
            'shift' => [
                'requires_shift' => (bool) Auth::user()?->requiresOpenShift(),
                'active' => $active ? [
                    'id' => $active->id,
                    'store_id' => (int) $active->store_id,
                    'register_id' => $active->register_id,
                    'opened_at' => $active->opened_at?->toDateTimeString(),
                    'opening_float' => (float) $active->opening_float,
                ] : null,
            ],
        ];
    }

    public function index()
    {
        $contacts = Contact::select('id', 'name', 'balance', 'loyalty_points')->customers()->get();
        $currentStore = Store::find(session('store_id', Auth::user()->store_id));

        if (!$currentStore) {
            return redirect()->route('store'); // Adjust the route name as necessary
        }
        $categories = Collection::where('collection_type', 'category')->get();
        $allCollections = Collection::orderByRaw("CASE WHEN collection_type = 'category' THEN 1 WHEN collection_type = 'brand' THEN 2 WHEN collection_type = 'tag' THEN 3 ELSE 4 END, parent_id IS NULL DESC, name ASC")
            ->with('children')
            ->get();
        $products = $this->getProducts();
        $miscSettings = Setting::where('meta_key', 'misc_settings')->first();
        $miscSettings = json_decode($miscSettings->meta_value, true);
        $cart_first_focus = $miscSettings['cart_first_focus'] ?? 'quantity';

        // Get default charges
        $defaultCharges = Charge::where('is_active', true)
            ->where('is_default', true)
            ->get()
            ->map(function($charge) {
                return [
                    'id' => $charge->id,
                    'name' => $charge->name,
                    'charge_type' => $charge->charge_type,
                    'rate_value' => $charge->rate_value,
                    'rate_type' => $charge->rate_type,
                    'is_active' => $charge->is_active,
                ];
            })
            ->toArray();

        return Inertia::render('POS/POS', [
            'products' => $products,
            'urlImage' => url('/storage/'),
            'customers' => $contacts,
            'currentStore' => $currentStore->name,
            'return_sale' => false,
            'sale_id' => null,
            'sale_id' => null,
            'categories' => $categories,
            'all_collections' => $allCollections,
            'cart_first_focus' => $cart_first_focus,
            'misc_settings' => $miscSettings,
            'default_charges' => $defaultCharges,
            'currentStoreId' => $currentStore->id,
            ...$this->registerProps($currentStore->id),
            ...$this->loyaltyProps(),
            ...$this->shiftProps($currentStore->id),
        ]);
    }

    /**
     * The invoice series the counter invoices under, and the ones it may pick
     * from.
     *
     * The number of the invoice carries the register, so the cashier has to
     * know which series is running. A counter is bound to its own series; a
     * master may pick one of the counters of its store.
     *
     * @return array<string, mixed>
     */
    private function registerProps(?int $storeId): array
    {
        $register = Pos::resolveRegister($storeId, Pos::registerForCurrentToken());

        $registers = Register::query()
            ->where('status', 'active')
            ->where('store_id', $storeId)
            // A series of a counter belongs to that counter - the master may not
            // invoice under it.
            ->whereNull('sync_uuid')
            ->orderBy('register_no')
            ->get(['id', 'register_no', 'label', 'current_serial']);

        if ($register && ! $registers->contains('id', $register->id)) {
            // The series of a counter is not in the list above (the list holds
            // the counters the master may invoice under), but the cashier
            // still has to see the one their own counter runs on. It is pushed
            // as the model it is - the list is a list of registers.
            $registers->push($register);
        }

        return [
            'register' => $register ? [
                'id' => $register->id,
                'register_no' => (int) $register->register_no,
                'label' => $register->label,
                'current_serial' => (int) $register->current_serial,
                'prefix' => $register->prefix,
            ] : null,
            'registers' => $registers->sortBy('register_no')->values()->map(fn ($row) => [
                'id' => $row->id,
                'register_no' => (int) $row->register_no,
                'label' => $row->label,
                'current_serial' => (int) $row->current_serial,
            ])->values(),
        ];
    }

    /**
     * Pick the invoice series the counter invoices under.
     *
     * Only a master may pick: a counter's series is the one the master knows
     * it by.
     */
    public function switchRegister(Request $request)
    {
        if (Pos::isClient()) {
            return response()->json([
                'status' => 'error',
                'message' => 'A counter is bound to its own invoice series.',
            ], 400);
        }

        $request->validate([
            'register_no' => ['required', 'integer'],
        ]);

        $register = Register::query()
            ->where('register_no', $request->integer('register_no'))
            ->where('status', 'active')
            ->whereNull('sync_uuid')
            ->first();

        if (! $register) {
            return response()->json([
                'status' => 'error',
                'message' => 'This counter is not known.',
            ], 404);
        }

        session(['pos.register_no' => (int) $register->register_no]);

        return response()->json([
            'status' => 'success',
            'message' => 'The counter now invoices under '.($register->label ?: 'counter '.$register->register_no).'.',
        ]);
    }

    public function editSale(Request $request, $sale_id)
    {
        $sale = Sale::findOrFail($sale_id);
        $contacts = Contact::select('id', 'name', 'balance', 'loyalty_points')->where('id', $sale->contact_id)->get();
        $currentStore = Store::find($sale->store_id);

        $categories = Collection::where('collection_type', 'category')->get();
        $allCollections = Collection::orderByRaw("CASE WHEN collection_type = 'category' THEN 1 WHEN collection_type = 'brand' THEN 2 WHEN collection_type = 'tag' THEN 3 ELSE 4 END, parent_id IS NULL DESC, name ASC")
            ->with('children')
            ->get();
        $products = $this->getProducts();
        $miscSettings = Setting::where('meta_key', 'misc_settings')->first();
        $miscSettings = json_decode($miscSettings->meta_value, true);
        $cart_first_focus = $miscSettings['cart_first_focus'] ?? 'quantity';

        // Get charges from the sale's sale_items
        $defaultCharges = SaleItem::where('sale_id', $sale_id)
            ->where('item_type', 'charge')
            ->get()
            ->map(function($item) {
                return [
                    'id' => $item->charge_id ?? $item->id ?? rand(100000, 999999),
                    'name' => $item->description ?? 'Charge',
                    'charge_type' => $item->charge_type ?? 'custom',
                    'rate_value' => $item->rate_value ?? 0,
                    'rate_type' => $item->rate_type ?? 'fixed',
                    'is_active' => true,
                ];
            })
            ->values()
            ->toArray();

        return Inertia::render('POS/POS', [
            'products' => $products,
            'urlImage' => url('/storage/'),
            'customers' => $contacts,
            'currentStore' => $currentStore->name,
            'return_sale' => false,
            'sale_id' => $sale->id,
            'sale_id' => $sale->id,
            'categories' => $categories,
            'all_collections' => $allCollections,
            'cart_first_focus' => $cart_first_focus,
            'edit_sale' => true,
            'sale_data' => $sale,
            'misc_settings' => $miscSettings,
            'default_charges' => $defaultCharges,
            'currentStoreId' => $sale->store_id,
            ...$this->registerProps((int) $sale->store_id),
            ...$this->loyaltyProps(),
            ...$this->shiftProps((int) $sale->store_id),
        ]);
    }

    public function returnIndex(Request $request, $sale_id)
    {
        $sale = Sale::find($sale_id);
        $contacts = Contact::select('id', 'name', 'balance', 'loyalty_points')->where('id', $sale->contact_id)->get();
        $currentStore = Store::find($sale->store_id);

        $miscSettings = Setting::where('meta_key', 'misc_settings')->first();
        $miscSettings = json_decode($miscSettings->meta_value, true);
        $cart_first_focus = $miscSettings['cart_first_focus'] ?? 'quantity';

        if (!$currentStore) {
            return redirect()->route('store'); // Adjust the route name as necessary
        }

        $products = Product::select(
            'products.id',
            'products.image_url',
            'products.name',
            'si.discount',
            'products.is_stock_managed',
            DB::raw("COALESCE(pb.batch_number, 'N/A') AS batch_number"),
            'si.unit_cost as cost',
            'si.unit_price as price',
            'si.quantity',
            'products.meta_data',
            'products.product_type',
            'si.batch_id'
        )
            ->join('sale_items AS si', function ($join) use ($sale_id) {
                $join->on('products.id', '=', 'si.product_id')
                    ->where('si.sale_id', '=', $sale_id) // Ensure product is associated with the given sale_id
                    ->where(function($q) {
                        $q->where('si.item_type', '!=', 'charge')
                          ->orWhereNull('si.item_type');
                    });
            })
            ->leftJoin('product_batches AS pb', 'products.id', '=', 'pb.product_id') // Join with product_batches using product_id
            ->leftJoin('product_stocks AS ps', 'pb.id', '=', 'si.batch_id') // Join with product_stocks using batch_id

            ->groupBy(
                'products.id',
                'products.image_url',
                'products.name',
                'si.discount',
                'products.is_stock_managed',
                DB::raw("COALESCE(pb.batch_number, 'N/A')"),
                'si.unit_cost',
                'si.unit_price',
                'si.batch_id',
                'si.quantity',
                'products.product_type',
                'products.meta_data'
            )
            ->get();

        // Convert image_url to proper storage URLs
        $products = $products->map(function ($item) {
            if (!empty($item->image_url)) {
                $item->image_url = Storage::url($item->image_url);
            }
            return $item;
        });

        // Get original charges from sale_items
        $defaultCharges = SaleItem::where('sale_id', $sale_id)
            ->where('item_type', 'charge')
            ->get()
            ->map(function($item) {
                return [
                    'id' => $item->charge_id ?? $item->id ?? rand(100000, 999999),
                    'name' => $item->description ?? 'Charge',
                    'charge_type' => $item->charge_type ?? 'custom',
                    'rate_value' => $item->rate_value ?? 0,
                    'rate_type' => $item->rate_type ?? 'fixed',
                    'is_active' => true,
                ];
            })
            ->values()
            ->toArray();

        return Inertia::render('POS/POS', [
            'products' => $products,
            'urlImage' => url('/storage/'),
            'customers' => $contacts,
            'return_sale' => true,
            'sale_id' => $sale_id,
            'cart_first_focus' => $cart_first_focus,
            'misc_settings' => $miscSettings,
            'default_charges' => $defaultCharges,
            'currentStoreId' => $sale->store_id,
            ...$this->registerProps((int) $sale->store_id),
            ...$this->loyaltyProps(),
            ...$this->shiftProps((int) $sale->store_id),
        ]);
    }

    public function prepareSaleData(Request $request)
    {
        $edit_sale = $request->input('edit_sale');
        $edit_sale_id = $request->input('edit_sale_id');

        // Get store_id from request, session, or authenticated user (in that order)
        $storeId = $request->input('store_id')
            ?? session('store_id')
            ?? (Auth::user() ? Auth::user()->store_id : null);

        // A counter that the master assigned to a store always sells in that
        // store, no matter what the session says.
        $assignedStoreId = Pos::storeId();

        if ($assignedStoreId !== null) {
            $storeId = $assignedStoreId;
        }

        $saleData = [
            'store_id' => $storeId,
            'reference_id' => $request->input('return_sale_id'),
            'sale_type' => $request->input('return_sale') ? 'return' : 'sale',
            'contact_id' => $request->input('contact_id'),
            'sale_date' => $request->input('sale_date', Carbon::now()->toDateString()),
            'sale_time' => $request->input('sale_time', Carbon::now()->format('H:i:s')),
            'total_amount' => $request->input('net_total'),
            'discount' => $request->input('discount'),
            'loyalty_points_redeemed' => $request->input('loyalty_points_redeemed', 0) ?? 0,
            'loyalty_discount' => $request->input('loyalty_discount', 0) ?? 0,
            'loyalty_points_earned' => $request->input('loyalty_points_earned', 0) ?? 0,
            'amount_received' => $request->input('amount_received', 0),
            'profit_amount' => $request->input('profit_amount', 0),
            'status' => 'pending',
            'payment_status' => 'pending',
            'note' => $request->input('note'),
            'created_by' => $request->input('created_by') ?? Auth::id(),
            'cart_snapshot' => json_encode($request->input('cartItems')),
        ];

        if ($request->boolean('from_sync') && $request->filled('shift_id')) {
            $saleData['shift_id'] = $request->input('shift_id');
        } else {
            $activeShift = Shift::activeForUser(Auth::id(), $storeId ? (int) $storeId : null);
            if ($activeShift && empty($edit_sale)) {
                $saleData['shift_id'] = $activeShift->id;
            }
        }

        // Add sync_id if provided (for offline sync - Firebase invoice number)
        if ($request->has('sync_id') && !empty($request->input('sync_id'))) {
            $saleData['sync_id'] = $request->input('sync_id');
        }

        // A counter marks its own sales with a sync id, so the master can tell a
        // sale that arrives twice from a new one.
        if (Pos::isClient() && empty($saleData['sync_id'])) {
            $saleData['sync_id'] = (string) Str::uuid();
        }

        // A counter that pushes a sale brings the number the customer already
        // has on the receipt: the books have to carry the same number.
        if ($request->has('invoice_number') && !empty($request->input('invoice_number'))) {
            $saleData['invoice_number'] = $request->input('invoice_number');
        }

        if ($edit_sale && $edit_sale_id) {
            $sale = Sale::findOrFail($edit_sale_id);
            $sale->update($saleData);

            // Restore stock
            foreach ($sale->saleItems as $item) {
                $product = Product::find($item->product_id);

                if ($product->is_stock_managed) {
                    $stock = ProductStock::where('store_id', $sale->store_id)
                        ->where('batch_id', $item->batch_id)
                        ->lockForUpdate()
                        ->first();
                    if ($stock) {
                        $restoreQty = $item->quantity + ($item->free_quantity ?? 0);
                        $stock->quantity += $restoreQty;
                        $stock->save();
                    }
                }
            }

            // Update contact balance
            foreach ($sale->transactions as $transaction) {
                if (in_array($transaction->payment_method, ['Account', 'Credit'])) {
                    Contact::where('id', $sale->contact_id)
                        ->increment('balance', $transaction->amount);
                }

                if ($transaction->payment_method == 'Cash') {
                    CashLog::where('reference_id', $transaction->id)->where('source', 'sales')->delete();
                }
            }

            // Remove transactions and sale items
            SaleItem::where('sale_id', $sale->id)->delete();
            Transaction::where('sales_id', $sale->id)->delete();
        } else {
            $sale = Sale::create($saleData);

            // A sale pushed from a counter carries the moment the counter made
            // it. Keep it as the sale's own time: the master may book the
            // sale later, but the receipt and the reports belong to the time
            // of the sale.
            if ($request->filled('created_at')) {
                try {
                    $createdAt = Carbon::parse($request->input('created_at'));

                    $sale->timestamps = false;
                    $sale->created_at = $createdAt;
                    $sale->saveQuietly();
                    $sale->timestamps = true;
                } catch (\Throwable $e) {
                    // A malformed time leaves the master's own timestamp.
                }
            }
        }

        return $sale;
    }

    /**
     * Deduct the stock for the cart.
     *
     * A sale is never refused for want of stock: a shop that sells its last
     * item twice - a stale copy on a counter, a count that is off by one - has
     * still made the sale, and the cashier must not be told otherwise. The
     * rows are locked in a stable order (by id) so that two counters selling
     * the same products cannot deadlock each other.
     *
     * The stock is written down even when it goes below zero: the count then
     * says how much is missing, and that is the truth of the shelf. A batch
     * that has no stock row for the store yet gets one.
     *
     * A return carries its lines as negative quantities, so the same code
     * puts the stock back: a returned item is on the shelf again.
     *
     * @return array{error?: array, status?: int}
     */
    private function reserveStock(Sale $sale, $cartItems)
    {
        $deductions = [];
        $products = [];

        // The products belong to the master: the master decides what is
        // counted, not the counter that pushes the sale.
        $productIds = collect($cartItems)->pluck('id')->filter()->unique()->all();

        $managed = $productIds === []
            ? []
            : Product::whereIn('id', $productIds)->pluck('is_stock_managed', 'id')->all();

        // Only a return puts stock back; a normal sale never carries a
        // negative line.
        $isReturn = $sale->sale_type === 'return';

        foreach ($cartItems as $item) {
            $productId = $item['id'] ?? null;

            if (array_key_exists($productId, $managed)) {
                $isManaged = (int) $managed[$productId];
            } else {
                $isManaged = (int) ($item['is_stock_managed'] ?? 0);
            }

            if ($isManaged !== 1) {
                continue;
            }

            $batchId = $item['batch_id'] ?? null;

            if ($batchId === null) {
                // Nothing to count it against.
                continue;
            }

            // Total deduction = sold qty + free qty
            $quantity = (int) ($item['quantity'] ?? 0) + (int) ($item['free_quantity'] ?? 0);

            if ($quantity === 0) {
                continue;
            }

            if ($quantity < 0 && ! $isReturn) {
                // A negative line in a normal sale is not a return; it is
                // counted as nothing.
                continue;
            }

            $deductions[$batchId] = ($deductions[$batchId] ?? 0) + $quantity;
            $products[$batchId] = $productId;
        }

        if (empty($deductions)) {
            return [];
        }

        $stockIds = ProductStock::where('store_id', $sale->store_id)
            ->whereIn('batch_id', array_keys($deductions))
            ->orderBy('id')
            ->pluck('id');

        $locked = [];

        foreach ($stockIds as $stockId) {
            $row = ProductStock::where('id', $stockId)->lockForUpdate()->first();

            if ($row) {
                $locked[$row->batch_id] = $row;
            }
        }

        // A batch this store has no stock row for yet: the sale still goes
        // through, and the row is made - the count starts at zero and goes
        // into the negative.
        foreach ($deductions as $batchId => $quantity) {
            if (isset($locked[$batchId])) {
                continue;
            }

            $productId = $products[$batchId] ?? \App\Models\ProductBatch::find($batchId)?->product_id;

            $locked[$batchId] = ProductStock::create([
                'store_id' => $sale->store_id,
                'batch_id' => $batchId,
                'product_id' => $productId,
                'quantity' => 0,
            ]);
        }

        foreach ($deductions as $batchId => $quantity) {
            $row = $locked[$batchId];

            $row->quantity = (int) $row->quantity - $quantity;
            $row->save();
        }

        return [];
    }

    /**
     * The response for a sale that already exists (a retried request).
     */
    private function duplicateSaleResponse(Sale $sale)
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Sale already recorded (duplicate request ignored).',
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'duplicate' => true,
            'receipt' => ReceiptDataService::getReceiptData($sale->id),
        ], 200);
    }

    public function checkout(Request $request)
    {
        $amountReceived = (float) $request->input('amount_received', 0);
        $amountReceivedProvided = $request->has('amount_received')
            && $request->input('amount_received') !== null
            && $request->input('amount_received') !== '';
        $total = $request->input('net_total');
        $cartItems = (array) $request->input('cartItems', []);
        $charges = $request->input('charges', []);
        $paymentMethod = $request->input('payment_method', 'none');
        $payments = $request->payments;
        $syncId = $request->input('sync_id');
        $isReturnSale = filter_var($request->input('return_sale'), FILTER_VALIDATE_BOOLEAN);
        $fromSync = $request->boolean('from_sync');
        $loyaltyPointsRequested = round((float) $request->input('loyalty_points_redeemed', 0), 2);
        $loyaltyContact = null;

        if ($fromSync) {
            $loyaltyPointsRequested = 0;
        } elseif ($loyaltyPointsRequested > 0 && empty($request->input('edit_sale')) && ! $isReturnSale) {
            $loyaltyContact = Contact::find($request->input('contact_id'));
            $loyaltyCheck = LoyaltyService::validateRedemption($loyaltyContact, $loyaltyPointsRequested);

            if (! $loyaltyCheck['ok']) {
                return response()->json(['error' => $loyaltyCheck['error']], 422);
            }
        } else {
            $loyaltyPointsRequested = 0;
        }

        // Idempotency: a sale carries a sync_id so that a retried request (an
        // offline counter pushing the same sale again) never creates a second
        // sale. The unique index on sales.sync_id is the backstop.
        if (! empty($syncId)) {
            $existing = Sale::where('sync_id', $syncId)->first();

            if ($existing) {
                return $this->duplicateSaleResponse($existing);
            }
        }

        DB::beginTransaction();
        try {
            $sale = $this->prepareSaleData($request);

            if ($loyaltyPointsRequested > 0 && $loyaltyContact) {
                $loyaltyDiscount = LoyaltyService::redeem($loyaltyContact, $loyaltyPointsRequested, $sale, Auth::id());
                $sale->loyalty_points_redeemed = $loyaltyPointsRequested;
                $sale->loyalty_discount = $loyaltyDiscount;
                $sale->save();
            }

            // A sale pushed from a counter already earned/redeemed its loyalty
            // points locally. Mirror those ledger entries on the master once,
            // keyed by the same sync id, and update the master contact balance.
            if ($fromSync) {
                foreach ((array) $request->input('loyalty_transactions', []) as $loyaltyRow) {
                    $loyaltySyncId = is_array($loyaltyRow) ? ($loyaltyRow['sync_id'] ?? null) : null;

                    if (empty($loyaltySyncId) || LoyaltyPointTransaction::where('sync_id', $loyaltySyncId)->exists()) {
                        continue;
                    }

                    $contactId = $loyaltyRow['contact_id'] ?? $sale->contact_id;
                    $contact = Contact::whereKey($contactId)->lockForUpdate()->first()
                        ?? Contact::whereKey($sale->contact_id)->lockForUpdate()->first();

                    if (! $contact || (int) $contact->id === LoyaltyService::GUEST_CONTACT_ID) {
                        continue;
                    }

                    $points = (float) ($loyaltyRow['points'] ?? 0);

                    LoyaltyPointTransaction::create([
                        'contact_id' => $contact->id,
                        'store_id' => $loyaltyRow['store_id'] ?? $sale->store_id,
                        'points' => $points,
                        'type' => $loyaltyRow['type'] ?? 'manual_adjustment',
                        'description' => $loyaltyRow['description'] ?? null,
                        'expires_at' => ! empty($loyaltyRow['expires_at'])
                            ? \Carbon\Carbon::parse($loyaltyRow['expires_at'])
                            : null,
                        'reference_id' => $sale->id,
                        'sync_id' => $loyaltySyncId,
                        'created_by' => $loyaltyRow['created_by'] ?? $sale->created_by ?? Auth::id(),
                    ]);

                    $newBalance = max(0, (float) $contact->loyalty_points + $points);
                    $contact->loyalty_points = $newBalance;
                    $contact->loyalty_points_balance = $newBalance;
                    $contact->save();
                }
            }

            if ($paymentMethod == 'Cash') {
                Transaction::create([
                    'sales_id' => $sale->id,
                    'store_id' => $sale->store_id,
                    'contact_id' => $sale->contact_id,
                    'transaction_date' => $sale->sale_date, // Current date and time
                    'amount' => $total,
                    'payment_method' => $paymentMethod,
                    'transaction_type' => 'sale'
                ]);
                $sale->status = 'completed';
                $sale->payment_status = 'completed';
                $sale->save();
            } else {
                $paymentsReceived = 0.0;

                foreach ($payments as $payment) {

                    $transactionData = [
                        'sales_id' => $sale->id,
                        'store_id' => $sale->store_id,
                        'contact_id' => $sale->contact_id,
                        'transaction_date' => $sale->sale_date,
                        'amount' => $payment['amount'],
                        'payment_method' => $payment['payment_method'],
                    ];

                    // Check if the payment method is not 'Credit'
                    if ($payment['payment_method'] != 'Credit') {
                        // Determine transaction type based on the payment method
                        if ($payment['payment_method'] == 'Account') {
                            // Set transaction type to 'account' for account payments
                            $transactionData['transaction_type'] = 'account';
                            Contact::where('id', $sale->contact_id)->decrement('balance', $payment['amount']);
                        } else {
                            $transactionData['transaction_type'] = 'sale';
                        }

                        // Add up what the payments cover.
                        $paymentsReceived += (float) $payment['amount'];

                        // Create the transaction
                        Transaction::create($transactionData);
                    } else if ($payment['payment_method'] == 'Credit') {
                        $transactionData['transaction_type'] = 'sale';
                        Transaction::create($transactionData);
                        Contact::where('id', $sale->contact_id)->decrement('balance', $payment['amount']);
                    }
                }

                // A counter that pushes a sale already worked out the amount
                // it received (including the change handed back to the
                // customer). The master adds up the payments only when the
                // request did not carry that figure.
                if (! $amountReceivedProvided) {
                    $amountReceived = $paymentsReceived;
                }

                if ($amountReceived >= $total) {
                    $sale->payment_status = 'completed';
                    $sale->status = 'completed';
                }

                $sale->amount_received = $amountReceived;
                $sale->save();
            }

            // Reserve the stock before anything is written: the rows are locked,
            // every line is checked, and only then is anything deducted. A
            // shortfall is a conflict (409), not something to clamp silently.
            $reservation = $this->reserveStock($sale, $cartItems);

            if (isset($reservation['error'])) {
                DB::rollBack();

                return response()->json($reservation['error'], $reservation['status']);
            }

            // Calculate product line total for base_amount of charges
            $productLineTotal = 0;
            $returnedQuantity = 0;

            foreach ($cartItems as $item) {
                $lineTotal = ($item['quantity'] * ($item['price'] - $item['discount'])) - ($item['flat_discount'] ?? 0);
                $productLineTotal += $lineTotal;
                $returnedQuantity += $item['quantity'];

                $sale_item = SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $item['id'],
                    'batch_id' => $item['batch_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['price'],
                    'unit_cost' => $item['cost'],
                    'discount' => $item['discount'] ?? 0,
                    'flat_discount' => $item['flat_discount'] ?? 0,
                    'sale_date' => $sale->sale_date,
                    'description' => isset($item['category_name']) ? $item['category_name'] : null,
                    'is_free' => isset($item['is_free']) ? $item['is_free'] : 0,
                    'free_quantity' => isset($item['free_quantity']) ? $item['free_quantity'] : 0,
                ]);

                // Stock-managed lines were locked, checked and deducted by
                // reserveStock() before this loop — nothing to do here.

                if (($item['product_type'] ?? '') == 'reload') {
                    $validator = Validator::make($item, [
                        'account_number' => 'required', // Account number must be required when product type is reload
                    ]);

                    if ($validator->fails()) {
                        DB::rollBack();

                        // If validation fails, return an error response
                        return response()->json([
                            'error' => 'Account number is required for reload product type.',
                            'messages' => $validator->errors(),
                        ], 400);
                    }

                    // Create a ReloadAndBillMeta record with description 'reload'
                    ReloadAndBillMeta::create([
                        'sale_item_id' => $sale_item->id,
                        'transaction_type' => 'reload',
                        'account_number' => $item['account_number'],
                        'commission' => $item['commission'],
                        'additional_commission' => $item['additional_commission'],
                        'description' => $item['product_type'],
                    ]);
                }
            }

            // Calculate base amount for charges (product subtotal - discount)
            $chargeBaseAmount = $productLineTotal - $sale->discount;

            // Calculate total charge amount
            $totalChargeAmount = 0;

            // Check if this is a return transaction for Smart Charge Reversal (Option A)
            $isReturn = $sale->sale_type === 'return';
            $returnProportionPercentage = 0;

            if ($isReturn && $sale->reference_id) {
                // Get the original sale
                $originalSale = Sale::find($sale->reference_id);

                if ($originalSale) {
                    // Get original product items (exclude charges)
                    $originalProducts = SaleItem::where('sale_id', $originalSale->id)
                        ->where(function($query) {
                            $query->where('item_type', '!=', 'charge')
                                  ->orWhereNull('item_type');
                        })
                        ->get();

                    // Calculate original quantity
                    $originalQuantity = 0;
                    foreach ($originalProducts as $item) {
                        $originalQuantity += $item->quantity;
                    }

                    // Calculate return proportion
                    if ($originalQuantity > 0) {
                        $returnProportionPercentage = ($returnedQuantity / $originalQuantity) * 100;
                    }

                    // Get original charges
                    $originalCharges = SaleItem::where('sale_id', $originalSale->id)
                        ->where('item_type', 'charge')
                        ->get();

                    // Create reversed charges based on original charges and return proportion
                    if ($originalCharges->isNotEmpty()) {
                        foreach ($originalCharges as $originalCharge) {
                            // Calculate proportional reversed charge amount
                            $reversalAmount = ($originalCharge->unit_price * $returnProportionPercentage) / 100;

                            // Store as negative charge (reversal)
                            $totalChargeAmount -= $reversalAmount;

                            // Create SaleItem for charge reversal with negative amount
                            SaleItem::create([
                                'sale_id' => $sale->id,
                                'item_type' => 'charge',
                                'charge_id' => $originalCharge->charge_id,
                                'charge_type' => $originalCharge->charge_type,
                                'rate_value' => $originalCharge->rate_value,
                                'rate_type' => $originalCharge->rate_type,
                                'base_amount' => $chargeBaseAmount,
                                'quantity' => 1,
                                'unit_price' => -$reversalAmount,  // Negative amount for reversal
                                'unit_cost' => 0,
                                'sale_date' => $sale->sale_date,
                                'description' => $originalCharge->description . ' (Reversal)',
                                'notes' => 'Proportional reversal: ' . round($returnProportionPercentage, 2) . '% of original',
                            ]);
                        }
                    }
                }
            } else {
                // Normal sale: apply charges as configured
                if (!empty($charges)) {
                    foreach ($charges as $charge) {
                        $chargeAmount = 0;

                        // Calculate charge amount based on rate type
                        if ($charge['rate_type'] === 'percentage') {
                            $chargeAmount = ($chargeBaseAmount * $charge['rate_value']) / 100;
                        } else {
                            $chargeAmount = $charge['rate_value'];
                        }

                        $totalChargeAmount += $chargeAmount;

                        // Create SaleItem for charge
                        SaleItem::create([
                            'sale_id' => $sale->id,
                            'item_type' => 'charge',
                            'charge_id' => $charge['id'],
                            'charge_type' => $charge['charge_type'],
                            'rate_value' => $charge['rate_value'],
                            'rate_type' => $charge['rate_type'],
                            'base_amount' => $chargeBaseAmount,
                            'quantity' => 1,
                            'unit_price' => $chargeAmount,
                            'unit_cost' => 0,
                            'sale_date' => $sale->sale_date,
                            'description' => $charge['name'],
                        ]);
                    }
                }
            }

            // Update sale with charge amounts (can be negative for returns)
            if ($totalChargeAmount != 0) {
                $sale->total_charge_amount = $totalChargeAmount;
                $sale->save();
            }

            // Award loyalty points for completed, non-edited sales.
            if (! $fromSync && empty($request->input('edit_sale')) && $sale->sale_type === 'sale' && ! $isReturnSale) {
                $earnedPoints = LoyaltyService::earnForSale($sale->fresh());

                if ($earnedPoints > 0) {
                    $sale->loyalty_points_earned = $earnedPoints;
                    $sale->save();
                }
            }

            DB::commit();

            $receiptData = ReceiptDataService::getReceiptData($sale->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Sale recorded successfully!',
                'sale_id' => $sale->id,
                'receipt' => $receiptData
            ], 201);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Two concurrent requests carried the same sync_id: the unique
            // index caught the second one. Answer with the sale that exists.
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (! empty($syncId)) {
                $existing = Sale::where('sync_id', $syncId)->first();

                if ($existing) {
                    return $this->duplicateSaleResponse($existing);
                }
            }

            Log::error('Checkout failed - duplicate constraint', [
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json(['error' => 'Duplicate request detected.'], 409);
        } catch (\Exception $e) {
            // Rollback transaction in case of error
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            Log::error('Transaction failed', [
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Return error response
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
