import { BookOpen } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { SwaggerUiMount } from '@/features/docs/components/SwaggerUiMount';
import { OPENAPI_SPEC_PATH } from '@/features/docs/constants';
import { PERMISSIONS } from '@/shared/rbac/permissions';
import { useHasPermission } from '@/shared/rbac/useCan';

/**
 * In-app OpenAPI explorer.
 *
 * Gated on `system.settings.manage` (Administrators). The contract is not secret, but
 * Try it out on `revealCredential` decrypts a credential and writes an audit entry — that
 * is not an Auditor or Password User action.
 */
export function SwaggerExplorerPage() {
  const canOpenDocs = useHasPermission(PERMISSIONS.manageSystemSettings);

  if (!canOpenDocs) {
    return <DocsForbidden />;
  }

  return <DocsWorkspace />;
}

function DocsWorkspace() {
  const { t } = useTranslation('docs');

  return (
    <div className="flex h-full min-h-0 flex-col">
      <header className="shrink-0 border-b border-[var(--color-border)] bg-[var(--color-surface)] px-5 py-4">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <h1 className="text-base font-semibold text-[var(--color-text)]">{t('title')}</h1>
            <p className="mt-1 text-xs text-[var(--color-text-muted)]">{t('subtitle')}</p>
          </div>
          <a
            href={OPENAPI_SPEC_PATH}
            className="text-xs font-medium text-[var(--color-accent)] hover:underline"
          >
            {t('specLink')}
          </a>
        </div>
        <p role="note" className="mt-3 max-w-3xl text-xs text-[var(--color-warning)]">
          {t('revealWarning')}
        </p>
      </header>
      <div className="min-h-0 flex-1">
        <SwaggerUiMount />
      </div>
    </div>
  );
}

function DocsForbidden() {
  const { t } = useTranslation('docs');

  return (
    <div className="flex h-full flex-col items-center justify-center gap-3 p-8 text-center">
      <BookOpen className="size-7 text-[var(--color-text-subtle)]" aria-hidden="true" />
      <p role="alert" className="max-w-sm text-sm text-[var(--color-text-muted)]">
        {t('forbidden')}
      </p>
    </div>
  );
}
