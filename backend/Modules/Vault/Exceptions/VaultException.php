<?php

declare(strict_types=1);

namespace Modules\Vault\Exceptions;

use RuntimeException;

/**
 * Base class for every failure originating inside the Vault module.
 *
 * The central exception handler catches this type to guarantee a redacted, envelope-shaped
 * response: no vault failure may ever reach the client as a stack trace.
 */
abstract class VaultException extends RuntimeException
{
    abstract public function httpStatus(): int;

    /**
     * Stable, client-facing error code. Kept separate from the message so the SPA can branch on
     * it without string matching, and so messages stay translatable.
     */
    abstract public function errorCode(): string;

    /**
     * Message safe to return to the client. Never contains key material, ciphertext, or plaintext.
     */
    abstract public function publicMessage(): string;
}
