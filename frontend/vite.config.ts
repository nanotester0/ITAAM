import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';
import { apiMockPlugin } from './mocks/api-mock-plugin.ts';
import { openApiSpecPlugin } from './mocks/openapi-spec-plugin.ts';

/**
 * The mock API runs as dev-server middleware rather than in the browser, so no mocking code can
 * reach the production bundle, and the SPA always calls relative `/api/...` URLs — which is what
 * lets it work unchanged behind a corporate reverse proxy.
 */
export default defineConfig({
  plugins: [react(), tailwindcss(), apiMockPlugin(), openApiSpecPlugin()],

  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },

  server: {
    host: '0.0.0.0',
    port: 5173,
    allowedHosts: true,
  },

  build: {
    // Production bundles ship no source maps: they would map straight onto the authorization
    // and reveal logic, and there is no external error-reporting service to consume them.
    sourcemap: false,
  },

  test: {
    environment: 'jsdom',
    globals: true,
    setupFiles: ['./src/test/setup.ts'],
    css: true,
  },
});
