<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\RequestPermissionRegistrar;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        AliasLoader::getInstance();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->booted(function (): void {
            $this->app->scoped(PermissionRegistrar::class, RequestPermissionRegistrar::class);
        });
    }
}
