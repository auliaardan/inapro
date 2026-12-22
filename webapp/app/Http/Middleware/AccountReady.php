<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Blocks disabled accounts, and holds new ones at the setup steps until they are done. */
class AccountReady
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'This account is disabled.']);
        }
        if ($user->must_change_password) {
            return redirect()->route('account')->with('notice', 'Choose your own password to continue.');
        }
        if (config('registry.require_2fa') && ! $user->hasTwoFactor()) {
            return redirect()->route('account')->with('notice', 'Turn on two-factor sign-in to continue.');
        }

        return $next($request);
    }
}
