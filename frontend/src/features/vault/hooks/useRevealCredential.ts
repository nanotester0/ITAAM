import { useMutation, useQueryClient, type UseMutationResult } from '@tanstack/react-query';
import { revealCredential } from '@/features/vault/api/credentials.api';
import { credentialKeys } from '@/features/vault/api/credentials.keys';
import type { ApiError } from '@/shared/api/errors';
import type { RevealedCredential } from '@/features/vault/types';

interface RevealVariables {
  readonly assetId: string;
  readonly credentialId: string;
}

/**
 * Reveals a credential.
 *
 * Modelled as a MUTATION rather than a query, which is the central caching decision here:
 *
 *  - a query would be cached, refetched on window focus, retried automatically, and replayed from
 *    cache on remount — every one of those would either expose plaintext the user did not ask for
 *    again, or generate audit entries for actions the user never took;
 *  - a mutation runs exactly once per explicit user gesture, which is precisely the semantics of
 *    "reveal this secret" and keeps the audit log an accurate record of human intent.
 *
 * `gcTime: 0` guarantees the plaintext is dropped from React Query's cache the moment the
 * component unmounts, rather than lingering for the default five minutes.
 */
export function useRevealCredential(): UseMutationResult<
  RevealedCredential,
  ApiError,
  RevealVariables
> {
  const queryClient = useQueryClient();

  return useMutation<RevealedCredential, ApiError, RevealVariables>({
    mutationKey: credentialKeys.all,
    mutationFn: ({ assetId, credentialId }) => revealCredential(assetId, credentialId),
    gcTime: 0,
    retry: false, // a failed reveal is an authorization or integrity signal, never transient noise
    onSuccess: () => {
      // The reveal itself is auditable activity; the audit views must not show stale data.
      void queryClient.invalidateQueries({ queryKey: ['audit'] });
    },
  });
}
