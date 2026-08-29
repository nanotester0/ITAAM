<?php

declare(strict_types=1);

namespace Modules\Audit\Enums;

/**
 * The closed set of security-relevant actions. Persisted to `audit_logs.action`.
 *
 * Adding a case here is the only way to introduce a new audited action, which makes the audit
 * surface reviewable in a single file rather than scattered across string literals.
 */
enum AuditAction: string
{
    case CredentialViewed = 'CREDENTIAL_VIEWED';
    case CredentialCreated = 'CREDENTIAL_CREATED';
    case CredentialUpdated = 'CREDENTIAL_UPDATED';
    case CredentialDeleted = 'CREDENTIAL_DELETED';

    case AssetCreated = 'ASSET_CREATED';
    case AssetUpdated = 'ASSET_UPDATED';
    case AssetDeleted = 'ASSET_DELETED';
    case AssetAssignmentGranted = 'ASSET_ASSIGNMENT_GRANTED';
    case AssetAssignmentRevoked = 'ASSET_ASSIGNMENT_REVOKED';

    case LoginSuccess = 'LOGIN_SUCCESS';
    case LoginFailure = 'LOGIN_FAILURE';
    case LogoutPerformed = 'LOGOUT_PERFORMED';
    case MfaEnabled = 'MFA_ENABLED';
    case MfaDisabled = 'MFA_DISABLED';
    case MfaChallengeFailed = 'MFA_CHALLENGE_FAILED';

    case UserCreated = 'USER_CREATED';
    case UserDeactivated = 'USER_DEACTIVATED';
    case UserLocked = 'USER_LOCKED';
    case UserUnlocked = 'USER_UNLOCKED';
    case RoleChanged = 'ROLE_CHANGED';

    case ExportPerformed = 'EXPORT_PERFORMED';
    case SettingChanged = 'SETTING_CHANGED';
    case LocaleChanged = 'LOCALE_CHANGED';
    case KekRotated = 'KEK_ROTATED';

    /**
     * Actions that must be written inside the request transaction rather than queued.
     *
     * Rationale: if Redis is unavailable a queued write is lost. A credential reveal that is not
     * logged is a silent compliance failure, so for this action alone we pay the synchronous
     * write cost. Security outranks performance.
     */
    public function requiresSynchronousWrite(): bool
    {
        return $this === self::CredentialViewed;
    }
}
