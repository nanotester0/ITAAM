<?php

declare(strict_types=1);

namespace Modules\Vault\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class KeyUnavailableException extends VaultException
{
    public static function forVersion(string $kekVersion): self
    {
        return new self(sprintf('KEK version %s is unavailable from the configured provider.', $kekVersion));
    }

    public function httpStatus(): int
    {
        return Response::HTTP_SERVICE_UNAVAILABLE;
    }

    public function errorCode(): string
    {
        return 'vault.key_unavailable';
    }

    public function publicMessage(): string
    {
        return 'The key management service is temporarily unavailable. Try again shortly.';
    }
}
