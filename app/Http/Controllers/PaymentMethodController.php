<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use App\Models\PurchaseTransaction;
use App\Models\Transaction;
use App\Services\PaymentMethodService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PaymentMethodController extends Controller
{
    public function index()
    {
        $methods = PaymentMethod::query()->ordered()->get()->map(fn (PaymentMethod $method) => [
            'id' => $method->id,
            'key' => $method->key,
            'name' => $method->name,
            'behavior' => $method->behavior,
            'requires_reference' => (bool) $method->requires_reference,
            'reference_label' => $method->reference_label,
            'icon' => $method->icon,
            'color' => $method->color,
            'is_active' => (bool) $method->is_active,
            'show_in_pos' => (bool) $method->show_in_pos,
            'sort_order' => (int) $method->sort_order,
            'is_system' => (bool) $method->is_system,
        ]);

        return Inertia::render('PaymentMethod/Index', [
            'payment_methods' => $methods,
            'behaviors' => PaymentMethodService::BEHAVIORS,
            'pageLabel' => 'Payment Methods',
        ]);
    }

    public function store(Request $request)
    {
        $name = trim((string) $request->input('name', ''));

        $request->merge([
            'name' => $name,
            'key' => $this->normaliseKey($request->input('key')) ?: $this->generateUniqueKey($name),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'key' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                function ($attribute, $value, $fail) {
                    if (PaymentMethod::whereRaw('LOWER(`key`) = ?', [strtolower($value)])->exists()) {
                        $fail('This payment method key is already in use.');
                    }
                },
            ],
            'behavior' => 'required|in:'.implode(',', array_keys(PaymentMethodService::BEHAVIORS)),
            'requires_reference' => 'nullable|boolean',
            'reference_label' => 'nullable|string|max:60',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:30',
            'is_active' => 'nullable|boolean',
            'show_in_pos' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);

        $this->ensureUniqueName($validated['name']);

        $method = PaymentMethod::create([
            'key' => $validated['key'],
            'name' => $validated['name'],
            'behavior' => $validated['behavior'],
            'requires_reference' => (bool) ($validated['requires_reference'] ?? false),
            'reference_label' => $validated['reference_label'] ?? null,
            'icon' => $validated['icon'] ?? null,
            'color' => $validated['color'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'show_in_pos' => (bool) ($validated['show_in_pos'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_system' => false,
        ]);

        return response()->json([
            'message' => 'Payment method created successfully.',
            'payment_method' => $this->present($method),
        ], 201);
    }

    public function update(Request $request, PaymentMethod $paymentMethod)
    {
        $name = trim((string) $request->input('name', ''));

        $request->merge([
            'name' => $name,
            // The key is immutable after creation; stored transactions refer to it.
            'key' => $paymentMethod->key,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'behavior' => 'required|in:'.implode(',', array_keys(PaymentMethodService::BEHAVIORS)),
            'requires_reference' => 'nullable|boolean',
            'reference_label' => 'nullable|string|max:60',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:30',
            'is_active' => 'nullable|boolean',
            'show_in_pos' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);

        $this->ensureUniqueName($validated['name'], $paymentMethod->id);

        $paymentMethod->update([
            'name' => $validated['name'],
            'behavior' => $validated['behavior'],
            'requires_reference' => (bool) ($validated['requires_reference'] ?? false),
            'reference_label' => $validated['reference_label'] ?? null,
            'icon' => $validated['icon'] ?? null,
            'color' => $validated['color'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'show_in_pos' => (bool) ($validated['show_in_pos'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return response()->json([
            'message' => 'Payment method updated successfully.',
            'payment_method' => $this->present($paymentMethod->fresh()),
        ]);
    }

    public function destroy(PaymentMethod $paymentMethod)
    {
        if ($paymentMethod->is_system) {
            return response()->json([
                'message' => 'System payment methods cannot be deleted. Deactivate it instead.',
            ], 409);
        }

        $storedValues = PaymentMethodService::storedValues($paymentMethod->key);
        $used = Transaction::whereIn('payment_method', $storedValues)->count()
            + PurchaseTransaction::whereIn('payment_method', $storedValues)->count();

        if ($used > 0) {
            return response()->json([
                'message' => "This payment method is used in {$used} payment(s). Deactivate it instead of deleting.",
            ], 409);
        }

        $paymentMethod->delete();

        return response()->json(['message' => 'Payment method deleted successfully.']);
    }

    private function normaliseKey($key): string
    {
        $key = trim((string) $key);

        if ($key === '') {
            return '';
        }

        return Str::slug($key, '_');
    }

    private function generateUniqueKey(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'payment';
        $base = substr($base, 0, 45);
        $candidate = $base;
        $suffix = 2;

        while (PaymentMethod::whereRaw('LOWER(`key`) = ?', [strtolower($candidate)])->exists()) {
            $candidate = $base.'_'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function ensureUniqueName(string $name, ?int $ignoreId = null): void
    {
        $query = PaymentMethod::whereRaw('LOWER(name) = ?', [strtolower($name)]);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'name' => 'A payment method with this name already exists.',
            ]);
        }
    }

    private function present(PaymentMethod $method): array
    {
        return [
            'id' => $method->id,
            'key' => $method->key,
            'name' => $method->name,
            'behavior' => $method->behavior,
            'requires_reference' => (bool) $method->requires_reference,
            'reference_label' => $method->reference_label,
            'icon' => $method->icon,
            'color' => $method->color,
            'is_active' => (bool) $method->is_active,
            'show_in_pos' => (bool) $method->show_in_pos,
            'sort_order' => (int) $method->sort_order,
            'is_system' => (bool) $method->is_system,
        ];
    }
}
