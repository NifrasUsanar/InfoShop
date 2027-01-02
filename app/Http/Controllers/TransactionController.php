<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Transaction;
use App\Models\PurchaseTransaction;
use App\Models\Purchase;
use App\Models\Contact;
use App\Models\Sale;
use App\Models\CashLog;
use App\Services\PaymentMethodService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class TransactionController extends Controller
{
    public function storeCustomerTransaction(Request $request)
    {
        $amount = $request->input('amount');
        $paymentMethodInput = $request->input('payment_method');
        $transactionDate = $request->input('transaction_date');
        $note = $request->input('note');
        $reference = trim((string) $request->input('reference', ''));
        $contactId = $request->input('contact_id');
        $saleID = $request->input('transaction_id');
        $storeId = $request->input('store_id');

        $method = PaymentMethodService::find($paymentMethodInput);

        if ($method === null || ! $method['is_active']) {
            $message = $method
                ? 'Payment method is inactive: '.$method['name']
                : 'Unknown payment method: '.($paymentMethodInput ?? '');

            return response()->json(['error' => $message], 422);
        }

        if ($method['requires_reference'] && $reference === '') {
            return response()->json([
                'error' => ($method['reference_label'] ?: 'Reference').' is required for '.$method['name'].'.',
            ], 422);
        }

        $paymentMethod = $method['key'];
        $isAccountMethod = $method['behavior'] === 'account';

        $transactionData = [
            'sales_id' => $saleID,
            'store_id' => $storeId,
            'contact_id' => $contactId,
            'transaction_date' => $transactionDate,
            'amount' => $amount,
            'payment_method' => $paymentMethod,
            'note' => $note,
            'reference' => $reference !== '' ? $reference : null,
        ];

        DB::beginTransaction();
        try {
            $contact = Contact::findOrFail($contactId);
            $user = Auth::user();

            $transactionData['transaction_type'] = 'account';
            if ($isAccountMethod && $request->has('transaction_id')) {
                $transactionData['transaction_type'] = 'sale';
            } elseif (! $isAccountMethod && $request->has('transaction_id')) {
                $transactionData['transaction_type'] = 'sale';
                $contact->incrementBalance($amount, $user);
            } else {
                $contact->incrementBalance($amount, $user);
            }

            $parentTransaction = Transaction::create($transactionData);

            //If it has transaction id, it means, it comes from sale, if not then it's from account (from contact view)
            if ($request->has('transaction_id')) {
                $sale = Sale::where('id', $saleID)->first();
                if ($sale) {
                    // Increment the amount_received field by the given amount
                    $sale->increment('amount_received', $amount);

                    // Check if the total amount received is greater than or equal to the total amount
                    if ($sale->amount_received >= $sale->total_amount) {
                        $sale->status = 'completed';
                        $sale->payment_status = 'completed';
                    }

                    // Save the changes to the Sale record
                    $sale->save();
                }
            } else {
                $pendingSales = Sale::where('contact_id', $contactId)
                    ->whereRaw('total_amount > amount_received')
                    ->orderBy('sale_date', 'asc') // Oldest sales first
                    ->get();

                // Calculate the total pending amount for all sales
                $pendingSalesBalance = $pendingSales->sum(function ($sale) {
                    return $sale->total_amount - $sale->amount_received;
                });

                $contactBalance = $contact->balance - $amount;
                $pendingSalesBalance = -$pendingSalesBalance;

                $openingBalance = $contactBalance - $pendingSalesBalance;
                $remainingAmount = $amount + $openingBalance;

                // dd($remainingBalance);
                foreach ($pendingSales as $sale) {
                    if ($remainingAmount <= 0) {
                        break; // Stop allocation when amount is exhausted
                    }

                    $salePendingAmount = $sale->total_amount - $sale->amount_received;

                    // Allocate to this sale
                    $allocationAmount = min($remainingAmount, $salePendingAmount);
                    $sale->increment('amount_received', $allocationAmount);

                    // Update sale status if fully paid
                    if ($sale->amount_received >= $sale->total_amount) {
                        $sale->status = 'completed';
                        $sale->payment_status = 'completed';
                    } else {
                        $sale->payment_status = 'pending';
                    }

                    $sale->save();

                    // Log the transaction for this sale
                    Transaction::create([
                        'sales_id' => $sale->id,
                        'store_id' => $storeId,
                        'contact_id' => $contactId,
                        'transaction_date' => $transactionDate,
                        'amount' => $allocationAmount,
                        'payment_method' => PaymentMethodService::keyFor('Account'),
                        'note' => $note,
                        'reference' => $reference !== '' ? $reference : null,
                        'transaction_type' => 'sale',
                        'parent_id' => $parentTransaction->id,
                    ]);

                    // Reduce remaining amount
                    $remainingAmount -= $allocationAmount;
                } //End of foreach loop | foreach ($pendingSales as $sale)
            }


            DB::commit();
            return response()->json([
                'message' => "Payment added successfully",
            ], 200);
        } catch (\Exception $e) {
            // Rollback transaction in case of error
            DB::rollBack();

            Log::error('Transaction failed', [
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Return error response
            return response()->json(['error' => $e], 500);
        }
    }

    public function storeVendorTransaction(Request $request)
    {
        $amount = $request->input('amount');
        $paymentMethodInput = $request->input('payment_method');
        $transactionDate = $request->input('transaction_date');
        $note = $request->input('note');
        $reference = trim((string) $request->input('reference', ''));
        $contactId = $request->input('contact_id');
        $purchaseID = $request->input('transaction_id');
        $storeId = $request->input('store_id');

        $method = PaymentMethodService::find($paymentMethodInput);

        if ($method === null || ! $method['is_active']) {
            $message = $method
                ? 'Payment method is inactive: '.$method['name']
                : 'Unknown payment method: '.($paymentMethodInput ?? '');

            return response()->json(['error' => $message], 422);
        }

        if ($method['requires_reference'] && $reference === '') {
            return response()->json([
                'error' => ($method['reference_label'] ?: 'Reference').' is required for '.$method['name'].'.',
            ], 422);
        }

        $paymentMethod = $method['key'];
        $isAccountMethod = $method['behavior'] === 'account';

        $transactionData = [
            'purchase_id' => $purchaseID,
            'store_id' => $storeId,
            'contact_id' => $contactId,
            'transaction_date' => $transactionDate,
            'amount' => $amount,
            'payment_method' => $paymentMethod,
            'note' => $note,
            'reference' => $reference !== '' ? $reference : null,
        ];

        DB::beginTransaction();
        try {
            $contact = Contact::findOrFail($contactId);
            $user = Auth::user();

            $transactionData['transaction_type'] = 'account';
            if ($isAccountMethod && $request->has('transaction_id')) {
                $transactionData['transaction_type'] = 'purchase';
            } elseif (! $isAccountMethod && $request->has('transaction_id')) {
                $transactionData['transaction_type'] = 'purchase';
                $contact->incrementBalance($amount, $user);
            } else {
                $contact->incrementBalance($amount, $user);
            }

            $parentTransaction = PurchaseTransaction::create($transactionData);

            if ($request->has('transaction_id')) {
                $purchase = Purchase::where('id', $purchaseID)->first();
                if ($purchase) {
                    // Increment the amount_paid field by the given amount
                    $purchase->increment('amount_paid', $amount);

                    // Check if the total amount received is greater than or equal to the total amount
                    if ($purchase->amount_paid >= $purchase->total_amount) $purchase->status = 'completed';

                    // Save the changes to the Purchase record
                    $purchase->save();
                }
            } else {
                $pendingPurchases = Purchase::where('contact_id', $contactId)
                    ->whereRaw('total_amount > amount_paid')
                    ->orderBy('purchase_date', 'asc') // Oldest purchase first
                    ->get();

                // Calculate the total pending amount for all purchases
                $pendingPurchaseBalance = $pendingPurchases->sum(function ($purchase) {
                    return $purchase->total_amount - $purchase->amount_paid;
                });

                $contactBalance = $contact->balance - $amount; //We deduct amount becuase it's already updated on Parent transaction
                $pendingPurchasesBalance = -$pendingPurchaseBalance; //We convert purchase balance to negative to calculate the pending balance

                $openingBalance = $contactBalance - $pendingPurchasesBalance;
                $remainingAmount = $amount + $openingBalance;

                // dd($openingBalance);
                foreach ($pendingPurchases as $purchase) {
                    if ($remainingAmount <= 0) {
                        break; // Stop allocation when amount is exhausted
                    }

                    $purchasePendingAmount = $purchase->total_amount - $purchase->amount_paid;

                    // Allocate to this purchase
                    $allocationAmount = min($remainingAmount, $purchasePendingAmount);
                    $purchase->increment('amount_paid', $allocationAmount);

                    // Update purchase status if fully paid
                    if ($purchase->amount_paid >= $purchase->total_amount) {
                        $purchase->status = 'completed';
                        $purchase->payment_status = 'completed';
                    } else {
                        $purchase->payment_status = 'pending';
                    }

                    $purchase->save();

                    // Log the transaction for this purchase
                    PurchaseTransaction::create([
                        'purchase_id' => $purchase->id,
                        'store_id' => $storeId,
                        'contact_id' => $contactId,
                        'transaction_date' => $transactionDate,
                        'amount' => $allocationAmount,
                        'payment_method' => PaymentMethodService::keyFor('Account'),
                        'note' => $note,
                        'reference' => $reference !== '' ? $reference : null,
                        'transaction_type' => 'purchase',
                        'parent_id' => $parentTransaction->id,
                    ]);

                    // Reduce remaining amount
                    $remainingAmount -= $allocationAmount;
                } //End of foreach loop | foreach ($pendingPurchases as $purchase)
            }

            DB::commit();
            return response()->json([
                'message' => "Payment added successfully",
            ], 200);
        } catch (\Exception $e) {
            // Rollback transaction in case of error
            DB::rollBack();

            Log::error('Transaction failed', [
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Return error response
            return response()->json(['error' => 'Trnsaction failed'], 500);
        }
    }

    public function getPayments($type, $filters)
    {
        $isSales = $type === 'sales';
        $table = $isSales ? 'transactions' : 'purchase_transactions';
        $parentTable = $isSales ? 'sales' : 'purchases';
        $foreignKey = $isSales ? 'sales_id' : 'purchase_id';
        $referenceColumn = $isSales ? 'invoice_number' : 'reference_no';

        $query = $isSales ? Transaction::query() : PurchaseTransaction::query();

        $query->select(
            "$table.id",
            "$table.$foreignKey as reference_id",
            "$parentTable.$referenceColumn as reference_number",
            "$table.store_id",
            "$table.contact_id",
            'contacts.name as contact_name',
            "$table.transaction_date",
            "$table.amount",
            "$table.payment_method",
            "$table.transaction_type",
            "$table.parent_id",
            "$table.note",
            "$table.reference",
        )
            ->join('contacts', 'contacts.id', '=', "$table.contact_id")
            ->leftJoin($parentTable, "$parentTable.id", '=', "$table.$foreignKey")
            ->orderBy("$table.transaction_date", 'desc');

        if (isset($filters['contact_id'])) {
            $query->where("$table.contact_id", $filters['contact_id']);
        }

        if (isset($filters['payment_method']) && $filters['payment_method'] !== 'All') {
            $query->whereIn(
                "$table.payment_method",
                PaymentMethodService::storedValues($filters['payment_method'])
            );
        }

        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $query->whereBetween("$table.transaction_date", [$filters['start_date'], $filters['end_date']]);
        }
        $perPage = $filters['per_page'] ?? 100;
        $results = $query->paginate($perPage);
        $results->appends($filters);
        $results->getCollection()->transform(function ($row) {
            $row->payment_method_label = PaymentMethodService::labelFor($row->payment_method);
            $row->payment_method_behavior = PaymentMethodService::behaviorOf($row->payment_method);
            return $row;
        });
        return $results;
    }

    public function viewPayments(Request $request, $type = 'sales')
    {
        $filters = $request->only(['contact_id', 'payment_method', 'start_date', 'end_date']);
        $transactions = $this->getPayments($type, $filters);

        if ($type === 'sales') $contacts = Contact::select('id', 'name', 'balance')->customers()->get();
        else $contacts = Contact::select('id', 'name', 'balance')->vendors()->get();

        $contact_id = null;
        if (isset($request->contact_id) && !empty($request->contact_id)) {
            $contact_id = $request->contact_id;
        }
        return Inertia::render('Payment/Payment', [
            'payments' => $transactions,
            'transactionType' => $type,
            'pageLabel' => 'Payments',
            'contacts' => $contacts,
            'selected_contact' => $contact_id,
            'payment_methods' => PaymentMethodService::payload(PaymentMethodService::active()),
        ]);
    }

    public function findPayments(Request $request, $type)
    {
        $transaction_id = $request->transaction_id;
        $query = ($type === 'sale') ? Transaction::query() : PurchaseTransaction::query();
        $query = $query->select('amount', 'payment_method', 'transaction_date');
        $query = ($type === 'sale') ? $query->where('sales_id', $transaction_id) : $query->where('purchase_id', $transaction_id);

        $results = $query->get()->map(function ($row) {
            $row->payment_method_label = PaymentMethodService::labelFor($row->payment_method);
            return $row;
        });
        return response()->json(['payments' => $results,]);
    }

    public function deletePayment(Request $request, $type)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $transaction_id = $request->transaction_id;
        $type = ($type === 'sales' || $type === 'sale') ? 'sales' : 'purchases';
        $query = ($type === 'sales') ? Transaction::query() : PurchaseTransaction::query();

        $transaction = $query->where('id', $transaction_id)->first();

        if (!$transaction) {
            return response()->json(['error' => 'Payment not found'], 404);
        }

        if ($transaction->parent_id) {
            return response()->json(['error' => 'This payment have a parent transaction. Please delete the parent transaction first.'], 406);
        }

        DB::beginTransaction();
        try {
            $reference = ($type === 'sales')
                ? Sale::withTrashed()->where('id', $transaction->sales_id)->first()
                : Purchase::withTrashed()->where('id', $transaction->purchase_id)->first();

            // Reverse the balance change this transaction caused at creation.
            $balanceEffect = $this->paymentBalanceEffect($transaction, $reference);

            if ($balanceEffect != 0.0) {
                $contact = Contact::withTrashed()->find($transaction->contact_id);

                if ($contact) {
                    $contact->increment('balance', -$balanceEffect);
                }
            }

            if (PaymentMethodService::isCash($transaction->payment_method)) {
                CashLog::where('source', $type)
                    ->where('reference_id', $transaction->id)
                    ->delete();
            }

            // Handle the parent transaction's reference.
            if ($reference) {
                if ($type === 'sales') {
                    $reference->decrement('amount_received', $transaction->amount);
                } else {
                    $reference->decrement('amount_paid', $transaction->amount);
                }

                $this->syncPaymentReferenceStatus($reference, $type);
            }

            // Handle child transactions (allocations against other documents).
            $childTransactions = ($type === 'sales')
                ? Transaction::where('parent_id', $transaction->id)->get()
                : PurchaseTransaction::where('parent_id', $transaction->id)->get();

            foreach ($childTransactions as $child) {
                if (PaymentMethodService::isCash($child->payment_method)) {
                    CashLog::where('source', $type)
                        ->where('reference_id', $child->id)
                        ->delete();
                }

                $childReference = ($type === 'sales')
                    ? Sale::withTrashed()->where('id', $child->sales_id)->first()
                    : Purchase::withTrashed()->where('id', $child->purchase_id)->first();

                if ($childReference) {
                    if ($type === 'sales') {
                        $childReference->decrement('amount_received', $child->amount);
                    } else {
                        $childReference->decrement('amount_paid', $child->amount);
                    }

                    $this->syncPaymentReferenceStatus($childReference, $type);
                }

                $child->delete();
            }

            $transaction->delete();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Delete transaction failed', [
                'error_message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json(['message' => 'Payment has been deleted']);
    }

    /**
     * The contact-balance change a transaction caused when it was created.
     *
     * Original document payment (created together with the sale/purchase):
     *   - Account / Credit: balance -= amount
     *   - Cash / Card / Cheque: no balance change
     * Later payment against a document:
     *   - Account: no balance change
     *   - other methods: balance += amount
     * Account-level payment (no sale/purchase attached): balance += amount
     * Child allocation rows (parent_id set): no balance change.
     */
    private function paymentBalanceEffect($transaction, $reference = null): float
    {
        $amount = (float) $transaction->amount;

        if (!empty($transaction->parent_id)) {
            return 0.0;
        }

        if (!$reference) {
            return $amount;
        }

        $isOriginal = $transaction->created_at && $reference->created_at
            ? $transaction->created_at->lte($reference->created_at)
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

    private function syncPaymentReferenceStatus($reference, string $type): void
    {
        $reference->refresh();

        $paid = (float) ($type === 'sales'
            ? $reference->amount_received
            : $reference->amount_paid);
        $total = (float) $reference->total_amount;

        $status = $paid >= $total ? 'completed' : 'pending';
        $reference->status = $status;
        $reference->payment_status = $status;
        $reference->save();
    }
}
