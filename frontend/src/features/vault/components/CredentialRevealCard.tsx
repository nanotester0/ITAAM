import { Check, Copy, Eye, EyeOff, ShieldAlert, TriangleAlert } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AutoHideProgress } from '@/features/vault/components/AutoHideProgress';
import { CredentialValue } from '@/features/vault/components/CredentialValue';
import { useAutoHideTimer } from '@/features/vault/hooks/useAutoHideTimer';
import { useRevealCredential } from '@/features/vault/hooks/useRevealCredential';
import type { CredentialSummary } from '@/features/vault/types';
import { API_ERROR_CODES } from '@/shared/api/errors';
import { Badge } from '@/shared/components/ui/Badge';
import { Button } from '@/shared/components/ui/Button';
import { Spinner } from '@/shared/components/ui/Spinner';
import { useClipboard } from '@/shared/hooks/useClipboard';
import { formatDateTime } from '@/shared/lib/format';
import { Can } from '@/shared/rbac/Can';
import { PERMISSIONS } from '@/shared/rbac/permissions';
import { useCan } from '@/shared/rbac/useCan';

interface CredentialRevealCardProps {
  readonly credential: CredentialSummary;
}

/**
 * The credential retrieval UI: confirm → reveal → auto-hide.
 *
 * The secret lives in local component state and nowhere else — not in the query cache
 * (`gcTime: 0`), not in Zustand, not in web storage. Unmounting the card destroys it.
 */
export function CredentialRevealCard({ credential }: CredentialRevealCardProps) {
  const { t } = useTranslation(['vault', 'common']);
  const can = useCan();

  const [secret, setSecret] = useState<string | null>(null);
  const [isConfirming, setIsConfirming] = useState(false);

  const hide = useCallback(() => {
    setSecret(null);
  }, []);

  const timer = useAutoHideTimer(hide);
  const reveal = useRevealCredential();
  const clipboard = useClipboard();

  // Navigating away must not leave a secret rendered behind a route transition.
  useEffect(() => hide, [hide]);

  const isRevealable = can(PERMISSIONS.revealCredential) || can(PERMISSIONS.revealAnyCredential);
  const isVisible = secret !== null;

  const handleConfirmedReveal = useCallback(() => {
    setIsConfirming(false);

    // `mutate` with callbacks rather than `mutateAsync`: a denied reveal is an expected outcome
    // that belongs in the error UI, not an unhandled promise rejection.
    reveal.mutate(
      { assetId: credential.assetId, credentialId: credential.credentialId },
      {
        onSuccess: (revealed) => {
          setSecret(revealed.secret);
          timer.start(revealed.autoHideSeconds);
        },
      },
    );
  }, [credential.assetId, credential.credentialId, reveal, timer]);

  const handleHide = useCallback(() => {
    timer.cancel();
    hide();
  }, [hide, timer]);

  const handleCopy = useCallback(() => {
    if (secret === null) {
      return;
    }

    void clipboard.copy(secret);
  }, [clipboard, secret]);

  return (
    <article
      className="surface-card p-4"
      aria-labelledby={`credential-label-${credential.credentialId}`}
    >
      <header className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <h3
            id={`credential-label-${credential.credentialId}`}
            className="truncate text-sm font-semibold text-[var(--color-text)]"
          >
            {credential.label}
          </h3>
          <p className="mt-0.5 truncate text-xs text-[var(--color-text-muted)]">
            {credential.usernameHint ?? t('vault:reveal.noUsername')}
          </p>
        </div>

        <Badge tone={isVisible ? 'warning' : 'neutral'}>
          {t(`vault:credentialType.${credential.credentialType}`)}
        </Badge>
      </header>

      <div className="mt-3 space-y-2">
        <CredentialValue value={secret} isSingleLine={credential.isSingleLine} />

        {timer.isRunning ? (
          <AutoHideProgress
            secondsRemaining={timer.secondsRemaining}
            elapsedFraction={timer.elapsedFraction}
          />
        ) : null}

        {reveal.isError ? <RevealError code={reveal.error.code} /> : null}
      </div>

      <footer className="mt-3 flex flex-wrap items-center justify-between gap-2">
        <RotationNote rotatedAt={credential.rotatedAt} />

        <div className="flex items-center gap-2">
          <Can permission={PERMISSIONS.copyCredential}>
            <Button
              size="sm"
              variant="ghost"
              onClick={handleCopy}
              disabled={!isVisible}
              aria-label={t('vault:reveal.copyAriaLabel', { label: credential.label })}
            >
              {clipboard.hasCopied ? (
                <Check className="size-3.5 text-[var(--color-success)]" aria-hidden="true" />
              ) : (
                <Copy className="size-3.5" aria-hidden="true" />
              )}
              {clipboard.hasCopied ? t('common:action.copied') : t('common:action.copy')}
            </Button>
          </Can>

          {isRevealable ? (
            <RevealButton
              isVisible={isVisible}
              isPending={reveal.isPending}
              label={credential.label}
              onHide={handleHide}
              onRequestReveal={() => {
                setIsConfirming(true);
              }}
            />
          ) : (
            <NoAccessNotice />
          )}
        </div>
      </footer>

      {isConfirming ? (
        <ConfirmRevealPrompt
          label={credential.label}
          onCancel={() => {
            setIsConfirming(false);
          }}
          onConfirm={handleConfirmedReveal}
        />
      ) : null}
    </article>
  );
}

function RotationNote({ rotatedAt }: { readonly rotatedAt: string | null }) {
  const { t, i18n } = useTranslation('vault');

  return (
    <p className="text-[11px] text-[var(--color-text-subtle)]">
      {rotatedAt === null
        ? t('reveal.neverRotated')
        : t('reveal.rotatedOn', { date: formatDateTime(rotatedAt, i18n.language) })}
    </p>
  );
}

interface RevealButtonProps {
  readonly isVisible: boolean;
  readonly isPending: boolean;
  readonly label: string;
  readonly onHide: () => void;
  readonly onRequestReveal: () => void;
}

function RevealButton({ isVisible, isPending, label, onHide, onRequestReveal }: RevealButtonProps) {
  const { t } = useTranslation(['vault', 'common']);

  if (isPending) {
    return (
      <Button size="sm" variant="primary" disabled>
        <Spinner label={t('common:state.loading')} />
        {t('vault:reveal.decrypting')}
      </Button>
    );
  }

  if (isVisible) {
    return (
      <Button
        size="sm"
        variant="secondary"
        onClick={onHide}
        aria-label={t('vault:reveal.hideAriaLabel', { label })}
      >
        <EyeOff className="size-3.5" aria-hidden="true" />
        {t('vault:reveal.hide')}
      </Button>
    );
  }

  return (
    <Button
      size="sm"
      variant="primary"
      onClick={onRequestReveal}
      aria-label={t('vault:reveal.showAriaLabel', { label })}
    >
      <Eye className="size-3.5" aria-hidden="true" />
      {t('vault:reveal.show')}
    </Button>
  );
}

interface ConfirmRevealPromptProps {
  readonly label: string;
  readonly onCancel: () => void;
  readonly onConfirm: () => void;
}

/**
 * Explicit second step before decryption.
 *
 * It exists because revealing is not a free read: it decrypts a secret and writes a permanent
 * audit entry attributable to this user. The confirmation makes that consequence visible, and
 * makes an accidental click impossible to mistake for intent.
 */
function ConfirmRevealPrompt({ label, onCancel, onConfirm }: ConfirmRevealPromptProps) {
  const { t } = useTranslation(['vault', 'common']);

  return (
    <div
      role="alertdialog"
      aria-modal="false"
      aria-labelledby="confirm-reveal-title"
      className="mt-3 rounded-[var(--radius-control)] border border-[var(--color-warning)]/40 bg-[var(--color-warning-surface)] p-3"
    >
      <div className="flex items-start gap-2">
        <TriangleAlert
          className="mt-0.5 size-4 shrink-0 text-[var(--color-warning)]"
          aria-hidden="true"
        />
        <div className="min-w-0 flex-1">
          <p id="confirm-reveal-title" className="text-xs font-medium text-[var(--color-text)]">
            {t('vault:reveal.confirmTitle', { label })}
          </p>
          <p className="mt-1 text-xs text-[var(--color-text-muted)]">
            {t('vault:reveal.confirmBody')}
          </p>
        </div>
      </div>

      <div className="mt-3 flex justify-end gap-2">
        <Button size="sm" variant="ghost" onClick={onCancel}>
          {t('common:action.cancel')}
        </Button>
        <Button size="sm" variant="primary" onClick={onConfirm} autoFocus>
          {t('vault:reveal.confirmAction')}
        </Button>
      </div>
    </div>
  );
}

function RevealError({ code }: { readonly code: string }) {
  const { t } = useTranslation('vault');
  const isForbidden = code === API_ERROR_CODES.revealForbidden;

  return (
    <p
      role="alert"
      className="flex items-center gap-1.5 rounded-[var(--radius-control)] bg-[var(--color-danger-surface)] px-2.5 py-2 text-xs text-[var(--color-danger)]"
    >
      <ShieldAlert className="size-3.5 shrink-0" aria-hidden="true" />
      {isForbidden ? t('errors.vault.reveal_forbidden') : t(`errors.${code}`, t('errors.generic'))}
    </p>
  );
}

function NoAccessNotice() {
  const { t } = useTranslation('vault');

  return (
    <span className="text-xs text-[var(--color-text-subtle)]">{t('reveal.noPermission')}</span>
  );
}
