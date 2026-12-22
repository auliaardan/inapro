<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\User;
use App\Support\Audit;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users', ['users' => User::with('hospital')->orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function create()
    {
        return $this->form(new User(['role' => 'clinician', 'is_active' => true]));
    }

    public function edit(User $user)
    {
        return $this->form($user);
    }

    public function store(Request $request)
    {
        $password = Str::password(16, symbols: false);
        $user = User::create($request->validate($this->rules($request)) + ['password' => $password, 'must_change_password' => true]);

        return redirect()->route('users.index')->with('status', "Account created for {$user->email}.")->with('password', $password);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate($this->rules($request, $user));
        $data['is_active'] = $request->boolean('is_active');
        if ($user->is($request->user()) && ($data['role'] !== 'admin' || ! $data['is_active'])) {
            return back()->withErrors(['role' => 'You cannot remove your own admin access. Ask another admin.']);
        }
        $user->update($data);
        $redirect = redirect()->route('users.index');

        if ($request->boolean('reset_password')) {
            $password = Str::password(16, symbols: false);
            $user->update(['password' => $password, 'must_change_password' => true]);
            Audit::log('password reset', 'User #'.$user->id);
            $redirect->with('password', $password);
        }
        if ($request->boolean('reset_two_factor') && $user->hasTwoFactor()) {
            TwoFactor::disable($user);
        }

        return $redirect->with('status', "{$user->name} updated.");
    }

    private function form(User $user)
    {
        return view('admin.user', ['account' => $user, 'hospitals' => Hospital::orderBy('name')->pluck('name', 'id')]);
    }

    private function rules(Request $request, ?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(array_keys(config('registry.roles')))],
            'hospital_id' => ['nullable', 'required_if:role,clinician', 'exists:hospitals,id'],
        ];
    }
}
