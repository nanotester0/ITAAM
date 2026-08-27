<?php

declare(strict_types=1);

namespace Modules\Audit;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Audit\Contracts\AuditRecorder;
use Modules\Audit\Listeners\RecordCredentialRevealDenied;
use Modules\Audit\Listeners\RecordCredentialViewed;
use Modules\Audit\Services\HmacChainedAuditRecorder;
use Modules\Vault\Events\CredentialRevealDenied;
use Modules\Vault\Events\CredentialViewed;

/**
 * Wires Audit to the events it observes.
 *
 * Audit is the only module that registers listeners for other modules' events, and no module
 * registers a listener for Audit's. That one-way relationship is why audit logging cannot be
 * bypassed by forgetting to call it, and cannot be broken by a change in the module being audited.
 */
final class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditRecorder::class, HmacChainedAuditRecorder::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Event::listen(CredentialViewed::class, RecordCredentialViewed::class);
        Event::listen(CredentialRevealDenied::class, RecordCredentialRevealDenied::class);
    }
}
