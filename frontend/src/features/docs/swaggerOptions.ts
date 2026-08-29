import {
  OPENAPI_SPEC_PATH,
  SWAGGER_DOC_EXPANSION,
  SWAGGER_MODEL_DEPTH,
} from '@/features/docs/constants';
import type { Theme } from '@/app/providers/ThemeProvider';

interface SwaggerUiRequest {
  readonly url: string;
  headers: Record<string, string>;
}

interface SwaggerUiOptions {
  readonly domNode: HTMLElement;
  readonly url: string;
  readonly deepLinking: boolean;
  readonly filter: boolean;
  readonly tryItOutEnabled: boolean;
  readonly persistAuthorization: boolean;
  readonly withCredentials: boolean;
  readonly displayRequestDuration: boolean;
  readonly displayOperationId: boolean;
  readonly docExpansion: 'list' | 'full' | 'none';
  readonly defaultModelsExpandDepth: number;
  readonly validatorUrl: string | null;
  readonly syntaxHighlight: {
    readonly activate: boolean;
    readonly theme: 'agate' | 'monokai';
  };
  readonly requestInterceptor: (request: SwaggerUiRequest) => SwaggerUiRequest;
}

/**
 * Builds the Swagger UI constructor options.
 *
 * `validatorUrl: null` is a security control: the default configuration phones
 * `validator.swagger.io`, which is forbidden behind a corporate proxy and would leak the
 * contract (including the reveal path) to a third party.
 *
 * `persistAuthorization: false` — a token in localStorage next to a vault is an XSS gift.
 */
export function buildSwaggerOptions(domNode: HTMLElement, theme: Theme): SwaggerUiOptions {
  return {
    domNode,
    url: OPENAPI_SPEC_PATH,
    deepLinking: true,
    filter: true,
    tryItOutEnabled: true,
    persistAuthorization: false,
    withCredentials: true,
    displayRequestDuration: true,
    displayOperationId: true,
    docExpansion: SWAGGER_DOC_EXPANSION,
    defaultModelsExpandDepth: SWAGGER_MODEL_DEPTH,
    validatorUrl: null,
    syntaxHighlight: {
      activate: true,
      theme: theme === 'dark' ? 'monokai' : 'agate',
    },
    requestInterceptor: passThrough,
  };
}

function passThrough(request: SwaggerUiRequest): SwaggerUiRequest {
  return request;
}
