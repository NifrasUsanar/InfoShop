<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Charge;
use Inertia\Inertia;

class ChargeController extends Controller
{
    public function index()
    {
        $charges = Charge::paginate(15);

        return Inertia::render('Charges/Index', [
            'charges' => [
                'data' => $charges->items(),
                'links' => $charges->links(),
            ],
            'chargeTypes' => [
                'tax',
                'service_charge',
                'delivery_fee',
                'discount',
                'gratuity',
                'custom',
            ],
            'rateTypes' => ['percentage', 'fixed'],
            'pageLabel' => 'Charges & Taxes',
        ]);
    }

    /**
     * The charges that can be added to a sale.
     *
     * The POS page asks for them when it opens the "add a charge" dialog;
     * the answer is the same shape as the default charges the page gets
     * with its Inertia props, so the cart can use them as they are.
     */
    public function active()
    {
        $charges = Charge::active()
            ->orderBy('charge_type')
            ->orderBy('name')
            ->get()
            ->map(fn (Charge $charge) => [
                'id' => $charge->id,
                'name' => $charge->name,
                'charge_type' => $charge->charge_type,
                'rate_value' => $charge->rate_value,
                'rate_type' => $charge->rate_type,
                'description' => $charge->description,
                'is_active' => (bool) $charge->is_active,
                'is_default' => (bool) $charge->is_default,
            ]);

        return response()->json($charges);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:charges,name',
            'charge_type' => 'required|string',
            'rate_value' => 'required|numeric|min:0',
            'rate_type' => 'required|in:percentage,fixed',
            'description' => 'nullable|string',
            'is_active' => 'boolean|nullable',
            'is_default' => 'boolean|nullable',
        ]);

        $charge = Charge::create($validated);

        return redirect()->route('charges.index')
            ->with('message', 'Charge created successfully!');
    }

    public function update(Request $request, Charge $charge)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:charges,name,' . $charge->id,
            'charge_type' => 'required|string',
            'rate_value' => 'required|numeric|min:0',
            'rate_type' => 'required|in:percentage,fixed',
            'description' => 'nullable|string',
            'is_active' => 'boolean|nullable',
            'is_default' => 'boolean|nullable',
        ]);

        $charge->update($validated);

        return back()->with('message', 'Charge updated successfully!');
    }

    public function destroy(Charge $charge)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        // Check if charge is in use in any sale items (including soft-deleted sales)
        $saleItemsCount = $charge->saleItems()->withTrashed()->count();

        if ($saleItemsCount > 0) {
            return response()->json(
                ['message' => "Cannot delete this charge. It is being used in {$saleItemsCount} sale(s)."],
                409
            );
        }

        $charge->delete();

        return redirect()->route('charges.index')
            ->with('message', 'Charge deleted successfully!');
    }
}
