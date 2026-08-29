import { useSessionStore } from '@/shared/auth/session.store';
import type { Permission } from '@/shared/rbac/permissions';

/**
 * Declarative permission check for UI gating.
 *
 * This is a UX affordance ONLY. The API re-authorizes every request against the same permission
 * set, so a user who defeats this check by editing client state gains nothing — they receive a
 * 403 and an audit entry. Defense in depth means both layers exist and neither is trusted alone.
 */
export function useCan(): (permission: Permission) => boolean {
  const permissions = useSessionStore((state) => state.permissions);

  return (permission: Permission): boolean => permissions.includes(permission);
}

/**
 * Convenience for the common single-permission case.
 */
export function useHasPermission(permission: Permission): boolean {
  return useSessionStore((state) => state.permissions.includes(permission));
}
