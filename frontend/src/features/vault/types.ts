/**
 * Domain types for the Vault feature.
 *
 * These mirror `RevealedCredentialResource` and `CredentialSummaryResource`. In the real project
 * they are generated from `api/openapi.yaml` into `shared/api/schema.d.ts` and re-exported here,
 * so the contract cannot drift; they are written out in full for readability of this example.
 */

export const CREDENTIAL_TYPES = ['password', 'api_key', 'ssh_private_key', 'certificate'] as const;

export type CredentialType = (typeof CREDENTIAL_TYPES)[number];

/** Non-secret projection. Returned by list and detail endpoints. */
export interface CredentialSummary {
  readonly credentialId: string;
  readonly assetId: string;
  readonly label: string;
  readonly credentialType: CredentialType;
  readonly usernameHint: string | null;
  readonly isSingleLine: boolean;
  readonly rotatedAt: string | null;
  readonly expiresAt: string | null;
}

/**
 * The ONLY shape carrying plaintext. Returned exclusively by the reveal endpoint.
 *
 * `autoHideSeconds` is server-driven rather than a client constant: the auto-hide window is an
 * administrator-configurable security setting, so the client must not decide it.
 */
export interface RevealedCredential {
  readonly credentialId: string;
  readonly assetId: string;
  readonly assetName: string;
  readonly label: string;
  readonly credentialType: CredentialType;
  readonly usernameHint: string | null;
  readonly secret: string;
  readonly revealedAt: string;
  readonly autoHideSeconds: number;
}
