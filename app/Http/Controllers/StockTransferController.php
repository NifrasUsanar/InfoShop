<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\UnitType;
use App\Services\StockTransferService;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class StockTransferController extends Controller
{
    public function __construct(private readonly StockTransferService $service)
    {
    }

    private function authorizeTransfers(Request $request): void
    {
        abort_unless($request->user()?->can('transfers'), 403, 'You are not authorized to manage stock transfers.');
    }

    public function index(Request $request)
    {
        $this->authorizeTransfers($request);

        $filters = $request->only([
            'search_query', 'status', 'from_store_id', 'to_store_id',
            'start_date', 'end_date', 'per_page',
        ]);

        $query = StockTransfer::query()
            ->with(['fromStore:id,name', 'toStore:id,name', 'creator:id,name'])
            ->withCount('items')
            ->withSum('items as total_quantity', 'quantity');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['from_store_id'])) {
            $query->where('from_store_id', $filters['from_store_id']);
        }

        if (! empty($filters['to_store_id'])) {
            $query->where('to_store_id', $filters['to_store_id']);
        }

        if (! empty($filters['start_date'])) {
            $query->whereDate('transfer_date', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->whereDate('transfer_date', '<=', $filters['end_date']);
        }

        if (! empty($filters['search_query'])) {
            $search = $filters['search_query'];
            $query->where(function ($q) use ($search) {
                Sql::whereLike($q, 'stock_transfers.reference_no', $search);
                Sql::whereLike($q, 'stock_transfers.note', $search, 'or');
                $q->orWhereHas('items', function ($itemQuery) use ($search) {
                    $itemQuery->where(function ($inner) use ($search) {
                        Sql::whereLike($inner, 'product_name', $search);
                        Sql::whereLike($inner, 'batch_number', $search, 'or');
                    });
                });
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 50);
        if ($perPage < 1 || $perPage > 1000) {
            $perPage = 50;
        }

        $transfers = $query
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->appends($filters);

        return Inertia::render('Transfer/Index', [
            'transfers' => $transfers,
            'stores' => Store::select('id', 'name')->orderBy('name')->get(),
            'pageLabel' => 'Stock Transfers',
        ]);
    }

    public function create(Request $request)
    {
        $this->authorizeTransfers($request);

        return Inertia::render('Transfer/Form', [
            'transfer' => null,
            'stores' => Store::select('id', 'name')->orderBy('name')->get(),
            'defaultFromStoreId' => (int) (session('store_id', Auth::user()->store_id) ?: 1),
            'pageLabel' => 'New Stock Transfer',
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeTransfers($request);
        $payload = $this->validatedPayload($request);
        $items = $this->resolveItems($payload['items'], (int) $payload['from_store_id']);

        $transfer = $this->service->create([
            'from_store_id' => (int) $payload['from_store_id'],
            'to_store_id' => (int) $payload['to_store_id'],
            'transfer_date' => $payload['transfer_date'],
            'note' => $payload['note'] ?? null,
            'items' => $items,
        ]);

        if ($request->boolean('dispatch')) {
            $this->service->dispatch($transfer);
        }

        return redirect()
            ->route('transfers.show', $transfer)
            ->with('success', $request->boolean('dispatch') ? 'Transfer saved and dispatched.' : 'Transfer saved as draft.');
    }

    public function show(Request $request, StockTransfer $stockTransfer)
    {
        $this->authorizeTransfers($request);

        $stockTransfer->load([
            'fromStore:id,name', 'toStore:id,name',
            'items.unitType:id,name,code,allow_decimal',
            'creator:id,name', 'dispatcher:id,name', 'receiver:id,name', 'canceller:id,name',
        ]);

        return Inertia::render('Transfer/Show', [
            'transfer' => $stockTransfer,
            'pageLabel' => 'Stock Transfer',
        ]);
    }

    public function edit(Request $request, StockTransfer $stockTransfer)
    {
        $this->authorizeTransfers($request);

        if (! $stockTransfer->isDraft()) {
            return redirect()
                ->route('transfers.show', $stockTransfer)
                ->withErrors(['status' => 'Only draft transfers can be edited.']);
        }

        $stockTransfer->load(['items.unitType:id,name,code,allow_decimal', 'fromStore:id,name', 'toStore:id,name']);

        $stocks = ProductStock::where('store_id', $stockTransfer->from_store_id)
            ->whereIn('batch_id', $stockTransfer->items->pluck('batch_id'))
            ->pluck('quantity', 'batch_id');

        foreach ($stockTransfer->items as $item) {
            $item->available_quantity = (float) ($stocks[$item->batch_id] ?? 0);
        }

        return Inertia::render('Transfer/Form', [
            'transfer' => $stockTransfer,
            'stores' => Store::select('id', 'name')->orderBy('name')->get(),
            'defaultFromStoreId' => $stockTransfer->from_store_id,
            'pageLabel' => 'Edit Stock Transfer',
        ]);
    }

    public function update(Request $request, StockTransfer $stockTransfer)
    {
        $this->authorizeTransfers($request);

        if (! $stockTransfer->isDraft()) {
            return redirect()
                ->route('transfers.show', $stockTransfer)
                ->withErrors(['status' => 'Only draft transfers can be edited.']);
        }

        $payload = $this->validatedPayload($request);
        $items = $this->resolveItems($payload['items'], (int) $payload['from_store_id']);

        $transfer = $this->service->update($stockTransfer, [
            'from_store_id' => (int) $payload['from_store_id'],
            'to_store_id' => (int) $payload['to_store_id'],
            'transfer_date' => $payload['transfer_date'],
            'note' => $payload['note'] ?? null,
            'items' => $items,
        ]);

        return redirect()
            ->route('transfers.show', $transfer)
            ->with('success', 'Transfer updated.');
    }

    public function dispatch(Request $request, StockTransfer $stockTransfer)
    {
        $this->authorizeTransfers($request);
        $this->service->dispatch($stockTransfer);

        return redirect()
            ->route('transfers.show', $stockTransfer)
            ->with('success', 'Transfer dispatched. Stock has been moved out of the source store.');
    }

    public function receive(Request $request, StockTransfer $stockTransfer)
    {
        $this->authorizeTransfers($request);
        $this->service->receive($stockTransfer);

        return redirect()
            ->route('transfers.show', $stockTransfer)
            ->with('success', 'Transfer received. Stock has been added to the destination store.');
    }

    public function cancel(Request $request, StockTransfer $stockTransfer)
    {
        $this->authorizeTransfers($request);
        $this->service->cancel($stockTransfer);

        return redirect()
            ->route('transfers.show', $stockTransfer)
            ->with('success', 'Transfer cancelled.');
    }

    public function stockSearch(Request $request)
    {
        $this->authorizeTransfers($request);

        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'search_query' => ['nullable', 'string', 'max:100'],
        ]);

        $query = ProductStock::query()
            ->join('products', 'product_stocks.product_id', '=', 'products.id')
            ->join('product_batches', 'product_stocks.batch_id', '=', 'product_batches.id')
            ->leftJoin('unit_types', 'products.unit_type_id', '=', 'unit_types.id')
            ->where('product_stocks.store_id', $validated['store_id'])
            ->where('products.is_stock_managed', 1)
            ->where('product_batches.is_active', 1)
            ->where('product_stocks.quantity', '>', 0)
            ->select(
                'product_stocks.id as stock_id',
                'products.id as product_id',
                'products.name',
                'products.barcode',
                'products.sku',
                'products.unit',
                'products.unit_type_id',
                'product_batches.id as batch_id',
                'product_batches.batch_number',
                'product_batches.cost as unit_cost',
                'product_stocks.quantity as available_quantity',
                DB::raw('COALESCE(unit_types.allow_decimal, 0) as allow_decimal'),
                DB::raw('COALESCE(unit_types.name, products.unit) as unit_name')
            );

        if (! empty($validated['search_query'])) {
            $search = $validated['search_query'];
            $query->where(function ($q) use ($search) {
                Sql::whereLike($q, 'products.name', $search);
                Sql::whereLike($q, 'products.barcode', $search, 'or');
                Sql::whereLike($q, 'products.sku', $search, 'or');
                Sql::whereLike($q, 'product_batches.batch_number', $search, 'or');
            });
        }

        $products = $query
            ->orderBy('products.name')
            ->orderBy('product_batches.batch_number')
            ->limit(50)
            ->get()
            ->map(function ($row) {
                $row->allow_decimal = (bool) $row->allow_decimal;
                $row->available_quantity = (float) $row->available_quantity;
                $row->unit_cost = (float) $row->unit_cost;
                return $row;
            });

        return response()->json(['products' => $products]);
    }

    private function validatedPayload(Request $request): array
    {
        return $request->validate([
            'from_store_id' => ['required', 'integer', 'exists:stores,id'],
            'to_store_id' => ['required', 'integer', 'exists:stores,id', 'different:from_store_id'],
            'transfer_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.batch_id' => ['required', 'integer', 'exists:product_batches,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ], [
            'to_store_id.different' => 'The destination store must be different from the source store.',
        ]);
    }

    private function resolveItems(array $rawItems, int $fromStoreId): array
    {
        $productIds = collect($rawItems)->pluck('product_id')->all();
        $batchIds = collect($rawItems)->pluck('batch_id')->all();

        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');
        $batches = ProductBatch::whereIn('id', $batchIds)->get()->keyBy('id');
        $unitTypes = UnitType::whereIn(
            'id',
            $products->pluck('unit_type_id')->filter()->unique()->values()->all()
        )->get()->keyBy('id');

        $seenBatches = [];
        $resolved = [];

        foreach ($rawItems as $index => $item) {
            $product = $products->get((int) $item['product_id']);
            $batch = $batches->get((int) $item['batch_id']);

            if (! $product || ! $batch) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'The selected product or batch no longer exists.',
                ]);
            }

            if ((int) $batch->product_id !== (int) $product->id) {
                throw ValidationException::withMessages([
                    "items.{$index}.batch_id" => 'The selected batch does not belong to this product.',
                ]);
            }

            if (! $product->is_stock_managed) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'Only stock-managed products can be transferred.',
                ]);
            }

            if (isset($seenBatches[$batch->id])) {
                throw ValidationException::withMessages([
                    "items.{$index}.batch_id" => 'The same batch cannot be added more than once.',
                ]);
            }
            $seenBatches[$batch->id] = true;

            $unitType = $unitTypes->get($product->unit_type_id);
            $allowDecimal = $unitType ? (bool) $unitType->allow_decimal : false;
            $quantity = (float) $item['quantity'];

            if (! $allowDecimal && abs($quantity - round($quantity)) > 0.00001) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => "The unit {$product->unit} does not allow decimals.",
                ]);
            }

            if (abs($quantity - round($quantity, 2)) > 0.00001) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => 'Quantity can have at most 2 decimal places.',
                ]);
            }

            $resolved[] = [
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'unit_type_id' => $product->unit_type_id,
                'product_name' => $product->name,
                'batch_number' => $batch->batch_number,
                'unit' => $product->unit,
                'quantity' => round($quantity, 2),
                'unit_cost' => (float) ($batch->cost ?? 0),
                'note' => $item['note'] ?? null,
            ];
        }

        return $resolved;
    }
}
