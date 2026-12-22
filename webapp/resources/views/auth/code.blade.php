<x-layout title="Enter your code" guest>
<div class="split">
  <div class="art">@include('partials.kawung')</div>
  <form class="signin" method="post" action="{{ route('login.code') }}">
    @csrf
    <a class="brand" href="{{ route('landing') }}"><img src="{{ asset('favicon.svg') }}" alt="" width="30" height="30">{{ config('app.name') }}</a>
    <h1>Enter your code</h1>
    <x-field name="code" label="6-digit code" hint="From your authenticator app. You can also use a recovery code." required autocomplete="one-time-code" autofocus maxlength="30" />
    <button class="btn main">Continue</button>
    <p class="quiet"><a href="{{ route('login') }}">Start again</a></p>
  </form>
</div>
</x-layout>
