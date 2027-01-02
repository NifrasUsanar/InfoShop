<?php

namespace App\Http\Controllers;

use App\Models\UnitType;
use Illuminate\Http\Request;

class UnitTypeController extends Controller
{
    private function authorizeSettings(Request $request): void
    {
        abort_unless($request->user()?->can('settings'), 403, 'You are not authorized to change unit types.');
    }

    private function payload(Request $request, ?UnitType $unitType = null): array
    {
        $id = $unitType?->id;

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required', 'string', 'max:10',
                'regex:/^[A-Za-z0-9 ._-]+$/',
                'unique:unit_types,code' . ($id ? ',' . $id : ''),
            ],
            'allow_decimal' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeSettings($request);
        $data = $this->payload($request);

        $unitType = UnitType::create([
            'name' => trim($data['name']),
            'code' => trim($data['code']),
            'allow_decimal' => (bool) ($data['allow_decimal'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Unit type created.',
            'unit_type' => $unitType,
        ], 201);
    }

    public function update(Request $request, UnitType $unitType)
    {
        $this->authorizeSettings($request);
        $data = $this->payload($request, $unitType);

        $code = trim($data['code']);
        if ($code !== $unitType->code && $this->isInUse($unitType)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The code of a unit type that is already in use cannot be changed. Rename the unit instead.',
            ], 422);
        }

        $unitType->update([
            'name' => trim($data['name']),
            'code' => $code,
            'allow_decimal' => (bool) ($data['allow_decimal'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Unit type updated.',
            'unit_type' => $unitType,
        ]);
    }

    public function destroy(Request $request, UnitType $unitType)
    {
        $this->authorizeSettings($request);

        if ($this->isInUse($unitType)) {
            return response()->json([
                'status' => 'error',
                'message' => 'This unit type is in use by products, inventory items or transfers. Deactivate it instead.',
            ], 422);
        }

        $unitType->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Unit type deleted.',
        ]);
    }

    private function isInUse(UnitType $unitType): bool
    {
        return $unitType->products()->exists()
            || $unitType->inventoryItems()->exists()
            || $unitType->stockTransferItems()->exists();
    }
}
