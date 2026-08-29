import { useTranslation } from 'react-i18next';
import { cn } from '@/shared/lib/cn';

const MASK_CHARACTER = '•';

const MASK_LENGTH = 24;

interface CredentialValueProps {
  readonly value: string | null;
  readonly isSingleLine: boolean;
}

/**
 * Renders the secret, or a mask when hidden.
 *
 * Two directionality decisions that matter for the RTL requirement:
 *   `dir="ltr"`  — a password or key is a byte sequence, not prose. Rendering it in RTL would
 *                  reorder the visible characters and the user would type the wrong thing.
 *   `text-start` — the surrounding layout still mirrors; only the value itself is pinned to LTR.
 */
export function CredentialValue({ value, isSingleLine }: CredentialValueProps) {
  const { t } = useTranslation('vault');
  const isHidden = value === null;

  return (
    <output
      dir="ltr"
      data-secret={isHidden ? 'false' : 'true'}
      aria-label={isHidden ? t('reveal.valueHidden') : t('reveal.valueVisible')}
      className={cn(
        'block w-full rounded-[var(--radius-control)] border px-3 py-2.5 font-mono text-sm text-start',
        'border-[var(--color-border)] bg-[var(--color-surface-sunken)]',
        'transition-colors duration-200 ease-[var(--ease-out-quint)]',
        isHidden ? 'text-[var(--color-text-subtle)] select-none' : 'text-[var(--color-text)]',
        isSingleLine ? 'truncate' : 'max-h-40 overflow-auto whitespace-pre-wrap break-all',
      )}
    >
      {value ?? MASK_CHARACTER.repeat(MASK_LENGTH)}
    </output>
  );
}
