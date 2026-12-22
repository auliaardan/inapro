<x-layout title="Sign in" guest>
<div class="split">
  <div class="art">@include('partials.kawung')</div>
  <form class="signin" method="post" action="{{ route('login') }}">
    @csrf
    <a class="brand" href="{{ route('landing') }}"><img src="{{ asset('favicon.svg') }}" alt="" width="30" height="30">{{ config('app.name') }}</a>
    <h1>Sign in</h1>
    <x-field name="email" label="Email" type="email" required autocomplete="username" autofocus />
    <x-field name="password" label="Password" type="password" required autocomplete="current-password" />
    <button class="btn main">Sign in</button>
    <p class="quiet">Forgot your password? Ask your registry admin to reset it.</p>
  </form>
</div>
</x-layout>
