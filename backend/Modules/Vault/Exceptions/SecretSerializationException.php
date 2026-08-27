<?php

declare(strict_types=1);

namespace Modules\Vault\Exceptions;

use LogicException;

/**
 * Thrown when something attempts to serialise a SecretString — queue payload, cache entry,
 * session, or JSON response outside the sanctioned resource.
 */
final class SecretSerializationException extends LogicException
{
    public function __construct()
    {
        parent::__construct('A SecretString may never be serialised. Expose it explicitly instead.');
    }
}
