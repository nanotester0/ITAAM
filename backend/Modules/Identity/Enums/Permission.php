<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

/**
 * Permission slugs seeded into `permissions.slug` and mirrored by the frontend union type in
 * `frontend/src/shared/rbac/permissions.ts`.
 *
 * Roles are labels; permissions are the unit of authorization. Policies check permissions, never
 * role names, so introducing a role never requires touching a policy.
 */
enum Permission: string
{
    case ManageUsers = 'identity.user.manage';
    case ManageRoles = 'identity.role.manage';

    case CreateAsset = 'asset.create';
    case UpdateAsset = 'asset.update';
    case DeleteAsset = 'asset.delete';
    case ViewAssetMetadata = 'asset.metadata.view';

    /** Reveal a credential the actor is explicitly assigned to. */
    case RevealCredential = 'vault.credential.reveal';

    /** Reveal any credential regardless of assignment. Administrators only. */
    case RevealAnyCredential = 'vault.credential.reveal_any';

    case CopyCredential = 'vault.credential.copy';

    case ViewAuditLog = 'audit.log.view';
    case ExportAuditLog = 'audit.log.export';

    case ManageSystemSettings = 'system.settings.manage';
    case ManageLocales = 'i18n.locale.manage';
}
