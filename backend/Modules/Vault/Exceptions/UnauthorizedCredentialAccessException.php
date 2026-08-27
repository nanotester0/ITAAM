<?php

declare(strict_types=1);

namespace Modules\Vault\Exceptions;

use Symfony\Component\HttpFoundation\Response;

/**
 * Raised when the actor holds the reveal permission but lacks an assignment to this asset,
 * or holds no reveal permission at all.
 *
 * The public message is intentionally identical to a not-found message would-be attacker sees
 * nothing about which assets exist. The audit log records the true reason.
 */
final class UnauthorizedCredentialAccessException extends VaultException
{
    public static function forAsset(string $assetId, string $actorId): self
    {
        return new self(sprintf('Actor %s is not permitted to reveal credentials for asset %s.', $actorId, $assetId));
    }

    public function httpStatus(): int
    {
        return Response::HTTP_FORBIDDEN;
    }

    public function errorCode(): string
    {
        return 'vault.reveal_forbidden';
    }

    public function publicMessage(): string
    {
        return 'You are not permitted to reveal this credential.';
    }
}
