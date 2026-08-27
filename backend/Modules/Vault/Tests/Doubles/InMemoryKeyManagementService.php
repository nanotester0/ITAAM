<?php

declare(strict_types=1);

namespace Modules\Vault\Tests\Doubles;

use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Exceptions\KeyUnavailableException;

/**
 * Deterministic KMS stand-in for unit tests.
 *
 * Wraps DEKs with a locally held key so tests need no network and no cloud account. It keeps every
 * historical KEK so rotation behaviour — old rows staying readable — can be asserted.
 *
 * This double exists ONLY under Tests/; the production container has no binding to it.
 */
final class InMemoryKeyManagementService implements KeyManagementService
{
    private const CIPHER = 'aes-256-gcm';

    private const IV_LENGTH_BYTES = 12;

    /** @var array<string, string> */
    private array $keksByVersion;

    private string $activeVersion = 'v1';

    public function __construct()
    {
        $this->keksByVersion = ['v1' => random_bytes(32)];
    }

    public function wrapDataKey(string $dataKey): string
    {
        $iv = random_bytes(self::IV_LENGTH_BYTES);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $dataKey,
            self::CIPHER,
            $this->keksByVersion[$this->activeVersion],
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );

        return $this->activeVersion.'|'.base64_encode($iv.$tag.$ciphertext);
    }

    public function unwrapDataKey(string $wrappedDataKey, string $kekVersion): string
    {
        [$version, $encoded] = explode('|', $wrappedDataKey, 2);
        $kek = $this->keksByVersion[$version] ?? throw KeyUnavailableException::forVersion($version);
        $raw = base64_decode($encoded, strict: true);

        return openssl_decrypt(
            substr($raw, self::IV_LENGTH_BYTES + 16),
            self::CIPHER,
            $kek,
            OPENSSL_RAW_DATA,
            substr($raw, 0, self::IV_LENGTH_BYTES),
            substr($raw, self::IV_LENGTH_BYTES, 16),
        ) ?: throw KeyUnavailableException::forVersion($version);
    }

    public function activeKekVersion(): string
    {
        return $this->activeVersion;
    }

    public function isReachable(): bool
    {
        return true;
    }

    public function rotateKek(string $newVersion): void
    {
        $this->keksByVersion[$newVersion] = random_bytes(32);
        $this->activeVersion = $newVersion;
    }
}
