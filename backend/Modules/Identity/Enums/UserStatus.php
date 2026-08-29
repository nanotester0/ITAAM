<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum UserStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Disabled = 'disabled';
    case Locked = 'locked';

    /**
     * Only an active user may hold a session. Everything else fails closed.
     */
    public function canAuthenticate(): bool
    {
        return $this === self::Active;
    }
}
