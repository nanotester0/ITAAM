/**
 * Error codes returned in the API envelope's `errors[].code` field.
 * Mirrors the backend exception `errorCode()` values.
 */
export const API_ERROR_CODES = {
  unauthenticated: 'auth.unauthenticated',
  forbidden: 'auth.forbidden',
  revealForbidden: 'vault.reveal_forbidden',
  credentialNotFound: 'vault.credential_not_found',
  decryptionFailed: 'vault.decryption_failed',
  keyUnavailable: 'vault.key_unavailable',
  rateLimited: 'http.rate_limited',
  validationFailed: 'validation.failed',
  serverError: 'server.error',
  networkUnavailable: 'client.network_unavailable',
} as const;

export type ApiErrorCode = (typeof API_ERROR_CODES)[keyof typeof API_ERROR_CODES];

export interface ApiErrorDetail {
  readonly code: string;
  readonly title: string;
  readonly detail?: string;
  readonly source?: { readonly pointer?: string };
}

/**
 * A typed error carrying the server's stable error code.
 *
 * Components branch on `code`, never on the human-readable message — messages are translated and
 * may change, codes are contract.
 */
export class ApiError extends Error {
  readonly code: string;
  readonly status: number;
  readonly details: readonly ApiErrorDetail[];

  constructor(
    code: string,
    message: string,
    status: number,
    details: readonly ApiErrorDetail[] = [],
  ) {
    super(message);
    this.name = 'ApiError';
    this.code = code;
    this.status = status;
    this.details = details;
  }
}
