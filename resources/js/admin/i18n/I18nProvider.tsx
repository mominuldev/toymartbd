import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { en, type MessageKey, type Messages } from './messages';
import { setApiLocale } from '@/lib/api';
import { configureZodErrors } from './zodErrors';

export type Locale = 'en' | 'bn';

const STORAGE_KEY = 'tm-admin-locale';
// English is always in the bundle. Bangla is its own chunk (AUDIT F-3), loaded by loadLocale():
// main.tsx awaits the stored locale before the first render, and setLocale() awaits it before
// switching, so a Bangla session never flashes English.
const catalogs: Partial<Record<Locale, Messages>> = { en };
let bnLoading: Promise<void> | null = null;

export function isLocaleLoaded(locale: Locale): boolean {
    return catalogs[locale] !== undefined;
}

export function loadLocale(locale: Locale): Promise<void> {
    if (isLocaleLoaded(locale)) return Promise.resolve();
    bnLoading ??= import('./messages.bn').then(
        (module) => {
            catalogs.bn = module.bn;
        },
        (error: unknown) => {
            bnLoading = null; // a failed chunk load may be retried on the next switch
            throw error;
        },
    );
    return bnLoading;
}

/**
 * For a component that writes in a language other than the session's own — the POS receipt and
 * the print previews in the customer's language, bilingual settings previews. `translate()` falls
 * back to English for a catalog that is not loaded, and an English session never loads Bangla
 * (AUDIT F-3), so such a component loads it here and re-renders once it arrives. Returns whether
 * it is loaded.
 */
export function useCatalog(locale: Locale): boolean {
    const [loaded, setLoaded] = useState(() => isLocaleLoaded(locale));
    useEffect(() => {
        if (isLocaleLoaded(locale)) {
            setLoaded(true);
            return;
        }
        let live = true;
        setLoaded(false);
        loadLocale(locale).then(
            () => live && setLoaded(true),
            () => undefined, // the chunk failed: stay on the English fallback; the next mount retries
        );
        return () => {
            live = false;
        };
    }, [locale]);
    return loaded && isLocaleLoaded(locale);
}

type Vars = Record<string, string | number>;

type I18nValue = {
    locale: Locale;
    setLocale: (locale: Locale) => void;
    t: (key: MessageKey, vars?: Vars) => string;
};

const I18nContext = createContext<I18nValue | null>(null);

export function storedLocale(): Locale {
    try {
        const value = localStorage.getItem(STORAGE_KEY);
        return value === 'bn' ? 'bn' : 'en';
    } catch {
        return 'en';
    }
}

export function translate(locale: Locale, key: MessageKey, vars?: Vars): string {
    // A dynamic key (`orders.status.${s}` as MessageKey) escapes the type check. In dev and
    // tests a key missing from either loaded catalog throws, so CI fails instead of a screen
    // showing a raw key or nothing (P4-I18N-01; scripts/i18n/check-keys.mjs covers the static
    // side, and the `Messages` type makes Bangla complete wherever English is).
    // A production build falls back to English rather than breaking the screen.
    if (import.meta.env.DEV) {
        const missing = (['en', 'bn'] as const).filter((l) => {
            const catalog = catalogs[l];
            return (l === 'en' || catalog !== undefined) && typeof catalog?.[key] !== 'string';
        });
        if (missing.length > 0) throw new Error(`Missing i18n key "${key}" in ${missing.join(' and ')}`);
    }
    const template: string = catalogs[locale]?.[key] ?? en[key] ?? '';
    if (!vars) return template;
    return template.replace(/\{(\w+)\}/g, (match, name: string) =>
        name in vars ? String(vars[name]) : match,
    );
}

export function I18nProvider({ children, initialLocale }: { children: ReactNode; initialLocale?: Locale }) {
    const [locale, setLocaleState] = useState<Locale>(() => initialLocale ?? storedLocale());
    // Bumped when a catalog that was not preloaded arrives, so the screen re-renders in it;
    // until then the English fallback shows.
    const [, setCatalogVersion] = useState(0);
    const shown: Locale = isLocaleLoaded(locale) ? locale : 'en';

    useEffect(() => {
        if (isLocaleLoaded(locale)) return;
        let current = true;
        loadLocale(locale).then(
            () => current && setCatalogVersion((v) => v + 1),
            () => undefined, // stays on the English fallback
        );
        return () => {
            current = false;
        };
    }, [locale]);

    useEffect(() => {
        // <html lang> drives the :lang(bn) type twins in tokens.css (rule 38) and
        // screen-reader pronunciation; the API gets the same locale on every call.
        document.documentElement.lang = locale;
        setApiLocale(locale);
        configureZodErrors(locale);
    }, [locale]);

    const setLocale = useCallback((next: Locale) => {
        const apply = () => {
            setLocaleState(next);
            try {
                localStorage.setItem(STORAGE_KEY, next);
            } catch {
                // Private mode: the choice lasts for this tab only.
            }
        };
        // Switch only once the catalog is here, so the screen never shows a half-switched language.
        if (isLocaleLoaded(next)) apply();
        else loadLocale(next).then(apply, () => undefined);
    }, []);

    const value = useMemo<I18nValue>(
        () => ({ locale, setLocale, t: (key, vars) => translate(shown, key, vars) }),
        [locale, shown, setLocale],
    );

    return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>;
}

export function useI18n(): I18nValue {
    const value = useContext(I18nContext);
    if (!value) throw new Error('useI18n must be used inside <I18nProvider>');
    return value;
}
