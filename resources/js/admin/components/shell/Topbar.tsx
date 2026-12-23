import { forwardRef, useEffect, useId, useRef, useState, type KeyboardEvent as ReactKeyboardEvent, type Ref } from 'react';
import { Link } from 'react-router';
import {
    ArrowsClockwiseIcon,
    ArrowSquareOutIcon,
    BellIcon,
    CaretDownIcon,
    ClockIcon,
    DesktopIcon,
    ListIcon,
    MoonIcon,
    ShieldCheckIcon,
    SidebarSimpleIcon,
    SignOutIcon,
    SparkleIcon,
    SunIcon,
    UserCircleIcon,
    type Icon,
} from '@phosphor-icons/react';
import { useI18n, type Locale } from '@/i18n/I18nProvider';
import { useTheme, type ThemePreference } from '@/lib/theme';
import { buttonClass } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import { SearchField } from '@/components/ui/SearchField';
import { Avatar } from './Avatar';
import { useWorkingBranch } from './workingBranch';
import { can, type Me } from '@/lib/auth';
import { useClearCache } from '@/features/storeSettings/useClearCache';

type TopbarProps = {
    me: Me;
    /** Translated role name for the user block. */
    roleLabel: string;
    onOpenMenu: () => void;
    /** The desktop sidebar's collapsed state and its toggle (the button sits before the search). */
    collapsed: boolean;
    onToggleCollapsed: () => void;
    /** The Ask AI panel (Figma Ask `601:12062`); omitted for staff without reports.view. */
    ask?: { open: boolean; onToggle: () => void; ref: Ref<HTMLButtonElement> };
    onSignOut: () => void;
    signingOut: boolean;
};

const formatDhakaTime = (locale: string): string =>
    new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', {
        timeZone: 'Asia/Dhaka',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        numberingSystem: 'latn',
    }).format(new Date());

/** Dhaka wall-clock time with Western digits in both locales (rule 36). */
function useDhakaTime(locale: string): string {
    const [time, setTime] = useState(() => formatDhakaTime(locale));

    useEffect(() => {
        setTime(formatDhakaTime(locale));
        const id = window.setInterval(() => setTime(formatDhakaTime(locale)), 30_000);
        return () => window.clearInterval(id);
    }, [locale]);

    return time;
}

/** Storefront address from `<meta name="tm-storefront-url">` (config services.storefront.url). */
export function readStorefrontUrl(): string | null {
    const raw = document.querySelector<HTMLMetaElement>('meta[name="tm-storefront-url"]')?.content?.trim();
    if (!raw) return null;
    try {
        const url = new URL(raw);
        return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : null;
    } catch {
        return null;
    }
}

/**
 * A storefront page in the admin's language: Bangla at the root, English under `/en` (CLAUDE.md
 * rule 35, owner decision 2026-11-25 — the same scheme as App\Support\StorefrontUrl).
 * `path` is locale-free and relative (`''` for the homepage, `products/lego-city`).
 */
export function storefrontHref(base: string, locale: string, path = ''): string {
    const local = locale === 'en' ? (path === '' ? 'en' : `en/${path}`) : path;
    return local === '' ? base : new URL(local, base).href;
}

const storefrontUrl = typeof document === 'undefined' ? null : readStorefrontUrl();

const themeOptions: {
    value: ThemePreference;
    label: 'shell.theme.light' | 'shell.theme.dark' | 'shell.theme.system';
    icon: Icon;
}[] = [
    { value: 'light', label: 'shell.theme.light', icon: SunIcon },
    { value: 'dark', label: 'shell.theme.dark', icon: MoonIcon },
    { value: 'system', label: 'shell.theme.system', icon: DesktopIcon },
];

/** Each language named in itself (CLAUDE.md rule 35); `lang` lets a screen reader say it right. */
const languageOptions: { value: Locale; label: string }[] = [
    { value: 'en', label: 'English' },
    { value: 'bn', label: 'বাংলা' },
];

const itemClass = 'flex h-9 w-full items-center gap-3 rounded-xs px-3 t-admin-body whitespace-nowrap text-fg-primary outline-none hover:bg-subtle focus-visible:bg-subtle';
const optionClass =
    'flex h-8 min-w-0 flex-1 items-center justify-center gap-1.5 rounded-xs border border-transparent px-2 t-admin-button-sm text-fg-secondary outline-none hover:text-fg-primary focus-visible:ring-2 focus-visible:ring-line-focus aria-checked:border-line-default aria-checked:bg-surface-raised aria-checked:text-fg-primary aria-checked:shadow-e1';

/**
 * The user menu (Figma `UserMenu / Panel` 855:85863, page frame 856:85884): who is signed in,
 * Appearance (Light / Dark / System — System follows the device, live), Language (each in its own
 * language), My account, Two-factor sign-in, Sign out. Appearance and Language are radio groups
 * (`menuitemradio`); the arrow keys move through every item, Escape closes and returns focus.
 */
function UserMenu({ me, roleLabel, onSignOut, signingOut }: Pick<TopbarProps, 'me' | 'roleLabel' | 'onSignOut' | 'signingOut'>) {
    const { t, locale, setLocale } = useI18n();
    const { theme, preference, setPreference } = useTheme();
    const { multi, current } = useWorkingBranch();
    const [open, setOpen] = useState(false);
    const menuId = useId();
    const root = useRef<HTMLDivElement>(null);
    const menu = useRef<HTMLDivElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const firstName = me.name.trim().split(/\s+/)[0] ?? me.name;
    const dark = theme === 'admin-dark';
    const themeHint = preference === 'system' ? (dark ? 'shell.theme.followsDark' : 'shell.theme.followsLight') : preference === 'dark' ? 'shell.theme.fixedDark' : 'shell.theme.fixedLight';
    const subtitle = multi && current ? `${roleLabel} · ${current.name}` : roleLabel;

    useEffect(() => {
        if (!open) return;
        const close = (event: MouseEvent | KeyboardEvent) => {
            if (event instanceof KeyboardEvent) {
                if (event.key !== 'Escape') return;
                setOpen(false);
                trigger.current?.focus(); // Escape returns focus to the button (UI-UX spec §7)
            } else if (!root.current?.contains(event.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close);
        };
    }, [open]);

    /** Up/Down/Home/End move between the menu's items (WAI-ARIA menu pattern). */
    const onMenuKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>) => {
        if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
        const items = Array.from(menu.current?.querySelectorAll<HTMLElement>('[role^="menuitem"]:not([disabled])') ?? []);
        if (items.length === 0) return;
        event.preventDefault();
        const at = items.indexOf(document.activeElement as HTMLElement);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : (at + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items[next]?.focus();
    };

    return (
        <div ref={root} className="relative">
            <button
                ref={trigger}
                type="button"
                aria-haspopup="menu"
                aria-expanded={open}
                aria-controls={open ? menuId : undefined}
                onClick={() => setOpen((value) => !value)}
                className="flex items-center gap-2 rounded-sm p-0.5 text-fg-primary hover:bg-subtle aria-expanded:bg-subtle lg:pe-1.5"
            >
                {/* Named by its content, not an aria-label (WCAG 2.5.3 label in name): below lg only the
                    avatar shows, so the full label is visually hidden there; from lg the visible name and role. */}
                <Avatar name={me.name} src={me.avatar_url} />
                <span className="sr-only lg:hidden">{t('shell.userMenu', { name: me.name })}</span>
                <span className="hidden min-w-0 flex-col items-start text-start lg:flex">
                    <span className="max-w-32 truncate t-admin-body-strong text-fg-primary">{firstName}</span>
                    <span className="max-w-32 truncate t-admin-caption text-fg-tertiary">{roleLabel}</span>
                </span>
                <CaretDownIcon size={16} aria-hidden className={`hidden text-fg-primary transition-transform duration-150 ease-standard motion-reduce:transition-none lg:block ${open ? 'rotate-180' : ''}`} />
            </button>
            {open && (
                <div className="absolute end-0 top-full z-30 mt-1 flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-1 rounded-md border border-line-default bg-surface-raised p-2 shadow-e3">
                    <div className="flex items-center gap-3 p-3">
                        <Avatar name={me.name} src={me.avatar_url} size="md" />
                        <div className="flex min-w-0 flex-col gap-0.5">
                            <div className="truncate t-admin-body-strong text-fg-primary">{me.name}</div>
                            <div className="truncate t-admin-caption text-fg-secondary">{subtitle}</div>
                        </div>
                    </div>
                    <hr className="border-line-default" />

                    <div ref={menu} id={menuId} role="menu" aria-label={t('shell.userMenu', { name: me.name })} onKeyDown={onMenuKeyDown} className="flex flex-col gap-1">
                        <div role="group" aria-label={t('shell.appearance')} className="flex flex-col gap-2 px-3 py-2">
                            <div aria-hidden className="t-admin-overline text-fg-tertiary">
                                {t('shell.appearance')}
                            </div>
                            <div className="flex gap-0.5 rounded-sm border border-line-default bg-canvas p-0.5">
                                {themeOptions.map(({ value, label, icon: OptionIcon }, index) => (
                                    <button key={value} type="button" role="menuitemradio" aria-checked={preference === value} aria-describedby={`${menuId}-theme-hint`} autoFocus={index === 0} onClick={() => setPreference(value)} className={optionClass}>
                                        <OptionIcon size={16} aria-hidden className="shrink-0" />
                                        <span className="truncate">{t(label)}</span>
                                    </button>
                                ))}
                            </div>
                            <div id={`${menuId}-theme-hint`} aria-hidden className="t-admin-caption text-fg-secondary">
                                {t(themeHint)}
                            </div>
                        </div>

                        <div role="group" aria-label={t('shell.language')} className="flex flex-col gap-2 px-3 py-2">
                            <div aria-hidden className="t-admin-overline text-fg-tertiary">
                                {t('shell.language')}
                            </div>
                            <div className="flex gap-0.5 rounded-sm border border-line-default bg-canvas p-0.5">
                                {languageOptions.map(({ value, label }) => (
                                    <button key={value} type="button" role="menuitemradio" lang={value} aria-checked={locale === value} onClick={() => setLocale(value)} className={optionClass}>
                                        {label}
                                    </button>
                                ))}
                            </div>
                        </div>
                        <hr className="border-line-default" />

                        <Link to="/account" role="menuitem" onClick={() => setOpen(false)} className={itemClass}>
                            <UserCircleIcon size={18} aria-hidden className="text-fg-secondary" />
                            {t('account.menu')}
                        </Link>
                        <Link to="/account/two-factor" role="menuitem" onClick={() => setOpen(false)} className={itemClass}>
                            <ShieldCheckIcon size={18} aria-hidden className="text-fg-secondary" />
                            {t('twoFactor.menu')}
                        </Link>
                        <hr className="border-line-default" />
                        <button type="button" role="menuitem" disabled={signingOut} onClick={onSignOut} className={`${itemClass} disabled:text-fg-disabled`}>
                            <SignOutIcon size={18} aria-hidden className="text-fg-secondary" />
                            {t('shell.signOut')}
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}

/** One click clears every cache (owner request 2026-12-23). Icon only below 1280 and beside the Ask panel. */
function ClearCacheButton({ compact }: { compact: boolean }) {
    const { t } = useI18n();
    const { clear, pending } = useClearCache();

    return (
        <button type="button" onClick={clear} disabled={pending} aria-busy={pending} title={t('clearCache.button')} className={`${buttonClass('outline', 'sm')} gap-1.5`}>
            <ArrowsClockwiseIcon size={16} aria-hidden className={pending ? 'motion-safe:animate-spin' : ''} />
            <span className={`max-xl:sr-only ${compact ? 'dock:sr-only' : ''}`}>{t('clearCache.button')}</span>
        </button>
    );
}

/**
 * Figma Topbar 187:474 (≥1024) and Topbar / Tablet 228:1857 (<1024): 60 high, bg/surface,
 * border/default bottom edge, no shadow. Search 420 wide with ⌘K, Dhaka clock chip,
 * Clear cache, View site, Ask (moved here by the owner, 2026-12-23), notifications, user menu
 * (which carries the language and the Light / Dark / System theme since 2026-12-21, Figma 856:85884). Below 1024 the menu button opens the drawer; from
 * 1280 (where the sidebar can expand) a collapse / expand button sits before the search.
 * While the Ask AI panel pushes the page (from `dock`, 1720) the bar compacts (Figma 605:50940):
 * search 200, the clock and View store hidden. Narrower, the panel docks below the bar, which
 * stays whole. Ask shows pressed either way.
 */
export const Topbar = forwardRef<HTMLButtonElement, TopbarProps>(function Topbar({ me, roleLabel, onOpenMenu, collapsed, onToggleCollapsed, ask, onSignOut, signingOut }, menuButtonRef) {
    const { t, locale } = useI18n();
    const time = useDhakaTime(locale);
    const compact = ask?.open === true;

    return (
        <header className="sticky top-0 z-20 flex h-15 shrink-0 items-center gap-2 border-b border-line-default bg-surface px-4 md:gap-3 lg:gap-4 lg:px-6">
            <IconButton ref={menuButtonRef} onClick={onOpenMenu} aria-label={t('shell.openMenu')} className="lg:hidden">
                <ListIcon size={20} aria-hidden />
            </IconButton>

            {/* Below 1280 the sidebar is always the icon rail, so the toggle only shows where it does something. */}
            <span className="hidden xl:flex">
                <IconButton onClick={onToggleCollapsed} aria-pressed={collapsed} aria-label={collapsed ? t('shell.expand') : t('shell.collapse')} title={collapsed ? t('shell.expand') : t('shell.collapse')}>
                    <SidebarSimpleIcon size={20} aria-hidden />
                </IconButton>
            </span>

            {/* Search is a placeholder until the global search endpoint lands. */}
            <SearchField label={t('shell.search')} placeholder={t('shell.search')} shortcut="⌘K" className={`hidden w-105 shrink lg:flex ${compact ? 'dock:w-50' : ''}`} />

            <div className="flex-1" />

            <span className={`hidden h-6.5 items-center gap-1.5 rounded-xs bg-subtle px-2.5 t-admin-caption whitespace-nowrap text-fg-secondary tabular md:inline-flex ${compact ? 'dock:hidden' : ''}`}>
                <ClockIcon size={14} aria-hidden />
                {t('shell.timezone', { time })}
            </span>
            {can(me, 'settings.update') && <ClearCacheButton compact={compact} />}
            {storefrontUrl && (
                <a
                    href={storefrontHref(storefrontUrl, locale)}
                    target="_blank"
                    rel="noopener noreferrer"
                    title={t('shell.viewSiteHint')}
                    aria-label={t('shell.viewSiteHint')}
                    className={`${buttonClass('outline', 'sm')} gap-1.5 ${compact ? 'dock:hidden' : ''}`}
                >
                    <ArrowSquareOutIcon size={16} aria-hidden />
                    <span className="hidden md:inline">{t('shell.viewSite')}</span>
                </a>
            )}
            {ask && (
                <button
                    ref={ask.ref}
                    type="button"
                    onClick={ask.onToggle}
                    aria-pressed={ask.open}
                    title={t('askAi.openHint')}
                    className={`${buttonClass('outline', 'sm')} gap-1.5 aria-pressed:border-line-brand aria-pressed:bg-brand-subtle aria-pressed:text-fg-brand`}
                >
                    <SparkleIcon size={16} aria-hidden className="text-fg-brand" />
                    <span className="max-sm:sr-only">{t('askAi.open')}</span>
                </button>
            )}
            <IconButton aria-label={t('shell.notifications')}>
                <BellIcon size={20} aria-hidden />
            </IconButton>
            <UserMenu me={me} roleLabel={roleLabel} onSignOut={onSignOut} signingOut={signingOut} />
        </header>
    );
});
