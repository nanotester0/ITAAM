<?php

declare(strict_types=1);

namespace Modules\Identity;

use Illuminate\Support\ServiceProvider;
use Modules\Identity\Contracts\AccessEvaluator;
use Modules\Identity\Services\DatabaseAccessEvaluator;

/**
 * Binds Identity's published contracts to their implementations.
 *
 * This is the seam that makes the module extractable: if Identity ever became a service, only this
 * binding would change to an HTTP-backed implementation. Consumers — which only ever import
 * `Contracts/` — would not be touched.
 */
final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AccessEvaluator::class, DatabaseAccessEvaluator::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
    }
}
