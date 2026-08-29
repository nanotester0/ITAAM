/**
 * swagger-ui 5.32 does not ship public TypeScript types. This declaration is the surface we use
 * and nothing more — so we do not take a dependency on `@types/swagger-ui` (`any` throughout).
 */
declare module 'swagger-ui' {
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
    readonly requestInterceptor?: (request: SwaggerUiRequest) => SwaggerUiRequest;
  }

  export default function SwaggerUI(options: SwaggerUiOptions): unknown;
}

declare module 'swagger-ui/dist/swagger-ui.css';
