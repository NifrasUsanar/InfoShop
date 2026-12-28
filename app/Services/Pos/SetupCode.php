<?php

namespace App\Services\Pos;

use App\Models\Register;
use App\Models\Setting;

/**
 * The setup code a master hands to one of its counters.
 *
 * One line that carries everything a counter needs to join this master:
 *
 *   infoshop://setup?m=<master_url>&c=<client_id>&t=<token>&r=<register_no>&s=<store_id>&n=<label>
 *
 * It carries no administrator password of the master - only the counter's own
 * token, which is bound to its client id. The launcher reads it by hand, so
 * the keys are fixed.
 */
class SetupCode
{
    public const PREFIX = 'infoshop://setup';

    /**
     * Builds the setup code of a counter.
     *
     * The address defaults to the shop's public address: the setting on the
     * Counters page when it is set, otherwise the local address the launcher
     * wrote into the environment (`POS_SHOP_URL`).
     */
    public static function for(Register $register, string $token, ?string $shopUrl = null): string
    {
        $masterUrl = rtrim(trim($shopUrl ?? self::publicAddress()), '/');

        $query = http_build_query([
            'm' => $masterUrl,
            'c' => (string) $register->sync_uuid,
            't' => $token,
            'r' => (int) $register->register_no,
            's' => $register->store_id === null ? null : (int) $register->store_id,
            'n' => (string) $register->label,
        ], '', '&', PHP_QUERY_RFC3986);

        return self::PREFIX.'?'.$query;
    }

    /**
     * The address the setup codes carry.
     *
     * The public address saved on the Counters page wins; without it the
     * launcher's local address is used, and in development the application URL.
     */
    public static function publicAddress(): string
    {
        $url = Setting::getShopUrl();

        if ($url === null) {
            $url = trim((string) config('pos.shop_url'));
        }

        if ($url === '') {
            $url = (string) config('app.url');
        }

        return rtrim(trim($url), '/');
    }

    /**
     * The parts of a setup code, for tests and diagnostics.
     *
     * @return array<string, string>
     */
    public static function parse(string $code): array
    {
        $query = parse_url($code, PHP_URL_QUERY);

        if (! is_string($query)) {
            return [];
        }

        parse_str($query, $parts);

        return array_map('strval', $parts);
    }
}
