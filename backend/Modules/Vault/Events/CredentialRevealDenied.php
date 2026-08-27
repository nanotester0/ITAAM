<?php

declare(strict_types=1);

namespace Modules\Vault\Events;

/**
 * Announces a rejected reveal attempt. Recorded with outcome FAILURE.
 */
final readonly class CredentialRevealDenied
{
    public function __construct(
        public string $credentialId,
        public string $assetId,
        public string $actorId,
        public string $actorUsername,
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {
    }
}
