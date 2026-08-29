import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, type RenderResult } from '@testing-library/react';
import type { ReactElement, ReactNode } from 'react';
import { I18nextProvider } from 'react-i18next';
import { MemoryRouter } from 'react-router';
import { ThemeProvider } from '@/app/providers/ThemeProvider';
import i18n from '@/shared/i18n';
import { useSessionStore } from '@/shared/auth/session.store';
import { PERMISSION_SETS_BY_ROLE, DEMO_USER } from '@/demo/demoSession';
import type { Role } from '@/shared/rbac/permissions';

/**
 * Mounts a component inside the same provider stack the application uses, with a session for the
 * given role. Tests then assert on behaviour a user can observe — never on internal state.
 */
export function renderWithProviders(ui: ReactElement, role: Role): RenderResult {
  useSessionStore.getState().signIn({ ...DEMO_USER, role }, PERMISSION_SETS_BY_ROLE[role]);

  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });

  function Wrapper({ children }: { readonly children: ReactNode }) {
    return (
      <MemoryRouter>
        <I18nextProvider i18n={i18n}>
          <ThemeProvider>
            <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
          </ThemeProvider>
        </I18nextProvider>
      </MemoryRouter>
    );
  }

  return render(ui, { wrapper: Wrapper });
}
