<?php

namespace App\Helpers;

use App\Models\Register;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The single source of truth for how this installation behaves.
 *
 * The mode is read from the configuration the launcher writes into the
 * environment: a "master" owns its data and acts as the sync hub for the
 * counters registered against it, a "client" mirrors a master and keeps selling
 * when the master is unreachable.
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
     * The url of the master this counter mirrors, without a trailing slash.
     */
    public static function masterUrl(): ?string
    {
        $url = config('pos.master_url', env('POS_MASTER_URL'));

        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        return rtrim(trim($url), '/');
    }

    /**
     * The token that proves this counter to its master.
     */
    public static function token(): ?string
    {
        $token = config('pos.client_token', env('POS_API_TOKEN'));

        if (! is_string($token) || trim($token) === '') {
            return null;
        }

        return trim($token);
    }

    /**
     * The id this counter is known by at its master.
     */
    public static function clientId(): ?string
    {
        $clientId = config('pos.client_id', env('POS_CLIENT_ID'));

        if (! is_string($clientId) || trim($clientId) === '') {
            return null;
        }

        return trim($clientId);
    }

    /**
     * The store this counter belongs to, when it is known.
     */
    public static function storeId(): ?int
    {
        $storeId = config('pos.store_id', env('POS_STORE_ID'));

        if ($storeId === null || $storeId === '') {
            return null;
        }

        return (int) $storeId;
    }

    /**
     * The register number this counter invoices under, if one was assigned.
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
     * How often the counter pulls from its master, in minutes.
     */
    public static function syncIntervalMinutes(): int
    {
        $minutes = (int) config('pos.sync_interval_minutes', env('POS_SYNC_INTERVAL_MINUTES', 5));

        return $minutes > 0 ? $minutes : 5;
    }

    /**
     * The timezone of the shop.
     *
     * Every machine of the shop runs in the same zone: the launcher writes
     * the value of `TIMEZONE` in `data/pos.conf` into the application's
     * `.env`. A sale therefore falls on the same day on the counter that made
     * it and on the master that books it.
     */
    public static function timezone(): string
    {
        $timezone = config('app.timezone', 'UTC');

        return is_string($timezone) && trim($timezone) !== '' ? trim($timezone) : 'UTC';
    }

    /**
     * The options every request to the master is made with.
     *
     * POS_VERIFY_TLS off means the master runs on a certificate PHP cannot
     * prove (a self-signed certificate on the shop's own server). The
     * connection is still encrypted; only the proof of who answers is given
     * up. By default the certificate is verified.
     *
     * @return array<string, mixed>
     */
    public static function httpOptions(): array
    {
        return ['verify' => (bool) config('pos.verify_tls', true)];
    }

    /**
     * The first id a counter uses for the rows it creates itself.
     *
     * The ids of the master are mirrored as they are, so a row of the counter
     * has to live outside their range: this is where the counter's own rows
     * start.
     */
    public static function localIdBase(): int
    {
        return 1000000000;
    }

    /**
     * The next id of the range a counter uses for its own rows.
     *
     * The range starts high enough that the ids of the master (which the
     * counter mirrors) can never clash with it, and it only ever grows: a counter
     * never counts back, so an id it has handed out is gone for good.
     */
    public static function nextLocalId(string $table = 'contacts'): int
    {
        $highest = (int) \Illuminate\Support\Facades\DB::table($table)->max('id');

        return max($highest + 1, self::localIdBase());
    }

    /**
     * Is this client able to talk to its master?
     *
     * A client without a master url or without a token still sells - it just
     * cannot sync, so the launcher and the sync page have to say so.
     */
    public static function isConfigured(): bool
    {
        if (self::isMaster()) {
            return true;
        }

        return self::masterUrl() !== null && self::token() !== null;
    }

    /**
     * The tables a client mirrors from its master.
     *
     * @return array<int, string>
     */
    public static function replicableTables(): array
    {
        return (array) config('pos.replicable_tables', []);
    }

    /**
     * The tables that are never replicated.
     *
     * @return array<int, string>
     */
    public static function excludedTables(): array
    {
        return (array) config('pos.excluded_tables', []);
    }

    /**
     * The sections only a master has.
     *
     * A client mirrors the data of these sections from its master, so it
     * does not show them in its navigation. The keys are the permission names
     * the sidebar uses, so one list drives it.
     *
     * @return array<int, string>
     */
    public static function masterOnlySections(): array
    {
        return (array) config('pos.master_only_sections', []);
    }

    /**
     * The register of the counter that is calling right now.
     *
     * A counter proves itself with a personal access token whose name carries
     * its sync id ("counter-<uuid>"), and that uuid belongs to exactly one
     * register. The master therefore knows which counter a pushed sale has
     * to use - without trusting anything the payload says.
     */
    public static function registerForCurrentToken(): ?Register
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        if (! $user) {
            return null;
        }

        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return null;
        }

        $name = (string) $token->name;

        if (! str_starts_with($name, 'till-')) {
            return null;
        }

        return Register::query()->where('sync_uuid', substr($name, 5))->first();
    }

    /**
     * Resolve the register a sale should be invoiced under.
     *
     * 1. the register of the counter that is calling (a pushed sale);
     * 2. the counter the cashier picked for this session (a master only - a
     *    counter is bound to its own counter, or its invoices would land in
     *    somebody else's series);
     * 3. the register assigned to this counter (POS_REGISTER_NO), when it exists
     *    and belongs to the store the sale is made in;
     * 4. otherwise the store's own register.
     *
     * Returns null when the store has no register yet - the caller then leaves
     * the invoice number empty rather than inventing one.
     */
    public static function resolveRegister(?int $storeId, ?Register $calling = null): ?Register
    {
        if ($calling) {
            return $calling;
        }

        $picked = self::pickedRegisterNo();

        if ($picked !== null) {
            $register = Register::query()
                ->where('register_no', $picked)
                ->where('status', 'active')
                ->first();

            if ($register && ($register->store_id === null || (int) $register->store_id === (int) $storeId)) {
                return $register;
            }
        }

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

    /**
     * The counter the cashier picked for this session, if any.
     *
     * Only a master may pick: a counter's counter is the one the master knows
     * it by, and moving it would put the invoices in the wrong series.
     */
    public static function pickedRegisterNo(): ?int
    {
        if (self::isClient()) {
            return null;
        }

        $picked = session('pos.register_no');

        return ($picked === null || $picked === '') ? null : (int) $picked;
    }
}
