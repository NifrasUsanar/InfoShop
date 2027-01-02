<?php

namespace App\Support;

/**
 * The permissions and roles a working installation starts with.
 *
 * Kept in one place so the web installer and the demo seeder cannot drift
 * apart when a new section is added to the application.
 */
final class CorePermissions
{
    public const PERMISSIONS = [
        'pos',
        'products',
        'inventory',
        'transfers',
        'sales',
        'customers',
        'vendors',
        'charges',
        'collections',
        'expenses',
        'quotations',
        'reloads',
        'cheques',
        'sold-items',
        'purchases',
        'payments',
        'payment_methods',
        'custom_fields',
        'stores',
        'employees',
        'payroll',
        'media',
        'settings',
        'activity-log',
    ];

    public static function permissions(): array
    {
        return self::PERMISSIONS;
    }

    public static function adminPermissions(): array
    {
        return self::PERMISSIONS;
    }

    public static function userPermissions(): array
    {
        return ['products', 'pos'];
    }
}
