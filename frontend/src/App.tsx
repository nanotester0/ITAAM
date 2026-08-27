import { useEffect } from 'react';
import { VaultWorkspace } from '@/features/vault/components/VaultWorkspace';
import { DEMO_USER, PERMISSION_SETS_BY_ROLE } from '@/demo/demoSession';
import { useSessionStore } from '@/shared/auth/session.store';

/**
 * In the real application the router mounts authenticated routes behind a session guard that
 * resolves the user from `GET /api/v1/auth/session`. This preview seeds the store directly so the
 * credential retrieval flow can be exercised without an auth backend.
 */
export function App() {
  const signIn = useSessionStore((state) => state.signIn);

  useEffect(() => {
    signIn(DEMO_USER, PERMISSION_SETS_BY_ROLE[DEMO_USER.role]);
  }, [signIn]);

  return <VaultWorkspace />;
}
