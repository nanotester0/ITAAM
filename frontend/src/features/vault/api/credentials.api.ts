import { apiGet } from '@/shared/api/client';
import type { CredentialSummary, RevealedCredential } from '@/features/vault/types';

/**
 * Signals deliberate user intent. The backend requires this header so that a reveal — which
 * decrypts a secret and writes an audit entry — can never be triggered by a link prefetch, a
 * browser speculative GET, or a chat-client URL preview.
 */
const CONFIRM_REVEAL_HEADER = 'X-Confirm-Reveal';

interface CredentialSummaryPayload {
  readonly credential_id: string;
  readonly asset_id: string;
  readonly label: string;
  readonly credential_type: CredentialSummary['credentialType'];
  readonly username_hint: string | null;
  readonly is_single_line: boolean;
  readonly rotated_at: string | null;
  readonly expires_at: string | null;
}

interface RevealedCredentialPayload extends CredentialSummaryPayload {
  readonly asset_name: string;
  readonly secret: string;
  readonly revealed_at: string;
  readonly auto_hide_seconds: number;
}

/**
 * Lists the credentials attached to an asset. The response contains no secret material — that is
 * a property of the endpoint, not of this function.
 */
export async function fetchCredentialsForAsset(
  assetId: string,
): Promise<readonly CredentialSummary[]> {
  const payload = await apiGet<readonly CredentialSummaryPayload[]>(
    `/assets/${assetId}/credentials`,
  );

  return payload.map(toCredentialSummary);
}

/**
 * Reveals one credential. Every successful call produces an immutable audit entry server-side.
 */
export async function revealCredential(
  assetId: string,
  credentialId: string,
): Promise<RevealedCredential> {
  const payload = await apiGet<RevealedCredentialPayload>(
    `/assets/${assetId}/credentials/${credentialId}/reveal`,
    { [CONFIRM_REVEAL_HEADER]: 'true' },
  );

  return {
    ...toCredentialSummary(payload),
    assetName: payload.asset_name,
    secret: payload.secret,
    revealedAt: payload.revealed_at,
    autoHideSeconds: payload.auto_hide_seconds,
  };
}

/** Single place where the API's snake_case crosses into the app's camelCase. */
function toCredentialSummary(payload: CredentialSummaryPayload): CredentialSummary {
  return {
    credentialId: payload.credential_id,
    assetId: payload.asset_id,
    label: payload.label,
    credentialType: payload.credential_type,
    usernameHint: payload.username_hint,
    isSingleLine: payload.is_single_line,
    rotatedAt: payload.rotated_at,
    expiresAt: payload.expires_at,
  };
}
