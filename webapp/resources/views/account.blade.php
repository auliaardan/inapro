<x-layout title="Your account">
<h1>Your account</h1>
<p class="lead">{{ $user->email }}, {{ config("registry.roles.{$user->role}") }}@if ($user->hospital) at {{ $user->hospital->name }}@endif</p>
@if (session('recovery'))
<section class="flash note"><h2>Save these recovery codes now</h2>
<p>Each one works once if you lose your phone. They will not be shown again.</p>
<pre class="codes">{{ implode("\n", session('recovery')) }}</pre>
<a class="btn main" href="{{ route('dashboard') }}">I have saved them</a></section>
@endif
<div class="two">
<section><h2>Password</h2>
  <form method="post" action="{{ route('account.password') }}" class="stack">@csrf @method('put')
    <x-field name="current_password" label="Current password" type="password" required autocomplete="current-password" />
    <x-field name="password" label="New password" type="password" required autocomplete="new-password" hint="At least 12 characters, with letters and numbers." />
    <x-field name="password_confirmation" label="New password again" type="password" required autocomplete="new-password" />
    <div><button class="btn main">Change password</button></div>
  </form>
</section>
<section><h2>Two-factor sign-in</h2>
@if ($user->hasTwoFactor())
  <p>On since {{ $user->two_factor_confirmed_at->format('j M Y') }}. {{ count($user->two_factor_recovery ?? []) }} recovery codes left.</p>
  <details><summary>Turn it off</summary>
  <form method="post" action="{{ route('account.2fa') }}" class="stack">@csrf @method('delete')
    <div class="field"><label for="off-pw">Current password</label><input id="off-pw" type="password" name="current_password" required autocomplete="current-password"></div>
    <div><button class="btn danger">Turn off</button></div>
  </form></details>
@elseif ($secret)
  <p>Scan this with an authenticator app such as Google Authenticator, then enter the code it shows.</p>
  <img class="qr" src="{{ $qr }}" width="200" height="200" alt="QR code for two-factor setup">
  <p class="quiet">Cannot scan? Enter this key: <code>{{ chunk_split($secret, 4, ' ') }}</code></p>
  <form method="post" action="{{ route('account.2fa') }}" class="stack">@csrf
    <x-field name="code" label="6-digit code" required inputmode="numeric" autocomplete="one-time-code" maxlength="10" />
    <div><button class="btn main">Turn on</button></div>
  </form>
@else
  <p>Change your temporary password first.</p>
@endif
</section>
</div>
</x-layout>
