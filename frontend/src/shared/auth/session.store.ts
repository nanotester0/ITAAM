import { create } from 'zustand';
import type { Permission, Role } from '@/shared/rbac/permissions';

export interface SessionUser {
  readonly id: string;
  readonly username: string;
  readonly displayName: string;
  readonly role: Role;
  readonly preferredLocale: string;
}

interface SessionState {
  readonly user: SessionUser | null;
  readonly permissions: readonly Permission[];
  readonly isAuthenticated: boolean;
  readonly signIn: (user: SessionUser, permissions: readonly Permission[]) => void;
  readonly signOut: () => void;
}

/**
 * Client state is limited to identity and UI preferences, exactly as specified.
 *
 * Deliberately NOT persisted to localStorage: the session lives in an httpOnly cookie managed by
 * Sanctum, and mirroring identity into web storage would hand it to any successful XSS. On reload
 * the SPA re-derives this from `GET /api/v1/auth/session`.
 */
export const useSessionStore = create<SessionState>((set) => ({
  user: null,
  permissions: [],
  isAuthenticated: false,

  signIn: (user, permissions) => {
    set({ user, permissions, isAuthenticated: true });
  },
  signOut: () => {
    set({ user: null, permissions: [], isAuthenticated: false });
  },
}));
