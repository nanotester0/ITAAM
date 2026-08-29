/**
 * Locale-aware formatting.
 *
 * Formatting goes through `Intl`, which handles Arabic-Indic digits for `ar`, the Persian calendar
 * for `fa`, and RTL numeral ordering automatically. A hand-rolled date string would be wrong in
 * two of the three shipped languages.
 */
export function formatDateTime(isoTimestamp: string, locale: string): string {
  return new Intl.DateTimeFormat(locale, {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(isoTimestamp));
}
