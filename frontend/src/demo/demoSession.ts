import { PERMISSIONS, ROLES, type Permission, type Role } from '@/shared/rbac/permissions';
import type { SessionUser } from '@/shared/auth/session.store';

/**
 * Demonstration session data for the preview build.
 *
 * Isolated in `@/demo` so it is trivially removable: in the real deployment these permission sets
 * come from `GET /api/v1/auth/session`, which reads them from `role_permission`. The values here
 * mirror the specification's permission matrix exactly so the RBAC gating can be exercised live.
 */
export const PERMISSION_SETS_BY_ROLE: Record<Role, readonly Permission[]> = {
  [ROLES.administrator]: Object.values(PERMISSIONS),
  [ROLES.passwordUser]: [
    PERMISSIONS.viewAssetMetadata,
    PERMISSIONS.revealCredential,
    PERMISSIONS.copyCredential,
  ],
  [ROLES.auditor]: [
    PERMISSIONS.viewAssetMetadata,
    PERMISSIONS.viewAuditLog,
    PERMISSIONS.exportAuditLog,
  ],
};

export const DEMO_USER: SessionUser = {
  id: '0192f0c1-0000-7000-8000-00000000a001',
  username: 'a.rahimi',
  displayName: 'Ava Rahimi',
  role: ROLES.administrator,
  preferredLocale: 'en',
};
