<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\LoyaltyPointTransaction;
use App\Models\Shift;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;

class LoyaltyController extends Controller
{
    public function history(Request $request, Contact $contact)
    {
        $transactions = LoyaltyPointTransaction::where('contact_id', $contact->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (LoyaltyPointTransaction $transaction) => [
                'id' => $transaction->id,
                'points' => (float) $transaction->points,
                'type' => $transaction->type,
                'description' => $transaction->description,
                'expires_at' => $transaction->expires_at?->toDateTimeString(),
                'created_at' => $transaction->created_at?->toDateTimeString(),
                'created_by' => $transaction->user?->name,
            ]);

        return response()->json([
            'contact' => [
                'id' => $contact->id,
                'name' => $contact->name,
                'loyalty_points' => (float) ($contact->loyalty_points ?? 0),
            ],
            'transactions' => $transactions,
            'settings' => LoyaltyService::settings(),
        ]);
    }

    public function adjust(Request $request, Contact $contact)
    {
        $data = $request->validate([
            'points' => 'required|numeric|not_in:0',
            'description' => 'nullable|string|max:255',
        ]);

        $transaction = LoyaltyService::adjust(
            $contact,
            (float) $data['points'],
            $data['description'] ?? 'Manual adjustment',
            Shift::currentStoreId(),
            $request->user()->id
        );

        return response()->json([
            'message' => 'Loyalty points adjusted.',
            'balance' => LoyaltyService::balanceFor($contact->fresh()),
            'transaction_id' => $transaction->id,
        ]);
    }
}
