import { keepPreviousData, useQuery, type UseQueryResult } from '@tanstack/react-query';
import { apiGet } from '@/shared/api/client';
import type { ApiError } from '@/shared/api/errors';
import type { AssetSummary } from '@/features/assets/types';

export const assetKeys = {
  all: ['assets'] as const,
  search: (term: string) => [...assetKeys.all, 'search', term] as const,
} as const;

interface AssetPayload {
  readonly id: string;
  readonly name: string;
  readonly asset_type: AssetSummary['assetType'];
  readonly environment: AssetSummary['environment'];
  readonly host_address: string | null;
  readonly tags: readonly string[];
  readonly credential_count: number;
  readonly is_assigned_to_viewer: boolean;
}

export async function searchAssets(term: string): Promise<readonly AssetSummary[]> {
  const payload = await apiGet<readonly AssetPayload[]>(
    `/assets?search=${encodeURIComponent(term)}`,
  );

  return payload.map((asset) => ({
    id: asset.id,
    name: asset.name,
    assetType: asset.asset_type,
    environment: asset.environment,
    hostAddress: asset.host_address,
    tags: asset.tags,
    credentialCount: asset.credential_count,
    isAssignedToViewer: asset.is_assigned_to_viewer,
  }));
}

/**
 * Asset metadata is non-secret, so unlike credentials it is safe to cache and to keep on screen
 * while the next search resolves — that is what makes the search feel instant.
 */
export function useAssetSearch(term: string): UseQueryResult<readonly AssetSummary[], ApiError> {
  return useQuery<readonly AssetSummary[], ApiError>({
    queryKey: assetKeys.search(term),
    queryFn: () => searchAssets(term),
    placeholderData: keepPreviousData,
  });
}
