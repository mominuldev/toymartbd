import { useCallback, useEffect, useState } from 'react';

export type AdminTheme = 'admin-light' | 'admin-dark';
/** What the user chose in the user menu; `system` follows the device's prefers-color-scheme. */
export type ThemePreference = 'light' | 'dark' | 'system';

// Same key the pre-paint script in resources/views/admin.blade.php reads: it holds `admin-light`
// or `admin-dark` for a fixed choice and is absent for System, where that script (and this
// module) read prefers-color-scheme instead.
const STORAGE_KEY = 'tm-admin-theme';
const QUERY = '(prefers-color-scheme: dark)';

function deviceTheme(): AdminTheme {
    return typeof window.matchMedia === 'function' && window.matchMedia(QUERY).matches ? 'admin-dark' : 'admin-light';
}

function readPreference(): ThemePreference {
    try {
        const stored = localStorage.getItem(STORAGE_KEY);
        if (stored === 'admin-dark') return 'dark';
        if (stored === 'admin-light') return 'light';
    } catch {
        // Private mode: no stored choice.
    }
    return 'system';
}

function resolve(preference: ThemePreference): AdminTheme {
    if (preference === 'dark') return 'admin-dark';
    if (preference === 'light') return 'admin-light';
    return deviceTheme();
}

function apply(theme: AdminTheme): void {
    document.documentElement.setAttribute('data-theme', theme);
}

/**
 * The admin theme (Figma user menu 855:85863): Light, Dark or System. A fixed choice is stored;
 * System clears it and follows the device, live, while the page is open.
 */
export function useTheme(): { theme: AdminTheme; preference: ThemePreference; setPreference: (next: ThemePreference) => void } {
    const [preference, setPreferenceState] = useState<ThemePreference>(readPreference);
    const [theme, setTheme] = useState<AdminTheme>(() => resolve(readPreference()));

    useEffect(() => {
        const next = resolve(preference);
        apply(next);
        setTheme(next);
        if (preference !== 'system' || typeof window.matchMedia !== 'function') return;
        const list = window.matchMedia(QUERY);
        const update = () => {
            const device = deviceTheme();
            apply(device);
            setTheme(device);
        };
        list.addEventListener('change', update);
        return () => list.removeEventListener('change', update);
    }, [preference]);

    const setPreference = useCallback((next: ThemePreference) => {
        try {
            if (next === 'system') localStorage.removeItem(STORAGE_KEY);
            else localStorage.setItem(STORAGE_KEY, next === 'dark' ? 'admin-dark' : 'admin-light');
        } catch {
            // Private mode: the choice lasts until reload.
        }
        setPreferenceState(next);
    }, []);

    return { theme, preference, setPreference };
}
