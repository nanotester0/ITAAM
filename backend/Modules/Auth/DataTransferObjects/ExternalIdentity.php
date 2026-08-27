<?php

declare(strict_types=1);

namespace Modules\Auth\DataTransferObjects;

/**
 * A principal authenticated by an external identity provider.
 *
 * Note what is absent: roles and permissions. Those stay local. Accepting a role claim from an IdP
 * would mean a compromised IdP could grant itself administrator rights in the vault.
 */
final readonly class ExternalIdentity
{
    /**
     * @param  string  $subjectIdentifier  the IdP's stable subject (NameID / `sub`), used to link
     *                                     to a local user; never the email, which can be reassigned
     */
    public function __construct(
        public string $providerIdentifier,
        public string $subjectIdentifier,
        public string $email,
        public ?string $displayName,
    ) {
    }
}
