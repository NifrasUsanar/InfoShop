<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\CashLog;
use App\Models\Register;
use App\Models\Store;
use App\Helpers\Pos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use App\Models\Sale;
use App\Models\Purchase;
use App\Models\Contact;
use App\Models\Transaction;
use App\Models\PurchaseTransaction;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\Expense;
use App\Services\PaymentMethodService;
use App\Models\SalaryRecord;
use Illuminate\Support\Facades\Auth;

class ReportController extends Controller
{
    public function getDailyCashReport(Request $request)
    {
        $transaction_date = $request->only(['transaction_date']);
        $user = $request->user;
        $store_id = $request->store_id;
        $shift_id = $request->input('shift_id', 'All');
        $isAdmin = in_array(Auth::user()->user_role, ['admin', 'super-admin'], true);

        if (empty($transaction_date)) $transaction_date = Carbon::today()->toDateString();
        if (is_array($transaction_date)) {
            $transaction_date = $transaction_date['transaction_date'] ?? Carbon::today()->toDateString();
        }

        // The page shows the signed-in cashier and their store for non-admin
        // users. Apply those defaults on the first load too, so the list of
        // shifts in the dropdown matches the report it is filtering.
        if (! $isAdmin) {
            if ($user === null || $user === '') {
                $user = Auth::id();
            }
            if ($store_id === null || $store_id === '') {
                $store_id = Auth::user()->store_id;
            }
        }

        $stores = Store::forCurrentUser()->select('id', 'name')->get();
        if (Auth::user()->user_role !== 'admin' && Auth::user()->user_role !== 'super-admin') {
            $users = User::where('id', Auth::id())->select('id', 'name')->get();
        } else {
            $users = User::where('user_role', '!=', 'super-admin')->select('id', 'name')->get();
        }

        $cashLogs = CashLog::where('cash_logs.transaction_date', $transaction_date)
            ->select(
                'cash_logs.transaction_date',
                'description',
                'cash_logs.amount',
                'cash_logs.source',
                'contacts.name',
                'transactions.sales_id',
                'sales.invoice_number',
                DB::raw('COALESCE(cash_registers.code, sale_registers.code) as register_code'),
                DB::raw('COALESCE(cash_registers.register_no, sale_registers.register_no) as register_no'),
                DB::raw('CASE WHEN cash_logs.amount > 0 THEN cash_logs.amount ELSE 0 END AS cash_in'),
                DB::raw('CASE WHEN cash_logs.amount < 0 THEN ABS(cash_logs.amount) ELSE 0 END AS cash_out'),
                DB::raw("
                    CASE 
                        WHEN cash_logs.source = 'sales' THEN transactions.transaction_type 
                        WHEN cash_logs.source = 'purchases' THEN purchase_transactions.transaction_type 
                        ELSE NULL 
                    END AS transaction_type
                ")
            )
            ->leftJoin('contacts', 'cash_logs.contact_id', '=', 'contacts.id')
            ->leftJoin('transactions', function ($join) {
                $join->on('cash_logs.reference_id', '=', 'transactions.id')
                    ->where('cash_logs.source', '=', 'sales');
            })
            ->leftJoin('sales', 'transactions.sales_id', '=', 'sales.id')
            ->leftJoin('registers as sale_registers', 'sales.register_id', '=', 'sale_registers.id')
            ->leftJoin('registers as cash_registers', 'cash_logs.register_id', '=', 'cash_registers.id')
            ->leftJoin('purchase_transactions', function ($join) {
                $join->on('cash_logs.reference_id', '=', 'purchase_transactions.id')
                    ->where('cash_logs.source', '=', 'purchases');
            });

        if (isset($user) && $user !== 'All') {
            $cashLogs = $cashLogs->where('cash_logs.created_by', $user);
        }

        if (isset($store_id) && $store_id !== 'All') {
            $cashLogs = $cashLogs->where('cash_logs.store_id', $store_id);
        }

        if (Auth::user()->user_role === 'admin' || Auth::user()->user_role === 'super-admin') {
        } else {
            if (!isset($store_id)) {
                $cashLogs = $cashLogs->where('cash_logs.store_id', Auth::user()->store_id);
            }
        }

        if ($shift_id !== 'All' && $shift_id !== null && $shift_id !== '') {
            $cashLogs = $cashLogs->where('cash_logs.shift_id', $shift_id);
        }

        $cashLogs = $cashLogs->get();

        $shifts = \App\Models\Shift::with(['user:id,name', 'register:id,register_no,label,code'])
            ->whereDate('opened_at', $transaction_date)
            ->when($store_id && $store_id !== 'All', fn ($q) => $q->where('store_id', $store_id))
            ->when($user && $user !== 'All', fn ($q) => $q->where('user_id', $user))
            ->orderBy('opened_at')
            ->get()
            ->map(fn ($shift) => [
                'id' => $shift->id,
                'label' => ($shift->user?->name ?? 'Cashier')
                    .' · '.($shift->opened_at?->format('h:i A') ?? '')
                    .' · '.($shift->status === 'open' ? 'Open' : 'Closed')
                    .($shift->register ? ' · '.$shift->register->invoiceCode() : ''),
            ])
            ->values();

        $registers = Register::query()
            ->where(function ($query) use ($stores) {
                $query->whereIn('store_id', $stores->pluck('id'))
                    ->orWhereNull('store_id');
            })
            ->where('status', 'active')
            ->orderBy('register_no')
            ->get()
            ->map(fn (Register $register) => [
                'id' => $register->id,
                'register_no' => (int) $register->register_no,
                'code' => $register->invoiceCode(),
                'label' => $register->label,
                'store_id' => $register->store_id,
            ])
            ->values();

        return Inertia::render('Report/DailyCashReport', [
            'stores' => $stores,
            'logs' => $cashLogs,
            'users' => $users,
            'registers' => $registers,
            'shifts' => $shifts,
            'pageLabel' => 'Daily Cash Report',
        ]);
    }

    public function storeDailyCashReport(Request $request)
    {

        $request->validate([
            'amount' => 'required|numeric|min:0.01', // Ensure amount is a positive number
            'transaction_date' => 'required|date',
            'transaction_type' => 'required|in:deposit,withdrawal,open_cashier,close_cashier',
            'description' => 'nullable|string|max:255',
            'store_id' => 'required|exists:stores,id',
            'register_id' => ['nullable', 'integer', 'exists:registers,id'],
        ]);

        $amount = $request->amount;
        $description = $request->description;
        $source = $request->transaction_type;

        $register = null;

        if ($request->filled('register_id')) {
            $register = Register::find($request->integer('register_id'));

            if ($register
                && $register->store_id !== null
                && (int) $register->store_id !== (int) $request->input('store_id')) {
                throw ValidationException::withMessages([
                    'register_id' => 'The counter belongs to another store.',
                ]);
            }
        }

        if (! $register) {
            $register = Pos::resolveRegister((int) $request->input('store_id'));
        }

        if ($request->transaction_type === 'deposit') {
            $amount = abs($amount);
            $actualTransactionType = 'cash_in';
        } elseif ($request->transaction_type === 'withdrawal') {
            $amount = -abs($amount);
            $actualTransactionType = 'cash_out';
        } elseif ($request->transaction_type === 'open_cashier') {
            $amount = abs($amount); // Opening cashier balance should be positive
            $actualTransactionType = 'cash_in';
            $description = $description ?: "Opening Cashier Balance";
            $source = 'deposit';
        } elseif ($request->transaction_type === 'close_cashier') {
            $amount = -abs($amount); // Closing cashier balance as negative cash out
            $actualTransactionType = 'cash_out';
            $source = 'withdrawal';
            $description = $description ?: "Closing Cashier Balance";
        }
        // Create a new Transaction instance
        $cashLog = new CashLog();
        $cashLog->description = $description;
        $cashLog->amount = $amount;
        $cashLog->transaction_date = $request->transaction_date;
        $cashLog->transaction_type = $actualTransactionType;
        $cashLog->store_id = $request->store_id;
        $cashLog->register_id = $register?->id;
        $cashLog->source = $source;
        // Save the transaction
        $cashLog->save();

        // Return a success response
        return response()->json([
            'message' => "Transaction added successfully",
        ], 200);
    }

    public function getSalesReport(Request $request)
    {
        $start_date = $request->input('start_date', Carbon::now()->toDateString());
        $end_date = $request->input('end_date', Carbon::today()->toDateString());
        $store_id = $request->input('store', 'All');
        if ($store_id === null || $store_id === '') {
            $store_id = 'All';
        }

        // Filter Sales within the specified date range
        $salesQuery = Sale::with(['transactions' => function ($query) use ($start_date, $end_date) {
            // Filter transactions within the date range
            $query->whereBetween('transaction_date', [$start_date, $end_date])
                ->whereNotIn('payment_method', PaymentMethodService::keysForBehavior('credit'))
                ->select('id', 'sales_id', 'transaction_date', 'amount', 'payment_method', 'transaction_type')
                ->orderBy('transaction_date', 'asc');
        }])
            ->select('id', 'invoice_number', 'sale_date', 'total_amount', 'profit_amount', 'status', 'store_id', 'discount')
            ->whereBetween('sale_date', [$start_date, $end_date]) // Filter Sales within the specified date range
            ->orderBy('sale_date', 'desc');

        if (isset($store_id) && $store_id !== 'All') {
            $salesQuery->where('store_id', $store_id);
        }
        // Execute the query to get the sales
        $sales = $salesQuery->get();
        $report = [];

        // Loop through each sale to build the report
        foreach ($sales as $sale) {
            // Add the Sale record to the report
            $report[] = [
                'date' => $sale->sale_date,
                'description' => "Sale #{$sale->invoice_number}",
                'type' => 'sale',
                'receivable' => $sale->total_amount,
                'settled' => 0, // To be calculated based on transactions
                'profit' => $sale->profit_amount,
                'sales_id' => $sale->id,
            ];

            // Add the related Transaction records
            foreach ($sale->transactions as $transaction) {
                $transactionDescription = PaymentMethodService::labelFor($transaction->payment_method) . ' | #' . $sale->invoice_number;
                $report[] = [
                    'date' => $transaction->transaction_date,
                    'description' => $transactionDescription,
                    'type' => 'payment',
                    'receivable' => 0, // Transactions don’t affect receivables
                    'settled' => $transaction->amount, // Amount settled in the transaction
                    'profit' => 0, // Transactions don’t affect profit directly
                    'sales_id' => $sale->id,
                ];
            }
        }

        usort($report, function ($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        // return response()->json($report);

        $stores = Store::forCurrentUser()->select('id', 'name')->get();
        return Inertia::render('Report/SalesReport', [
            'stores' => $stores,
            'report' => $report,
            'filters' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
                'store' => $store_id,
            ],
            'pageLabel' => 'Sales Report',
        ]);
    }

    /**
     * Classify an independent (not sale/purchase linked) contact transaction.
     *
     * Negative amounts are money owed by the customer / to the supplier, so
     * they are shown as a debit. Positive amounts are payments, shown as credit.
     *
     * @return array{debit: float, credit: float}
     */
    private function independentTransactionAmounts($transaction): array
    {
        $amount = (float) $transaction->amount;

        if ($amount < 0) {
            return ['debit' => abs($amount), 'credit' => 0.0];
        }

        return ['debit' => 0.0, 'credit' => $amount];
    }

    /**
     * Build the opening/period/all-time/closing summary shared by the contact
     * reports.
     *
     * @return array<string, mixed>
     */
    private function contactReportSummary(
        float $openingDebit,
        float $openingCredit,
        float $periodDebit,
        float $periodCredit,
        ?Contact $contact,
        int $storeId,
        string $startDate,
        string $endDate
    ): array {
        $openingDebit = round($openingDebit, 2);
        $openingCredit = round($openingCredit, 2);
        $periodDebit = round($periodDebit, 2);
        $periodCredit = round($periodCredit, 2);
        $allTimeDebit = round($openingDebit + $periodDebit, 2);
        $allTimeCredit = round($openingCredit + $periodCredit, 2);

        return [
            'opening_debit' => $openingDebit,
            'opening_credit' => $openingCredit,
            'opening_balance' => round($openingDebit - $openingCredit, 2),
            'period_debit' => $periodDebit,
            'period_credit' => $periodCredit,
            'period_net' => round($periodDebit - $periodCredit, 2),
            'all_time_debit' => $allTimeDebit,
            'all_time_credit' => $allTimeCredit,
            'closing_balance' => round($allTimeDebit - $allTimeCredit, 2),
            'contact_balance' => round((float) ($contact->balance ?? 0), 2),
            'store_filtered' => $storeId > 0,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    public function getCustomerReport(Request $request, $id)
    {
        $start_date = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $end_date = $request->input('end_date', Carbon::today()->toDateString());
        $contact_id = $id;
        $store_id = (int) $request->input('store', 0);
        $balanceMethods = PaymentMethodService::balanceMethodKeys();

        // Fetch sales for the customer within the date range
        $salesQuery = Sale::with(['transactions' => function ($query) use ($start_date, $end_date, $store_id, $balanceMethods) {
            // Filter transactions (payments and refunds) within the date range
            $query->whereBetween('transaction_date', [$start_date, $end_date])
                ->whereNotIn('payment_method', $balanceMethods)
                ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
                ->select('id', 'sales_id', 'store_id', 'transaction_date', 'amount', 'payment_method', 'transaction_type')
                ->orderBy('transaction_date', 'asc');
        }])
            ->select('id', 'invoice_number', 'sale_date', 'total_amount', 'profit_amount', 'status', 'store_id', 'contact_id')
            ->where('contact_id', $contact_id) // Filter sales for the specific customer
            ->whereBetween('sale_date', [$start_date, $end_date]) // Filter within the date range
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->orderBy('sale_date', 'asc');

        // Execute the query to get sales
        $sales = $salesQuery->get();
        $report = [];

        // Previous sale-linked payments (Credit/Account are balance movements,
        // not cash received, so they stay out of the credit total).
        $previousCredits = (float) Transaction::where('contact_id', $contact_id)
            ->whereNotNull('sales_id')
            ->where('transaction_date', '<', $start_date)
            ->whereNotIn('payment_method', $balanceMethods)
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->sum('amount');

        // Previous independent transactions (account adjustments/payments not
        // linked to a sale) use the same classification as current-period rows.
        $previousIndependentTransactions = Transaction::where('contact_id', $contact_id)
            ->whereNull('sales_id')
            ->where('transaction_date', '<', $start_date)
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->orderBy('transaction_date', 'asc')
            ->get();

        // Calculate the previous debits (amounts owed by the customer)
        $previousDebits = (float) Sale::where('contact_id', $contact_id)
            ->where('sale_date', '<', $start_date)
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->sum('total_amount');

        foreach ($previousIndependentTransactions as $transaction) {
            $amounts = $this->independentTransactionAmounts($transaction);
            $previousDebits += $amounts['debit'];
            $previousCredits += $amounts['credit'];
        }

        // If the previous credits are negative, treat them as a debit.
        if ($previousCredits < 0) {
            $previousDebits += abs($previousCredits);
            $previousCredits = 0.0;
        }

        $previousDebits = round($previousDebits, 2);
        $previousCredits = round($previousCredits, 2);

        // Combine both previous debits and credits into a single row
        $report = [
            [
                'date' => '-', // Static label to show it's previous data
                'description' => 'Previous Balance', // Combined previous data
                'debit' => $previousDebits,
                'credit' => $previousCredits,
            ],
        ];

        $periodDebit = 0.0;
        $periodCredit = 0.0;

        // Loop through each sale to build the report
        foreach ($sales as $sale) {
            // Add the Sale record to the report (debit - amount owed)
            $report[] = [
                'date' => $sale->sale_date,
                'description' => "Sale #{$sale->invoice_number}",
                'debit' => $sale->total_amount, // Amount owed by customer
                'credit' => 0, // No payment yet
            ];
            $periodDebit += (float) $sale->total_amount;

            // Add related Transaction records (payment or refund - credit)
            foreach ($sale->transactions as $transaction) {
                $transactionDescription = PaymentMethodService::labelFor($transaction->payment_method) . ' | #' . $sale->invoice_number;
                $report[] = [
                    'date' => $transaction->transaction_date,
                    'description' => $transactionDescription,
                    'debit' => 0, // No amount owed due to the payment
                    'credit' => $transaction->amount, // Amount paid by the customer
                ];
                $periodCredit += (float) $transaction->amount;
            }
        }

        $independentTransactions = Transaction::where('contact_id', $id)
            ->whereNull('sales_id') // These transactions are not linked to any sale
            ->whereBetween('transaction_date', [$start_date, $end_date]) // Filter within the date range
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->orderBy('transaction_date', 'asc')
            ->get();

        foreach ($independentTransactions as $transaction) {
            $transactionDescription = PaymentMethodService::labelFor($transaction->payment_method) . ' #' . str_pad($transaction->id, 4, '0', STR_PAD_LEFT) . ($transaction->note ? ' | ' . $transaction->note : '');
            $amounts = $this->independentTransactionAmounts($transaction);

            $report[] = [
                'date' => $transaction->transaction_date,
                'description' => $transactionDescription,
                'debit' => $amounts['debit'],
                'credit' => $amounts['credit'],
            ];
            $periodDebit += $amounts['debit'];
            $periodCredit += $amounts['credit'];
        }

        usort($report, function ($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        $stores = Store::forCurrentUser()->select('id', 'name')->get();
        $contacts = Contact::select('id', 'name', 'balance')->customers()->get();
        $contact = Contact::find($contact_id);
        $summary = $this->contactReportSummary(
            $previousDebits,
            $previousCredits,
            $periodDebit,
            $periodCredit,
            $contact,
            $store_id,
            $start_date,
            $end_date
        );

        return Inertia::render('Report/ContactReport', [
            'stores' => $stores,
            'report' => $report,
            'contacts' => $contacts,
            'contact' => $contact,
            'type' => 'customer',
            'pageLabel' => 'Customer Report',
            'summary' => $summary,
            'previousCredits' => $previousCredits,
            'previousDebits' => $previousDebits,
        ]);
    }

    public function getVendorReport(Request $request, $id)
    {
        $start_date = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $end_date = $request->input('end_date', Carbon::today()->toDateString());
        $contact_id = $id;
        $store_id = (int) $request->input('store', 0);
        $balanceMethods = PaymentMethodService::balanceMethodKeys();

        // Fetch purchases from the supplier within the date range
        $purchasesQuery = Purchase::with(['transactions' => function ($query) use ($start_date, $end_date, $store_id, $balanceMethods) {
            // Filter transactions (payments and refunds) within the date range
            $query->whereBetween('transaction_date', [$start_date, $end_date])
                ->whereNotIn('payment_method', $balanceMethods)
                ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
                ->select('id', 'purchase_id', 'store_id', 'transaction_date', 'amount', 'payment_method', 'transaction_type')
                ->orderBy('transaction_date', 'asc');
        }])
            ->select('id', 'reference_no', 'purchase_date', 'total_amount', 'discount', 'amount_paid', 'status', 'store_id', 'contact_id')
            ->where('contact_id', $contact_id) // Filter purchases for the specific supplier
            ->whereBetween('purchase_date', [$start_date, $end_date]) // Filter within the date range
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->orderBy('purchase_date', 'asc');

        // Execute the query to get purchases
        $purchases = $purchasesQuery->get();
        $report = [];

        // Previous purchase-linked payments (Credit/Account are balance
        // movements, not cash paid, so they stay out of the credit total).
        $previousCredits = (float) PurchaseTransaction::where('contact_id', $contact_id)
            ->whereNotNull('purchase_id')
            ->where('transaction_date', '<', $start_date)
            ->whereNotIn('payment_method', $balanceMethods)
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->sum('amount');

        // Previous independent transactions use the same classification as
        // current-period rows.
        $previousIndependentTransactions = PurchaseTransaction::where('contact_id', $contact_id)
            ->whereNull('purchase_id')
            ->where('transaction_date', '<', $start_date)
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->orderBy('transaction_date', 'asc')
            ->get();

        // Calculate the previous debits (purchases owed to the supplier before the date range)
        $previousDebits = (float) Purchase::where('contact_id', $contact_id)
            ->where('purchase_date', '<', $start_date)
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->sum('total_amount');

        foreach ($previousIndependentTransactions as $transaction) {
            $amounts = $this->independentTransactionAmounts($transaction);
            $previousDebits += $amounts['debit'];
            $previousCredits += $amounts['credit'];
        }

        // If the previous credits are negative, treat them as a debit.
        if ($previousCredits < 0) {
            $previousDebits += abs($previousCredits);
            $previousCredits = 0.0;
        }

        $previousDebits = round($previousDebits, 2);
        $previousCredits = round($previousCredits, 2);

        // Combine both previous debits and credits into a single row
        $report[] = [
            'date' => '-', // Static label to show it's previous data
            'description' => 'Previous Balance', // Combined previous data
            'debit' => $previousDebits,
            'credit' => $previousCredits,
        ];

        $periodDebit = 0.0;
        $periodCredit = 0.0;

        // Loop through each purchase to build the report
        foreach ($purchases as $purchase) {
            // Add the Purchase record to the report (debit - amount owed to the supplier)
            $report[] = [
                'date' => $purchase->purchase_date,
                'description' => "Purchase #{$purchase->reference_no}",
                'debit' => $purchase->total_amount, // Amount owed to the supplier
                'credit' => 0, // No payment yet
            ];
            $periodDebit += (float) $purchase->total_amount;

            // Add related Transaction records (payment or refund - credit)
            foreach ($purchase->transactions as $transaction) {
                $transactionDescription = PaymentMethodService::labelFor($transaction->payment_method) . ' | #' . $purchase->reference_no;
                $report[] = [
                    'date' => $transaction->transaction_date,
                    'description' => $transactionDescription,
                    'debit' => 0, // No amount owed due to the payment
                    'credit' => $transaction->amount, // Amount paid to the supplier
                ];
                $periodCredit += (float) $transaction->amount;
            }
        }

        // Include independent transactions (e.g., payments not linked to purchases)
        $independentTransactions = PurchaseTransaction::where('contact_id', $id)
            ->whereNull('purchase_id') // These transactions are not linked to any purchase
            ->whereBetween('transaction_date', [$start_date, $end_date]) // Filter within the date range
            ->when($store_id > 0, fn ($q) => $q->where('store_id', $store_id))
            ->orderBy('transaction_date', 'asc')
            ->get();

        foreach ($independentTransactions as $transaction) {
            $transactionDescription = PaymentMethodService::labelFor($transaction->payment_method) . ($transaction->note ? ' | ' . $transaction->note : '');
            $amounts = $this->independentTransactionAmounts($transaction);

            $report[] = [
                'date' => $transaction->transaction_date,
                'description' => $transactionDescription,
                'debit' => $amounts['debit'],
                'credit' => $amounts['credit'],
            ];
            $periodDebit += $amounts['debit'];
            $periodCredit += $amounts['credit'];
        }

        // Sort the report by date
        usort($report, function ($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        $stores = Store::forCurrentUser()->select('id', 'name')->get();
        $contacts = Contact::select('id', 'name', 'balance')->vendors()->get();
        $contact = Contact::find($contact_id);
        $summary = $this->contactReportSummary(
            $previousDebits,
            $previousCredits,
            $periodDebit,
            $periodCredit,
            $contact,
            $store_id,
            $start_date,
            $end_date
        );

        return Inertia::render('Report/ContactReport', [
            'stores' => $stores,
            'report' => $report,
            'contacts' => $contacts,
            'contact' => $contact,
            'type' => 'vendor',
            'pageLabel' => 'Vendor Report',
            'summary' => $summary,
            'previousCredits' => $previousCredits,
            'previousDebits' => $previousDebits,
        ]);
    }

    public function viewOrderDetails(Request $request, $type)
    {
        $transaction_id = $request->transaction_id;
        $query = ($type === 'sale') ? Transaction::query() : PurchaseTransaction::query();
        $query = $query->select('amount', 'payment_method', 'transaction_date', 'id', 'parent_id', 'reference');
        $query = ($type === 'sale') ? $query->where('sales_id', $transaction_id) : $query->where('purchase_id', $transaction_id);
        $paymentResults = $query->get()->map(function ($row) {
            $row->payment_method_label = PaymentMethodService::labelFor($row->payment_method);
            $row->payment_method_behavior = PaymentMethodService::behaviorOf($row->payment_method);
            return $row;
        });
        // Item Query
        $itemQuery = ($type === 'sale') ? SaleItem::query() : PurchaseItem::query();
        $itemQuery = $itemQuery->select(
            'batch_number',
            DB::raw(($type === 'sale') ? 'sale_items.quantity as quantity' : 'purchase_items.quantity as quantity'),
            'unit_price',
            'unit_cost',
            DB::raw(($type === 'sale') ? 'sale_items.discount as discount' : 'purchase_items.discount as discount'),
            DB::raw('COALESCE(products.name, ' .
                ($type === 'sale' ? 'sale_items.description' : 'purchase_items.description') . ') as name')
        );

        // Join with the products table to get the product name
        if ($type === 'sale') {
            $itemQuery = $itemQuery->leftJoin('products', 'sale_items.product_id', '=', 'products.id')
                ->leftJoin('product_batches', 'sale_items.batch_id', '=', 'product_batches.id')
                ->where('sale_items.sale_id', $transaction_id);
        } else {
            $itemQuery = $itemQuery->leftJoin('products', 'purchase_items.product_id', '=', 'products.id')
                ->leftJoin('product_batches', 'purchase_items.batch_id', '=', 'product_batches.id')
                ->where('purchase_items.purchase_id', $transaction_id);
        }

        // Get the details of the sale or purchase
        $detailsQuery = ($type === 'sale') ? Sale::query() : Purchase::query();
        $detailsQuery = $detailsQuery->select(
            'contacts.name as contact_name',
            'total_amount',
            'discount',
            DB::raw(($type === 'sale') ? 'sales.invoice_number as reference' : 'purchases.reference_no as reference'),
            DB::raw(($type === 'sale') ? 'sales.status as status' : 'purchases.status as status'),
            DB::raw(($type === 'sale') ? 'sales.sale_date as date' : 'purchases.purchase_date as date'),
            DB::raw(($type === 'sale') ? 'sales.created_at as created_at' : 'purchases.created_at as created_at')
        );
        $detailsQuery = $detailsQuery->leftJoin('contacts', ($type === 'sale') ? 'sales.contact_id' : 'purchases.contact_id', '=', 'contacts.id');
        $detailsQuery = $detailsQuery->where(($type === 'sale') ? 'sales.id' : 'purchases.id', $transaction_id);
        $details = $detailsQuery->first();

        // Execute the query and get the item results
        $itemResults = $itemQuery->get();

        // Return both payment and item results as a JSON response
        return response()->json([
            'payments' => $paymentResults,
            'items' => $itemResults,
            'details' => $details
        ]);
    }

    public function getSummaryReport()
    {
        $stores = Store::forCurrentUser()->select('id', 'name')->get();

        $start_date = request()->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $end_date = request()->input('end_date', Carbon::today()->toDateString());
        $store_id = request()->input('store', 'All');

        $report = [];
        $sales = Sale::StoreId($store_id)
            ->DateFilter($start_date, $end_date)
            ->selectRaw('
                SUM(total_amount) as total_sales,
                SUM(CASE WHEN total_amount < amount_received THEN total_amount ELSE amount_received END) as total_received,
                SUM(profit_amount) as total_profit,
                SUM(discount) as sale_discount
            ')
            ->first();

        $report['total_sales'] = $sales->total_sales;
        $report['total_received'] = $sales->total_received;
        $report['total_profit'] = $sales->total_profit;

        $sale_items = SaleItem::StoreId($store_id)
            ->DateFilter($start_date, $end_date)
            ->selectRaw('SUM((quantity * discount) + flat_discount) as total_discount')
            ->first();

        $report['total_discount'] = $sale_items->total_discount + $sales->sale_discount;
        $report['total_expenses'] = Expense::StoreId($store_id)->DateFilter($start_date, $end_date)->sum('amount');
        $cashMethods = PaymentMethodService::keysForBehavior('cash');
        $report['cash_sale'] = Transaction::StoreId($store_id)->DateFilter($start_date, $end_date)->whereIn('payment_method', $cashMethods)->where('amount', '>=', 0)->sum('amount');
        $report['cash_refund'] = Transaction::StoreId($store_id)->DateFilter($start_date, $end_date)->whereIn('payment_method', $cashMethods)->where('amount', '<', 0)->sum('amount');
        $report['cash_purchase'] = PurchaseTransaction::StoreId($store_id)->DateFilter($start_date, $end_date)->whereIn('payment_method', $cashMethods)->sum('amount');
        $report['salary_expense'] = SalaryRecord::StoreId($store_id)->DateFilter($start_date, $end_date)->sum('net_salary');
        $report['total_expenses'] += $report['salary_expense'];

        return Inertia::render('Report/SummaryReport', [
            'pageLabel' => 'Summary Report',
            'stores' => $stores,
            'report' => $report,
            'trend' => $this->buildDailyTrend($store_id, $start_date, $end_date),
        ]);
    }

    /**
     * Daily sales, gross profit and expenses for the summary report's trend chart.
     *
     * Expenses combine operating expenses and salary records, matching how
     * total_expenses is calculated above. When the selected period is known the
     * days without activity are filled with zeros so the line does not jump
     * across gaps.
     */
    private function buildDailyTrend($storeId, $startDate, $endDate): array
    {
        $dayKey = fn ($row) => Carbon::parse($row->day)->toDateString();

        $salesByDay = Sale::StoreId($storeId)
            ->DateFilter($startDate, $endDate)
            ->selectRaw('DATE(sale_date) as day, SUM(total_amount) as sales, SUM(profit_amount) as profit')
            ->groupBy('day')
            ->get()
            ->keyBy($dayKey);

        $expensesByDay = Expense::StoreId($storeId)
            ->DateFilter($startDate, $endDate)
            ->selectRaw('DATE(expense_date) as day, SUM(amount) as total')
            ->groupBy('day')
            ->get()
            ->keyBy($dayKey);

        $salaryByDay = SalaryRecord::StoreId($storeId)
            ->DateFilter($startDate, $endDate)
            ->selectRaw('DATE(salary_date) as day, SUM(net_salary) as total')
            ->groupBy('day')
            ->get()
            ->keyBy($dayKey);

        $days = collect();

        if (! empty($startDate) && ! empty($endDate)) {
            $start = Carbon::parse($startDate)->startOfDay();
            $end = Carbon::parse($endDate)->startOfDay();

            if ($start->gt($end)) {
                [$start, $end] = [$end, $start];
            }

            // A year of daily points is plenty for a line chart. Longer
            // ranges fall back to the days that actually have activity.
            if ($start->diffInDays($end) <= 366) {
                for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                    $days->push($date->toDateString());
                }
            }
        }

        if ($days->isEmpty()) {
            $days = $salesByDay->keys()
                ->merge($expensesByDay->keys())
                ->merge($salaryByDay->keys())
                ->unique()
                ->sort()
                ->values();
        }

        return $days->map(function ($day) use ($salesByDay, $expensesByDay, $salaryByDay) {
            $sale = $salesByDay->get($day);
            $expenses = (float) ($expensesByDay->get($day)->total ?? 0)
                + (float) ($salaryByDay->get($day)->total ?? 0);

            return [
                'date' => $day,
                'sales' => (float) ($sale->sales ?? 0),
                'profit' => (float) ($sale->profit ?? 0),
                'expenses' => round($expenses, 2),
            ];
        })->values()->all();
    }
}
