<?php

namespace App\Providers;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
        Paginator::defaultView('partials.pagination');
        Password::defaults(fn () => Password::min(12)->letters()->numbers());

        Gate::define('admin', fn (User $u) => $u->isAdmin());
        Gate::define('edit-patients', fn (User $u) => $u->seesIdentity());

        // Patients outside the user's reach are "not found", so their existence is not revealed.
        Route::bind('patient', fn (string $code) => Patient::visibleTo(request()->user())->where('registry_code', $code)->firstOrFail());

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login:'.mb_strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perHour(30)->by('login-account:'.mb_strtolower((string) $r->input('email'))),
            Limit::perMinute(30)->by('login-ip:'.$r->ip()),
        ]);
        RateLimiter::for('code', fn (Request $r) => Limit::perMinute(5)->by('code:'.($r->session()->get('2fa.user') ?? $r->user()?->id ?? $r->ip())));
        RateLimiter::for('export', fn (Request $r) => Limit::perHour(20)->by('export:'.$r->user()->id));
    }
}
