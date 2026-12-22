<?php

namespace App\Http\Controllers;

use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $secret = null;
        if (! $user->hasTwoFactor() && ! $user->must_change_password) {
            $secret = $request->session()->get('2fa.setup') ?? TwoFactor::newSecret();
            $request->session()->put('2fa.setup', $secret);
        }

        return view('account', ['user' => $user, 'secret' => $secret, 'qr' => $secret ? TwoFactor::qr($user, $secret) : null]);
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ]);
        $request->user()->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();

        return redirect()->route('account')->with('status', 'Password changed. Other devices have been signed out.');
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $secret = $request->session()->get('2fa.setup');
        abort_if($request->user()->hasTwoFactor() || ! $secret, 409);
        $codes = TwoFactor::enable($request->user(), $secret, $request->string('code'));
        if (! $codes) {
            throw ValidationException::withMessages(['code' => 'That code did not match. Check the time on your phone and try the next code.']);
        }
        $request->session()->forget('2fa.setup');

        return redirect()->route('account')->with('status', 'Two-factor sign-in is on.')->with('recovery', $codes);
    }

    public function disable(Request $request)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        TwoFactor::disable($request->user());

        return redirect()->route('account')->with('status', 'Two-factor sign-in is off.');
    }
}
