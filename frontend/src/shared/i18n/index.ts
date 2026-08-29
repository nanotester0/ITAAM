import i18next, { type i18n as I18nInstance } from 'i18next';
import { initReactI18next } from 'react-i18next';

import arAsset from './locales/ar/asset.json';
import arCommon from './locales/ar/common.json';
import arDocs from './locales/ar/docs.json';
import arVault from './locales/ar/vault.json';
import enAsset from './locales/en/asset.json';
import enCommon from './locales/en/common.json';
import enDocs from './locales/en/docs.json';
import enVault from './locales/en/vault.json';
import faAsset from './locales/fa/asset.json';
import faCommon from './locales/fa/common.json';
import faDocs from './locales/fa/docs.json';
import faVault from './locales/fa/vault.json';

/**
 * Supported locales.
 *
 * `direction` is duplicated here only as the bootstrap default; at runtime it is authoritative
 * from `GET /api/v1/i18n/locales`, because enabling a locale is an administrator action. Nothing
 * in the codebase tests `locale === 'ar'` — that would need editing for every new RTL language.
 */
export const SUPPORTED_LOCALES = [
  { code: 'en', nativeName: 'English', direction: 'ltr' },
  { code: 'ar', nativeName: 'العربية', direction: 'rtl' },
  { code: 'fa', nativeName: 'فارسی', direction: 'rtl' },
] as const satisfies readonly { code: string; nativeName: string; direction: 'ltr' | 'rtl' }[];

export type LocaleCode = (typeof SUPPORTED_LOCALES)[number]['code'];

export const DEFAULT_LOCALE: LocaleCode = 'en';

/** Namespace per module, matching the backend module names. */
const resources = {
  en: { common: enCommon, vault: enVault, asset: enAsset, docs: enDocs },
  ar: { common: arCommon, vault: arVault, asset: arAsset, docs: arDocs },
  fa: { common: faCommon, vault: faVault, asset: faAsset, docs: faDocs },
} as const;

export function initialiseI18n(): I18nInstance {
  void i18next.use(initReactI18next).init({
    resources,
    lng: DEFAULT_LOCALE,
    fallbackLng: DEFAULT_LOCALE,
    ns: ['common', 'vault', 'asset'],
    defaultNS: 'common',
    interpolation: {
      escapeValue: false, // React escapes output already; double-escaping mangles Arabic text
    },
    returnNull: false,
  });

  return i18next;
}

export function directionForLocale(locale: string): 'ltr' | 'rtl' {
  return SUPPORTED_LOCALES.find((entry) => entry.code === locale)?.direction ?? 'ltr';
}

export default i18next;
