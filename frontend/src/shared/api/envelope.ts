/**
 * The API envelope, matching `App\Support\ApiEnvelope` on the backend and documented in
 * `api/openapi.yaml`.
 */
export interface SuccessEnvelope<TData> {
  readonly data: TData;
  readonly meta: Record<string, unknown>;
}

export interface ErrorEnvelope {
  readonly errors: readonly {
    readonly code: string;
    readonly title: string;
    readonly detail?: string;
    readonly source?: { readonly pointer?: string };
  }[];
  readonly meta: Record<string, unknown>;
}

export function isErrorEnvelope(body: unknown): body is ErrorEnvelope {
  return typeof body === 'object' && body !== null && Array.isArray((body as ErrorEnvelope).errors);
}
