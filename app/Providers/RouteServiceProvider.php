<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Where a signed-in staff user lands.
     *
     * The authentication layer redirects here once credentials check out.
     *
     * @var string
     */
    public const HOME = '/admin/dashboard';

    /**
     * Where a signed-in portal customer lands.
     *
     * The customer guard redirects here once credentials check out.
     *
     * @var string
     */
    public const CUSTOMER_HOME = '/customer/dashboard';

    /**
     * Install throttling rules. bootstrap/app.php mounts the route files.
     */
    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60));
    }
}
