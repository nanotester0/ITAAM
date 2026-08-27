/**
 * Query-key factory for the Vault feature.
 *
 * Centralising keys means invalidation is refactor-safe and no stringly-typed array is duplicated
 * across files. `as const` gives each key a literal tuple type, so a typo fails to compile.
 */
export const credentialKeys = {
  all: ['credentials'] as const,
  listForAsset: (assetId: string) => [...credentialKeys.all, 'list', assetId] as const,
} as const;
