<?php

namespace App\Http\Controllers;

use App\Models\ProductBatch;
use App\Support\Sql;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\QuantityAdjustment;
use App\Models\ProductStock;
use App\Models\SaleItem;

use Illuminate\Support\Facades\DB;

class QuantityController extends Controller
{
    public function store(Request $request)
    {
        // Validate the incoming request data
        $validated = $request->validate([
            'batch_id' => 'required',
            'stock_id' => 'nullable|integer',  // Can be null to create a new ProductStock
            'quantity' => 'required',
            'reason' => 'required|string',
            'store_id' => 'required|integer',
        ]);

        // Start database transaction to ensure atomicity
        DB::beginTransaction();

        try {
            // Attempt to find existing ProductStock by store_id and batch_id
            $productStock = ProductStock::where('store_id', $validated['store_id'])
                ->where('batch_id', $validated['batch_id'])
                ->first();

            if ($productStock) {
                // If stock exists, update the quantity
                $previousQuantity = $productStock->quantity;
                $productStock->quantity += $validated['quantity'];
                $productStock->save();
            } else {
                $product = ProductBatch::find($validated['batch_id']);
                // If stock doesn't exist, create a new ProductStock record
                $productStock = ProductStock::create([
                    'store_id' => $validated['store_id'],
                    'batch_id' => $validated['batch_id'],
                    'quantity' => $validated['quantity'],
                    'product_id' => $product->product_id
                ]);

                // Since this is a new record, previous quantity will be 0
                $previousQuantity = 0;
            }

            // Create a new QuantityAdjustment record
            $quantityAdjustment = new QuantityAdjustment([
                'batch_id' => $validated['batch_id'],
                'stock_id' => $productStock->id,
                'previous_quantity' => $previousQuantity,
                'adjusted_quantity' => $validated['quantity'],
                'reason' => $validated['reason'],
            ]);

            $quantityAdjustment->save();

            // Commit transaction
            DB::commit();

            // Return success response
            return response()->json(['message' => 'Quantity adjustment and stock update successful.'], 200);
        } catch (\Exception $e) {
            // Rollback transaction in case of error
            DB::rollBack();

            // Return error response
            return response()->json(['error' => $e], 500);
        }
    }
    public function getAdjustmentsLog(Request $request, $stock_id)
    {
        // Get the ProductStock to find batch_id
        $productStock = ProductStock::findOrFail($stock_id);
        $batchId = $productStock->batch_id;

        $filters = $request->only(['search_query', 'type', 'start_date', 'end_date', 'per_page']);
        $type = $filters['type'] ?? 'all';
        $search = trim((string) ($filters['search_query'] ?? ''));
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        $allAdjustments = collect();

        // Fetch manual quantity adjustments
        $manualAdjustments = QuantityAdjustment::where('quantity_adjustments.stock_id', $stock_id)
            ->join('product_stocks', 'quantity_adjustments.stock_id', '=', 'product_stocks.id')
            ->join('products', 'product_stocks.product_id', '=', 'products.id')
            ->select(
                'quantity_adjustments.id',
                'quantity_adjustments.created_at',
                'products.name',
                'quantity_adjustments.previous_quantity',
                'quantity_adjustments.adjusted_quantity',
                'quantity_adjustments.reason',
                DB::raw("'adjustment' as type")
            )
            ->get();

        // Fetch sales (deductions from sale_items)
        $sales = SaleItem::where('sale_items.batch_id', $batchId)
            ->where('sale_items.item_type', '!=', 'charge')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->whereNull('sales.deleted_at')
            ->select(
                'sale_items.id',
                'sale_items.created_at',
                'products.name',
                DB::raw('0 as previous_quantity'),
                DB::raw('CAST(-sale_items.quantity AS DECIMAL(10,2)) as adjusted_quantity'),
                Sql::as(Sql::concat("'Sale #'", 'sales.invoice_number'), 'reason'),
                DB::raw("'sale' as type")
            )
            ->get();

        // Combine and sort newest first. Stock levels are worked out before any
        // filters are applied so every row gets the stock at that moment.
        $sortedAdjustments = $manualAdjustments
            ->concat($sales)
            ->sortByDesc(function ($item) {
                $timestamp = \Illuminate\Support\Carbon::parse($item->created_at)->getTimestamp();

                return sprintf('%020d-%020d', $timestamp, $item->id);
            })
            ->values();

        $runningStock = (float) $productStock->quantity;
        $logRows = $sortedAdjustments->map(function ($item) use (&$runningStock) {
            $adjusted = (float) $item->adjusted_quantity;

            if ($item->type === 'adjustment') {
                $previousStock = $item->previous_quantity !== null
                    ? (float) $item->previous_quantity
                    : $runningStock - $adjusted;
                $resultingStock = $previousStock + $adjusted;
                $runningStock = $previousStock;
            } else {
                $resultingStock = $runningStock;
                $previousStock = $resultingStock - $adjusted;
                $runningStock = $previousStock;
            }

            return [
                'id' => $item->id,
                'row_key' => $item->type . '-' . $item->id,
                'created_at' => $item->created_at,
                'name' => $item->name,
                'type' => $item->type,
                'previous_quantity' => $item->previous_quantity,
                'adjusted_quantity' => $item->adjusted_quantity,
                'previous_stock' => $previousStock,
                'resulting_stock' => $resultingStock,
                'reason' => $item->reason,
            ];
        });

        $searchLower = mb_strtolower($search);
        $filteredRows = $logRows
            ->filter(function ($row) use ($type, $searchLower, $startDate, $endDate) {
                if ($type !== 'all' && $row['type'] !== $type) {
                    return false;
                }

                if ($searchLower !== '') {
                    $haystack = mb_strtolower($row['name'] . ' ' . $row['reason']);
                    if (! str_contains($haystack, $searchLower)) {
                        return false;
                    }
                }

                $rowDate = \Illuminate\Support\Carbon::parse($row['created_at'])->format('Y-m-d');

                if (! empty($startDate) && $rowDate < $startDate) {
                    return false;
                }

                if (! empty($endDate) && $rowDate > $endDate) {
                    return false;
                }

                return true;
            })
            ->values();

        $perPage = (int) ($filters['per_page'] ?? 50);
        if ($perPage < 1 || $perPage > 1000) {
            $perPage = 50;
        }

        $page = max(1, (int) $request->input('page', 1));

        $rows = $filteredRows
            ->forPage($page, $perPage)
            ->values();

        $adjustments = new \Illuminate\Pagination\LengthAwarePaginator(
            $rows,
            $filteredRows->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return Inertia::render('Product/QuantityAdjustmentsLog', [
            'adjustments' => $adjustments,
            'pageLabel' => 'Quantity Adjustments Log',
        ]);
    }
}
