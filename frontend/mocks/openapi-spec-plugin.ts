import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import type { Plugin } from 'vite';

/**
 * Serves `api/openapi.yaml` at `/openapi.yaml` in dev and emits it into the production bundle.
 *
 * One file remains the source of truth. Copying the spec into `frontend/public/` would drift.
 * Cache-Control is no-store: a cached contract next to a changed API is how clients go blind.
 */
export const OPENAPI_SPEC_URL = '/openapi.yaml';

const SPEC_PATH = fileURLToPath(new URL('../../api/openapi.yaml', import.meta.url));

const YAML_CONTENT_TYPE = 'application/yaml; charset=utf-8';

export function openApiSpecPlugin(): Plugin {
  return {
    name: 'itaam-openapi-spec',

    configureServer(server) {
      server.middlewares.use((request, response, next) => {
        if (requestUrlPath(request.url) !== OPENAPI_SPEC_URL) {
          next();

          return;
        }

        response.statusCode = 200;
        response.setHeader('Content-Type', YAML_CONTENT_TYPE);
        response.setHeader('Cache-Control', 'no-store, no-cache, max-age=0, must-revalidate');
        response.end(readFileSync(SPEC_PATH));
      });
    },

    generateBundle() {
      this.emitFile({
        type: 'asset',
        fileName: 'openapi.yaml',
        source: readFileSync(SPEC_PATH),
      });
    },
  };
}

function requestUrlPath(url: string | undefined): string {
  if (url === undefined) {
    return '';
  }

  return url.split('?')[0] ?? '';
}
