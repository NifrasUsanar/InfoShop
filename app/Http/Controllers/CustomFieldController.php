<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Services\CustomFieldService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CustomFieldController extends Controller
{
    public function index()
    {
        $fields = CustomField::query()->ordered()->get()
            ->map(fn (CustomField $field) => CustomFieldService::present($field))
            ->all();

        return Inertia::render('CustomField/Index', [
            'custom_fields' => $fields,
            'entities' => CustomFieldService::ENTITIES,
            'types' => CustomFieldService::TYPES,
            'pageLabel' => 'Custom Fields',
        ]);
    }

    public function store(Request $request)
    {
        $label = trim((string) $request->input('label', ''));
        $key = $this->normaliseKey($request->input('key')) ?: $this->generateUniqueKey(
            (string) $request->input('entity', ''),
            $label
        );

        $request->merge([
            'label' => $label,
            'key' => $key,
        ]);

        $validated = $request->validate([
            'entity' => 'required|in:'.implode(',', array_keys(CustomFieldService::ENTITIES)),
            'label' => 'required|string|max:100',
            'key' => [
                'required',
                'string',
                'max:60',
                'regex:/^[A-Za-z0-9_-]+$/',
                function ($attribute, $value, $fail) use ($request) {
                    if (CustomField::where('entity', $request->input('entity'))
                        ->where('key', $value)
                        ->exists()) {
                        $fail('This field key is already used for this section.');
                    }
                },
            ],
            'type' => 'required|in:'.implode(',', array_keys(CustomFieldService::TYPES)),
            'options' => $request->input('type') === 'select' ? 'required' : 'nullable',
            'placeholder' => 'nullable|string|max:150',
            'help_text' => 'nullable|string|max:255',
            'default_value' => 'nullable|string|max:255',
            'is_required' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);

        $options = $this->normaliseOptions($request->input('options'));

        if ($validated['type'] === 'select' && $options === []) {
            throw ValidationException::withMessages([
                'options' => 'Add at least one option for a dropdown field.',
            ]);
        }

        $defaultValue = $validated['default_value'] ?? null;

        if ($validated['type'] === 'select' && $defaultValue !== null && $defaultValue !== ''
            && ! in_array($defaultValue, $options, true)) {
            throw ValidationException::withMessages([
                'default_value' => 'The default value must be one of the dropdown options.',
            ]);
        }

        $field = CustomField::create([
            'entity' => $validated['entity'],
            'key' => $validated['key'],
            'label' => $validated['label'],
            'type' => $validated['type'],
            'options' => $options === [] ? null : $options,
            'placeholder' => $validated['placeholder'] ?? null,
            'help_text' => $validated['help_text'] ?? null,
            'default_value' => $defaultValue === '' ? null : $defaultValue,
            'is_required' => (bool) ($validated['is_required'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return response()->json([
            'message' => 'Custom field created successfully.',
            'custom_field' => CustomFieldService::present($field),
        ], 201);
    }

    public function update(Request $request, CustomField $customField)
    {
        $label = trim((string) $request->input('label', ''));

        $request->merge([
            'label' => $label,
            // The entity and key stay fixed after creation: stored values are
            // addressed by them inside meta_data.
            'entity' => $customField->entity,
            'key' => $customField->key,
        ]);

        $validated = $request->validate([
            'label' => 'required|string|max:100',
            'type' => 'required|in:'.implode(',', array_keys(CustomFieldService::TYPES)),
            'options' => $request->input('type') === 'select' ? 'required' : 'nullable',
            'placeholder' => 'nullable|string|max:150',
            'help_text' => 'nullable|string|max:255',
            'default_value' => 'nullable|string|max:255',
            'is_required' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);

        $options = $this->normaliseOptions($request->input('options'));

        if ($validated['type'] === 'select' && $options === []) {
            throw ValidationException::withMessages([
                'options' => 'Add at least one option for a dropdown field.',
            ]);
        }

        $defaultValue = $validated['default_value'] ?? null;

        if ($validated['type'] === 'select' && $defaultValue !== null && $defaultValue !== ''
            && ! in_array($defaultValue, $options, true)) {
            throw ValidationException::withMessages([
                'default_value' => 'The default value must be one of the dropdown options.',
            ]);
        }

        $customField->update([
            'label' => $validated['label'],
            'type' => $validated['type'],
            'options' => $options === [] ? null : $options,
            'placeholder' => $validated['placeholder'] ?? null,
            'help_text' => $validated['help_text'] ?? null,
            'default_value' => $defaultValue === '' ? null : $defaultValue,
            'is_required' => (bool) ($validated['is_required'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return response()->json([
            'message' => 'Custom field updated successfully.',
            'custom_field' => CustomFieldService::present($customField->fresh()),
        ]);
    }

    public function destroy(CustomField $customField)
    {
        $customField->delete();

        return response()->json([
            'message' => 'Custom field deleted successfully.',
        ]);
    }

    private function normaliseKey($key): string
    {
        $key = trim((string) $key);

        if ($key === '') {
            return '';
        }

        return strtolower(Str::slug($key, '_'));
    }

    private function generateUniqueKey(string $entity, string $label): string
    {
        $base = Str::slug($label, '_') ?: 'field';
        $base = substr($base, 0, 50);
        $candidate = $base;
        $suffix = 2;

        while (CustomField::where('entity', $entity)
            ->where('key', $candidate)
            ->exists()) {
            $candidate = $base.'_'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Dropdown options can arrive as an array or as one option per line.
     *
     * @return array<int, string>
     */
    private function normaliseOptions($options): array
    {
        if (is_string($options)) {
            $options = preg_split('/\r\n|\r|\n/', $options);
        }

        if (! is_array($options)) {
            return [];
        }

        $cleaned = [];

        foreach ($options as $option) {
            if (is_array($option)) {
                $option = $option['value'] ?? $option['label'] ?? '';
            }

            $option = trim((string) $option);

            if ($option !== '' && ! in_array($option, $cleaned, true)) {
                $cleaned[] = $option;
            }
        }

        return $cleaned;
    }
}
