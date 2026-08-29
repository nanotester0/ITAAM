import type { Connect, Plugin } from 'vite';
import { dispatch } from './dispatch.ts';

/**
 * Dev-only mock of the ITAAM API.
 *
 * Implemented as Vite server middleware rather than in the browser, so no mocking code can
 * ever reach the production bundle, and the SPA (and Swagger UI) keep calling relative
 * `/api/v1/...` URLs exactly as they will in production behind a reverse proxy.
 *
 * It reproduces the real contract — envelope shape, error codes, `X-Confirm-Reveal`,
 * `Cache-Control: no-store`, and the RBAC denial for unassigned assets.
 */

const API_PREFIX = '/api/v1';

const ARTIFICIAL_LATENCY_MS = 260;

export function apiMockPlugin(): Plugin {
  return {
    name: 'itaam-api-mock',
    apply: 'serve',
    configureServer(server) {
      server.middlewares.use(API_PREFIX, handleRequest);
    },
  };
}

const handleRequest: Connect.NextHandleFunction = (request, response, next) => {
  const url = new URL(request.url ?? '/', 'http://localhost');
  const segments = url.pathname.split('/').filter(Boolean);

  setTimeout(() => {
    const handled = dispatch({
      method: request.method ?? 'GET',
      segments,
      url,
      request,
      response,
    });

    if (!handled) {
      next();
    }
  }, ARTIFICIAL_LATENCY_MS);
};
