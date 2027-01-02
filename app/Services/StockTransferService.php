<?php

namespace App\Services;

use App\Models\ProductStock;
use App\Models\QuantityAdjustment;
use App\Models\StockTransfer;
use App\Models\UnitType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferService
{
    public function create(array $data): StockTransfer
    {
        return DB::transaction(function () use ($data) {
            $this->assertSourceAvailable($data['from_store_id'], $data['items']);

            $transfer = StockTransfer::create([
                'from_store_id' => $data['from_store_id'],
                'to_store_id' => $data['to_store_id'],
                'transfer_date' => $data['transfer_date'],
                'status' => StockTransfer::STATUS_DRAFT,
                'note' => $data['note'] ?? null,
            ]);

            $transfer->reference_no = 'TRF-' . str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT);
            $transfer->saveQuietly();

            $this->replaceItems($transfer, $data['items']);

            return $transfer->fresh(['fromStore', 'toStore', 'items']);
        });
    }

    public function update(StockTransfer $transfer, array $data): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $data) {
            $locked = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft transfers can be edited.',
                ]);
            }

            $this->assertSourceAvailable($data['from_store_id'], $data['items']);

            $locked->update([
                'from_store_id' => $data['from_store_id'],
                'to_store_id' => $data['to_store_id'],
                'transfer_date' => $data['transfer_date'],
                'note' => $data['note'] ?? null,
            ]);

            $this->replaceItems($locked, $data['items']);

            return $locked->fresh(['fromStore', 'toStore', 'items']);
        });
    }

    public function dispatch(StockTransfer $transfer): StockTransfer
    {
        return DB::transaction(function () use ($transfer) {
            $locked = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft transfers can be dispatched.',
                ]);
            }

            $items = $locked->items()->orderBy('batch_id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'A transfer needs at least one item.',
                ]);
            }

            $batchIds = $items->pluck('batch_id')->filter()->unique()->sort()->values()->all();
            $stocks = ProductStock::where('store_id', $locked->from_store_id)
                ->whereIn('batch_id', $batchIds)
                ->orderBy('batch_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('batch_id');

            foreach ($items as $item) {
                $stock = $stocks->get($item->batch_id);
                $available = $stock ? (float) $stock->quantity : 0.0;
                $needed = (float) $item->quantity;

                if ($available + 0.00001 < $needed) {
                    throw ValidationException::withMessages([
                        'items' => $this->insufficientMessage($item, $available),
                    ]);
                }
            }

            $unitSuffix = fn ($item) => $this->quantityLabel($item);

            foreach ($items as $item) {
                $stock = $stocks->get($item->batch_id);
                $previous = (float) $stock->quantity;
                $stock->quantity = $previous - (float) $item->quantity;
                $stock->save();

                QuantityAdjustment::create([
                    'batch_id' => $item->batch_id,
                    'stock_id' => $stock->id,
                    'previous_quantity' => $previous,
                    'adjusted_quantity' => -(float) $item->quantity,
                    'reason' => mb_substr(
                        "Transfer Out {$locked->reference_no} to {$locked->toStore->name} ({$unitSuffix($item)})",
                        0,
                        255
                    ),
                    'created_by' => Auth::id() ?: $locked->created_by ?: 1,
                ]);
            }

            $locked->update([
                'status' => StockTransfer::STATUS_IN_TRANSIT,
                'dispatched_at' => now(),
                'dispatched_by' => Auth::id(),
            ]);

            return $locked->fresh(['fromStore', 'toStore', 'items']);
        });
    }

    public function receive(StockTransfer $transfer): StockTransfer
    {
        return DB::transaction(function () use ($transfer) {
            $locked = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isInTransit()) {
                throw ValidationException::withMessages([
                    'status' => 'Only in-transit transfers can be received.',
                ]);
            }

            $items = $locked->items()->orderBy('batch_id')->get();
            $batchIds = $items->pluck('batch_id')->filter()->unique()->sort()->values()->all();
            $stocks = ProductStock::where('store_id', $locked->to_store_id)
                ->whereIn('batch_id', $batchIds)
                ->orderBy('batch_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('batch_id');

            foreach ($items as $item) {
                $stock = $stocks->get($item->batch_id);

                if (! $stock) {
                    $created = ProductStock::firstOrCreate(
                        [
                            'store_id' => $locked->to_store_id,
                            'batch_id' => $item->batch_id,
                        ],
                        [
                            'product_id' => $item->product_id,
                            'quantity' => 0,
                        ]
                    );
                    $stock = ProductStock::whereKey($created->id)->lockForUpdate()->first();
                    $stocks->put($item->batch_id, $stock);
                }

                $previous = (float) $stock->quantity;
                $stock->quantity = $previous + (float) $item->quantity;
                $stock->save();

                QuantityAdjustment::create([
                    'batch_id' => $item->batch_id,
                    'stock_id' => $stock->id,
                    'previous_quantity' => $previous,
                    'adjusted_quantity' => (float) $item->quantity,
                    'reason' => mb_substr(
                        "Transfer In {$locked->reference_no} from {$locked->fromStore->name} ({$this->quantityLabel($item)})",
                        0,
                        255
                    ),
                    'created_by' => Auth::id() ?: $locked->created_by ?: 1,
                ]);
            }

            $locked->update([
                'status' => StockTransfer::STATUS_RECEIVED,
                'received_at' => now(),
                'received_by' => Auth::id(),
            ]);

            return $locked->fresh(['fromStore', 'toStore', 'items']);
        });
    }

    public function cancel(StockTransfer $transfer): StockTransfer
    {
        return DB::transaction(function () use ($transfer) {
            $locked = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->isReceived()) {
                throw ValidationException::withMessages([
                    'status' => 'A received transfer cannot be cancelled. Create a reverse transfer instead.',
                ]);
            }

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages([
                    'status' => 'This transfer is already cancelled.',
                ]);
            }

            if ($locked->isInTransit()) {
                $items = $locked->items()->orderBy('batch_id')->get();
                $batchIds = $items->pluck('batch_id')->filter()->unique()->sort()->values()->all();
                $stocks = ProductStock::where('store_id', $locked->from_store_id)
                    ->whereIn('batch_id', $batchIds)
                    ->orderBy('batch_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('batch_id');

                foreach ($items as $item) {
                    $stock = $stocks->get($item->batch_id);
                    if (! $stock) {
                        $created = ProductStock::firstOrCreate(
                            [
                                'store_id' => $locked->from_store_id,
                                'batch_id' => $item->batch_id,
                            ],
                            [
                                'product_id' => $item->product_id,
                                'quantity' => 0,
                            ]
                        );
                        $stock = ProductStock::whereKey($created->id)->lockForUpdate()->first();
                    }

                    $previous = (float) $stock->quantity;
                    $stock->quantity = $previous + (float) $item->quantity;
                    $stock->save();

                    QuantityAdjustment::create([
                        'batch_id' => $item->batch_id,
                        'stock_id' => $stock->id,
                        'previous_quantity' => $previous,
                        'adjusted_quantity' => (float) $item->quantity,
                        'reason' => mb_substr(
                            "Transfer Cancelled {$locked->reference_no} ({$this->quantityLabel($item)})",
                            0,
                            255
                        ),
                        'created_by' => Auth::id() ?: $locked->created_by ?: 1,
                    ]);
                }
            }

            $locked->update([
                'status' => StockTransfer::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => Auth::id(),
            ]);

            return $locked->fresh(['fromStore', 'toStore', 'items']);
        });
    }

    private function replaceItems(StockTransfer $transfer, array $items): void
    {
        $transfer->items()->delete();

        foreach ($items as $item) {
            $transfer->items()->create([
                'product_id' => $item['product_id'],
                'batch_id' => $item['batch_id'],
                'unit_type_id' => $item['unit_type_id'] ?? null,
                'product_name' => $item['product_name'],
                'batch_number' => $item['batch_number'] ?? null,
                'unit' => $item['unit'] ?? null,
                'quantity' => $item['quantity'],
                'unit_cost' => $item['unit_cost'] ?? 0,
                'note' => $item['note'] ?? null,
            ]);
        }
    }

    private function assertSourceAvailable(int $fromStoreId, array $items): void
    {
        $batchIds = collect($items)->pluck('batch_id')->filter()->unique()->values()->all();
        $stocks = ProductStock::where('store_id', $fromStoreId)
            ->whereIn('batch_id', $batchIds)
            ->get()
            ->keyBy('batch_id');

        foreach ($items as $item) {
            $stock = $stocks->get($item['batch_id'] ?? null);
            $available = $stock ? (float) $stock->quantity : 0.0;
            $needed = (float) ($item['quantity'] ?? 0);

            if ($available + 0.00001 < $needed) {
                $unit = $item['unit'] ?? '';
                $batch = $item['batch_number'] ?? '';
                $name = $item['product_name'] ?? 'item';
                throw ValidationException::withMessages([
                    'items' => "Insufficient stock for {$name}"
                        . ($batch ? " ({$batch})" : '')
                        . ". Available: {$this->formatQty($available)} {$unit}, requested: {$this->formatQty($needed)} {$unit}.",
                ]);
            }
        }
    }

    private function insufficientMessage($item, float $available): string
    {
        return "Insufficient stock for {$item->product_name}"
            . ($item->batch_number ? " ({$item->batch_number})" : '')
            . ". Available: {$this->formatQty($available)} {$item->unit}, requested: {$this->formatQty($item->quantity)} {$item->unit}.";
    }

    private function quantityLabel($item): string
    {
        return trim($this->formatQty($item->quantity) . ' ' . ($item->unit ?? ''));
    }

    private function formatQty($value): string
    {
        $formatted = number_format((float) $value, 2, '.', '');
        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }
}
