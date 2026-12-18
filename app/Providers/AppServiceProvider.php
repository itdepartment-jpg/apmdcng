<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
        //        Gate::before(function (User $user, $ability) {
        //            return $user->email === 'superadmin@example.com' ? true : null;
        //        });

        Gate::before(function (User $user, string $ability): ?bool {
            return $user->hasRole('super-admin') ? true : null;
        });

        // Shipment files: admins, Front Desk and IT can all open them; only
        // Front Desk and admins can change file details.
        Gate::define('view shipment files', fn (User $user) => $user->can('manage shipments')
            || $user->can('shipments.front-desk')
            || $user->can('shipments.it'));

        // Partners and carriers feed the pre-alert form, so every shipment
        // desk (admin, Front Desk, IT) can keep those lists up to date.
        Gate::define('manage partners and carriers', fn (User $user) => $user->can('view shipment files'));

        Gate::define('edit shipment files', fn (User $user) => $user->can('manage shipments')
            || $user->can('shipments.front-desk'));

        // Public shipment lookups: enough for a real customer, too few to
        // work through tracking or container numbers.
        RateLimiter::for('tracking', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perHour(60)->by($request->ip()),
        ]);

        Vite::prefetch(concurrency: 3);
        Schema::defaultStringLength(125);
    }
}
