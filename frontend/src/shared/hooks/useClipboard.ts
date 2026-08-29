import { useCallback, useEffect, useRef, useState } from 'react';

const COPY_FEEDBACK_DURATION_MS = 2000;

interface ClipboardApi {
  readonly copy: (value: string) => Promise<boolean>;
  readonly hasCopied: boolean;
}

/**
 * Clipboard writes with transient success feedback.
 *
 * `navigator.clipboard` requires a secure context, which is guaranteed here because TLS 1.3 is
 * mandatory. The fallback path exists only so the button reports honestly rather than failing
 * silently when a hardened corporate browser policy blocks clipboard access.
 */
export function useClipboard(): ClipboardApi {
  const [hasCopied, setHasCopied] = useState(false);
  const timeoutRef = useRef<number | undefined>(undefined);
  const isSupported = typeof navigator !== 'undefined' && Boolean(navigator.clipboard);

  useEffect(
    () => () => {
      window.clearTimeout(timeoutRef.current);
    },
    [],
  );

  const copy = useCallback(
    async (value: string): Promise<boolean> => {
      if (!isSupported) {
        return false;
      }

      await navigator.clipboard.writeText(value);
      setHasCopied(true);

      window.clearTimeout(timeoutRef.current);
      timeoutRef.current = window.setTimeout(() => {
        setHasCopied(false);
      }, COPY_FEEDBACK_DURATION_MS);

      return true;
    },
    [isSupported],
  );

  return { copy, hasCopied };
}
