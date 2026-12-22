@props(['title', 'guest' => false])
@php($user = auth()->user())
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} | {{ config('app.name') }}</title>
@if ($guest)<meta name="description" content="A registry of prostate cancer diagnosis, treatment and follow-up in Indonesian hospitals.">@endif
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="preload" href="{{ asset('fonts/jakarta.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
@if (config('registry.demo'))
<p class="demo">Demo with fictional patients. Do not enter real patient data.</p>
@endif
@unless ($guest)
<header class="top">
  <a class="brand" href="{{ route('dashboard') }}"><img src="{{ asset('favicon.svg') }}" alt="" width="28" height="28">{{ config('app.name') }}</a>
  <button class="menu" type="button" aria-expanded="false" aria-controls="nav" data-menu>Menu</button>
  <nav id="nav" aria-label="Main">
    @foreach ([['dashboard', 'Dashboard', true], ['patients.index', 'Patients', true], ['import', 'Import', $user->seesIdentity()], ['export', 'Export', true],
        ['users.index', 'Users', $user->isAdmin()], ['hospitals.index', 'Hospitals', $user->isAdmin()], ['audit', 'Audit log', $user->isAdmin()]] as [$route, $label, $allowed])
      @if ($allowed)<a href="{{ route($route) }}" @if (request()->routeIs(Str::before($route, '.').'*')) aria-current="page" @endif>{{ $label }}</a>@endif
    @endforeach
    <span class="who">
      <a href="{{ route('account') }}" @if (request()->routeIs('account')) aria-current="page" @endif>{{ $user->name }}</a>
      <form method="post" action="{{ route('logout') }}">@csrf<button class="link">Sign out</button></form>
    </span>
  </nav>
</header>
@endunless
<main id="main" @class(['page' => ! $guest])>
  @unless ($guest)
    @foreach (['status' => 'ok', 'notice' => 'note'] as $key => $class)
      @if (session($key))<p class="flash {{ $class }}" role="status">{{ session($key) }}</p>@endif
    @endforeach
    @if ($errors->any())
      <div class="flash bad" role="alert"><strong>{{ $errors->count() === 1 ? 'One thing needs fixing' : $errors->count().' things need fixing' }}</strong>
        <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
  @endunless
  {{ $slot }}
</main>
</body>
</html>
