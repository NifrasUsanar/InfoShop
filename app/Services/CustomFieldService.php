<?php

namespace App\Services;

use App\Models\CustomField;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomFieldService
{
    public const ENTITIES = [
        'product' => 'Products',
        'customer' => 'Customers',
        'vendor' => 'Suppliers',
        'sale' => 'Sales',
        'purchase' => 'Purchases',
        'expense' => 'Expenses',
        'employee' => 'Employees',
    ];

    public const TYPES = [
        'text' => 'Text',
        'textarea' => 'Long text',
        'number' => 'Number',
        'date' => 'Date',
        'select' => 'Dropdown',
        'checkbox' => 'Checkbox',
        'email' => 'Email',
    ];

    /**
     * All configured fields, ordered for the builder page.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        try {
            if (! Schema::hasTable('custom_fields')) {
                return [];
            }

            return CustomField::query()->ordered()->get()
                ->map(fn (CustomField $field) => self::present($field))
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Active fields grouped by entity for Inertia shared props.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function groupedActive(): array
    {
        $grouped = array_fill_keys(array_keys(self::ENTITIES), []);

        foreach (self::all() as $field) {
            if ($field['is_active'] && isset($grouped[$field['entity']])) {
                $grouped[$field['entity']][] = $field;
            }
        }

        return $grouped;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function activeFor(string $entity): array
    {
        return array_values(array_filter(
            self::all(),
            fn (array $field) => $field['entity'] === $entity && $field['is_active']
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function activeForContactType(string $type): array
    {
        if (! in_array($type, ['customer', 'vendor'], true)) {
            return [];
        }

        return self::activeFor($type);
    }

    /**
     * Validation rules for request custom_fields payload.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(string $entity): array
    {
        $rules = ['custom_fields' => ['nullable', 'array']];

        foreach (self::activeFor($entity) as $field) {
            $key = $field['key'];
            $path = 'custom_fields.'.$key;
            $fieldRules = [];

            if ($field['is_required']) {
                $fieldRules[] = $field['type'] === 'checkbox' ? 'accepted' : 'required';
            } else {
                $fieldRules[] = 'nullable';
            }

            switch ($field['type']) {
                case 'textarea':
                    $fieldRules[] = 'string';
                    $fieldRules[] = 'max:5000';
                    break;
                case 'number':
                    $fieldRules[] = 'numeric';
                    break;
                case 'date':
                    $fieldRules[] = 'date';
                    break;
                case 'select':
                    $fieldRules[] = Rule::in($field['options'] ?: []);
                    break;
                case 'checkbox':
                    $fieldRules[] = 'boolean';
                    break;
                case 'email':
                    $fieldRules[] = 'email';
                    $fieldRules[] = 'max:255';
                    break;
                case 'text':
                default:
                    $fieldRules[] = 'string';
                    $fieldRules[] = 'max:255';
                    break;
            }

            $rules[$path] = $fieldRules;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function attributesFor(string $entity): array
    {
        $attributes = [];

        foreach (self::activeFor($entity) as $field) {
            $attributes['custom_fields.'.$field['key']] = $field['label'];
        }

        return $attributes;
    }

    /**
     * Validate the request's custom_fields when present.
     *
     * @return array<string, mixed>|null validated and sanitised values
     */
    public static function validateRequest(Request $request, string $entity): ?array
    {
        $input = null;

        if ($request->exists('custom_fields')) {
            $input = $request->input('custom_fields');
        } else {
            // Forms that build a plain JSON object from FormData keep the
            // bracket notation in the key (`custom_fields[key]`). Accept
            // those the same way PHP parses multipart form data.
            $flat = [];

            foreach ($request->all() as $key => $value) {
                if (is_string($key)
                    && str_starts_with($key, 'custom_fields[')
                    && str_ends_with($key, ']')) {
                    $field = substr($key, strlen('custom_fields['), -1);
                    $flat[$field] = $value;
                }
            }

            if ($flat !== []) {
                $input = $flat;
            }
        }

        if ($input === null) {
            // No custom field values were sent at all. When a required field
            // exists, that is still a validation failure; otherwise there is
            // nothing to merge and the stored meta_data is left untouched.
            $hasRequired = collect(self::activeFor($entity))
                ->contains(fn (array $field) => $field['is_required']);

            if (! $hasRequired) {
                return null;
            }

            $input = [];
        }

        if (! is_array($input)) {
            throw ValidationException::withMessages([
                'custom_fields' => 'Custom fields must be an object.',
            ]);
        }

        $rules = self::rulesFor($entity);
        $validated = Validator::make(
            ['custom_fields' => $input],
            $rules,
            [],
            self::attributesFor($entity)
        )->validate();

        return self::sanitizeValues($entity, $validated['custom_fields'] ?? []);
    }

    /**
     * Sanitise values from a custom_fields object against configured fields.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function sanitizeValues(string $entity, array $input): array
    {
        $values = [];

        foreach (self::activeFor($entity) as $field) {
            $key = $field['key'];

            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];

            switch ($field['type']) {
                case 'checkbox':
                    $values[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    break;
                case 'number':
                    $values[$key] = $value === '' || $value === null ? null : (float) $value;
                    break;
                case 'date':
                    $values[$key] = $value === '' || $value === null ? null : (string) $value;
                    break;
                case 'select':
                    $values[$key] = $value === null ? '' : (string) $value;
                    break;
                case 'textarea':
                    $values[$key] = $value === null ? '' : trim((string) $value);
                    break;
                case 'text':
                case 'email':
                default:
                    $values[$key] = $value === null ? '' : trim((string) $value);
                    break;
            }
        }

        return $values;
    }

    /**
     * Merge custom field values into an existing meta_data array without
     * dropping other meta keys (e.g. product fixed_commission).
     *
     * @param  array<string, mixed>|null  $existing
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function mergeMetaData(?array $existing, array $values): array
    {
        $existing = is_array($existing) ? $existing : [];
        $current = is_array($existing['custom_fields'] ?? null) ? $existing['custom_fields'] : [];
        $existing['custom_fields'] = array_merge($current, $values);

        return $existing;
    }

    /**
     * @return array<string, mixed>
     */
    public static function valuesFromMetaData($metaData): array
    {
        if (is_string($metaData)) {
            $metaData = json_decode($metaData, true);
        }

        if (! is_array($metaData)) {
            return [];
        }

        return is_array($metaData['custom_fields'] ?? null)
            ? $metaData['custom_fields']
            : [];
    }

    /**
     * Normalise synced meta_data's custom_fields values where possible.
     *
     * @return array<string, mixed>
     */
    public static function sanitizeMetaDataForSync(string $entity, $metaData): array
    {
        if (is_string($metaData)) {
            $decoded = json_decode($metaData, true);
            $metaData = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($metaData)) {
            return [];
        }

        if (array_key_exists('custom_fields', $metaData)) {
            $values = is_array($metaData['custom_fields']) ? $metaData['custom_fields'] : [];
            $metaData['custom_fields'] = self::sanitizeValues($entity, $values);
        }

        return $metaData;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(CustomField $field): array
    {
        return [
            'id' => $field->id,
            'entity' => $field->entity,
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type,
            'options' => is_array($field->options) ? array_values($field->options) : [],
            'placeholder' => $field->placeholder,
            'help_text' => $field->help_text,
            'default_value' => $field->default_value,
            'is_required' => (bool) $field->is_required,
            'is_active' => (bool) $field->is_active,
            'sort_order' => (int) $field->sort_order,
        ];
    }
}
