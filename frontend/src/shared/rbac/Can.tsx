import type { ReactNode } from 'react';
import { useHasPermission } from '@/shared/rbac/useCan';
import type { Permission } from '@/shared/rbac/permissions';

interface CanProps {
  readonly permission: Permission;
  readonly children: ReactNode;
  /** Rendered instead of `children` when the permission is absent. Omit to render nothing. */
  readonly fallback?: ReactNode;
}

/**
 * Renders `children` only when the current user holds `permission`.
 *
 * Using a component rather than inline ternaries keeps JSX flat and makes every gated region
 * greppable: `<Can permission=` finds all of them.
 */
export function Can({ permission, children, fallback = null }: CanProps): ReactNode {
  return useHasPermission(permission) ? children : fallback;
}
