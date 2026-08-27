import { KeyRound } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AppHeader } from '@/app/components/AppHeader';
import { AssetSearchList } from '@/features/assets/components/AssetSearchList';
import type { AssetSummary } from '@/features/assets/types';
import { CredentialRevealCard } from '@/features/vault/components/CredentialRevealCard';
import { useAssetCredentials } from '@/features/vault/hooks/useAssetCredentials';
import { Badge } from '@/shared/components/ui/Badge';
import { Spinner } from '@/shared/components/ui/Spinner';

/**
 * Credential retrieval workspace: search → select → confirm → reveal.
 *
 * Two-pane, desktop-first, collapsing to a single column on tablet. Layout uses logical
 * properties throughout, so switching to Arabic or Persian mirrors it without a second stylesheet.
 */
export function VaultWorkspace() {
  const { t } = useTranslation(['asset', 'vault']);
  const [selectedAsset, setSelectedAsset] = useState<AssetSummary | null>(null);

  return (
    <div className="flex h-dvh flex-col bg-[var(--color-canvas)]">
      <AppHeader />

      <main className="grid min-h-0 flex-1 grid-cols-1 md:grid-cols-[minmax(260px,340px)_1fr]">
        <section
          aria-label={t('asset:search.label')}
          className="min-h-0 border-b border-[var(--color-border)] bg-[var(--color-surface)] p-3 md:border-b-0 md:border-e"
        >
          <AssetSearchList
            selectedAssetId={selectedAsset?.id ?? null}
            onSelect={setSelectedAsset}
          />
        </section>

        <section aria-label={t('vault:list.title')} className="min-h-0 overflow-y-auto p-5">
          {selectedAsset === null ? (
            <EmptyState message={t('asset:detail.selectPrompt')} />
          ) : (
            <CredentialPanel asset={selectedAsset} />
          )}
        </section>
      </main>
    </div>
  );
}

/**
 * Credential list for one asset. Split out of the workspace so the workspace is pure layout and
 * this component owns exactly one concern: the credential query and its four states.
 */
function CredentialPanel({ asset }: { readonly asset: AssetSummary }) {
  const { t } = useTranslation(['vault', 'common']);
  const { data: credentials, isPending, isError } = useAssetCredentials(asset.id);

  return (
    <div className="mx-auto max-w-2xl">
      <AssetHeading asset={asset} />

      {isPending ? (
        <div className="flex justify-center py-10 text-[var(--color-text-muted)]">
          <Spinner label={t('common:state.loading')} />
        </div>
      ) : null}

      {isError ? (
        <p role="alert" className="py-10 text-center text-sm text-[var(--color-danger)]">
          {t('common:state.error')}
        </p>
      ) : null}

      {credentials?.length === 0 ? <EmptyState message={t('vault:list.empty')} /> : null}

      <div className="mt-4 space-y-3">
        {credentials?.map((credential) => (
          <CredentialRevealCard key={credential.credentialId} credential={credential} />
        ))}
      </div>
    </div>
  );
}

function AssetHeading({ asset }: { readonly asset: AssetSummary }) {
  const { t } = useTranslation('asset');

  return (
    <header className="flex flex-wrap items-center gap-2 border-b border-[var(--color-border)] pb-4">
      <h2 className="text-base font-semibold text-[var(--color-text)]">{asset.name}</h2>
      <Badge>{t(`type.${asset.assetType}`)}</Badge>
      <Badge tone={asset.environment === 'production' ? 'danger' : 'neutral'}>
        {t(`environment.${asset.environment}`)}
      </Badge>
      {asset.hostAddress === null ? null : (
        <span dir="ltr" className="font-mono text-xs text-[var(--color-text-subtle)]">
          {asset.hostAddress}
        </span>
      )}
    </header>
  );
}

function EmptyState({ message }: { readonly message: string }) {
  return (
    <div className="flex h-full flex-col items-center justify-center gap-3 py-20 text-center">
      <KeyRound className="size-7 text-[var(--color-text-subtle)]" aria-hidden="true" />
      <p className="max-w-xs text-sm text-[var(--color-text-muted)]">{message}</p>
    </div>
  );
}
