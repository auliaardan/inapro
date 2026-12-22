<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email'], 'password' => ['required', 'string']]);

        // The same message for a wrong password and a disabled account, so neither is revealed.
        if (! Auth::validate($data) || ! Auth::getLastAttempted()->is_active) {
            Audit::log('login failed', null, null, 'Email '.$data['email']);
            throw ValidationException::withMessages(['email' => 'Email or password is incorrect.']);
        }

        /** @var User $user */
        $user = Auth::getLastAttempted();
        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('2fa', ['user' => $user->id, 'until' => now()->addMinutes(5)->timestamp]);

            return redirect()->route('login.code');
        }

        return $this->enter($request, $user);
    }

    public function challenge(Request $request)
    {
        return $this->pending($request) ? view('auth.code') : redirect()->route('login');
    }

    public function verify(Request $request)
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'That took too long. Sign in again.']);
        }
        $request->validate(['code' => ['required', 'string', 'max:30']]);
        if (! TwoFactor::check($user, $request->string('code'))) {
            Audit::log('login failed', null, null, "Wrong code for {$user->email}");
            throw ValidationException::withMessages(['code' => 'That code is not valid. Codes work once and change every 30 seconds.']);
        }
        $request->session()->forget('2fa');

        return $this->enter($request, $user);
    }

    public function logout(Request $request)
    {
        Audit::log('logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landing');
    }

    private function pending(Request $request): ?User
    {
        $pending = $request->session()->get('2fa');

        return $pending && $pending['until'] > now()->timestamp ? User::where('is_active', true)->find($pending['user']) : null;
    }

    private function enter(Request $request, User $user)
    {
        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        Audit::log('login');

        return redirect()->intended(route('dashboard'));
    }
}
