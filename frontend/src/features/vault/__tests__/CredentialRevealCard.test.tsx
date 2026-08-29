import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { CredentialRevealCard } from '@/features/vault/components/CredentialRevealCard';
import type { CredentialSummary } from '@/features/vault/types';
import { ApiError } from '@/shared/api/errors';
import { renderWithProviders } from '@/test/renderWithProviders';
import { ROLES } from '@/shared/rbac/permissions';
import * as credentialsApi from '@/features/vault/api/credentials.api';

const SECRET = 'Tr0ub4dor&3-Core-Switch';

const CREDENTIAL: CredentialSummary = {
  credentialId: 'c1000000-0000-7000-8000-000000000001',
  assetId: 'a1000000-0000-7000-8000-000000000001',
  label: 'Console — enable secret',
  credentialType: 'password',
  usernameHint: 'netadmin',
  isSingleLine: true,
  rotatedAt: '2026-05-14T09:12:00Z',
  expiresAt: null,
};

/**
 * Behaviour-level tests: they drive the component the way a user does and assert on what is
 * visible. No internal state, no implementation details — so a refactor of the hooks keeps them
 * passing while a regression in the security behaviour fails them.
 */
describe('CredentialRevealCard', () => {
  beforeEach(() => {
    vi.spyOn(credentialsApi, 'revealCredential').mockResolvedValue({
      ...CREDENTIAL,
      assetName: 'core-sw-01',
      secret: SECRET,
      revealedAt: new Date().toISOString(),
      autoHideSeconds: 30,
    });
  });

  it('does not show the secret before the user asks for it', () => {
    renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.administrator);

    expect(screen.queryByText(SECRET)).not.toBeInTheDocument();
    expect(screen.getByRole('status', { name: /credential hidden/i })).toBeInTheDocument();
  });

  it('requires an explicit confirmation step before decrypting', async () => {
    const user = userEvent.setup();
    renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.administrator);

    await user.click(screen.getByRole('button', { name: /reveal the credential/i }));

    expect(screen.getByRole('alertdialog')).toBeInTheDocument();
    expect(credentialsApi.revealCredential).not.toHaveBeenCalled();
    expect(screen.queryByText(SECRET)).not.toBeInTheDocument();
  });

  it('reveals the secret once the user confirms', async () => {
    const user = userEvent.setup();
    renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.administrator);

    await user.click(screen.getByRole('button', { name: /reveal the credential/i }));
    await user.click(screen.getByRole('button', { name: /^reveal credential$/i }));

    expect(await screen.findByText(SECRET)).toBeInTheDocument();
    expect(credentialsApi.revealCredential).toHaveBeenCalledWith(
      CREDENTIAL.assetId,
      CREDENTIAL.credentialId,
    );
  });

  it('hides the secret again on request', async () => {
    const user = userEvent.setup();
    renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.administrator);

    await user.click(screen.getByRole('button', { name: /reveal the credential/i }));
    await user.click(screen.getByRole('button', { name: /^reveal credential$/i }));
    await screen.findByText(SECRET);

    await user.click(screen.getByRole('button', { name: /hide the credential/i }));

    expect(screen.queryByText(SECRET)).not.toBeInTheDocument();
  });

  it('auto-hides the secret when the timer elapses', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });

    renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.administrator);

    await user.click(screen.getByRole('button', { name: /reveal the credential/i }));
    await user.click(screen.getByRole('button', { name: /^reveal credential$/i }));
    await screen.findByText(SECRET);

    await act(() => vi.advanceTimersByTimeAsync(31_000));

    await waitFor(() => {
      expect(screen.queryByText(SECRET)).not.toBeInTheDocument();
    });
    vi.useRealTimers();
  });

  it('copies the revealed secret to the clipboard', async () => {
    const user = userEvent.setup();
    renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.administrator);

    await user.click(screen.getByRole('button', { name: /reveal the credential/i }));
    await user.click(screen.getByRole('button', { name: /^reveal credential$/i }));
    await screen.findByText(SECRET);

    await user.click(screen.getByRole('button', { name: /copy the credential/i }));

    await expect(navigator.clipboard.readText()).resolves.toBe(SECRET);
  });

  it('surfaces an authorization failure without exposing anything', async () => {
    vi.spyOn(credentialsApi, 'revealCredential').mockRejectedValue(
      new ApiError('vault.reveal_forbidden', 'forbidden', 403),
    );
    const user = userEvent.setup();
    renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.administrator);

    await user.click(screen.getByRole('button', { name: /reveal the credential/i }));
    await user.click(screen.getByRole('button', { name: /^reveal credential$/i }));

    expect(await screen.findByRole('alert')).toHaveTextContent(/not assigned to this asset/i);
    expect(screen.queryByText(SECRET)).not.toBeInTheDocument();
  });

  describe('RBAC-aware rendering', () => {
    it('offers reveal and copy to a Password User', () => {
      renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.passwordUser);

      expect(screen.getByRole('button', { name: /reveal the credential/i })).toBeInTheDocument();
      expect(screen.getByRole('button', { name: /copy the credential/i })).toBeInTheDocument();
    });

    it('offers neither reveal nor copy to an Auditor', () => {
      renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.auditor);

      expect(
        screen.queryByRole('button', { name: /reveal the credential/i }),
      ).not.toBeInTheDocument();
      expect(
        screen.queryByRole('button', { name: /copy the credential/i }),
      ).not.toBeInTheDocument();
      expect(screen.getByText(/reveal not permitted/i)).toBeInTheDocument();
    });

    it('still shows the Auditor the non-secret metadata', () => {
      renderWithProviders(<CredentialRevealCard credential={CREDENTIAL} />, ROLES.auditor);

      expect(screen.getByText(CREDENTIAL.label)).toBeInTheDocument();
      expect(screen.getByText('netadmin')).toBeInTheDocument();
    });
  });
});
