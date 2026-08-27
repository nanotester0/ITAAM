import { useEffect, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { directionForLocale } from '@/shared/i18n';

/**
 * Keeps `<html lang>` and `<html dir>` in sync with the active locale.
 *
 * Setting `dir` at the document root is what makes CSS logical properties mirror the entire
 * layout — which is why no component contains a direction-specific rule. Radix primitives read
 * the same attribute, so popovers and menus flip their alignment automatically.
 */
export function DirectionProvider({ children }: { readonly children: ReactNode }) {
  const { i18n } = useTranslation();

  useEffect(() => {
    const root = document.documentElement;
    root.lang = i18n.language;
    root.dir = directionForLocale(i18n.language);
  }, [i18n.language]);

  return children;
}
