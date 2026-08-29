import { Cloud, Server, Network, AppWindow, Search } from 'lucide-react';
import { useDeferredValue, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useAssetSearch } from '@/features/assets/api/assets.api';
import type { AssetSummary, AssetType } from '@/features/assets/types';
import { Badge } from '@/shared/components/ui/Badge';
import { Spinner } from '@/shared/components/ui/Spinner';
import { cn } from '@/shared/lib/cn';

const TYPE_ICONS: Record<AssetType, typeof Server> = {
  network_device: Network,
  server: Server,
  cloud_account: Cloud,
  application: AppWindow,
};

interface AssetSearchListProps {
  readonly selectedAssetId: string | null;
  readonly onSelect: (asset: AssetSummary) => void;
}

/**
 * Step one of the credential retrieval flow: find the asset.
 *
 * `useDeferredValue` keeps typing responsive without a hand-rolled debounce timer — React drops
 * intermediate renders under load instead, which is fewer moving parts for the same outcome.
 */
export function AssetSearchList({ selectedAssetId, onSelect }: AssetSearchListProps) {
  const { t } = useTranslation(['asset', 'common']);
  const [searchTerm, setSearchTerm] = useState('');
  const deferredTerm = useDeferredValue(searchTerm);
  const { data: assets, isPending, isError } = useAssetSearch(deferredTerm);

  return (
    <div className="flex h-full flex-col">
      <div className="relative">
        <Search
          className="pointer-events-none absolute top-1/2 size-4 -translate-y-1/2 text-[var(--color-text-subtle)] start-3"
          aria-hidden="true"
        />
        <input
          type="search"
          value={searchTerm}
          onChange={(event) => {
            setSearchTerm(event.target.value);
          }}
          aria-label={t('asset:search.label')}
          placeholder={t('asset:search.placeholder')}
          className={cn(
            'h-9 w-full rounded-[var(--radius-control)] border bg-[var(--color-surface)] text-sm',
            'border-[var(--color-border)] text-[var(--color-text)] ps-9 pe-3',
            'placeholder:text-[var(--color-text-subtle)]',
            'transition-colors focus:border-[var(--color-accent)]',
          )}
        />
      </div>

      <p className="mt-2 px-1 text-[11px] text-[var(--color-text-subtle)]">
        {isPending ? <Spinner label={t('common:state.loading')} /> : null}
        {assets ? t('asset:search.resultCount', { count: assets.length }) : null}
      </p>

      <ul
        className="mt-1 flex-1 space-y-1 overflow-y-auto pe-1"
        role="listbox"
        aria-label={t('asset:search.label')}
      >
        {assets?.map((asset) => (
          <AssetRow
            key={asset.id}
            asset={asset}
            isSelected={asset.id === selectedAssetId}
            onSelect={onSelect}
          />
        ))}
      </ul>

      {assets?.length === 0 ? (
        <p className="p-4 text-center text-xs text-[var(--color-text-muted)]">
          {t('asset:search.empty')}
        </p>
      ) : null}

      {isError ? (
        <p role="alert" className="p-4 text-center text-xs text-[var(--color-danger)]">
          {t('common:state.error')}
        </p>
      ) : null}
    </div>
  );
}

interface AssetRowProps {
  readonly asset: AssetSummary;
  readonly isSelected: boolean;
  readonly onSelect: (asset: AssetSummary) => void;
}

function AssetRow({ asset, isSelected, onSelect }: AssetRowProps) {
  const { t } = useTranslation('asset');
  const Icon = TYPE_ICONS[asset.assetType];

  return (
    <li role="option" aria-selected={isSelected}>
      <button
        type="button"
        onClick={() => {
          onSelect(asset);
        }}
        className={cn(
          'flex w-full items-center gap-2.5 rounded-[var(--radius-control)] px-2.5 py-2 text-start',
          'transition-colors duration-100',
          isSelected
            ? 'bg-[var(--color-accent)]/12 text-[var(--color-text)]'
            : 'text-[var(--color-text-muted)] hover:bg-[var(--color-surface-sunken)]',
        )}
      >
        <Icon className="size-4 shrink-0 text-[var(--color-text-subtle)]" aria-hidden="true" />

        <span className="min-w-0 flex-1">
          <span className="block truncate text-[13px] font-medium text-[var(--color-text)]">
            {asset.name}
          </span>
          <span
            dir="ltr"
            className="block truncate font-mono text-[11px] text-[var(--color-text-subtle)]"
          >
            {asset.hostAddress ?? t(`type.${asset.assetType}`)}
          </span>
        </span>

        <Badge tone={asset.environment === 'production' ? 'danger' : 'neutral'}>
          {t(`environment.${asset.environment}`)}
        </Badge>
      </button>
    </li>
  );
}
