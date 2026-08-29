<?php

declare(strict_types=1);

namespace Modules\Vault\Events;

/**
 * Announces that credential plaintext was released to an actor.
 *
 * Carries identifiers only — never the secret, never the ciphertext. The Audit module listens;
 * Vault has no compile-time knowledge of Audit.
 */
final readonly class CredentialViewed
{
    public function __construct(
        public string $credentialId,
        public string $assetId,
        public string $assetName,
        public string $actorId,
        public string $actorUsername,
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {
    }
}
