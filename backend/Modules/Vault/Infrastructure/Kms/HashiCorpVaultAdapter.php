<?php

declare(strict_types=1);

namespace Modules\Vault\Infrastructure\Kms;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpClient;
use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Exceptions\KeyUnavailableException;

/**
 * HashiCorp Vault adapter using the Transit secrets engine for key wrapping.
 *
 * Note the constraint this respects: Vault is used ONLY as a KEK provider. The credential
 * encryption itself remains our own AES-256-GCM implementation in EnvelopeEncryptionService, and
 * no Vault SDK is used — this is a plain HTTP call to two documented endpoints.
 *
 * Authentication uses the Kubernetes auth method: the pod's projected ServiceAccount token is
 * exchanged for a short-lived Vault token. Nothing static is stored.
 */
final readonly class HashiCorpVaultAdapter implements KeyManagementService
{
    private const TRANSIT_ENCRYPT_PATH = '/v1/transit/encrypt/';

    private const TRANSIT_DECRYPT_PATH = '/v1/transit/decrypt/';

    private const HEALTH_PATH = '/v1/sys/health';

    public function __construct(
        private HttpClient $http,
        private Config $config,
        private VaultTokenProvider $tokenProvider,
    ) {
    }

    public function wrapDataKey(string $dataKey): string
    {
        $response = $this->request(
            self::TRANSIT_ENCRYPT_PATH.$this->keyName(),
            ['plaintext' => base64_encode($dataKey)],
        );

        return (string) $response['data']['ciphertext'];
    }

    public function unwrapDataKey(string $wrappedDataKey, string $kekVersion): string
    {
        // Transit ciphertext carries its own key version prefix (vault:v3:…), so rows wrapped
        // under an earlier KEK stay readable until the re-wrap job reaches them.
        $response = $this->request(
            self::TRANSIT_DECRYPT_PATH.$this->keyName(),
            ['ciphertext' => $wrappedDataKey],
        );

        $decoded = base64_decode((string) $response['data']['plaintext'], strict: true);

        return $decoded !== false
            ? $decoded
            : throw KeyUnavailableException::forVersion($kekVersion);
    }

    public function activeKekVersion(): string
    {
        return (string) $this->config->get('vault.kms.active_kek_version');
    }

    public function isReachable(): bool
    {
        try {
            return $this->http->timeout(2)
                ->get($this->address().self::HEALTH_PATH)
                ->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    /**
     * @param  array<string, string>  $payload
     * @return array{data: array<string, string>}
     */
    private function request(string $path, array $payload): array
    {
        try {
            $response = $this->http
                ->withToken($this->tokenProvider->currentToken())
                ->timeout(5)
                ->retry(times: 3, sleepMilliseconds: 100)
                ->post($this->address().$path, $payload);
        } catch (ConnectionException) {
            throw KeyUnavailableException::forVersion($this->activeKekVersion());
        }

        if ($response->failed()) {
            throw KeyUnavailableException::forVersion($this->activeKekVersion());
        }

        /** @var array{data: array<string, string>} $decoded */
        $decoded = $response->json();

        return $decoded;
    }

    private function address(): string
    {
        return rtrim((string) $this->config->get('vault.kms.vault_address'), '/');
    }

    private function keyName(): string
    {
        return (string) $this->config->get('vault.kms.transit_key_name');
    }
}
