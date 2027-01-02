<?php

namespace App\Services;

use App\Models\PaymentMethod;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves payment methods from configuration keys, labels and legacy values.
 *
 * New transactions store the canonical key. Existing rows may still carry the
 * old labels ("Cash", "Account Balance", ...), so both resolve to the same
 * configured method.
 */
class PaymentMethodService
{
    public const BEHAVIORS = [
        'cash' => 'Cash drawer',
        'standard' => 'Standard payment',
        'credit' => 'Customer credit',
        'account' => 'Account balance',
    ];

    /**
     * Legacy labels that older installations stored in payment_method.
     *
     * @var array<string, string>
     */
    public const LEGACY_ALIASES = [
        'cash' => 'cash',
        'card' => 'card',
        'cheque' => 'cheque',
        'check' => 'cheque',
        'credit' => 'credit',
        'account' => 'account',
        'account balance' => 'account',
        'bank' => 'bank',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function defaults(): array
    {
        $now = now()->toDateTimeString();

        return [
            self::normalizeRow([
                'key' => 'Cash', 'name' => 'Cash', 'behavior' => 'cash',
                'requires_reference' => false, 'reference_label' => null,
                'icon' => 'cash', 'color' => '#2e7d32', 'is_active' => true,
                'show_in_pos' => true, 'sort_order' => 1, 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]),
            self::normalizeRow([
                'key' => 'Card', 'name' => 'Card', 'behavior' => 'standard',
                'requires_reference' => false, 'reference_label' => 'Card Ref',
                'icon' => 'card', 'color' => '#1565c0', 'is_active' => true,
                'show_in_pos' => true, 'sort_order' => 2, 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]),
            self::normalizeRow([
                'key' => 'Cheque', 'name' => 'Cheque', 'behavior' => 'standard',
                'requires_reference' => false, 'reference_label' => 'Cheque No.',
                'icon' => 'cheque', 'color' => '#455a64', 'is_active' => true,
                'show_in_pos' => true, 'sort_order' => 3, 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]),
            self::normalizeRow([
                'key' => 'Bank', 'name' => 'Bank', 'behavior' => 'standard',
                'requires_reference' => false, 'reference_label' => 'Bank Ref',
                'icon' => 'bank', 'color' => '#455a64', 'is_active' => true,
                'show_in_pos' => false, 'sort_order' => 4, 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]),
            self::normalizeRow([
                'key' => 'Credit', 'name' => 'Credit', 'behavior' => 'credit',
                'requires_reference' => false, 'reference_label' => null,
                'icon' => 'credit', 'color' => '#c62828', 'is_active' => true,
                'show_in_pos' => true, 'sort_order' => 5, 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]),
            self::normalizeRow([
                'key' => 'Account', 'name' => 'Account', 'behavior' => 'account',
                'requires_reference' => false, 'reference_label' => null,
                'icon' => 'account', 'color' => '#6a1b9a', 'is_active' => true,
                'show_in_pos' => false, 'sort_order' => 6, 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]),
        ];
    }

    /**
     * All configured methods (including inactive) in display order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        try {
            if (! Schema::hasTable('payment_methods')) {
                return self::defaults();
            }

            $rows = PaymentMethod::query()->ordered()->get();

            if ($rows->isEmpty()) {
                return self::defaults();
            }

            return $rows->map(fn (PaymentMethod $method) => self::normalizeRow($method->getAttributes()))->all();
        } catch (\Throwable $e) {
            return self::defaults();
        }
    }

    /**
     * Active methods in display order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::all(), fn (array $method) => $method['is_active']));
    }

    /**
     * Active methods usable in the POS screen.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forPos(bool $hasCustomer = true): array
    {
        return array_values(array_filter(self::active(), function (array $method) use ($hasCustomer) {
            if (! $method['show_in_pos']) {
                return false;
            }

            if (! $hasCustomer && in_array($method['behavior'], ['credit', 'account'], true)) {
                return false;
            }

            return true;
        }));
    }

    /**
     * Active methods usable when recording a customer/vendor payment.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forPayments(): array
    {
        return array_values(array_filter(self::active(), fn (array $method) => $method['behavior'] !== 'credit'));
    }

    /**
     * Payload shared with Inertia pages/dialogs.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function sharedPayload(): array
    {
        return self::payload(self::active());
    }

    /**
     * @param  array<int, array<string, mixed>>  $methods
     * @return array<int, array<string, mixed>>
     */
    public static function payload(array $methods): array
    {
        return array_map(fn (array $method) => [
            'key' => $method['key'],
            'name' => $method['name'],
            'behavior' => $method['behavior'],
            'requires_reference' => $method['requires_reference'],
            'reference_label' => $method['reference_label'],
            'icon' => $method['icon'],
            'color' => $method['color'],
            'is_active' => $method['is_active'],
            'show_in_pos' => $method['show_in_pos'],
            'sort_order' => $method['sort_order'],
        ], $methods);
    }

    /**
     * Find a configured method by key, label or legacy alias.
     *
     * @return array<string, mixed>|null
     */
    public static function find($value): ?array
    {
        if ($value === null) {
            return null;
        }

        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        $needle = strtolower($raw);
        $methods = self::all();

        foreach ($methods as $method) {
            if (strtolower($method['key']) === $needle) {
                return $method;
            }
        }

        foreach ($methods as $method) {
            if (strtolower($method['name']) === $needle) {
                return $method;
            }
        }

        $aliasKey = self::LEGACY_ALIASES[$needle] ?? null;

        if ($aliasKey !== null) {
            foreach ($methods as $method) {
                if (strtolower($method['key']) === $aliasKey) {
                    return $method;
                }
            }
        }

        return null;
    }

    /**
     * Resolve any stored value to a method array, with a safe fallback for
     * historical values that are not in the configured list.
     *
     * @return array<string, mixed>
     */
    public static function resolve($value): array
    {
        $found = self::find($value);

        if ($found !== null) {
            return $found;
        }

        $raw = trim((string) $value);
        $fallbackKey = $raw !== '' ? $raw : 'unknown';
        $needle = strtolower($raw);
        $behavior = self::LEGACY_ALIASES[$needle] ?? 'standard';

        if (! array_key_exists($behavior, self::BEHAVIORS)) {
            $behavior = 'standard';
        }

        return self::normalizeRow([
            'key' => $fallbackKey,
            'name' => $raw !== '' ? $raw : 'Unknown',
            'behavior' => $behavior,
            'requires_reference' => false,
            'reference_label' => null,
            'icon' => null,
            'color' => null,
            'is_active' => false,
            'show_in_pos' => false,
            'sort_order' => 999,
            'is_system' => false,
        ]);
    }

    public static function keyFor($value): string
    {
        return self::resolve($value)['key'];
    }

    public static function labelFor($value): string
    {
        return self::resolve($value)['name'];
    }

    /**
     * Stored values that resolve to the same method (key, current name and
     * legacy aliases). Used for filtering historical transaction rows.
     *
     * @return array<int, string>
     */
    public static function storedValues($value): array
    {
        $method = self::resolve($value);
        $values = [$method['key'], $method['name']];

        foreach (self::all() as $configured) {
            if (strtolower($configured['key']) === strtolower($method['key'])) {
                $values[] = $configured['key'];
                $values[] = $configured['name'];
            }
        }

        foreach (self::LEGACY_ALIASES as $alias => $aliasKey) {
            if (strtolower($aliasKey) === strtolower($method['key']) || strtolower($alias) === strtolower($method['key'])) {
                $values[] = $alias;
                $values[] = ucfirst($alias);
            }
        }

        if (strtolower($method['key']) === 'account') {
            $values[] = 'Account Balance';
        }

        if (strtolower($method['key']) === 'cheque') {
            $values[] = 'Check';
        }

        return array_values(array_unique(array_filter($values, fn ($item) => $item !== '')));
    }

    public static function behaviorOf($value): string
    {
        return self::resolve($value)['behavior'];
    }

    public static function isCash($value): bool
    {
        return self::behaviorOf($value) === 'cash';
    }

    public static function isCredit($value): bool
    {
        return self::behaviorOf($value) === 'credit';
    }

    public static function isAccount($value): bool
    {
        return self::behaviorOf($value) === 'account';
    }

    public static function isBalanceMethod($value): bool
    {
        return in_array(self::behaviorOf($value), ['credit', 'account'], true);
    }

    public static function requiresReference($value): bool
    {
        return (bool) self::resolve($value)['requires_reference'];
    }

    /**
     * All stored values that represent the given behavior. Used in report
     * queries so old labels and new keys are both included.
     *
     * @return array<int, string>
     */
    public static function keysForBehavior(string $behavior): array
    {
        $keys = [];

        foreach (self::all() as $method) {
            if ($method['behavior'] === $behavior) {
                $keys[] = $method['key'];
                $keys[] = $method['name'];
            }
        }

        foreach (self::LEGACY_ALIASES as $alias => $aliasKey) {
            if ($aliasKey === $behavior || self::behaviorOf($aliasKey) === $behavior) {
                $keys[] = $alias;
                $keys[] = $aliasKey;
            }
        }

        // Legacy display labels had capitalisation.
        $keys[] = ucfirst($behavior);
        if ($behavior === 'account') {
            $keys[] = 'Account Balance';
        }

        return array_values(array_unique(array_filter($keys, fn ($key) => $key !== '')));
    }

    /**
     * Methods that move customer/vendor balances rather than settle a sale.
     *
     * @return array<int, string>
     */
    public static function balanceMethodKeys(): array
    {
        return array_values(array_unique(array_merge(
            self::keysForBehavior('credit'),
            self::keysForBehavior('account')
        )));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function normalizeRow(array $row): array
    {
        $behavior = (string) ($row['behavior'] ?? 'standard');
        if (! array_key_exists($behavior, self::BEHAVIORS)) {
            $behavior = 'standard';
        }

        return [
            'id' => $row['id'] ?? null,
            'key' => (string) ($row['key'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'behavior' => $behavior,
            'requires_reference' => (bool) ($row['requires_reference'] ?? false),
            'reference_label' => $row['reference_label'] ?? null,
            'icon' => $row['icon'] ?? null,
            'color' => $row['color'] ?? null,
            'is_active' => (bool) ($row['is_active'] ?? true),
            'show_in_pos' => (bool) ($row['show_in_pos'] ?? true),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'is_system' => (bool) ($row['is_system'] ?? false),
        ];
    }
}
