<?php

namespace App\Http\Controllers;

use App\Models\Register;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\ShiftReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ShiftController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $isAdmin = in_array($user->user_role, ['admin', 'super-admin'], true);

        $stores = Store::forCurrentUser()->select('id', 'name')->get();
        $storeId = Shift::currentStoreId();

        $registers = Register::query()
            ->where('status', 'active')
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->orderBy('register_no')
            ->get(['id', 'register_no', 'label', 'code', 'store_id'])
            ->map(fn (Register $register) => [
                'id' => $register->id,
                'register_no' => (int) $register->register_no,
                'label' => $register->label,
                'code' => $register->invoiceCode(),
                'store_id' => $register->store_id,
            ])
            ->values();

        $rawFilters = $request->only(['query', 'status', 'start_date', 'end_date', 'user_id', 'store_id', 'per_page']);
        $query = trim((string) ($rawFilters['query'] ?? ''));
        $status = strtolower((string) ($rawFilters['status'] ?? 'all'));
        if (! in_array($status, ['open', 'closed'], true)) {
            $status = 'all';
        }
        $startDate = (string) ($rawFilters['start_date'] ?? '');
        $endDate = (string) ($rawFilters['end_date'] ?? '');
        $filterUserId = (string) ($rawFilters['user_id'] ?? '');
        $filterStoreId = (string) ($rawFilters['store_id'] ?? '');
        $perPage = (int) ($rawFilters['per_page'] ?? 100);
        if ($perPage < 1 || $perPage > 1000) {
            $perPage = 100;
        }

        // Non-admin users only see shifts of the store they are working in.
        $scopedStoreId = $isAdmin ? ($filterStoreId !== '' && $filterStoreId !== 'all' ? (int) $filterStoreId : null) : $storeId;

        $shiftsQuery = Shift::with(['user:id,name', 'store:id,name', 'register:id,register_no,label,code'])
            ->when($scopedStoreId, fn ($q) => $q->where('store_id', $scopedStoreId))
            ->when($filterUserId !== '' && $filterUserId !== 'all', fn ($q) => $q->where('user_id', $filterUserId))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($startDate !== '', fn ($q) => $q->whereDate('opened_at', '>=', $startDate))
            ->when($endDate !== '', fn ($q) => $q->whereDate('opened_at', '<=', $endDate));

        if ($query !== '') {
            $like = '%'.$query.'%';
            $shiftsQuery->where(function ($q) use ($query, $like) {
                if (ctype_digit($query)) {
                    $q->where('shifts.id', (int) $query);
                } else {
                    $q->whereRaw('1 = 0');
                }

                $q->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', $like))
                    ->orWhereHas('register', fn ($r) => $r->where('label', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('register_no', 'like', $like));
            });
        }

        $shifts = $shiftsQuery
            ->orderByDesc('opened_at')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (Shift $shift) {
                $report = ShiftReportService::forShift($shift);

                return [
                    'id' => $shift->id,
                    'cashier' => $shift->user?->name,
                    'store' => $shift->store?->name,
                    'register' => $shift->register ? ($shift->register->label ?: $shift->register->invoiceCode()) : null,
                    'opened_at' => $shift->opened_at?->toDateTimeString(),
                    'closed_at' => $shift->closed_at?->toDateTimeString(),
                    'status' => $shift->status,
                    'opening_float' => $report['opening_float'],
                    'expected_cash' => $report['expected_cash'],
                    'counted_cash' => $report['counted_cash'],
                    'variance' => $report['variance'],
                    'sales_total' => $report['sales_total'],
                ];
            });

        $cashierIds = Shift::query()
            ->when($scopedStoreId, fn ($q) => $q->where('store_id', $scopedStoreId))
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        $cashiers = User::whereIn('id', $cashierIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $cashier) => [
                'id' => $cashier->id,
                'name' => $cashier->name,
            ])
            ->values();

        $activeShift = Shift::activeForUser($user->id, $storeId);
        $activeReport = $activeShift ? ShiftReportService::forShift($activeShift) : null;

        return Inertia::render('Shift/Index', [
            'pageLabel' => 'Shifts',
            'shifts' => $shifts,
            'activeShift' => $activeReport,
            'stores' => $stores,
            'cashiers' => $cashiers,
            'registers' => $registers,
            'currentStoreId' => $storeId,
            'requiresShift' => $user->requiresOpenShift(),
            'isAdmin' => $isAdmin,
            'filters' => [
                'query' => $query,
                'status' => $status,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'user_id' => $filterUserId,
                'store_id' => $isAdmin ? $filterStoreId : ($storeId ? (string) $storeId : ''),
                'per_page' => $perPage,
            ],
            'openRequested' => (bool) $request->boolean('open'),
        ]);
    }

    public function open(Request $request)
    {
        $user = $request->user();
        $isAdmin = in_array($user->user_role, ['admin', 'super-admin'], true);

        $data = $request->validate([
            'store_id' => 'nullable|integer|exists:stores,id',
            'register_id' => 'nullable|integer|exists:registers,id',
            'opening_float' => 'nullable|numeric|min:0',
        ]);

        $storeId = $data['store_id'] ?? Shift::currentStoreId();

        if (! $isAdmin && $storeId && (int) $storeId !== (int) $user->store_id && $user->store_id) {
            $storeId = (int) $user->store_id;
        }

        if (! $storeId) {
            return $this->respond($request, false, 'A store is required to open a shift.', 422);
        }

        $existing = Shift::activeForUser($user->id, (int) $storeId);
        if ($existing) {
            return $this->respond($request, false, 'You already have an open shift.', 422, $existing);
        }

        if (! empty($data['register_id'])) {
            $register = Register::find($data['register_id']);
            if (! $register || (int) $register->store_id !== (int) $storeId) {
                return $this->respond($request, false, 'The register does not belong to the selected store.', 422);
            }
        }

        $shift = Shift::create([
            'user_id' => $user->id,
            'store_id' => (int) $storeId,
            'register_id' => $data['register_id'] ?? null,
            'opened_at' => now(),
            'opening_float' => round((float) ($data['opening_float'] ?? 0), 2),
            'status' => 'open',
        ]);

        return $this->respond($request, true, 'Shift opened.', 201, $shift);
    }

    public function close(Request $request, Shift $shift)
    {
        $user = $request->user();
        $isAdmin = in_array($user->user_role, ['admin', 'super-admin'], true);

        if (! $isAdmin && (int) $shift->user_id !== (int) $user->id) {
            abort(403, 'You can only close your own shift.');
        }

        if ($shift->status !== 'open') {
            return $this->respond($request, false, 'This shift is already closed.', 422, $shift);
        }

        $data = $request->validate([
            'counted_cash' => 'required|numeric|min:0',
            'closing_note' => 'nullable|string|max:1000',
        ]);

        $expected = ShiftReportService::forShift($shift)['expected_cash'];
        $counted = round((float) $data['counted_cash'], 2);

        $shift->update([
            'closed_at' => now(),
            'expected_cash' => $expected,
            'counted_cash' => $counted,
            'variance' => round($counted - $expected, 2),
            'closing_note' => $data['closing_note'] ?? null,
            'status' => 'closed',
        ]);

        return $this->respond($request, true, 'Shift closed.', 200, $shift);
    }

    public function report(Request $request, Shift $shift)
    {
        $report = ShiftReportService::forShift($shift);

        return Inertia::render('Shift/Report', [
            'pageLabel' => 'Shift Report',
            'report' => $report,
            'isAdmin' => in_array($request->user()->user_role, ['admin', 'super-admin'], true),
        ]);
    }

    private function respond(Request $request, bool $success, string $message, int $status = 200, ?Shift $shift = null)
    {
        if ($request->expectsJson()) {
            return response()->json(array_filter([
                'success' => $success,
                'message' => $message,
                'shift' => $shift ? [
                    'id' => $shift->id,
                    'status' => $shift->status,
                    'opened_at' => $shift->opened_at?->toDateTimeString(),
                    'closed_at' => $shift->closed_at?->toDateTimeString(),
                ] : null,
            ], fn ($value) => $value !== null), $status);
        }

        if (! $success) {
            return back()->withErrors(['shift' => $message]);
        }

        return back()->with('success', $message);
    }
}
