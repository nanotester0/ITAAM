export const ASSET_TYPES = ['network_device', 'server', 'cloud_account', 'application'] as const;

export type AssetType = (typeof ASSET_TYPES)[number];

export const ENVIRONMENTS = ['production', 'staging', 'development'] as const;

export type Environment = (typeof ENVIRONMENTS)[number];

export interface AssetSummary {
  readonly id: string;
  readonly name: string;
  readonly assetType: AssetType;
  readonly environment: Environment;
  readonly hostAddress: string | null;
  readonly tags: readonly string[];
  readonly credentialCount: number;
  /** Whether the current user holds a reveal assignment. Drives UI affordances only. */
  readonly isAssignedToViewer: boolean;
}
