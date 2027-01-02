<?php

namespace App\Http\Controllers;

use App\Enums\ChargeKind;
use App\Enums\RateType;
use App\Models\Charge;
use App\Support\Charges\ChargePresenter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
            'chargeTypes' => ChargeKind::options(),
            'rateTypes' => RateType::options(),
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
            ->map(fn (Charge $charge) => ChargePresenter::configured($charge))
            ->values();

        return response()->json($charges);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:charges,name',
            'charge_type' => ['required', Rule::enum(ChargeKind::class)],
            'rate_value' => 'required|numeric|min:0',
            'rate_type' => ['required', Rule::enum(RateType::class)],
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
            'charge_type' => ['required', Rule::enum(ChargeKind::class)],
            'rate_value' => 'required|numeric|min:0',
            'rate_type' => ['required', Rule::enum(RateType::class)],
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

        // Check if the charge is in use on any sale (including soft-deleted sales).
        $saleCount = $charge->saleAdjustments()->withTrashed()->count();

        if ($saleCount > 0) {
            return response()->json(
                ['message' => "Cannot delete this charge. It is being used in {$saleCount} sale(s)."],
                409
            );
        }

        $charge->delete();

        return redirect()->route('charges.index')
            ->with('message', 'Charge deleted successfully!');
    }
}
