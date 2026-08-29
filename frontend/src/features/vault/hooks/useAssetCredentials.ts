import { useQuery, type UseQueryResult } from '@tanstack/react-query';
import { fetchCredentialsForAsset } from '@/features/vault/api/credentials.api';
import { credentialKeys } from '@/features/vault/api/credentials.keys';
import type { CredentialSummary } from '@/features/vault/types';
import type { ApiError } from '@/shared/api/errors';

/**
 * Credential METADATA for an asset — labels, types, rotation dates. No secret material, so normal
 * query caching applies. The distinction between this hook and `useRevealCredential` is the whole
 * caching strategy: metadata is cached, plaintext is never cached.
 */
export function useAssetCredentials(
  assetId: string | null,
): UseQueryResult<readonly CredentialSummary[], ApiError> {
  return useQuery<readonly CredentialSummary[], ApiError>({
    queryKey: credentialKeys.listForAsset(assetId ?? ''),
    queryFn: () => fetchCredentialsForAsset(assetId as string),
    enabled: assetId !== null,
  });
}
