<?php

declare(strict_types=1);

namespace Modules\Vault\Enums;

/**
 * Abilities checked against CredentialPolicy.
 *
 * A backed enum rather than string literals so that a typo in `Gate::authorize()` is a fatal
 * error at the call site instead of a silently denied (or worse, silently allowed) check.
 */
enum CredentialAbility: string
{
    case Reveal = 'reveal';
    case ViewMetadata = 'viewMetadata';
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
}
