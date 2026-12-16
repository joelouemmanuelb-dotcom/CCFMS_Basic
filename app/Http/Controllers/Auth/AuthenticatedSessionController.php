<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $user = User::findByLoginIdentifier($validated['identifier']);

        if ($user === null || ! $user->is_active || ! Auth::attempt([
            'id' => $user->getKey(),
            'password' => $validated['password'],
        ])) {
            return back()
                ->withErrors(['identifier' => 'These credentials do not match our records.'])
                ->onlyInput('identifier');
        }

        $request->session()->regenerate();
        // A destination saved by a previous account must never control this account's first page.
        $request->session()->forget('url.intended');

        return redirect()->route('dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
