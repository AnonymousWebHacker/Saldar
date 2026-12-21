<?php

namespace App\Providers;

use App\Platform\Operations\Installation\Application\InstallationState;
use App\Platform\Operations\Models\Setting;
use Illuminate\Contracts\View\View as BladeView;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class ViewServiceProvider extends ServiceProvider
{
    /**
     * Register container bindings.
     */
    public function register(): void
    {
        //
    }

    /**
     * Read branding only when a page that uses it is rendered.
     *
     * Each one is shared under the same name as the application setting it
     * comes from, so the templates and the settings screen speak one
     * vocabulary.
     */
    public function boot(): void
    {
        $branding = [
            'login_page_logo',
            'service_logo_light',
            'service_logo_dark',
            'login_page_heading',
            'login_page_description',
            'admin_page_title',
            'copyright_text',
        ];

        View::composer(['app', 'auth.sso-app', 'mcp.consent'], function (BladeView $view) use ($branding): void {
            $defaults = array_fill_keys($branding, null);
            $stored = InstallationState::isDbCreated() ? Setting::getSettings($branding)->all() : [];

            $view->with(array_replace($defaults, $stored));
        });
    }
}
