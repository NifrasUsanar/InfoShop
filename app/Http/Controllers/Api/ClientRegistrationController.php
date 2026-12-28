<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\Pos\TillRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * ClientRegistrationController - a counter registers itself with its master.
 *
 * The launcher of a client installation calls this once: it sends the
 * counter's name and the credentials of somebody who may add counters to
 * this shop, and gets back everything the counter needs to talk to the
 * master:
 *
 *   * `client_id`    - the counter's uuid, the same on both sides
 *   * `register_no`  - the invoice series the counter invoices under
 *   * `store_id`     - the store the counter belongs to
 *   * `token`        - a Sanctum token that authenticates the sync calls
 *
 * A counter that registers again keeps its client id and its register, so a
 * reinstall or a new token does not renumber its invoices.
 */
class ClientRegistrationController extends Controller
{
    public function __construct(private readonly TillRegistry $registry)
    {
    }

    /**
     * Register a counter with this master.
     *
     * POST /api/clients/register
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'store_id' => ['sometimes', 'nullable', 'integer'],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $user = $this->authenticate($request);

        $store = $this->resolveStore($request, $user);

        if ($store === null) {
            return response()->json([
                'success' => false,
                'message' => 'The store of this counter is not known.',
            ], 422);
        }

        $register = $this->registry->register($store, $request->input('name'), $request->input('client_id'));

        // A new token replaces the old one: a reinstalled counter must not leave a
        // working token behind.
        $token = $this->registry->issueToken($register, $user);

        return response()->json([
            'success' => true,
            'client_id' => $register->sync_uuid,
            'register_no' => (int) $register->register_no,
            'store_id' => (int) $store->id,
            'store_name' => $store->name,
            'token' => $token,
        ]);
    }

    /**
     * The counters of the shop, so a counter can be chosen instead of allocated.
     *
     * The launcher asks this before it registers: the shop owner then picks
     * the counter the counter is - an existing one, which keeps its invoice
     * numbers, or a new one.
     *
     * POST /api/clients/tills
     */
    public function tills(Request $request)
    {
        $user = $this->authenticate($request);

        $store = $this->resolveStore($request, $user);

        if ($store === null) {
            return response()->json([
                'success' => false,
                'message' => 'The store of this counter is not known.',
            ], 422);
        }

        $tills = $this->registry->tillsOf($store)->map(function ($register) {
            return [
                'client_id' => $register->sync_uuid,
                'label' => $register->label,
                'register_no' => (int) $register->register_no,
                'status' => $register->status,
                'has_token' => $this->registry->hasToken($register),
                'last_seen_at' => optional($register->last_seen_at)->toIso8601String(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'store_id' => (int) $store->id,
            'store_name' => $store->name,
            'tills' => $tills,
        ]);
    }

    /**
     * The account the caller proves itself with.
     *
     * Both ways in - listing the counters and registering one - ask the same
     * thing of the account, so they check it in the same place.
     *
     * @throws HttpResponseException when the account may not come in
     */
    private function authenticate(Request $request): User
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422));
        }

        $user = User::where('email', $request->input('email'))
            ->orWhere('user_name', $request->input('email'))
            ->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'The provided credentials are incorrect.',
            ], 401));
        }

        if (! $user->is_active) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Your account is inactive. Please contact support.',
            ], 403));
        }

        if (! $this->mayRegisterTills($user)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'This account may not add counters.',
            ], 403));
        }

        return $user;
    }

    /**
     * May this user add a counter to the shop?
     *
     * The shop's administrators may; a cashier may not.
     */
    private function mayRegisterTills(User $user): bool
    {
        if ($user->hasRole(['super-admin', 'admin'])) {
            return true;
        }

        return $user->can('stores');
    }

    /**
     * The store the counter sells in.
     *
     * A counter may ask for a store; a shop administrator may only use their own
     * store, while a super administrator may pick any of them.
     */
    private function resolveStore(Request $request, User $user): ?Store
    {
        $requested = $request->input('store_id');

        if ($requested) {
            $store = Store::find($requested);

            if (! $store) {
                return null;
            }

            $ownStore = (int) $user->store_id === (int) $store->id;

            if (! $ownStore && ! $user->hasRole('super-admin')) {
                return null;
            }

            return $store;
        }

        if ($user->store_id) {
            return Store::find($user->store_id) ?: Store::orderBy('id')->first();
        }

        return Store::orderBy('id')->first();
    }
}
