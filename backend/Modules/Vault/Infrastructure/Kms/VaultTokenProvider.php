<?php

declare(strict_types=1);

namespace Modules\Vault\Infrastructure\Kms;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpClient;
use Modules\Vault\Exceptions\KeyUnavailableException;

/**
 * Exchanges the pod's projected Kubernetes ServiceAccount token for a short-lived Vault token.
 *
 * This is the concrete implementation of the "Secret Zero" bootstrap: the only credential on disk
 * is a token the platform injects and rotates, and it is meaningless outside this cluster.
 */
final readonly class VaultTokenProvider
{
    private const LOGIN_PATH = '/v1/auth/kubernetes/login';

    private const CACHE_KEY = 'vault:client_token';

    /** Renew well before expiry so an in-flight request never races the TTL. */
    private const RENEWAL_SAFETY_MARGIN_SECONDS = 60;

    public function __construct(
        private HttpClient $http,
        private Config $config,
        private Cache $cache,
    ) {
    }

    public function currentToken(): string
    {
        $cached = $this->cache->get(self::CACHE_KEY);

        return is_string($cached) ? $cached : $this->login();
    }

    private function login(): string
    {
        $response = $this->http->timeout(5)->post(
            rtrim((string) $this->config->get('vault.kms.vault_address'), '/').self::LOGIN_PATH,
            [
                'role' => (string) $this->config->get('vault.kms.kubernetes_role'),
                'jwt' => $this->serviceAccountToken(),
            ],
        );

        if ($response->failed()) {
            throw KeyUnavailableException::forVersion((string) $this->config->get('vault.kms.active_kek_version'));
        }

        /** @var array{auth: array{client_token: string, lease_duration: int}} $body */
        $body = $response->json();
        $token = $body['auth']['client_token'];
        $ttl = max($body['auth']['lease_duration'] - self::RENEWAL_SAFETY_MARGIN_SECONDS, 1);

        $this->cache->put(self::CACHE_KEY, $token, $ttl);

        return $token;
    }

    private function serviceAccountToken(): string
    {
        $path = (string) $this->config->get('vault.kms.service_account_token_path');
        $token = @file_get_contents($path);

        return is_string($token)
            ? trim($token)
            : throw KeyUnavailableException::forVersion('bootstrap');
    }
}
