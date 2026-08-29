import { BrowserRouter, Navigate, Route, Routes } from 'react-router';
import { AppHeader } from '@/app/components/AppHeader';
import { SwaggerExplorerPage } from '@/features/docs/components/SwaggerExplorerPage';
import { APP_PATHS } from '@/features/docs/constants';
import { VaultWorkspace } from '@/features/vault/components/VaultWorkspace';

/**
 * Composition root for routes. The header is lifted out of the vault workspace so the Swagger
 * explorer shares the same chrome (locale, theme, role) without duplicating it.
 */
export function AppRouter() {
  return (
    <BrowserRouter>
      <div className="flex h-dvh flex-col bg-[var(--color-canvas)]">
        <AppHeader />
        <div className="min-h-0 flex-1 overflow-hidden">
          <Routes>
            <Route path={APP_PATHS.vault} element={<VaultWorkspace />} />
            <Route path={APP_PATHS.docs} element={<SwaggerExplorerPage />} />
            <Route path="*" element={<Navigate to={APP_PATHS.vault} replace />} />
          </Routes>
        </div>
      </div>
    </BrowserRouter>
  );
}
