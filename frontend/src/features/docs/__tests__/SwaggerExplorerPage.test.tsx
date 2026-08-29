import { screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import SwaggerUI from 'swagger-ui';
import { AppHeader } from '@/app/components/AppHeader';
import { SwaggerExplorerPage } from '@/features/docs/components/SwaggerExplorerPage';
import { OPENAPI_SPEC_PATH } from '@/features/docs/constants';
import { renderWithProviders } from '@/test/renderWithProviders';
import { ROLES } from '@/shared/rbac/permissions';

vi.mock('swagger-ui', () => ({
  default: vi.fn(),
}));

vi.mock('swagger-ui/dist/swagger-ui.css', () => ({}));

describe('SwaggerExplorerPage', () => {
  it('loads Swagger UI for an Administrator', async () => {
    renderWithProviders(<SwaggerExplorerPage />, ROLES.administrator);

    expect(screen.getByRole('heading', { name: /api documentation/i })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /openapi\.yaml/i })).toHaveAttribute(
      'href',
      OPENAPI_SPEC_PATH,
    );
    expect(screen.getByRole('note')).toHaveTextContent(/X-Confirm-Reveal/i);

    await waitFor(() => {
      expect(SwaggerUI).toHaveBeenCalled();
    });
  });

  it('refuses an Auditor without showing the explorer', () => {
    renderWithProviders(<SwaggerExplorerPage />, ROLES.auditor);

    expect(screen.getByRole('alert')).toHaveTextContent(/limited to administrators/i);
    expect(screen.queryByRole('heading', { name: /api documentation/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /openapi\.yaml/i })).not.toBeInTheDocument();
  });

  it('hides the API docs nav item from a Password User', () => {
    renderWithProviders(<AppHeader />, ROLES.passwordUser);

    expect(screen.queryByRole('link', { name: /api docs/i })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: /vault/i })).toBeInTheDocument();
  });

  it('offers the API docs nav item to an Administrator', () => {
    renderWithProviders(<AppHeader />, ROLES.administrator);

    expect(screen.getByRole('link', { name: /api docs/i })).toHaveAttribute('href', '/docs');
  });
});
