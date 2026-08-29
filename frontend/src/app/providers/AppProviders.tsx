import type { ReactNode } from 'react';
import { I18nextProvider } from 'react-i18next';
import { DirectionProvider } from '@/app/providers/DirectionProvider';
import { QueryProvider } from '@/app/providers/QueryProvider';
import { ThemeProvider } from '@/app/providers/ThemeProvider';
import i18n, { initialiseI18n } from '@/shared/i18n';

initialiseI18n();

/**
 * Single composition point for cross-cutting providers, so `main.tsx` stays a three-line file and
 * tests can mount the same stack with one import.
 */
export function AppProviders({ children }: { readonly children: ReactNode }) {
  return (
    <I18nextProvider i18n={i18n}>
      <ThemeProvider>
        <DirectionProvider>
          <QueryProvider>{children}</QueryProvider>
        </DirectionProvider>
      </ThemeProvider>
    </I18nextProvider>
  );
}
