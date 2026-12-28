<?php

namespace App\Services\Pos;

use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The registry of the counters of a master.
 *
 * A counter is a register with a client id: the register gives it its invoice
 * number, the client id is what the counter proves itself with. The token is a
 * Sanctum personal access token that is bound to that client id, so a token of
 * one counter cannot stand in for another.
 *
 * Both ways into the registry end here - the launcher registering itself
 * through the API and the administrator adding a counter on the Counters page -
 * so a counter looks the same afterwards, whichever door it came in through.
 */
class TillRegistry
{
    /**
     * The counters of this master.
     *
     * A register without a client id is a store's own counter, not a counter.
     *
     * @return Collection<int, Register>
     */
    public function tills(): Collection
    {
        return Register::query()
            ->whereNotNull('sync_uuid')
            ->with('store')
            ->orderBy('register_no')
            ->get();
    }

    /**
     * Every register of the shop, the store's own read-only ones included.
     *
     * The Counters page lists the store's own register next to the counters so
     * the shop owner can see the master's code too. It has no client id and
     * cannot be edited or revoked from the counters list.
     *
     * @return Collection<int, Register>
     */
    public function registers(): Collection
    {
        return Register::query()
            ->with('store')
            ->orderBy('register_no')
            ->get();
    }

    /**
     * The counters of one store.
     *
     * A counter of another store cannot sell in this one, so the setup of a counter
     * only shows the counters of the store it is about to join.
     *
     * @return Collection<int, Register>
     */
    public function tillsOf(Store $store): Collection
    {
        return Register::query()
            ->where('store_id', $store->id)
            ->whereNotNull('sync_uuid')
            ->with('store')
            ->orderBy('register_no')
            ->get();
    }

    /**
     * The register of one counter.
     */
    public function till(int $id): ?Register
    {
        return Register::query()
            ->whereNotNull('sync_uuid')
            ->with('store')
            ->find($id);
    }

    /**
     * Add a counter, or give back the one it already had.
     *
     * A counter that registers again keeps its client id and its register, so a
     * reinstall or a new token does not renumber its invoices.
     */
    public function register(Store $store, string $name, ?string $clientId = null, ?string $code = null): Register
    {
        $clientId = is_string($clientId) ? trim($clientId) : null;

        if ($clientId !== null && $clientId !== '') {
            $existing = Register::where('sync_uuid', $clientId)->first();

            if ($existing) {
                $existing->update([
                    'label' => $name,
                    'store_id' => $store->id,
                    'status' => 'active',
                ]);

                return $existing->fresh(['store']);
            }
        }

        return Register::createForTill($store, $name, $clientId ?: null, $code);
    }

    /**
     * Hand out a token for a counter.
     *
     * A new token replaces the old one: a counter that was reinstalled must not
     * leave a working token behind. The token belongs to the administrator
     * who handed it out, so it shows up in their own list of tokens.
     *
     * @return string the token in the clear - this is the only time it is seen
     */
    public function issueToken(Register $register, User $owner): string
    {
        $this->revokeToken($register);

        $token = $owner->createToken('till-'.$register->sync_uuid);

        // The token is bound to this counter: with the id on the token, the
        // master knows which counter is talking to it.
        $token->accessToken->forceFill(['client_id' => $register->sync_uuid])->save();

        return $token->plainTextToken;
    }

    /**
     * Take the token of a counter away.
     *
     * The counter keeps selling - it goes on with what it has - but it cannot
     * reach the master any more.
     */
    public function revokeToken(Register $register): void
    {
        PersonalAccessToken::query()
            ->where('client_id', $register->sync_uuid)
            ->delete();
    }

    /**
     * Has this counter a token at all?
     */
    public function hasToken(Register $register): bool
    {
        return PersonalAccessToken::query()
            ->where('client_id', $register->sync_uuid)
            ->exists();
    }

    /**
     * A fresh client id for a counter that has none.
     */
    public function newClientId(): string
    {
        return (string) Str::uuid();
    }
}
