<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    /**
     * Returns a 403 response when the current user is not an admin
     * (super-admin included), or null when the action is allowed.
     */
    protected function adminGuard()
    {
        $user = Auth::user();

        $isAdmin = $user && (
            in_array($user->user_role, ['admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super-admin']))
        );

        if ($isAdmin) {
            return null;
        }

        return response()->json([
            'error' => 'You are not authorized to perform this action',
            'message' => 'You are not authorized to perform this action',
        ], 403);
    }
}
