<?php

declare(strict_types=1);

namespace Modules\Vault\Exceptions;

use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticated decryption failed: the tag did not verify, or the payload is malformed.
 *
 * This is always treated as a potential integrity attack, never as a routine error. The handler
 * logs it at critical severity with the credential id (never the ciphertext) and alerts.
 */
final class DecryptionFailedException extends VaultException
{
    public static function authenticationTagMismatch(): self
    {
        return new self('AES-256-GCM authentication tag verification failed.');
    }

    public static function duringEncryption(): self
    {
        return new self('AES-256-GCM encryption did not produce ciphertext.');
    }

    public function httpStatus(): int
    {
        return Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    public function errorCode(): string
    {
        return 'vault.decryption_failed';
    }

    public function publicMessage(): string
    {
        return 'The credential could not be decrypted. This incident has been recorded.';
    }
}
