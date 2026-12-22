<x-layout title="Users">
<div class="head"><h1>Users</h1><a class="btn main" href="{{ route('users.create') }}">Add user</a></div>
@if (session('password'))<section class="flash note"><h2>Temporary password</h2><p>Give this to the person directly. It is shown once, and they must change it at first sign-in.</p><pre class="codes">{{ session('password') }}</pre></section>@endif
<div class="scroll"><table class="list cards"><thead><tr><th>Name</th><th>Role</th><th>Hospital</th><th>Two-factor</th><th>Last sign-in</th></tr></thead><tbody>
@foreach ($users as $u)<tr><td data-l="Name"><a href="{{ route('users.edit', $u) }}"><strong>{{ $u->name }}</strong></a><small>{{ $u->email }}</small></td>
<td data-l="Role">{{ config("registry.roles.{$u->role}") }}@unless ($u->is_active) (disabled)@endunless</td><td data-l="Hospital">{{ $u->hospital?->name ?? 'All' }}</td><td data-l="Two-factor">{{ $u->hasTwoFactor() ? 'On' : 'Off' }}</td><td data-l="Last sign-in">{{ $u->last_login_at?->format('j M Y H:i') ?? 'Never' }}</td></tr>@endforeach
</tbody></table></div>
</x-layout>
