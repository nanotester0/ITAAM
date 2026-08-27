<?php

declare(strict_types=1);

namespace Modules\Vault;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\System\Contracts\SettingsRepository;
use Modules\System\Enums\SettingKey;
use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Infrastructure\Kms\AwsKmsAdapter;
use Modules\Vault\Infrastructure\Kms\HashiCorpVaultAdapter;
use Modules\Vault\Models\Credential;
use Modules\Vault\Policies\CredentialPolicy;

/**
 * Wires the Vault module. This is the single seam at which the KMS provider is chosen, which is
 * what makes the provider pluggable: no domain class names a concrete adapter.
 */
final class VaultServiceProvider extends ServiceProvider
{
    /**
     * Adding a provider is one adapter class plus one entry here — no domain code changes,
     * because nothing outside this file names a concrete adapter.
     *
     * @var array<string, class-string<KeyManagementService>>
     */
    private const KMS_ADAPTERS = [
        'aws' => AwsKmsAdapter::class,
        'hashicorp' => HashiCorpVaultAdapter::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/vault.php', 'vault');

        $this->app->bind(KeyManagementService::class, function (): KeyManagementService {
            $driver = (string) config('vault.kms.driver');

            return $this->app->make(
                self::KMS_ADAPTERS[$driver]
                    ?? throw new \InvalidArgumentException("Unknown KMS driver [{$driver}]."),
            );
        });
    }

    public function boot(): void
    {
        Gate::policy(Credential::class, CredentialPolicy::class);

        $this->registerRevealRateLimiter();
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__.'/routes/api.php');
    }

    /**
     * Per-user rather than per-IP: several analysts behind one corporate NAT must not exhaust each
     * other's budget, while a single compromised account is still contained.
     */
    private function registerRevealRateLimiter(): void
    {
        RateLimiter::for('credential-reveal', function (Request $request): Limit {
            $perMinute = $this->app->make(SettingsRepository::class)
                ->integer(SettingKey::RevealRateLimitPerMinute);

            return Limit::perMinute($perMinute)->by((string) $request->user()?->getAuthIdentifier());
        });
    }
}
