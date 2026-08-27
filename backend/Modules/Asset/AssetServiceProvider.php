<?php

declare(strict_types=1);

namespace Modules\Asset;

use Illuminate\Support\ServiceProvider;
use Modules\Asset\Contracts\AssetDirectory;
use Modules\Asset\Services\EloquentAssetDirectory;

final class AssetServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AssetDirectory::class, EloquentAssetDirectory::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
    }
}
