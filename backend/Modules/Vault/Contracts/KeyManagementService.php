<?php

declare(strict_types=1);

namespace Modules\Vault\Contracts;

use Modules\Vault\Exceptions\KeyUnavailableException;

/**
 * Pluggable Key Encryption Key provider.
 *
 * Implementations wrap and unwrap Data Encryption Keys using a KEK that never leaves the
 * provider's HSM boundary. The application therefore never holds master key material — only
 * short-lived DEKs, and only for the duration of a single request.
 *
 * Authentication to the provider uses ambient workload identity (IAM role, managed identity,
 * Kubernetes ServiceAccount). Implementations MUST NOT accept static credentials.
 *
 * @see docs/01-architecture.md §4.3 "Secret Zero — the bootstrap trust chain"
 */
interface KeyManagementService
{
    /**
     * Encrypts a Data Encryption Key under the currently active KEK.
     *
     * @param  string  $dataKey  raw 32-byte DEK
     * @return string opaque wrapped key, safe to store next to the ciphertext
     *
     * @throws KeyUnavailableException when the provider is unreachable or the KEK is disabled
     */
    public function wrapDataKey(string $dataKey): string;

    /**
     * Decrypts a wrapped Data Encryption Key.
     *
     * The KEK version is carried so that rotation can proceed lazily: rows wrapped under an older
     * KEK stay readable until the re-wrap job reaches them.
     *
     * @return string raw 32-byte DEK — the caller MUST zeroize it after use
     *
     * @throws KeyUnavailableException when the provider is unreachable or the KEK version is retired
     */
    public function unwrapDataKey(string $wrappedDataKey, string $kekVersion): string;

    /**
     * Identifier of the KEK that `wrapDataKey` will currently use.
     */
    public function activeKekVersion(): string;

    /**
     * Liveness probe used by the readiness endpoint.
     *
     * The application fails closed: a node that cannot reach its KMS must not serve traffic
     * rather than degrade to a locally held key.
     */
    public function isReachable(): bool;
}
