<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            // The sign-up form only asks for a name and an address; the
            // user_name column is unique and mandatory, so derive one.
            'user_name' => $this->uniqueUserName($request->input('user_name') ?: $request->email),
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    /**
     * A user_name nobody else has taken.
     */
    private function uniqueUserName(string $candidate): string
    {
        $base = Str::of($candidate)->lower()->replaceMatches('/[^a-z0-9._-]+/', '.')->trim('.')->limit(40, '')->value();

        if ($base === '') {
            $base = 'user';
        }

        $userName = $base;
        $suffix = 1;

        while (User::where('user_name', $userName)->exists()) {
            $suffix++;
            $userName = $base.'.'.$suffix;
        }

        return $userName;
    }
}
