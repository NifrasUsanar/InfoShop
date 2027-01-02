<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Contact;
use App\Models\Store;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\PurchaseTransaction;
use App\Models\CashLog;
use App\Models\Product;
use App\Services\CustomFieldService;
use App\Services\PaymentMethodService;
use Carbon\Carbon;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{

    public function getPurchases($filters)
    {
        $query = Purchase::query();
        $query->select(
            'purchases.id',
            'contact_id',            // Customer ID
            'purchase_date',              // Purchase date
            'total_amount',           // Total amount (Total amount after discount [net_total - discount])
            'amount_paid',
            'discount',                // Discount
            'store_id',
            'status',
            'contacts.name',
        )
            ->leftJoin('contacts', 'purchases.contact_id', '=', 'contacts.id')
            ->orderBy('purchase_date', 'desc');

        if (isset($filters['contact_id'])) {
            $query->where('contact_id', $filters['contact_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $query->whereBetween('purchase_date', [$filters['start_date'], $filters['end_date']]);
        }
        $results = $query->paginate(25);
        $results->appends($filters);
        return $results;
    }

    public function index(Request $request)
    {
        $filters = $request->only(['contact_id', 'start_date', 'end_date', 'status']);
        $contacts = Contact::select('id', 'name', 'balance')->vendors()->get();
        $purchases = $this->getPurchases($filters);
        return Inertia::render('Purchase/Purchase', [
            'purchases' => $purchases,
            'pageLabel' => 'Purchases',
            'contacts' => $contacts,
        ]);
    }

    public function destroy($id)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $purchase = Purchase::find($id);

        if (!$purchase) {
            return response()->json(['error' => 'Purchase not found'], 404);
        }

        $purchaseDate = $purchase->purchase_date
            ? Carbon::parse($purchase->purchase_date)
            : $purchase->created_at;

        if (!$purchaseDate->isSameDay(Carbon::today())) {
            return response()->json(['error' => 'Only purchases dated today can be deleted'], 403);
        }

        DB::beginTransaction();
        try {
            $purchase = Purchase::whereKey($id)->lockForUpdate()->firstOrFail();

            // Take the purchased quantities back out of stock and delete items.
            foreach ($purchase->items as $item) {
                $product = $item->product_id
                    ? Product::withTrashed()->find($item->product_id)
                    : null;

                $affectsStock = $product
                    && ($product->product_type ?? 'simple') === 'simple'
                    && !empty($item->batch_id);

                if ($affectsStock) {
                    $stock = ProductStock::where('store_id', $purchase->store_id)
                        ->where('batch_id', $item->batch_id)
                        ->lockForUpdate()
                        ->first();

                    if ($stock) {
                        $stock->quantity = (int) $stock->quantity - (int) $item->quantity;
                        $stock->save();
                    }
                }

                $item->delete(); // Soft delete the purchase item
            }

            // Delete transactions, reversing their balance effects.
            foreach ($purchase->transactions as $transaction) {
                if (PaymentMethodService::isCash($transaction->payment_method)) {
                    CashLog::where('reference_id', $transaction->id)
                        ->where('source', 'purchases')
                        ->delete();
                }

                $balanceEffect = $this->purchaseTransactionBalanceEffect($purchase, $transaction);

                if ($balanceEffect != 0.0) {
                    $contact = Contact::withTrashed()->find(
                        $transaction->contact_id ?? $purchase->contact_id
                    );

                    if ($contact) {
                        $contact->increment('balance', -$balanceEffect);
                    }
                }

                $transaction->delete();
            }

            $purchase->delete();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Purchase delete failed', [
                'purchase_id' => $id,
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json(['success' => 'Purchase deleted successfully'], 200);
    }

    /**
     * The contact-balance change a purchase transaction caused at creation.
     * Mirrors the rules used when deleting a sale transaction.
     */
    private function purchaseTransactionBalanceEffect(Purchase $purchase, $transaction): float
    {
        $amount = (float) $transaction->amount;

        if (!empty($transaction->parent_id)) {
            return 0.0;
        }

        $isOriginal = $transaction->created_at && $purchase->created_at
            ? $transaction->created_at->lte($purchase->created_at)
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

    public function create()
    {
        $contacts = Contact::select('id', 'name', 'balance')->vendors()->get();
        $stores = Store::select('id', 'name')->get();
        return Inertia::render('Purchase/PurchaseForm/PurchaseForm', [
            'products' => [],
            'vendors' => $contacts,
            'stores' => $stores,
            'pageLabel' => 'New Purchase',
        ]);
    }

    public function store(Request $request)
    {
        // Validate the incoming request data
        $validatedData = $request->validate([
            'store_id' => 'required|integer',
            'contact_id' => 'required|integer',
            'purchase_date' => 'required|date',
            'net_total' => 'nullable|numeric',
            'discount' => 'nullable|numeric|min:0',
            'reference_no' => 'nullable|string',
            'note' => 'nullable|string',
            'cartItems' => 'required|array|min:1',
            'cartItems.*.product_type' => 'nullable|string',
            'cartItems.*.name' => 'required|string',
            'cartItems.*.quantity' => 'required|numeric|gt:0',
            'cartItems.*.cost' => 'required|numeric|min:0',
            'cartItems.*.price' => 'required|numeric|min:0',
            'cartItems.*.batch_number' => 'nullable|string',
            'cartItems.*.status' => 'nullable|in:new,existing',
            'payments' => 'nullable|array',
            'payments.*.payment_method' => 'required_with:payments|string',
            'payments.*.amount' => 'required_with:payments|numeric|gt:0',
            'payments.*.reference' => 'nullable|string|max:120',
        ]);

        $customFieldValues = CustomFieldService::validateRequest($request, 'purchase');

        $cartItems = $request->input('cartItems', []);
        $paymentsInput = $request->input('payments', []) ?? [];
        $payments = [];

        foreach ($paymentsInput as $payment) {
            $method = PaymentMethodService::find($payment['payment_method'] ?? null);

            if ($method === null || ! $method['is_active']) {
                return response()->json([
                    'message' => $method
                        ? 'Payment method is inactive: '.$method['name']
                        : 'Unknown payment method: '.($payment['payment_method'] ?? ''),
                    'errors' => [
                        'payments' => [
                            $method
                                ? 'Payment method is inactive: '.$method['name']
                                : 'Unknown payment method: '.($payment['payment_method'] ?? ''),
                        ],
                    ],
                ], 422);
            }

            $reference = isset($payment['reference']) ? trim((string) $payment['reference']) : '';

            if ($method['requires_reference'] && $reference === '') {
                $message = ($method['reference_label'] ?: 'Reference').' is required for '.$method['name'].'.';

                return response()->json([
                    'message' => $message,
                    'errors' => ['payments' => [$message]],
                ], 422);
            }

            $payments[] = array_merge($payment, [
                'payment_method' => $method['key'],
                'behavior' => $method['behavior'],
                'reference' => $reference !== '' ? $reference : null,
            ]);
        }

        // The money is worked out here from the items, never taken from the
        // request: a purchase cannot claim a total that its items do not add
        // up to.
        $itemsTotal = 0.0;
        $profitTotal = 0.0;

        foreach ($cartItems as $index => $item) {
            if (($item['product_type'] ?? null) !== 'custom') {
                if (empty($item['id']) || empty($item['batch_number'])) {
                    throw ValidationException::withMessages([
                        "cartItems.$index.id" => 'Every item needs a product and a batch number.',
                    ]);
                }
            }

            $itemsTotal += (float) $item['cost'] * (float) $item['quantity'];
            $profitTotal += ((float) $item['price'] - (float) $item['cost']) * (float) $item['quantity'];
        }

        $discount = (float) ($validatedData['discount'] ?? 0);

        if ($discount > $itemsTotal) {
            throw ValidationException::withMessages([
                'discount' => 'The discount cannot be more than the total of the items.',
            ]);
        }

        $netTotal = round($itemsTotal - $discount, 2);
        $profitAmount = round($profitTotal - $discount, 2);

        $paidTotal = 0.0;
        foreach ($payments as $payment) {
            $paidTotal += (float) $payment['amount'];
        }

        if (round($paidTotal, 2) > round($netTotal, 2)) {
            throw ValidationException::withMessages([
                'payments' => 'The payments cannot be more than the purchase total.',
            ]);
        }

        DB::beginTransaction();
        try {
            // Create a new purchase record
            $purchase = Purchase::create([
                'store_id' => $validatedData['store_id'] ?? 1,
                'contact_id' => $validatedData['contact_id'],
                'purchase_date' => $validatedData['purchase_date'],
                'total_amount' => $netTotal, // Total after discount, from the items
                'discount' => $discount, // Optional, defaults to 0
                'amount_paid' => 0, // Set from the payments below
                'profit_amount' => $profitAmount,
                'payment_status' => 'pending',
                'status' => 'pending',
                'reference_no' => $validatedData['reference_no'] ?? null, // Optional
                'note' => $validatedData['note'] ?? null, // Optional
                'meta_data' => $customFieldValues !== null
                    ? CustomFieldService::mergeMetaData(null, $customFieldValues)
                    : null,
            ]);
            foreach ($cartItems as $item) {
                $description = null;
                $item_id = $item['id'] ?? null;
                $batch_id = $item['batch_id'] ?? null;

                if (($item['product_type'] ?? null) == 'custom') {
                    $description = $item['name'];
                    $item_id = null;
                    $batch_id = null;
                }
                // Handle new or existing product batches
                else if (($item['status'] ?? null) == 'new') {
                    // A batch with this number may exist already - a reload
                    // (non-simple) product always comes in as "new". Reusing
                    // the row keeps one batch per number instead of creating
                    // a duplicate on every purchase.
                    $productBatch = ProductBatch::where('product_id', $item['id'])
                        ->where('batch_number', $item['batch_number'])
                        ->first();

                    if ($productBatch) {
                        if (round((float) $productBatch->cost, 2) !== round((float) $item['cost'], 2)) {
                            throw ValidationException::withMessages([
                                'cartItems' => "Batch {$item['batch_number']} for {$item['name']} already exists with a different cost.",
                            ]);
                        }

                        $productBatch->price = $item['price'];
                        $productBatch->save();
                    } else {
                        $productBatch = ProductBatch::create([
                            'product_id' => $item['id'],
                            'batch_number' => $item['batch_number'],
                            'cost' => $item['cost'],
                            'price' => $item['price'],
                            'contact_id' => $purchase->contact_id, // The supplier of this purchase
                            'expiry_date' => null,
                        ]);
                    }

                    // Use the batch's ID
                    $batch_id = $productBatch->id;
                } else {
                    // Retrieve the existing product batch. The cost is compared
                    // as a number, the way checkBatch does it, not as a string
                    // the database has to match exactly.
                    $productBatch = ProductBatch::where('batch_number', $item['batch_number'])
                        ->where('product_id', $item['id'])
                        ->first();

                    if (! $productBatch) {
                        throw new \Exception("Batch not found for item: {$item['name']}");
                    }

                    if (round((float) $productBatch->cost, 2) !== round((float) $item['cost'], 2)) {
                        throw ValidationException::withMessages([
                            'cartItems' => "Batch {$item['batch_number']} for {$item['name']} has a different cost.",
                        ]);
                    }

                    $batch_id = $productBatch->id;
                    $productBatch->price = $item['price'];
                    $productBatch->save();
                }

                // Create a new purchase item
                PurchaseItem::create([
                    'purchase_id' => $purchase->id, // Associate the purchase item with the newly created purchase
                    'product_id' => $item_id, // Product ID (assuming you have this)
                    'batch_id' => $batch_id, // Batch ID from the cart item
                    'quantity' => $item['quantity'], // Quantity purchased
                    'unit_price' => $item['price'], // Purchase price per unit
                    'unit_cost' => $item['cost'], // Cost price per unit
                    'purchase_date' => $purchase['purchase_date'],
                    'description' => $description,
                ]);

                if (($item['product_type'] ?? null) == 'simple') { //Custom product does not have stock

                    $stockKey = [
                        'store_id' => $purchase->store_id,
                        'batch_id' => $batch_id,
                        'product_id' => $item['id'],
                    ];

                    // Lock the stock row for the rest of the transaction, so a
                    // sale or another purchase cannot read the same quantity
                    // before this write and lose it.
                    $productStock = ProductStock::where($stockKey)
                        ->lockForUpdate()
                        ->first();

                    if (! $productStock) {
                        // The first purchase of this batch creates the stock row.
                        $created = ProductStock::firstOrCreate($stockKey, ['quantity' => 0]);

                        // Take the lock on the row once it exists.
                        $productStock = ProductStock::whereKey($created->id)
                            ->lockForUpdate()
                            ->first();
                    }

                    // Update the quantity in stock
                    $productStock->quantity += $item['quantity'];
                    $productStock->save();
                }
            }

            $purchaseAmountPaid = 0;
            foreach ($payments as $payment) {
                $transactionData = [
                    'purchase_id' => $purchase->id,
                    'store_id' => $purchase->store_id,
                    'contact_id' => $purchase->contact_id,
                    'transaction_date' => now(),
                    'amount' => $payment['amount'], // Amount from the payment array
                    'payment_method' => $payment['payment_method'],
                    'reference' => $payment['reference'] ?? null,
                ];

                if ($payment['behavior'] === 'credit') {
                    $transactionData['transaction_type'] = 'purchase';
                    PurchaseTransaction::create($transactionData);
                    Contact::where('id', $purchase->contact_id)->decrement('balance', $payment['amount']);

                    // Buying on credit settles the purchase: the money the shop
                    // owes the vendor is carried by the vendor's balance, so the
                    // purchase itself is not left sitting as unpaid.
                    $purchaseAmountPaid += (float) $payment['amount'];
                } else {
                    // Determine transaction type based on the payment method
                    if ($payment['behavior'] === 'account') {
                        // Set transaction type to 'account' for account payments
                        $transactionData['transaction_type'] = 'account';
                        Contact::where('id', $purchase->contact_id)->decrement('balance', $payment['amount']);
                    } else {
                        // Set transaction type to 'purchase' for other payment methods
                        $transactionData['transaction_type'] = 'purchase';
                    }

                    // Update the total amount received
                    $purchaseAmountPaid += (float) $payment['amount'];

                    // Create the transaction
                    PurchaseTransaction::create($transactionData);
                }
            }

            if (round($purchaseAmountPaid, 2) >= round((float) $purchase->total_amount, 2)) {
                $purchase->status = 'completed';
                $purchase->payment_status = 'completed';
            }

            $purchase->amount_paid = round($purchaseAmountPaid, 2);
            $purchase->save(); //Update amount received

            DB::commit();
            // Return a successful response
            return response()->json([
                'message' => 'Purchase created successfully!',
                'purchase' => $purchase,
                'cartItems' => $cartItems,
                'payments' => $payments,
            ], 201);
        } catch (ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Throwable $e) {
            // Rollback transaction in case of error (Errors too, not only
            // Exceptions, so a bad payload cannot leave half a purchase behind)
            DB::rollBack();

            Log::error('Transaction failed', [
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Return error response
            return response()->json([
                'message' => 'The purchase could not be saved.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
