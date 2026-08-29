<?php

declare(strict_types=1);

namespace Modules\Vault\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Identity\Contracts\AccessEvaluator;
use Modules\Identity\Enums\Permission;
use Modules\Vault\Models\Credential;

/**
 * Resource-level authorization for stored credentials.
 *
 * Checks permissions, never role names. The specification's matrix is expressed as permission
 * grants in `role_permission`, so adding a role later cannot require editing this class.
 */
final readonly class CredentialPolicy
{
    public function __construct(private AccessEvaluator $access)
    {
    }

    /**
     * Administrators reveal anything. Password Users reveal only what they are assigned —
     * directly or through a group — via an unexpired grant.
     */
    public function reveal(Authenticatable $user, Credential $credential): bool
    {
        $userId = (string) $user->getAuthIdentifier();

        if ($this->access->hasPermission($userId, Permission::RevealAnyCredential->value)) {
            return true;
        }

        $hasRevealGrant = $this->access->hasPermission($userId, Permission::RevealCredential->value);
        $isAssignedToAsset = $this->access->canRevealAssetCredentials($userId, $credential->asset_id);

        return $hasRevealGrant && $isAssignedToAsset;
    }

    /**
     * Metadata is visible to every role including Auditor — it contains no secret material.
     */
    public function viewMetadata(Authenticatable $user, Credential $credential): bool
    {
        return $this->access->hasPermission(
            (string) $user->getAuthIdentifier(),
            Permission::ViewAssetMetadata->value,
        );
    }

    public function create(Authenticatable $user): bool
    {
        return $this->access->hasPermission((string) $user->getAuthIdentifier(), Permission::CreateAsset->value);
    }

    public function update(Authenticatable $user, Credential $credential): bool
    {
        return $this->access->hasPermission((string) $user->getAuthIdentifier(), Permission::UpdateAsset->value);
    }

    public function delete(Authenticatable $user, Credential $credential): bool
    {
        return $this->access->hasPermission((string) $user->getAuthIdentifier(), Permission::DeleteAsset->value);
    }
}
