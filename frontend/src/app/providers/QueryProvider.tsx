import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';

/**
 * Query defaults tuned for a security console.
 *
 * `refetchOnWindowFocus` is off: in a vault, a background refetch is an unrequested read of
 * sensitive data. Nothing refetches unless the user asks for it. Secrets are never queries at all
 * — they are mutations with `gcTime: 0` (see `useRevealCredential`).
 */
const DEFAULT_STALE_TIME_MS = 30_000;

export function QueryProvider({ children }: { readonly children: ReactNode }) {
  const [queryClient] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            staleTime: DEFAULT_STALE_TIME_MS,
            refetchOnWindowFocus: false,
            retry: 1,
          },
          mutations: { retry: false },
        },
      }),
  );

  return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
}
