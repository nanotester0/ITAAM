import axios, { AxiosError, type AxiosInstance } from 'axios';
import { API_ERROR_CODES, ApiError } from '@/shared/api/errors';
import { isErrorEnvelope, type ErrorEnvelope, type SuccessEnvelope } from '@/shared/api/envelope';

/**
 * Relative base URL on purpose: the browser is not the server. Behind a corporate reverse proxy
 * the SPA and the API share an origin, so an absolute host would break the deployment and an
 * absolute `localhost` would be unreachable from the user's machine entirely.
 */
const API_BASE_URL = '/api/v1';

const REQUEST_TIMEOUT_MS = 15_000;

const httpClient: AxiosInstance = axios.create({
  baseURL: API_BASE_URL,
  timeout: REQUEST_TIMEOUT_MS,
  withCredentials: true, // Sanctum session cookie
  headers: { Accept: 'application/json' },
});

/**
 * Normalises every failure into a typed ApiError so callers never inspect Axios internals.
 * One interceptor, one place where error shape is known: DRY, and impossible to forget.
 */
httpClient.interceptors.response.use(
  (response) => response,
  (error: unknown) => Promise.reject(toApiError(error)),
);

function toApiError(error: unknown): ApiError {
  if (!(error instanceof AxiosError)) {
    return new ApiError(API_ERROR_CODES.serverError, 'Unexpected client error', 0);
  }

  const status = error.response?.status ?? 0;
  const body: unknown = error.response?.data;

  return isErrorEnvelope(body)
    ? fromEnvelope(body, status, error.message)
    : new ApiError(API_ERROR_CODES.networkUnavailable, error.message, status);
}

function fromEnvelope(body: ErrorEnvelope, status: number, fallbackMessage: string): ApiError {
  const [first] = body.errors;

  return new ApiError(
    first?.code ?? API_ERROR_CODES.serverError,
    first?.detail ?? first?.title ?? fallbackMessage,
    status,
    body.errors,
  );
}

/**
 * Unwraps the success envelope so feature code works with domain data, not transport shape.
 */
export async function apiGet<TData>(
  path: string,
  headers: Record<string, string> = {},
): Promise<TData> {
  const response = await httpClient.get<SuccessEnvelope<TData>>(path, { headers });

  return response.data.data;
}
