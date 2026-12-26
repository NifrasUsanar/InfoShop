<?php

namespace App\Helpers;

use App\Models\Register;

/**
 * The single source of truth for how this installation behaves.
 *
 * Phase 0 needs the register resolution (the till's invoice counter); the mode
 * and the master connection arrive with Phase 1.
 */
class Pos
{
    /**
     * "master" or "client".
     */
    public static function mode(): string
    {
        $mode = config('pos.mode', env('POS_MODE', 'master'));

        return in_array($mode, ['master', 'client'], true) ? $mode : 'master';
    }

    public static function isMaster(): bool
    {
        return self::mode() === 'master';
    }

    public static function isClient(): bool
    {
        return self::mode() === 'client';
    }

    /**
     * The register number this till invoices under, if one was assigned.
     */
    public static function registerNo(): ?int
    {
        $registerNo = config('pos.register_no', env('POS_REGISTER_NO'));

        if ($registerNo === null || $registerNo === '') {
            return null;
        }

        return (int) $registerNo;
    }

    /**
     * Resolve the register a sale should be invoiced under.
     *
     * 1. the register assigned to this till (POS_REGISTER_NO), when it exists
     *    and belongs to the store the sale is made in;
     * 2. otherwise the store's own register.
     *
     * Returns null when the store has no register yet - the caller then leaves
     * the invoice number empty rather than inventing one.
     */
    public static function resolveRegister(?int $storeId): ?Register
    {
        $assigned = self::registerNo();

        if ($assigned !== null) {
            $register = Register::query()->where('register_no', $assigned)->first();

            if ($register && ($register->store_id === null || (int) $register->store_id === (int) $storeId)) {
                return $register;
            }
        }

        if ($storeId === null) {
            return null;
        }

        return Register::defaultFor((int) $storeId);
    }
}
