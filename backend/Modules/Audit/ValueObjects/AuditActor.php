<?php

declare(strict_types=1);

namespace Modules\Audit\ValueObjects;

/**
 * Immutable snapshot of who performed an action, captured at request time.
 *
 * The username is denormalised deliberately: an audit entry must stay intelligible after the user
 * record is deleted, and joining to `users` would let a later deletion rewrite history.
 */
final readonly class AuditActor
{
    public function __construct(
        public ?string $userId,
        public string $username,
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {
    }

    /**
     * Used for pre-authentication events such as LOGIN_FAILURE against an unknown username.
     */
    public static function anonymous(string $attemptedUsername, ?string $ipAddress, ?string $userAgent): self
    {
        return new self(null, $attemptedUsername, $ipAddress, $userAgent);
    }
}
