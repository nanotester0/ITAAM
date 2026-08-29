import { useCallback, useEffect, useRef, useState } from 'react';

const TICK_INTERVAL_MS = 250;

const MILLISECONDS_PER_SECOND = 1000;

interface AutoHideTimer {
  /** Whole seconds left before the secret hides itself. */
  readonly secondsRemaining: number;
  /** 0 → 1, for the progress indicator. */
  readonly elapsedFraction: number;
  readonly isRunning: boolean;
  readonly start: (durationSeconds: number) => void;
  readonly cancel: () => void;
}

/**
 * Countdown that hides a revealed secret without any user action.
 *
 * Time is measured against `Date.now()` rather than by accumulating ticks, so a backgrounded tab
 * (where browsers throttle timers to once per minute) still hides the secret at the right moment
 * instead of leaving it on screen indefinitely. That difference is the whole point of the control.
 */
export function useAutoHideTimer(onExpire: () => void): AutoHideTimer {
  const [secondsRemaining, setSecondsRemaining] = useState(0);
  const [elapsedFraction, setElapsedFraction] = useState(0);

  const intervalRef = useRef<number | undefined>(undefined);
  const onExpireRef = useRef(onExpire);

  // Keeps the latest callback without restarting the interval when the parent re-renders.
  useEffect(() => {
    onExpireRef.current = onExpire;
  }, [onExpire]);

  const cancel = useCallback(() => {
    window.clearInterval(intervalRef.current);
    intervalRef.current = undefined;
    setSecondsRemaining(0);
    setElapsedFraction(0);
  }, []);

  const start = useCallback(
    (durationSeconds: number) => {
      window.clearInterval(intervalRef.current);

      const startedAt = Date.now();
      const durationMs = durationSeconds * MILLISECONDS_PER_SECOND;
      setSecondsRemaining(durationSeconds);
      setElapsedFraction(0);

      intervalRef.current = window.setInterval(() => {
        const elapsedMs = Date.now() - startedAt;
        const remainingMs = Math.max(durationMs - elapsedMs, 0);

        setSecondsRemaining(Math.ceil(remainingMs / MILLISECONDS_PER_SECOND));
        setElapsedFraction(Math.min(elapsedMs / durationMs, 1));

        if (remainingMs > 0) {
          return;
        }

        cancel();
        onExpireRef.current();
      }, TICK_INTERVAL_MS);
    },
    [cancel],
  );

  // Leaving the page must never leave a timer holding a reference to a revealed secret.
  useEffect(
    () => () => {
      window.clearInterval(intervalRef.current);
    },
    [],
  );

  return {
    secondsRemaining,
    elapsedFraction,
    isRunning: secondsRemaining > 0,
    start,
    cancel,
  };
}
