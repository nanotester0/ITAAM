<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/**
 * Identity's public answer to "may this actor reach this asset?".
 *
 * Assignment resolution (direct grants, group grants, expiry) lives with Identity because Identity
 * owns groups. Vault consumes the decision without knowing the rules — so changing the assignment
 * model never touches the Vault module.
 */
interface AccessEvaluator
{
    /**
     * True when the actor holds an unexpired `reveal_credential` assignment to the asset,
     * either directly or through group membership.
     */
    public function canRevealAssetCredentials(string $userId, string $assetId): bool;

    /**
     * True when the actor holds the given permission slug through any of their roles.
     */
    public function hasPermission(string $userId, string $permissionSlug): bool;
}
