import { useTranslation } from 'react-i18next';
import { cn } from '@/shared/lib/cn';

/** Below this the countdown turns red — a last-chance cue before the secret disappears. */
const EXPIRING_SOON_THRESHOLD_SECONDS = 5;

interface AutoHideProgressProps {
  readonly secondsRemaining: number;
  readonly elapsedFraction: number;
}

/**
 * Countdown bar for the auto-hide window.
 *
 * The bar itself is `aria-hidden` because a shrinking rectangle means nothing to a screen reader;
 * the remaining time is announced through a polite live region instead, so assistive-technology
 * users get the same information without a per-tick announcement storm.
 */
export function AutoHideProgress({ secondsRemaining, elapsedFraction }: AutoHideProgressProps) {
  const { t } = useTranslation('vault');
  const isExpiringSoon = secondsRemaining <= EXPIRING_SOON_THRESHOLD_SECONDS;

  return (
    <div className="flex items-center gap-2">
      <div
        aria-hidden="true"
        className="h-1 flex-1 overflow-hidden rounded-full bg-[var(--color-surface-sunken)]"
      >
        <div
          className={cn(
            'h-full rounded-full transition-[width] duration-200 ease-linear',
            isExpiringSoon ? 'bg-[var(--color-danger)]' : 'bg-[var(--color-accent)]',
          )}
          // Inline width is unavoidable: it is a continuously varying value, not a design token.
          style={{ width: `${((1 - elapsedFraction) * 100).toFixed(2)}%` }}
        />
      </div>

      <span
        role="timer"
        aria-live="polite"
        aria-atomic="true"
        className={cn(
          'font-mono text-xs tabular-nums',
          isExpiringSoon ? 'text-[var(--color-danger)]' : 'text-[var(--color-text-subtle)]',
        )}
      >
        {t('reveal.hidesIn', { count: secondsRemaining })}
      </span>
    </div>
  );
}
