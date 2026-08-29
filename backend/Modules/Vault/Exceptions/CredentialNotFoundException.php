<?php

declare(strict_types=1);

namespace Modules\Vault\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class CredentialNotFoundException extends VaultException
{
    public static function forAsset(string $assetId): self
    {
        return new self(sprintf('No credential is stored for asset %s.', $assetId));
    }

    public function httpStatus(): int
    {
        return Response::HTTP_NOT_FOUND;
    }

    public function errorCode(): string
    {
        return 'vault.credential_not_found';
    }

    public function publicMessage(): string
    {
        return 'The requested credential does not exist.';
    }
}
