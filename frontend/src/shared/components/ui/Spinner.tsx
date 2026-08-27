import { cn } from '@/shared/lib/cn';

interface SpinnerProps {
  readonly className?: string;
  readonly label: string;
}

/**
 * `label` is required rather than optional: an unlabelled busy indicator is invisible to screen
 * readers, so making it mandatory removes the possibility of shipping one.
 */
export function Spinner({ className, label }: SpinnerProps) {
  return (
    <span role="status" aria-live="polite" className={cn('inline-flex items-center', className)}>
      <svg
        className="size-4 animate-spin"
        viewBox="0 0 24 24"
        fill="none"
        aria-hidden="true"
        focusable="false"
      >
        <circle cx="12" cy="12" r="10" stroke="currentColor" strokeOpacity="0.25" strokeWidth="3" />
        <path
          d="M22 12a10 10 0 0 0-10-10"
          stroke="currentColor"
          strokeWidth="3"
          strokeLinecap="round"
        />
      </svg>
      <span className="sr-only">{label}</span>
    </span>
  );
}
