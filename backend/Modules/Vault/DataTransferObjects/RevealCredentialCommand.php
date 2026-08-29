<?php

declare(strict_types=1);

namespace Modules\Vault\DataTransferObjects;

/**
 * Everything the reveal use case needs, assembled at the HTTP boundary.
 *
 * Passing one command object rather than six positional arguments keeps the service signature
 * stable and makes the actor context impossible to forget — which matters because that context
 * is what ends up in the audit log.
 */
final readonly class RevealCredentialCommand
{
    public function __construct(
        public string $assetId,
        public string $credentialId,
        public string $actorId,
        public string $actorUsername,
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {
    }
}
