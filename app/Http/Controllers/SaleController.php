<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Sale;
use App\Models\SaleAdjustment;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\Contact;
use App\Models\User;
use App\Models\ProductStock;
use App\Models\CashLog;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use App\Notifications\SaleCreated;
use App\Notifications\SaleDeleted;
use App\Services\PaymentMethodService;
use App\Services\ReceiptDataService;
use App\Support\Charges\SaleAdjustmentPresenter;
use App\Support\Sql;
use Carbon\Carbon;

class SaleController extends Controller
{
    public function getSales($filters)
    {

        $query = Sale::query();
        $query->select(
            'sales.id',
            'contact_id',            // Customer ID
            'sale_date',              // Sale date
            'total_amount',           // Total amount (Total amount after discount [net_total - discount])
            'discount',                // Discount
            'amount_received',         // Amount received
            'profit_amount',          // Profit amount
            'status',
            'payment_status',
            'contacts.name',
            'contacts.balance',
            'store_id',
            'invoice_number',
            'sale_type',
            'sales.created_at',
            // Whether the master has this sale yet, and why not when it has
            // not: the cashier has to see at a glance what is still on its
            // way up. The sync id says the counter made the sale - a sale
            // without one is the master's own and is never waiting.
            'sales.synced_at',
            'sales.sync_id',
            'sales.sync_state',
            'sales.sync_error',
        )
            ->leftJoin('contacts', 'sales.contact_id', '=', 'contacts.id')
            ->orderBy('sales.id', 'desc');

        if (isset($filters['contact_id'])) {
            $query->where('contact_id', $filters['contact_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        // if (!isset($filters['start_date']) || !isset($filters['end_date'])) {
        //     $today = now()->format('Y-m-d'); // Format current date to 'Y-m-d'
        //     // dd($today);
        //     $filters['start_date'] = $filters['start_date'] ?? $today;
        //     $filters['end_date'] = $filters['end_date'] ?? $today;
        // }

        if (($filters['status'] ?? null) !== 'pending' && isset($filters['start_date']) && isset($filters['end_date'])) {
            $query->whereBetween('sale_date', [$filters['start_date'], $filters['end_date']]);
        }

        if (isset($filters['query'])) {
            Sql::whereLike($query, 'invoice_number', $filters['query']);
        }

        $perPage = $filters['per_page'] ?? 100;
        $results = $query->paginate($perPage);
        $results->appends($filters);
        return $results;
    }

    public function index(Request $request)
    {
        $filters = $request->only(['contact_id', 'start_date', 'end_date', 'status', 'query', 'per_page']);
        $sales = $this->getSales($filters);

        if ($request->expectsJson()) {
            return $sales;
        }

        $contacts = Contact::select('id', 'name', 'balance')->customers()->get();

        return Inertia::render('Sale/Sale', [
            'sales' => $sales,
            'contacts' => $contacts,
            'pageLabel' => 'Sales',
        ]);
    }

    public function receipt(Request $request, $key)
    {
        $sale = Sale::where('public_token', $key)->first();

        if (!$sale && $request->user()) {
            $sale = Sale::find($key);
        }

        abort_unless($sale, 404);

        $receiptData = ReceiptDataService::getReceiptData($sale->id);

        if (!$receiptData['sale']) {
            abort(404);
        }

        $receiptData['public_url'] = url('/receipt/' . $sale->public_token);
        $receiptData['isPublic'] = $request->user() === null;

        if ($request->expectsJson()) {
            return response()->json($receiptData);
        }

        return Inertia::render('Sale/Receipt', $receiptData);
    }

    public function newReceipt(Request $request, $sale)
    {
        $saleModel = Sale::findOrFail($sale);
        $receiptData = ReceiptDataService::getReceiptData($saleModel->id);

        if (! $receiptData['sale']) {
            abort(404);
        }

        $template = Setting::where('meta_key', 'receipt_template')->value('meta_value');
        $template = $template ? json_decode($template, true) : null;

        return Inertia::render('Sale/NewReceipt', [
            'sale' => $receiptData['sale'],
            'salesItems' => $receiptData['salesItems'],
            'adjustments' => $receiptData['adjustments'] ?? [],
            'settings' => $receiptData['settings'],
            'user_name' => $receiptData['user_name'],
            'template' => $template,
        ]);
    }

    public function getSoldItems($filters)
    {
        $query = SaleItem::query();
        $query->select(
            'sale_items.id',
            'sale_items.sale_id',
            'sale_items.product_id',
            'sale_items.quantity',
            'sale_items.unit_price',
            'sale_items.unit_cost',
            'sale_items.discount',
            'sale_items.flat_discount',
            'products.name as product_name',
            'products.barcode',
            'sales.sale_date',
            'contacts.name as contact_name',
            'contacts.balance',

            DB::raw('((unit_price - sale_items.discount - unit_cost) * sale_items.quantity) as profit'),
        )
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->whereNull('sales.deleted_at')
            ->join('contacts', 'sales.contact_id', '=', 'contacts.id')
            ->orderBy('sales.id', 'desc');

        $itemType = $filters['item_type'] ?? null;

        if ($itemType === 'free') {
            $query->whereRaw('(unit_price - sale_items.discount) = 0');
        } elseif ($itemType === 'regular') {
            $query->whereRaw('(unit_price - sale_items.discount) > 0');
        } elseif ($itemType === 'return') {
            $query->where('sale_items.quantity', '<', 0);
        }

        if (! empty($filters['contact_id'])) {
            $query->where('sales.contact_id', $filters['contact_id']);
        }

        if (! empty($filters['product_id'])) {
            $query->where('sale_items.product_id', $filters['product_id']);
        }

        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        if (! empty($startDate) && ! empty($endDate)) {
            $query->whereBetween('sales.sale_date', [$startDate, $endDate]);
        } elseif (! empty($startDate)) {
            $query->where('sales.sale_date', '>=', $startDate);
        } elseif (! empty($endDate)) {
            $query->where('sales.sale_date', '<=', $endDate);
        }

        $search = trim((string) ($filters['query'] ?? ''));

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                Sql::whereLike($q, 'products.name', $search);
                Sql::whereLike($q, 'products.barcode', $search, 'or');
            });
        }

        $totalsRow = (clone $query)
            ->reorder()
            ->select(DB::raw(
                'COALESCE(SUM(sale_items.quantity), 0) as total_quantity, ' .
                'COALESCE(SUM(sale_items.discount), 0) as total_discount, ' .
                'COALESCE(SUM(sale_items.unit_cost), 0) as total_unit_cost, ' .
                'COALESCE(SUM(sale_items.unit_price), 0) as total_unit_price, ' .
                'COALESCE(SUM((sale_items.unit_price - sale_items.discount - sale_items.unit_cost) * sale_items.quantity), 0) as total_profit'
            ))
            ->first();

        $totals = [
            'total_quantity' => (float) ($totalsRow->total_quantity ?? 0),
            'total_discount' => (float) ($totalsRow->total_discount ?? 0),
            'total_unit_cost' => (float) ($totalsRow->total_unit_cost ?? 0),
            'total_unit_price' => (float) ($totalsRow->total_unit_price ?? 0),
            'total_profit' => (float) ($totalsRow->total_profit ?? 0),
        ];

        $perPage = $filters['per_page'] ?? 100;
        $results = $query->paginate($perPage);
        $results->appends($filters);

        return [
            'sold_items' => $results,
            'totals' => $totals,
        ];
    }

    public function soldItemSummary(Request $request)
    {
        $filters = $request->only(['start_date', 'end_date']);

        if (empty($filters['start_date']) && empty($filters['end_date'])) {
            $filters['start_date'] = date('Y-m-d');
            $filters['end_date'] = date('Y-m-d');
        }

        $soldItems = SaleItem::select(
            'sale_items.product_id',
            'products.name',
            DB::raw('sum(sale_items.quantity) as total_quantity')
        )
        ->where('sale_items.item_type', 'product')
        ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
        ->whereNull('sales.deleted_at')
        ->join('products', 'sale_items.product_id', '=', 'products.id')
        ->groupBy('sale_items.product_id', 'products.name');

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $soldItems = $soldItems->whereBetween('sales.sale_date', [$filters['start_date'], $filters['end_date']]);
        }
        $soldItems = $soldItems->get()->map(function ($item) {
            return [
                'product_id' => $item->product_id,
                'total_quantity' => $item->total_quantity,
                'product' => [
                    'name' => $item->name,
                ],
            ];
        });
        return Inertia::render('SoldItem/SoldItemSummary', [
            'sold_items' => $soldItems,
            'pageLabel' => 'Sold Items',
        ]);
    }

    public function solditems(Request $request)
    {
        $filters = $request->only(['contact_id', 'product_id', 'start_date', 'end_date', 'per_page', 'order_by', 'query', 'item_type', 'is_report']);
        $result = $this->getSoldItems($filters);
        $contacts = Contact::select('id', 'name', 'balance')->customers()->get();
        $products = Product::select('id', 'name', 'barcode')->orderBy('name')->get();
        return Inertia::render('SoldItem/SoldItem', [
            'sold_items' => $result['sold_items'],
            'totals' => $result['totals'],
            'contacts' => $contacts,
            'products' => $products,
            'pageLabel' => 'Sold Items',
        ]);
    }

    public function pendingSalesReceipt(Request $request, $key)
    {
        $contact = Contact::where('public_token', $key)->first();

        if (!$contact && $request->user()) {
            $contact = Contact::find($key);
        }

        abort_unless($contact, 404);

        $contact_id = $contact->id;

        $settings = Setting::all();
        $settingArray = $settings->pluck('meta_value', 'meta_key')->all();
        $sales = Sale::select(
            'sales.id',
            'sale_date',              // Sale date
            'total_amount',           // Total amount (Total amount after discount [net_total - discount])
            'discount',                // Discount
            'amount_received',         // Amount received
            'status',                  // Sale status
            'stores.address',
            'contacts.name',
            'contacts.whatsapp',
            'contacts.balance',
            'invoice_number',
            'stores.sale_prefix',
            'stores.contact_number',
            'sales.created_at'
        )
            ->where('sales.contact_id', $contact_id) // Filter by contact_id
            ->where('sales.status', 'pending')
            ->leftJoin('contacts', 'sales.contact_id', '=', 'contacts.id') // Join with contacts table using customer_id
            ->join('stores', 'sales.store_id', '=', 'stores.id')
            ->get(); // Fetch all matching sales

        $saleIds = $sales->pluck('id')->toArray();

        // Fetch return sale for the pending sales
        $completedSales = Sale::select(
            'sales.id',
            'sale_date',
            'total_amount',
            'discount',
            'amount_received',
            'status',
            'stores.address',
            'contacts.name',
            'contacts.whatsapp',
            'contacts.balance',
            'invoice_number',
            'stores.sale_prefix',
            'stores.contact_number',
            'sales.created_at'
        )
            ->where('sales.contact_id', $contact_id)
            ->whereIn('sales.reference_id', $saleIds)
            ->leftJoin('contacts', 'sales.contact_id', '=', 'contacts.id')
            ->join('stores', 'sales.store_id', '=', 'stores.id')
            ->get();

        $sales = $sales->merge($completedSales);

        if ($sales->isEmpty()) {
            return Inertia::render('Sale/Receipt', [
                'sale' => '',
                'salesItems' => '',
                'settings' => $settingArray,
                'credit_sale' => true,
                'public_url' => url('/pending-sales-receipt/' . $contact->public_token),
                'isPublic' => $request->user() === null,
            ]);
        }

        // Fetch all sale items related to the fetched sales
        // Build database-agnostic date format SQL
        $dateFormat = Sql::dateLabel('sale_items.sale_date', 'products.name');

        $saleIds = $sales->pluck('id');

        $salesItems = SaleItem::select(
            'sale_items.quantity',
            'sale_items.unit_price',
            'sale_items.discount',
            'sale_items.flat_discount',
            'sale_items.free_quantity',
            'sale_items.item_type',
            'sale_items.description',
            DB::raw("$dateFormat as name"),
            'sale_items.sale_id', // Include sale_id for mapping
            DB::raw("CASE
                WHEN products.product_type = 'reload'
                THEN reload_and_bill_metas.account_number
                ELSE NULL
             END as account_number")
        )
            ->whereIn('sale_items.sale_id', $saleIds) // Fetch only items for the selected sales
            ->where(function ($query) {
                $query->whereNull('sale_items.item_type')
                    ->orWhere('sale_items.item_type', '!=', 'charge');
            })
            ->whereNull('sale_items.charge_id')
            ->leftJoin('products', 'sale_items.product_id', '=', 'products.id')
            ->leftJoin('reload_and_bill_metas', function ($join) {
                $join->on('sale_items.id', '=', 'reload_and_bill_metas.sale_item_id')
                    ->where('products.product_type', '=', 'reload');
            })
            ->get();

        $adjustments = SaleAdjustment::whereIn('sale_id', $saleIds)
            ->orderBy('sale_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SaleAdjustment $adjustment) => [
                'sale_id' => $adjustment->sale_id,
            ] + SaleAdjustmentPresenter::forSale($adjustment))
            ->values()
            ->all();

        $mergedSale = [
            'id' => 'merged', // Use a placeholder ID for the merged sale
            'sale_date' => now(), // Set the current date for the merged sale
            'total_amount' => $sales->sum('total_amount'), // Sum of total amounts
            'discount' => $sales->sum('discount'), // Sum of discounts
            'amount_received' => $sales->sum('amount_received'), // Sum of amounts received
            'address' => $sales->first()->address, // Use the first sale's address
            'name' => $sales->first()->name . ' | Balance: ' . $sales->first()->balance, // Use the first sale's customer name
            'created_by' => $sales->first()->created_by, // Use the first sale's creator
            'invoice_number' => 'Merged-' . uniqid(), // Generate a unique invoice number for the merged sale
            'sale_prefix' => '', // Use the first sale's prefix
            'contact_number' => $sales->first()->contact_number, // Use the first sale's contact number
            'created_at' => now(), // Set current timestamp for the merged sale
            'balance' => $sales->first()->balance,
            'whatsapp' => $sales->first()->whatsapp
        ];

        return Inertia::render('Sale/Receipt', [
            'sale' => $mergedSale,
            'salesItems' => $salesItems,
            'adjustments' => $adjustments,
            'settings' => $settingArray,
            'credit_sale' => true,
            'public_url' => url('/pending-sales-receipt/' . $contact->public_token),
            'isPublic' => $request->user() === null,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $today = Carbon::today();
        $sale = Sale::find($id);
        if (!$sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        // Use the sale's business date, not when the row happened to be
        // created: a backdated sale entered today must not be deletable, and
        // a sale dated today entered earlier can be.
        $saleDate = $sale->sale_date ? Carbon::parse($sale->sale_date) : $sale->created_at;

        if (!$saleDate->isSameDay($today)) {
            return response()->json(['error' => 'Only sales dated today can be deleted'], 403);
        }

        DB::beginTransaction();
        try {
            $sale = Sale::whereKey($id)->lockForUpdate()->firstOrFail();

            // Restore stock for product lines (charge lines carry no stock).
            foreach ($sale->saleItems as $item) {
                $isCharge = $item->item_type === 'charge' || empty($item->product_id);

                if (!$isCharge) {
                    $product = Product::withTrashed()->find($item->product_id);

                    if ($product && (int) $product->is_stock_managed === 1) {
                        // reserveStock() deducted quantity + free_quantity, so
                        // deleting the sale has to hand back exactly that much.
                        $restoreQty = (int) $item->quantity + (int) ($item->free_quantity ?? 0);

                        if ($restoreQty !== 0 && !empty($item->batch_id)) {
                            $productStock = ProductStock::where('store_id', $sale->store_id)
                                ->where('batch_id', $item->batch_id)
                                ->lockForUpdate()
                                ->first();

                            if ($productStock) {
                                $productStock->quantity = (int) $productStock->quantity + $restoreQty;
                                $productStock->save();
                            } else {
                                ProductStock::create([
                                    'store_id' => $sale->store_id,
                                    'batch_id' => $item->batch_id,
                                    'product_id' => $item->product_id,
                                    'quantity' => $restoreQty,
                                ]);
                            }
                        }
                    }
                }

                $item->delete(); // Soft delete the sale item
            }

            SaleAdjustment::where('sale_id', $sale->id)->delete();

            // Delete associated transactions, reversing their balance effects.
            foreach ($sale->transactions as $transaction) {
                if (PaymentMethodService::isCash($transaction->payment_method)) {
                    CashLog::where('reference_id', $transaction->id)
                        ->where('source', 'sales')
                        ->delete();
                }

                $balanceEffect = $this->saleTransactionBalanceEffect($sale, $transaction);

                if ($balanceEffect != 0.0) {
                    $contact = Contact::withTrashed()->find(
                        $transaction->contact_id ?? $sale->contact_id
                    );

                    if ($contact) {
                        $contact->increment('balance', -$balanceEffect);
                    }
                }

                $transaction->delete();
            }

            $sale->deleted_by = Auth::id();
            $sale->save();
            $sale->delete();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }

        // Notifications are best-effort: a mail/Telegram problem must not turn
        // an already committed deletion into an error response.
        try {
            $telegramSettings = Setting::where('meta_key', 'telegram_settings')->first();
            if ($telegramSettings) {
                $telegram = json_decode($telegramSettings->meta_value, true);
                if (!empty($telegram['chat_id']) && !empty($telegram['token'])) {
                    Notification::route('telegram', $telegram['chat_id'])
                        ->notify(new SaleDeleted($sale, $telegram['token']));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Sale deleted, but Telegram notification failed', [
                'sale_id' => $id,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $adminMail = Setting::where('meta_key', 'mail_settings')->first();
            if ($adminMail) {
                $mail = json_decode($adminMail->meta_value, true);
                if (!empty($mail['admin_email'])) {
                    Notification::route('mail', $mail['admin_email'])
                        ->notify(new SaleDeleted($sale));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Sale deleted, but mail notification failed', [
                'sale_id' => $id,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json(['success' => 'Sale deleted successfully'], 200);
    }

    /**
     * The contact-balance change a sale transaction caused when it was created.
     *
     * Sale creation:
     *   - Account / Credit payment: balance -= amount
     *   - Cash / Card / Cheque: no balance change
     * Later payments against the sale (storeCustomerTransaction):
     *   - Account: no balance change
     *   - other methods: balance += amount
     * Child allocation rows (parent_id set): no balance change.
     */
    private function saleTransactionBalanceEffect(Sale $sale, $transaction): float
    {
        $amount = (float) $transaction->amount;

        if (!empty($transaction->parent_id)) {
            return 0.0;
        }

        $isOriginal = $transaction->created_at && $sale->created_at
            ? $transaction->created_at->lte($sale->created_at)
            : false;

        if ($isOriginal) {
            if (
                $transaction->transaction_type === 'account'
                || PaymentMethodService::isBalanceMethod($transaction->payment_method)
            ) {
                return -$amount;
            }

            return 0.0;
        }

        if (PaymentMethodService::isAccount($transaction->payment_method)) {
            return 0.0;
        }

        if ($transaction->transaction_type === 'account') {
            return -$amount;
        }

        return $amount;
    }

    public function sendNotification($id)
    {
        $sale = Sale::select('sales.*', 'users.name as created_by')
            ->leftJoin('users', 'sales.created_by', '=', 'users.id')
            ->where('sales.id', $id)
            ->first();
        $adminMail = Setting::where('meta_key', 'mail_settings')->first();
        $telegramSettings = Setting::where('meta_key', 'telegram_settings')->first();

        if ($telegramSettings) {
            $telegramSettings = json_decode($telegramSettings->meta_value, true);
            Notification::route('telegram', $telegramSettings['chat_id'])->notify(new SaleCreated($sale, $telegramSettings['token']));
        }

        if ($adminMail) {
            $adminMail = json_decode($adminMail->meta_value, true);
            $adminMail = $adminMail['admin_email'];
            Notification::route('mail', $adminMail)->notify(new SaleCreated($sale));
        } else {
            return response()->json(['error' => 'Admin mail settings not found'], 404);
        }

        return response()->json(['success' => 'Notification sent successfully'], 200);
    }
}
