<?php

declare(strict_types=1);

namespace Modules\Vault\Infrastructure\Kms;

use Aws\Exception\AwsException;
use Aws\Kms\KmsClient;
use Illuminate\Contracts\Config\Repository as Config;
use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Exceptions\KeyUnavailableException;

/**
 * AWS KMS adapter.
 *
 * Authentication uses the SDK's default credential chain, which on EKS resolves to the pod's
 * IRSA web-identity token and on EC2 to the instance profile. No access key is ever configured:
 * the "Secret Zero" problem is solved by not having a secret to store.
 *
 * The KEK never leaves KMS. We send it a DEK and receive ciphertext, or vice versa.
 */
final readonly class AwsKmsAdapter implements KeyManagementService
{
    /**
     * Binds the wrapped DEK to this application, so a blob stolen from our database cannot be
     * unwrapped by another workload that happens to share the key.
     *
     * @var array<string, string>
     */
    private const ENCRYPTION_CONTEXT = ['application' => 'itaam', 'purpose' => 'credential-dek'];

    public function __construct(
        private KmsClient $client,
        private Config $config,
    ) {
    }

    public function wrapDataKey(string $dataKey): string
    {
        try {
            $result = $this->client->encrypt([
                'KeyId' => $this->activeKeyArn(),
                'Plaintext' => $dataKey,
                'EncryptionContext' => self::ENCRYPTION_CONTEXT,
            ]);
        } catch (AwsException $failure) {
            throw KeyUnavailableException::forVersion($this->activeKekVersion());
        }

        return (string) $result->get('CiphertextBlob');
    }

    public function unwrapDataKey(string $wrappedDataKey, string $kekVersion): string
    {
        try {
            // KMS reads the key id from the blob itself, so retired versions stay decryptable
            // until the re-wrap job has migrated every row.
            $result = $this->client->decrypt([
                'CiphertextBlob' => $wrappedDataKey,
                'EncryptionContext' => self::ENCRYPTION_CONTEXT,
            ]);
        } catch (AwsException $failure) {
            throw KeyUnavailableException::forVersion($kekVersion);
        }

        return (string) $result->get('Plaintext');
    }

    public function activeKekVersion(): string
    {
        return (string) $this->config->get('vault.kms.active_kek_version');
    }

    public function isReachable(): bool
    {
        try {
            $this->client->describeKey(['KeyId' => $this->activeKeyArn()]);
        } catch (AwsException $failure) {
            return false;
        }

        return true;
    }

    private function activeKeyArn(): string
    {
        return (string) $this->config->get('vault.kms.key_arn');
    }
}
