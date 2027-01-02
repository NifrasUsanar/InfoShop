<?php

namespace App\Http\Controllers;

use App\Models\HeldCart;
use App\Models\Register;
use App\Models\Shift;
use App\Services\SaleAdjustmentCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HeldCartController extends Controller
{
    public function index(Request $request)
    {
        $storeId = Shift::currentStoreId($request->input('store_id'));
        $userId = Auth::id();

        $carts = HeldCart::with(['contact:id,name', 'user:id,name'])
            ->held()
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (HeldCart $cart) => [
                'id' => $cart->id,
                'label' => $cart->label,
                'note' => $cart->note,
                'contact_id' => $cart->contact_id,
                'customer_name' => $cart->contact?->name,
                'cashier' => $cart->user?->name,
                'item_count' => (int) $cart->item_count,
                'total' => (float) $cart->total,
                'deposit' => (float) $cart->deposit,
                'discount' => (float) ($cart->discount ?? 0),
                'charges' => $cart->charges ?? [],
                'created_at' => $cart->created_at?->toDateTimeString(),
                'expires_at' => $cart->expires_at?->toDateTimeString(),
                'is_mine' => (int) $cart->user_id === (int) $userId,
            ]);

        return response()->json(['data' => $carts]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'label' => 'nullable|string|max:120',
            'note' => 'nullable|string|max:1000',
            'contact_id' => 'nullable|integer|exists:contacts,id',
            'items' => 'required|array',
            'charges' => 'nullable|array',
            'discount' => 'nullable|numeric|min:0',
            'deposit' => 'nullable|numeric|min:0',
            'expires_in_hours' => 'nullable|integer|min:1|max:720',
        ]);

        $items = $this->normalizeItems($data['items']);
        $charges = $this->normalizeItems($data['charges'] ?? []);

        if (empty($items)) {
            return response()->json(['message' => 'The cart is empty.'], 422);
        }

        $cartDiscount = (float) ($data['discount'] ?? 0);
        $totals = app(SaleAdjustmentCalculator::class)->heldCartTotals(
            $items,
            $cartDiscount,
            $charges
        );

        $storeId = Shift::currentStoreId();
        $register = Register::where('store_id', $storeId)->orderBy('register_no')->first();

        $cart = HeldCart::create([
            'store_id' => $storeId,
            'register_id' => $register?->id,
            'user_id' => Auth::id(),
            'contact_id' => $data['contact_id'] ?? null,
            'label' => $data['label'] ?? null,
            'note' => $data['note'] ?? null,
            'items' => $items,
            'charges' => $charges,
            'discount' => round($cartDiscount, 2),
            'item_count' => (int) $totals['item_count'],
            'total' => $totals['total'],
            'deposit' => round((float) ($data['deposit'] ?? 0), 2),
            'status' => 'held',
            'expires_at' => ! empty($data['expires_in_hours'])
                ? now()->addHours((int) $data['expires_in_hours'])
                : null,
        ]);

        return response()->json([
            'message' => 'Cart held.',
            'held_cart' => $this->cartPayload($cart),
        ], 201);
    }

    public function resume(Request $request, HeldCart $heldCart)
    {
        if ($heldCart->status !== 'held') {
            return response()->json(['message' => 'This held cart is no longer available.'], 422);
        }

        $items = is_array($heldCart->items) ? $heldCart->items : [];
        $heldCart->update([
            'status' => 'resumed',
            'resumed_at' => now(),
        ]);

        return response()->json([
            'message' => 'Held cart loaded.',
            'items' => $items,
            'charges' => is_array($heldCart->charges) ? $heldCart->charges : [],
            'discount' => (float) ($heldCart->discount ?? 0),
            'held_cart' => $this->cartPayload($heldCart),
        ]);
    }

    public function destroy(HeldCart $heldCart)
    {
        $heldCart->update(['status' => 'cancelled']);
        $heldCart->delete();

        return response()->json(['message' => 'Held cart removed.']);
    }

    private function normalizeItems(array $items): array
    {
        return array_map(function ($item) {
            if (is_array($item)) {
                return $item;
            }

            return (array) $item;
        }, $items);
    }

    private function cartPayload(HeldCart $cart): array
    {
        return [
            'id' => $cart->id,
            'label' => $cart->label,
            'note' => $cart->note,
            'contact_id' => $cart->contact_id,
            'item_count' => (int) $cart->item_count,
            'total' => (float) $cart->total,
            'deposit' => (float) $cart->deposit,
            'discount' => (float) ($cart->discount ?? 0),
            'charges' => $cart->charges ?? [],
            'status' => $cart->status,
            'created_at' => $cart->created_at?->toDateTimeString(),
        ];
    }
}
