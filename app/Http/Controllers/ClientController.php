<?php

namespace App\Http\Controllers;

use App\Models\Register;
use App\Models\Setting;
use App\Models\Store;
use App\Services\Pos\SetupCode;
use App\Services\Pos\TillRegistry;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The master's page of its counters.
 *
 * A counter is a register with a client id and a token. The administrator
 * adds the counter here, takes the token away to hand it to the counter
 * (it is shown once), and can take it away again when a counter is lost or
 * replaced.
 *
 * The page is for masters only: a counter has no counters.
 */
class ClientController extends Controller
{
    public function __construct(private readonly TillRegistry $registry)
    {
    }

    /**
     * The list of the counters.
     */
    public function index()
    {
        $thisTimezone = \App\Helpers\Pos::timezone();

        $tills = $this->registry->registers()->map(function ($register) use ($thisTimezone) {
            // The clock the counter reported when it last pushed. The master
            // cannot see it otherwise, and a counter whose clock is off writes
            // its sales onto the wrong day.
            $health = (array) \Illuminate\Support\Facades\Cache::get('pos.till_health.'.$register->sync_uuid, []);
            $editable = $register->sync_uuid !== null;
            $hasToken = $editable && $this->registry->hasToken($register);
            $lastSeen = $register->last_seen_at;

            $syncState = 'store';

            if ($editable) {
                $syncState = $register->status === 'revoked'
                    ? 'revoked'
                    : (! $hasToken
                        ? 'no_token'
                        : ($lastSeen
                            ? ($lastSeen->gte(now()->subMinutes(15)) ? 'synced' : 'stale')
                            : 'never'));
            }

            return [
                'id' => $register->id,
                'label' => $register->label,
                'client_id' => $register->sync_uuid,
                // The store's own register has no client id: it belongs to
                // the shop itself and is shown read-only in the list.
                'editable' => $editable,
                'register_no' => (int) $register->register_no,
                'code' => $register->invoiceCode(),
                'store_id' => $register->store_id,
                'store_name' => $register->store?->name,
                'status' => $register->status,
                'sync_state' => $syncState,
                'has_token' => $hasToken,
                'last_seen_at' => optional($register->last_seen_at)->toIso8601String(),
                'last_pull_at' => optional($register->last_pull_at)->toIso8601String(),
                'last_push_at' => optional($register->last_push_at)->toIso8601String(),
                'timezone' => $health['timezone'] ?? null,
                'clock_skew_seconds' => $health['clock_skew_seconds'] ?? null,
                'clock_checked_at' => $health['checked_at'] ?? null,
                // Does the counter agree with this master about the clock?
                'timezone_matches' => isset($health['timezone']) && $health['timezone'] === $thisTimezone,
            ];
        })->values();

        return Inertia::render('Clients/Index', [
            'tills' => $tills,
            'stores' => Store::select('id', 'name')->orderBy('name')->get(),
            'master_timezone' => $thisTimezone,
            'shop_url' => SetupCode::publicAddress(),
            'shop_url_saved' => Setting::getShopUrl() !== null,
            'pageLabel' => 'Counters',
        ]);
    }

    /**
     * Save the public address the setup codes carry.
     *
     * Empty clears the override, so the launcher's local address is used.
     */
    public function saveShopUrl(Request $request)
    {
        $request->validate([
            'shop_url' => ['nullable', 'string', 'max:255'],
        ]);

        $url = trim((string) $request->input('shop_url', ''));

        if ($url !== '') {
            $validator = validator(
                ['shop_url' => $url],
                ['shop_url' => ['required', 'url:http,https', 'max:255']]
            );

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'The address must be a full http:// or https:// address.',
                    'errors' => $validator->errors(),
                ], 422);
            }
        }

        Setting::setShopUrl($url !== '' ? $url : null);

        return response()->json([
            'status' => 'success',
            'message' => $url !== ''
                ? 'The setup codes will carry this address.'
                : 'The local address of the master is used.',
            'shop_url' => SetupCode::publicAddress(),
        ]);
    }

    /**
     * Add a counter and hand out its token.
     *
     * The token is in the answer and nowhere else: it cannot be read again.
     */
    public function store(Request $request)
    {
        $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'store_id' => ['required', 'integer', 'exists:stores,id'],
        ]);

        $store = Store::findOrFail($request->integer('store_id'));
        $code = $this->validatedCode($request);

        $register = $this->registry->register($store, $request->string('label')->trim()->toString(), null, $code);

        $token = $this->registry->issueToken($register, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'The counter was added. Copy the token into the counter - it is shown once.',
            'till' => [
                'id' => $register->id,
                'label' => $register->label,
                'client_id' => $register->sync_uuid,
                'register_no' => (int) $register->register_no,
                'code' => $register->invoiceCode(),
                'store_id' => $register->store_id,
                'store_name' => $store->name,
                'status' => $register->status,
                'sync_state' => 'never',
                'has_token' => true,
                'last_seen_at' => null,
                'last_pull_at' => null,
                'last_push_at' => null,
                'timezone' => null,
                'clock_skew_seconds' => null,
                'clock_checked_at' => null,
                'timezone_matches' => null,
            ],
            'token' => $token,
            'setup_code' => SetupCode::for($register, $token),
        ]);
    }

    /**
     * Give the counter a new token. The old one stops working at once.
     */
    public function rotate(Request $request, int $id)
    {
        $register = $this->registry->till($id);

        if (! $register) {
            return response()->json(['status' => 'error', 'message' => 'This counter is not known.'], 404);
        }

        $token = $this->registry->issueToken($register, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'A new token was issued. The old one stopped working.',
            'token' => $token,
            'setup_code' => SetupCode::for($register, $token),
        ]);
    }

    /**
     * Take the token away and close the counter.
     *
     * The counter goes on selling with what it has, but it cannot reach the
     * master any more - that is the point of taking a lost counter off the
     * books.
     */
    public function revoke(Request $request, int $id)
    {
        $register = $this->registry->till($id);

        if (! $register) {
            return response()->json(['status' => 'error', 'message' => 'This counter is not known.'], 404);
        }

        $this->registry->revokeToken($register);
        $register->update(['status' => 'revoked']);

        return response()->json([
            'status' => 'success',
            'message' => 'The counter was taken off the books. Its token no longer works.',
        ]);
    }

    /**
     * Put the counter back on the books.
     */
    public function restore(Request $request, int $id)
    {
        $register = $this->registry->till($id);

        if (! $register) {
            return response()->json(['status' => 'error', 'message' => 'This counter is not known.'], 404);
        }

        $register->update(['status' => 'active']);

        return response()->json([
            'status' => 'success',
            'message' => 'The counter is on the books again.',
        ]);
    }

    /**
     * Rename the counter.
     */
    public function rename(Request $request, int $id)
    {
        $request->validate([
            'label' => ['required', 'string', 'max:120'],
        ]);

        $register = $this->registry->till($id);

        if (! $register) {
            return response()->json(['status' => 'error', 'message' => 'This counter is not known.'], 404);
        }

        $updates = ['label' => $request->string('label')->trim()->toString()];

        if ($request->has('code')) {
            $code = $this->validatedCode($request, $register->id);
            $updates['code'] = $code
                ?: str_pad((string) $register->register_no, 2, '0', STR_PAD_LEFT);
        }

        $register->update($updates);

        return response()->json([
            'status' => 'success',
            'message' => 'The counter was updated.',
        ]);
    }

    /**
     * Validates the optional counter code and returns it upper-case.
     */
    private function validatedCode(Request $request, ?int $ignoreRegisterId = null): ?string
    {
        $request->validate([
            'code' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
        ], [
            'code.max' => 'The counter code may be at most 12 characters.',
            'code.regex' => 'The counter code may use letters, numbers, dots, dashes and underscores, and must start with a letter or number.',
        ]);

        $code = Register::normaliseCode($request->input('code'));

        if ($code === null) {
            return null;
        }

        $exists = Register::query()
            ->whereRaw('UPPER(code) = ?', [$code])
            ->when($ignoreRegisterId, fn ($query) => $query->where('id', '!=', $ignoreRegisterId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'code' => 'That counter code is already used by another counter.',
            ]);
        }

        return $code;
    }
}
