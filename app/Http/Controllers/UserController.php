<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\User;
use App\Models\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    public function index(Request $request){
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $filters = $request->only(['per_page']);
        $perPage = (int) ($filters['per_page'] ?? 100);

        if ($perPage < 1 || $perPage > 1000) {
            $perPage = 100;
        }

        $stores = Store::select('id', 'name')->get();
        $roles = Role::where('name', '!=', 'super-admin')->get();
        $users = User::select('users.id','users.name','user_name', 'user_role', 'email', 'stores.name as store_name', 'users.created_at', 'store_id')
            ->leftJoin('stores','stores.id','=','users.store_id')
            ->where('is_active', 1)
            ->orderBy('users.name')
            ->paginate($perPage)
            ->appends($filters);
        return Inertia::render('User/User',[
            'users'=>$users,
            'stores'=>$stores,
            'roles'=>$roles,
            'pageLabel'=>'Users',
        ]);
    }

    public function userRole(Request $request){
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $filters = $request->only(['per_page']);
        $perPage = (int) ($filters['per_page'] ?? 100);

        if ($perPage < 1 || $perPage > 1000) {
            $perPage = 100;
        }

        $roles = Role::with('permissions')
            ->where('name', '!=', 'super-admin')
            ->orderBy('name')
            ->paginate($perPage)
            ->appends($filters);

        $roles->getCollection()->transform(function ($role) {
            // Map each role to include a comma-separated list of permissions
            $role->permissions_list = $role->permissions->pluck('name')->join(', ');
            return $role;
        });
        $permissions = Permission::select('id', 'name')->get();
        return Inertia::render('User/UserRole',[
            'roles'=>$roles,
            'permissions'=>$permissions,
            'pageLabel'=>'User Roles',
        ]);
    }

    public function storeRole(Request $request)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        // Validation
        $validator = Validator::make($request->all(), [
            'user_role' => 'required|string|unique:roles,name',
            'requires_open_shift' => 'nullable|boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $roleName = trim((string) $request->user_role);

        if ($roleName === User::ROLE_SUPER_ADMIN && ! $this->callerIsSuperAdmin()) {
            abort(403, 'Only a super administrator may create the super-admin role.');
        }

        $permissionNames = $this->validatedPermissionNames($request->input('permissions', []));
        $this->ensureCanGrantPermissions($permissionNames);

        DB::transaction(function () use ($roleName, $request, $permissionNames) {
            $role = Role::create([
                'name' => $roleName,  // Set the role name from the request
                'requires_open_shift' => $request->boolean('requires_open_shift'),
            ]);

            // Attach the permissions to the new role
            $role->syncPermissions(
                Permission::whereIn('name', $permissionNames)->get()
            );
        });

        // Redirect back to the user roles page with success message
        return redirect()->route('user.role')
            ->with('success', 'Role and permissions assigned successfully!');
    }

    public function updateRole(Request $request, $roleId)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        // Validation
        $validator = Validator::make($request->all(), [
            'user_role' => 'required|exists:roles,name',  // Ensure the role exists
            'requires_open_shift' => 'nullable|boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // Find role by ID
        $role = Role::findOrFail($roleId);

        $this->ensureCanManageRole($role);

        $permissionNames = $this->validatedPermissionNames($request->input('permissions', []));
        $this->ensureCanGrantPermissions($permissionNames);

        DB::transaction(function () use ($role, $request, $permissionNames) {
            // Sync permissions to the role (replace the existing permissions with the new ones)
            $role->syncPermissions(
                Permission::whereIn('name', $permissionNames)->get()
            );
            $role->requires_open_shift = $request->boolean('requires_open_shift');
            $role->save();
        });

        // Redirect back to the user roles page with success message
        return redirect()->route('user.role')
            ->with('success', 'Role and permissions updated successfully!');
    }

    public function store(Request $request)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        // Validate the incoming request
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:4',
            'user_name' => 'required|string|max:255|unique:users',
            'user_role' => 'required|string|exists:roles,name',
        ]);

        $this->ensureRoleAssignable($request->user_role);

        // Create a new user
        DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password), // Hash the password
                'user_name' => $request->user_name,
                'user_role' => $request->user_role,
                'store_id' => $request->store_id,
            ]);

            $user->assignRole($request->user_role);
        });

        return Redirect::route('users.index');
    }

    public function update(Request $request, $id)
    {
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        // Find the user by ID
        $user = User::findOrFail($id);

        $this->ensureNotSuperAdminTarget($user, 'modify');

        // Validate the incoming request
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:4', // Password is optional for update
            'user_name' => 'required|string|max:255|unique:users,user_name,'. $user->id,
            'user_role' => 'required|string|exists:roles,name',
        ]);

        $this->ensureRoleAssignable($request->user_role, $user);

        if ($user->isSuperAdmin() && $request->user_role !== User::ROLE_SUPER_ADMIN) {
            $this->ensureNotLastActiveSuperAdmin($user);
        }

        DB::transaction(function () use ($request, $user) {
            // Update user details
            $user->name = $request->name;
            $user->email = $request->email;
            $user->user_name = $request->user_name;
            $user->user_role = $request->user_role;
            $user->store_id= $request->store_id;

            // Only update the password if it is provided
            if ($request->filled('password')) {
                $user->password = Hash::make($request->password);
            }

            $user->syncRoles($request->user_role);

            $user->save();
        });

        return Redirect::route('users.index');
    }

    public function userDeactivate($id){
        if ($denied = $this->adminGuard()) {
            return $denied;
        }

        $user = User::findOrFail($id);

        if (Auth::user()->id === $user->id) {
            return response()->json([
                'message' => 'You cannot deactivate your own account.'
            ], 403);
        }

        $this->ensureNotSuperAdminTarget($user, 'deactivate');

        // Prevent deactivating the last active super-admin
        if ($user->is_active) {
            $this->ensureNotLastActiveSuperAdmin($user);
        }

        $user->is_active = 0;
        $user->save();
        return response()->json(['message' => 'User deactivated successfully.']);
    }

    private function callerIsSuperAdmin(): bool
    {
        return (bool) Auth::user()?->isSuperAdmin();
    }

    /**
     * The effective permission names of the signed-in caller.
     *
     * @return array<int, string>
     */
    private function callerPermissionNames(): array
    {
        $caller = Auth::user();

        if (! $caller) {
            return [];
        }

        if ($caller->isSuperAdmin()) {
            return ['*'];
        }

        $names = $caller->getAllPermissions()->pluck('name')->all();

        // Legacy accounts may only have the user_role column populated.
        if ($names === [] && ! empty($caller->user_role)) {
            $role = Role::where('name', $caller->user_role)
                ->where('guard_name', 'web')
                ->first();

            if ($role) {
                $names = $role->permissions()->pluck('name')->all();
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return array<int, string>
     */
    private function rolePermissionNames(string $roleName): array
    {
        $role = Role::where('name', $roleName)
            ->where('guard_name', 'web')
            ->first();

        return $role ? $role->permissions()->pluck('name')->all() : [];
    }

    /**
     * Validate requested permission names without letting a caller invent new
     * permissions by typing them into the role dialog.
     *
     * @return array<int, string>
     */
    private function validatedPermissionNames($input): array
    {
        if (! is_array($input)) {
            return [];
        }

        $names = [];

        foreach ($input as $value) {
            if (! is_string($value)) {
                continue;
            }

            $value = trim($value);

            if ($value !== '' && ! in_array($value, $names, true)) {
                $names[] = $value;
            }
        }

        $existing = Permission::whereIn('name', $names)->pluck('name')->all();
        $unknown = array_values(array_diff($names, $existing));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'Unknown permission(s): '.implode(', ', $unknown),
            ]);
        }

        return $names;
    }

    /**
     * A non-super-admin may only grant permissions they already hold.
     *
     * @param  array<int, string>  $permissionNames
     */
    private function ensureCanGrantPermissions(array $permissionNames): void
    {
        if ($this->callerIsSuperAdmin()) {
            return;
        }

        $extra = array_values(array_diff($permissionNames, $this->callerPermissionNames()));

        if ($extra !== []) {
            abort(403, 'You cannot grant permissions you do not have: '.implode(', ', $extra));
        }
    }

    private function ensureCanManageRole(Role $role): void
    {
        if ($role->name === User::ROLE_SUPER_ADMIN && ! $this->callerIsSuperAdmin()) {
            abort(403, 'Only a super administrator may modify the super-admin role.');
        }

        if (! $this->callerIsSuperAdmin()) {
            $extra = array_values(array_diff(
                $role->permissions()->pluck('name')->all(),
                $this->callerPermissionNames()
            ));

            if ($extra !== []) {
                abort(403, 'You cannot modify a role with permissions you do not have.');
            }
        }
    }

    private function ensureRoleAssignable(string $roleName, ?User $target = null): void
    {
        $caller = Auth::user();

        if (! $caller) {
            abort(403, 'You are not authorized to perform this action.');
        }

        if ($target) {
            $this->ensureNotSuperAdminTarget($target, 'modify');
        }

        if ($roleName === User::ROLE_SUPER_ADMIN && ! $caller->isSuperAdmin()) {
            abort(403, 'Only a super administrator may assign the super-admin role.');
        }

        if (! $caller->isSuperAdmin()) {
            $extra = array_values(array_diff(
                $this->rolePermissionNames($roleName),
                $this->callerPermissionNames()
            ));

            if ($extra !== []) {
                abort(403, 'You cannot assign a role with permissions you do not have.');
            }
        }
    }

    private function ensureNotSuperAdminTarget(User $target, string $action): void
    {
        if ($target->isSuperAdmin() && ! $this->callerIsSuperAdmin()) {
            abort(403, 'Only a super administrator may '.$action.' a super administrator account.');
        }
    }

    private function activeSuperAdminCount(): int
    {
        return User::query()
            ->where('is_active', 1)
            ->where(function ($query) {
                $query->where('user_role', User::ROLE_SUPER_ADMIN)
                    ->orWhereHas('roles', fn ($roleQuery) => $roleQuery->where('name', User::ROLE_SUPER_ADMIN));
            })
            ->count();
    }

    private function ensureNotLastActiveSuperAdmin(User $target): void
    {
        if ($target->isSuperAdmin() && $target->is_active && $this->activeSuperAdminCount() <= 1) {
            abort(403, 'Cannot remove the last active super-admin. At least one super-admin must remain active.');
        }
    }
}
