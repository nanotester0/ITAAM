/**
 * Permission slugs, mirroring `Modules\Identity\Enums\Permission` on the backend.
 *
 * A union type rather than strings: a typo becomes a compile error instead of a silently hidden
 * button. Kept in `shared/` because every feature gates on it.
 */
export const PERMISSIONS = {
  manageUsers: 'identity.user.manage',
  manageRoles: 'identity.role.manage',
  createAsset: 'asset.create',
  updateAsset: 'asset.update',
  deleteAsset: 'asset.delete',
  viewAssetMetadata: 'asset.metadata.view',
  revealCredential: 'vault.credential.reveal',
  revealAnyCredential: 'vault.credential.reveal_any',
  copyCredential: 'vault.credential.copy',
  viewAuditLog: 'audit.log.view',
  exportAuditLog: 'audit.log.export',
  manageSystemSettings: 'system.settings.manage',
  manageLocales: 'i18n.locale.manage',
} as const;

export type Permission = (typeof PERMISSIONS)[keyof typeof PERMISSIONS];

export const ROLES = {
  administrator: 'administrator',
  passwordUser: 'password_user',
  auditor: 'auditor',
} as const;

export type Role = (typeof ROLES)[keyof typeof ROLES];
