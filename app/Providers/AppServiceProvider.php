<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->addMissingSchemeToAppUrl();

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
            $this->app['request']->server->set('HTTPS', 'on');
        }
    }

    private function addMissingSchemeToAppUrl(): void
    {
        $appUrl = trim((string) config('app.url'));

        if ($appUrl !== '' && ! str_contains($appUrl, '://')) {
            config(['app.url' => 'https://'.ltrim($appUrl, '/')]);
        }
    }
}
