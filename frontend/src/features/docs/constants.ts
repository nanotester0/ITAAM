/** Same-origin URL of the OpenAPI document. Never an absolute host, never a CDN. */
export const OPENAPI_SPEC_PATH = '/openapi.yaml';

export const APP_PATHS = {
  vault: '/',
  docs: '/docs',
} as const;

export const SWAGGER_DOC_EXPANSION = 'list' as const;

export const SWAGGER_MODEL_DEPTH = 1;
