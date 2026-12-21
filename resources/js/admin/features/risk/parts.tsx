import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { EyeIcon, InfoIcon, PlugsIcon, ProhibitIcon, SealCheckIcon, ShieldIcon, ShieldWarningIcon, WifiSlashIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/lib/auth';
import { CourierLogo } from '@/features/couriers/logos/CourierLogo';
import { TabLink, TabList } from '@/components/ui/Tabs';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { takaText } from '@/lib/money';
import { ApiError } from '@/lib/api';
import { factorCodes, holdReasons, useSetPhoneStatus, type CourierRecord, type ListStatus, type ListStatusValue, type OurScore, type RiskFactorRow, type RiskLevel } from './api';

/*
 * Fraud & risk premium pass (Figma 504:75986, 2026-11-17): plain words first. Every number on
 * these screens is the server's — the browser only words and draws it (rules 1, 24). Our score
 * and the courier record stay separate blocks; a courier that cannot answer is never a zero
 * (rule 33b); nothing here cancels an order by itself (rule 23).
 */

/** "08 Nov 2026, 2:18 pm" in Dhaka time, Western digits (rules 11, 36). */
export function dhakaTime(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', {
        timeZone: 'Asia/Dhaka',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        numberingSystem: 'latn',
    }).format(new Date(iso));
}

/** "6260.00" → "৳6,260" — the admin's one formatter (lib/money, lakh grouping). */
export const taka = (decimal: string): string => takaText(decimal);

export function asLevel(level: string | null | undefined): RiskLevel {
    return level === 'high' || level === 'medium' ? level : 'low';
}

/** Below 1280 the queue opens the chosen order in place (Figma 390 frame 504:81866); jsdom has no matchMedia and lays out wide. */
export function useWide(): boolean {
    const query = '(min-width: 80rem)';
    const read = () => typeof window === 'undefined' || typeof window.matchMedia !== 'function' || window.matchMedia(query).matches;
    const [wide, setWide] = useState(read);
    useEffect(() => {
        if (typeof window.matchMedia !== 'function') return;
        const list = window.matchMedia(query);
        const update = () => setWide(list.matches);
        list.addEventListener('change', update);
        return () => list.removeEventListener('change', update);
    }, []);
    return wide;
}

const levelLook: Record<RiskLevel, { fill: string; icon: string; bar: string }> = {
    low: { fill: 'bg-success-subtle', icon: 'text-feedback-success', bar: 'bg-feedback-success' },
    medium: { fill: 'bg-warning-subtle', icon: 'text-status-low-stock', bar: 'bg-feedback-warning' },
    high: { fill: 'bg-danger-subtle', icon: 'text-feedback-danger', bar: 'bg-feedback-danger' },
};

/** Figma RiskPill 190:405: shield + level word + number on the level's tinted fill; the colour only reinforces. */
export function RiskPill({ level, score }: { level: RiskLevel; score: number }) {
    const { t } = useI18n();
    const look = levelLook[level];
    return (
        <span className={`inline-flex h-6 shrink-0 items-center gap-1 rounded-sm ${look.fill} px-2 t-admin-caption-strong whitespace-nowrap text-fg-primary`}>
            <ShieldWarningIcon size={14} aria-hidden className={look.icon} />
            {t(`risk.level.${level}` as MessageKey, { score })}
        </span>
    );
}

/** The section's tab strip: orders to check · phone lookup · risk rules. */
export function RiskTabs({ waiting }: { waiting?: number }) {
    const { t } = useI18n();
    return (
        <TabList label={t('risk.tabs')}>
            <TabLink to="/risk/queue" label={t('risk.tab.queue')} count={waiting} />
            <TabLink to="/risk/lookup" label={t('risk.tab.lookup')} />
            <TabLink to="/risk/rules" label={t('risk.tab.rules')} />
        </TabList>
    );
}

export const crumbs = (t: (k: MessageKey) => string, page: MessageKey) => [{ label: t('risk.crumb.deliver') }, { label: t('risk.crumb.section'), to: '/risk/queue' }, { label: t(page) }];

/** Opens and closes a native <dialog> with `open` (focus trap, Esc); the attribute stands in where showModal is missing (jsdom). */
export function useDialog(open: boolean) {
    const ref = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        }
    }, [open]);
    return ref;
}

export const cardClass = 'flex flex-col gap-4 rounded-md border border-line-default bg-surface p-5 shadow-e1';

/** A thin progress bar. `percent` is a share the server already gave us (a ratio, a contribution of a weight) — display only. */
export function Meter({ percent, tone, size = 'sm' }: { percent: number; tone: string; size?: 'sm' | 'md' }) {
    const width = Math.max(0, Math.min(100, percent));
    return (
        <span aria-hidden className={`block w-full overflow-hidden rounded-full bg-subtle ${size === 'md' ? 'h-2' : 'h-1.5'}`}>
            <span className={`block h-full rounded-full ${tone}`} style={{ width: `${width}%` }} />
        </span>
    );
}

/** "4/7" → ['4', '7'] — the scorer's own "count/total" value, worded, never recomputed. */
function pair(value: string | undefined): [string, string] {
    const [a = '0', b = '0'] = (value ?? '').split('/');
    return [a, b];
}

/** One factor of our score as a plain sentence ("Cancelled 4 of their 7 past orders"). */
export function factorSentence(f: Partial<RiskFactorRow>, t: (k: MessageKey, p?: Record<string, string | number>) => string): string {
    const code = f.code ?? '';
    if (!(factorCodes as readonly string[]).includes(code)) return code;
    if (code === 'cancellation_rate' || code === 'courier_return_rate') {
        const [a, b] = pair(f.value);
        return t(`risk.why.${code}` as MessageKey, { a, b });
    }
    return t(`risk.why.${code}` as MessageKey, { n: f.value ?? '' });
}

/** The single line a held order shows in the list: why it is waiting, in words. */
export function holdSentence(holds: string[], signals: Partial<RiskFactorRow>[], t: (k: MessageKey, p?: Record<string, string | number>) => string): string | null {
    if (holds.includes('blacklisted')) return t('risk.holdWhy.blacklisted');
    if (holds.includes('watchlist')) return t('risk.holdWhy.watchlist');
    if (holds.includes('high_risk_score')) {
        const top = [...signals].filter((s) => (s.contribution ?? 0) > 0).sort((a, b) => (b.contribution ?? 0) - (a.contribution ?? 0))[0];
        if (top) return factorSentence(top, t);
        return t('risk.holdWhy.high_risk_score');
    }
    const first = holds.find((h) => (holdReasons as readonly string[]).includes(h));
    return first ? t(`risk.holdWhy.${first}` as MessageKey) : null;
}

/**
 * "Why this order is paused" (Orders to check · V3, 849:84698): one plain sentence from our level,
 * then each hold reason as a chip. The factors that raised the score sit in Our score, beside the
 * BD Courier card — two checks, never one number (rule 24). Paused, never cancelled (rule 23).
 */
export function WhyPaused({ score, level, holds }: { score: number | null; level: RiskLevel; holds: string[] }) {
    const { t } = useI18n();
    const known = holds.filter((h) => (holdReasons as readonly string[]).includes(h));
    return (
        <section aria-labelledby="risk-why" className={`flex flex-col gap-3 rounded-md ${levelLook[level].fill} p-5`}>
            <div className="flex flex-wrap items-center gap-2">
                <ShieldWarningIcon size={20} aria-hidden className={levelLook[level].icon} />
                <h3 id="risk-why" className="flex-1 t-admin-body-strong text-fg-primary">
                    {t('risk.why.title')}
                </h3>
                <StatusChip label={t('risk.why.paused')} tone={level === 'high' ? 'danger' : 'warning'} />
            </div>
            <p className="t-admin-body text-fg-primary">{t(`risk.why.lead.${level}` as MessageKey, { score: score ?? 0 })}</p>
            {known.length > 0 && (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="t-admin-caption text-fg-secondary">{t('risk.why.heldBecause')}</span>
                    <ul className="flex flex-wrap gap-2">
                        {known.map((h) => (
                            <li key={h}>
                                <StatusChip label={t(`risk.holdWhy.${h}` as MessageKey)} tone={h === 'blacklisted' || h === 'high_risk_score' ? 'danger' : 'warning'} />
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

/** "Two separate checks, side by side — never added together" over Our score and BD Courier. */
export function ChecksNote({ lookup = false }: { lookup?: boolean }) {
    const { t } = useI18n();
    return (
        <p className="flex items-start gap-2 t-admin-caption text-fg-secondary">
            <InfoIcon size={16} aria-hidden className="mt-px shrink-0" />
            {t(lookup ? 'risk.checks.noteLookup' : 'risk.checks.note')}
        </p>
    );
}

/** The card header the V3 checks share: an icon tile, the title, a provenance line. */
function CheckHead({ id, title, caption }: { id: string; title: string; caption: string }) {
    return (
        <div className="flex items-start gap-3">
            <span aria-hidden className="grid size-9 shrink-0 place-items-center rounded-sm bg-brand-subtle text-fg-brand">
                <ShieldIcon size={20} />
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <h2 id={id} className="t-admin-section text-fg-primary">
                    {title}
                </h2>
                <p className="t-admin-caption tabular text-fg-secondary">{caption}</p>
            </div>
        </div>
    );
}

/**
 * "Our score" (Orders to check · V3 849:84759, Phone lookup · V3): the number, our level, each
 * factor that added points as a sentence, the ones that added nothing in one line, then our own
 * record with this phone. Every figure is the server's (rule 1); never a courier figure (rule 24).
 * On the queue it is the score the order was held on; on the lookup, the phone's score now.
 */
export function OurScoreCheck({
    score,
    level,
    factors,
    computedAt,
    preview = false,
    counts,
}: {
    score: number;
    level: RiskLevel;
    factors: Partial<RiskFactorRow>[];
    computedAt: string | null;
    preview?: boolean;
    counts: OurScore['counts'];
}) {
    const { t, locale } = useI18n();
    const fired = factors.filter((f) => (f.contribution ?? 0) > 0);
    const quiet = factors.filter((f) => f.contribution === 0 && f.code);
    const caption = !preview && computedAt ? t('risk.ours.provenance', { when: dhakaTime(computedAt, locale) }) : t('risk.ours.preview');
    return (
        <section className={cardClass} aria-labelledby="risk-ours">
            <CheckHead id="risk-ours" title={t('risk.ours.title')} caption={caption} />
            <div className="flex flex-wrap items-center gap-2">
                <span className={`t-admin-num-xl tabular ${levelLook[level].icon}`}>{score}</span>
                <span className="flex-1 t-admin-caption text-fg-secondary">{t('risk.ours.of100')}</span>
                <RiskPill level={level} score={score} />
            </div>
            {fired.length > 0 ? (
                <div className="flex flex-col gap-2">
                    <p className="t-admin-overline text-fg-secondary">{t('risk.ours.raised')}</p>
                    <ul className="flex flex-col gap-2" aria-label={t('risk.ours.raised')}>
                        {fired.map((f) => (
                            <li key={f.code} className="flex items-start gap-3">
                                <span className="inline-flex h-5.5 w-9 shrink-0 items-center justify-center rounded-xs bg-danger-subtle t-admin-caption-strong tabular text-feedback-danger">
                                    +{f.contribution}
                                </span>
                                <span className="t-admin-body text-fg-primary">{factorSentence(f, t)}</span>
                            </li>
                        ))}
                    </ul>
                </div>
            ) : (
                <p className="t-admin-body text-fg-secondary">{t('risk.ours.nothing')}</p>
            )}
            {quiet.length > 0 && (
                <p className="t-admin-caption text-fg-tertiary">{t('risk.ours.quiet', { list: quiet.map((f) => t(`risk.factor.${f.code}` as MessageKey)).join(', ') })}</p>
            )}
            <OurRecord counts={counts} />
        </section>
    );
}

/** "Our record with this phone": our own counts as one bar — delivered · cancelled · returned. Inside Our score. */
function OurRecord({ counts: c }: { counts: OurScore['counts'] }) {
    const { t } = useI18n();
    const parts: [MessageKey, number, string][] = [
        ['risk.record.delivered', c.delivered, 'bg-feedback-success'],
        ['risk.record.cancelled', c.cancelled, 'bg-feedback-danger'],
        ['risk.record.returned', c.returned + c.refused, 'bg-feedback-warning'],
    ];
    const total = parts.reduce((sum, p) => sum + p[1], 0);
    return (
        <div aria-labelledby="risk-ours-record" role="group" className="flex flex-col gap-2 border-t border-line-default pt-4">
            <p id="risk-ours-record" className="t-admin-overline text-fg-secondary">
                {t('risk.ours.recordTitle')}
            </p>
            <p className="t-admin-body-strong tabular text-fg-primary">{c.total_orders === 0 ? t('risk.record.none') : t('risk.record.orders', { count: c.total_orders })}</p>
            {total > 0 && (
                <span aria-hidden className="flex h-1.5 w-full gap-0.5 overflow-hidden rounded-full">
                    {parts
                        .filter((p) => p[1] > 0)
                        .map(([key, n, bar]) => (
                            <span key={key} className={`h-full rounded-full ${bar}`} style={{ flexGrow: n }} />
                        ))}
                </span>
            )}
            <ul className="flex flex-wrap gap-x-4 gap-y-1">
                {parts.map(([key, n, dot]) => (
                    <li key={key} className="flex items-center gap-1.5 t-admin-caption tabular text-fg-secondary">
                        <span aria-hidden className={`size-1.5 rounded-full ${dot}`} />
                        {t(key, { count: n })}
                    </li>
                ))}
                {c.failed_delivery > 0 && <li className="t-admin-caption tabular text-fg-secondary">{t('risk.record.failed', { count: c.failed_delivery })}</li>}
            </ul>
        </div>
    );
}

/** Reasons the owner can fix in courier settings (Pathao's `no_official_api` is not one). */
const fixableReasons = ['no_merchant_account', 'credentials_rejected'];
const knownReasons = ['no_merchant_account', 'credentials_rejected', 'no_official_api', 'driver_missing', 'provider_error'];

/** A provider's 0–1 ratio string as a whole percentage — display only. */
function percentOf(ratio: string | null): number | null {
    return ratio === null ? null : Math.round(Number(ratio) * 1000) / 10;
}

/** One connected courier: parcels and reports as tiles, delivered and cancelled as bars with a plain hint. */
function CourierCard({ p, compact }: { p: CourierRecord; compact: boolean }) {
    const { t, locale } = useI18n();
    const name = locale === 'bn' && p.name_bn ? p.name_bn : p.name;
    const delivered = percentOf(p.delivery_ratio);
    const cancelled = percentOf(p.cancellation_ratio);
    const parcels = p.total_parcels ?? p.volume;
    const bars: [MessageKey, number | null, number | null, string, MessageKey][] = [
        ['risk.courier.delivered', delivered, p.total_delivered, 'bg-feedback-success', 'risk.courier.deliveredHint'],
        ['risk.courier.cancelled', cancelled, p.total_cancelled, 'bg-feedback-danger', 'risk.courier.cancelledHint'],
    ];
    return (
        <div className="flex flex-col gap-3 rounded-md border border-line-default bg-surface p-4">
            <div className="flex items-center gap-2">
                <CourierLogo code={p.provider} className="size-5" />
                <p className="flex-1 t-admin-body-strong text-fg-primary">{name}</p>
                <StatusChip label={t('risk.courier.connected')} tone="success" />
            </div>
            {!compact && (
                <dl className="grid grid-cols-2 gap-3">
                    <div className="rounded-sm bg-subtle px-3 py-2">
                        <dt className="t-admin-caption text-fg-secondary">{t('risk.courier.parcels')}</dt>
                        <dd className="t-admin-num tabular text-fg-primary">{parcels ?? '—'}</dd>
                    </div>
                    <div className="rounded-sm bg-subtle px-3 py-2">
                        <dt className="t-admin-caption text-fg-secondary">{t('risk.courier.fraud')}</dt>
                        <dd className="t-admin-num tabular text-fg-primary">{p.total_fraud_reports ?? '—'}</dd>
                    </div>
                </dl>
            )}
            {bars.map(([label, pct, count, tone, hint]) => (
                <div key={label} className="flex flex-col gap-1">
                    <p className="flex items-center justify-between gap-2">
                        <span className="t-admin-body text-fg-primary">{t(label)}</span>
                        <span className="t-admin-body-strong tabular text-fg-primary">{pct === null ? (count ?? '—') : `${pct}%${count === null ? '' : ` · ${count}`}`}</span>
                    </p>
                    {pct !== null && <Meter percent={pct} tone={tone} size="md" />}
                    {!compact && pct !== null && <p className="t-admin-caption text-fg-tertiary">{t(hint, { percent: pct })}</p>}
                </div>
            ))}
            <p className="t-admin-caption tabular text-fg-tertiary">
                {compact && parcels !== null ? `${t('risk.courier.parcelsShort', { parcels: String(parcels) })} · ` : ''}
                {compact && p.total_fraud_reports !== null ? `${t('risk.courier.reportsShort', { count: p.total_fraud_reports })} · ` : ''}
                {t('risk.courier.fetchedAt', { when: p.fetched_at ? dhakaTime(p.fetched_at, locale) : '—' })}
            </p>
        </div>
    );
}

/**
 * "What the couriers say" (Figma 504:80850 right column): each courier's OFFICIAL record, or why it
 * has none. With no courier answering, one explicit "not connected" state — never a zero (rule
 * 33b); once one answers, the rest are a line each. Never blended with our score (rule 24).
 */
export function CourierPanel({
    checkedAt,
    providers,
    compact = false,
    variant = 'default',
}: {
    checkedAt: string;
    providers: CourierRecord[];
    compact?: boolean;
    /** `order`: Order detail's RiskScoreCard / Compact panel B (Figma 241:32807) — top bar, eyebrow, title, provenance. */
    variant?: 'default' | 'order';
}) {
    const order = variant === 'order';
    const { t, locale } = useI18n();
    const { data: me } = useMe();
    const connected = providers.filter((p) => p.connected);
    const missing = providers.filter((p) => !p.connected);
    const name = (p: CourierRecord) => (locale === 'bn' && p.name_bn ? p.name_bn : p.name);
    const reason = (p: CourierRecord) => t(`risk.courier.reason.${knownReasons.includes(p.reason ?? '') ? p.reason : 'other'}` as MessageKey, { name: name(p) });
    const settingsLink = can(me, 'settings.manage_integrations') && (
        <Link
            to="/integrations/couriers"
            className={`inline-flex items-center rounded-sm border border-line-default bg-surface text-fg-primary hover:bg-subtle ${order ? 'h-9 gap-2 px-3.5 t-admin-button' : 'h-8 gap-1.5 px-3 t-admin-button-sm'}`}
        >
            <PlugsIcon size={16} aria-hidden />
            {t('risk.courier.settings')}
        </Link>
    );
    return (
        <section
            className={`relative flex flex-col gap-4 rounded-md border border-dashed border-line-strong bg-surface p-5 ${order ? 'pt-4.25' : ''}`}
            aria-labelledby="risk-courier"
        >
            {/* The design's 4px bar over the dashed edge: drawn, not clipped (Figma rule 17). */}
            {order && <span aria-hidden className="absolute -inset-x-px -top-px h-1 rounded-t-md bg-fg-secondary" />}
            {order ? (
                <div className="flex flex-col gap-0.5">
                    <p className="t-admin-overline text-fg-secondary">{t('risk.courier.eyebrow')}</p>
                    <h2 id="risk-courier" className="t-admin-section text-fg-primary">
                        {t('risk.courier.recordTitle')}
                    </h2>
                    <p className="flex items-center gap-1.5 t-admin-caption text-fg-tertiary">
                        <ShieldIcon size={14} aria-hidden className="shrink-0" />
                        {t('risk.courier.checked', { when: dhakaTime(checkedAt, locale) })}
                    </p>
                </div>
            ) : (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="risk-courier" className="t-admin-overline text-fg-secondary">
                        {t('risk.courier.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-tertiary">{t('risk.courier.checked', { when: dhakaTime(checkedAt, locale) })}</p>
                </div>
            )}
            {connected.map((p) => (
                <CourierCard key={p.provider} p={p} compact={compact} />
            ))}
            {missing.length > 0 && connected.length === 0 && (
                <div className={`flex flex-col items-center rounded-sm bg-subtle text-center ${order ? 'gap-2.5 px-5 py-6' : 'gap-2 rounded-md px-6 py-6'}`}>
                    <WifiSlashIcon size={order ? 32 : 28} aria-hidden className="text-fg-secondary" />
                    <p className="t-admin-section text-fg-primary">{t('risk.courier.notConnected')}</p>
                    <p className="t-admin-body text-fg-secondary">{t('risk.courier.notConnectedBody')}</p>
                    <ul className="flex flex-col gap-1">
                        {missing.map((p) => (
                            <li key={p.provider} className={`t-admin-caption ${order ? 'text-fg-tertiary' : 'text-fg-secondary'}`}>
                                {reason(p)}
                            </li>
                        ))}
                    </ul>
                    {settingsLink}
                </div>
            )}
            {/* Another courier did answer: no "nothing is connected" state, just why the rest are absent. */}
            {missing.length > 0 && connected.length > 0 && (
                <div className="flex flex-col items-start gap-2">
                    <ul className="flex w-full flex-col gap-2">
                        {missing.map((p) => (
                            <li key={p.provider} className="flex items-center gap-3 rounded-md bg-subtle px-4 py-3">
                                <WifiSlashIcon size={18} aria-hidden className="shrink-0 text-fg-tertiary" />
                                <span className="t-admin-caption text-fg-secondary">{reason(p)}</span>
                            </li>
                        ))}
                    </ul>
                    {missing.some((p) => fixableReasons.includes(p.reason ?? '')) && settingsLink}
                </div>
            )}
        </section>
    );
}

const statusIcon: Record<ListStatusValue, ReactNode> = {
    normal: <SealCheckIcon size={16} aria-hidden className="text-fg-secondary" />,
    watch: <EyeIcon size={16} aria-hidden className="text-status-low-stock" />,
    blacklist: <ProhibitIcon size={16} aria-hidden className="text-feedback-danger" />,
    whitelist: <SealCheckIcon size={16} aria-hidden className="text-feedback-success" />,
};
const statusFill: Record<ListStatusValue, string> = {
    normal: 'bg-surface border border-line-default',
    watch: 'bg-warning-subtle',
    blacklist: 'bg-danger-subtle',
    whitelist: 'bg-success-subtle',
};

/** The staff decision strip: status, the reason in their words, who and when — a third, separate block. */
export function ListStatusBanner({ status, phone, onChanged }: { status: ListStatus; phone: string | null; onChanged?: () => void }) {
    const { t, locale } = useI18n();
    const { data: me } = useMe();
    const [open, setOpen] = useState(false);
    return (
        <section className={`flex flex-wrap items-center gap-4 rounded-md px-5 py-4 ${statusFill[status.value]}`} aria-label={t('risk.status.region')}>
            <span className="inline-flex items-center gap-1.5 rounded-sm border border-line-default bg-surface px-2.5 py-1 t-admin-body-strong text-fg-primary">
                {statusIcon[status.value]}
                {t(`risk.status.label.${status.value}` as MessageKey)}
            </span>
            <div className="flex min-w-0 flex-1 flex-col">
                <p className="t-admin-body text-fg-primary">{status.reason ? t('risk.status.quote', { reason: status.reason }) : t('risk.status.none')}</p>
                {status.set_at && (
                    <p className="t-admin-caption text-fg-secondary">
                        {t('risk.status.setBy', {
                            who: status.set_by ?? '—',
                            when: dhakaTime(status.set_at, locale),
                        })}
                    </p>
                )}
            </div>
            {phone && can(me, 'risk.manage_lists') && (
                <Button variant="outline" size="sm" onClick={() => setOpen(true)}>
                    {t('risk.status.change')}
                </Button>
            )}
            {open && phone && <StatusDialog phone={phone} current={status.value} onClose={() => setOpen(false)} onSaved={onChanged} />}
        </section>
    );
}

/** Phone lookup · V3: the staff decision as a card under Our score — a person's judgement, kept apart from both scores. */
export function ListStatusCard({ status, phone }: { status: ListStatus; phone: string | null }) {
    const { t, locale } = useI18n();
    const { data: me } = useMe();
    const [open, setOpen] = useState(false);
    return (
        <section className={cardClass} aria-labelledby="risk-status-card">
            <div className="flex items-start gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id="risk-status-card" className="t-admin-section text-fg-primary">
                        {t('risk.status.cardTitle')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('risk.status.cardCaption')}</p>
                </div>
                <span className={`inline-flex items-center gap-1.5 rounded-xs px-2 py-0.5 t-admin-caption-strong text-fg-primary ${statusFill[status.value]}`}>
                    {statusIcon[status.value]}
                    {t(`risk.status.label.${status.value}` as MessageKey)}
                </span>
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <p className="t-admin-body text-fg-primary">
                        {status.reason ? t('risk.status.quote', { reason: status.reason }) : status.value === 'normal' ? t('risk.status.cardNone') : t('risk.status.none')}
                    </p>
                    {status.set_at && <p className="t-admin-caption tabular text-fg-secondary">{t('risk.status.setByShort', { who: status.set_by ?? '—', when: dhakaTime(status.set_at, locale) })}</p>}
                </div>
                {phone && can(me, 'risk.manage_lists') && (
                    <Button variant="outline" size="sm" onClick={() => setOpen(true)}>
                        <ProhibitIcon size={16} aria-hidden />
                        {t('risk.status.change')}
                    </Button>
                )}
            </div>
            {open && phone && <StatusDialog phone={phone} current={status.value} onClose={() => setOpen(false)} />}
        </section>
    );
}

/** Change a phone's list status: a reason always, the last 4 digits typed to blacklist. */
export function StatusDialog({ phone, current, preset, onClose, onSaved }: { phone: string; current: ListStatusValue; preset?: ListStatusValue; onClose: () => void; onSaved?: () => void }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const save = useSetPhoneStatus();
    const [status, setStatus] = useState<ListStatusValue>(preset ?? current);
    const [reason, setReason] = useState('');
    const [confirm, setConfirm] = useState('');
    const [error, setError] = useState<string | null>(null);
    const submit = () =>
        save.mutate(
            {
                phone,
                status,
                reason,
                confirm: status === 'blacklist' ? confirm : null,
            },
            {
                onSuccess: () => {
                    notify(t('risk.status.saved'));
                    onSaved?.();
                    onClose();
                },
                onError: (e) => setError(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.title) : t('risk.error')),
            },
        );
    return (
        <div role="dialog" aria-modal="true" aria-labelledby="risk-status-title" className="fixed inset-0 z-50 grid place-items-center bg-canvas/80 p-4">
            <form
                className="flex w-full max-w-130 flex-col gap-4 rounded-lg border border-line-default bg-surface p-5 shadow-e4"
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                <h2 id="risk-status-title" className="t-admin-section text-fg-primary">
                    {t('risk.status.title')}
                </h2>
                <p className="t-admin-body text-fg-secondary">{t('risk.status.body')}</p>
                <Field label={t('risk.status.status')}>
                    {({ id, describedBy, invalid }) => (
                        <Select id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} value={status} onChange={(e) => setStatus(e.target.value as ListStatusValue)}>
                            {(['normal', 'watch', 'blacklist', 'whitelist'] as const).map((s) => (
                                <option key={s} value={s}>
                                    {t(`risk.status.label.${s}` as MessageKey)}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
                <Field label={t('risk.status.reason')} required>
                    {({ id, describedBy, invalid }) => (
                        <Input
                            id={id}
                            aria-describedby={describedBy}
                            aria-invalid={invalid || undefined}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            required
                            minLength={3}
                            maxLength={500}
                        />
                    )}
                </Field>
                {status === 'blacklist' && (
                    <Field label={t('risk.status.confirm')} required>
                        {({ id, describedBy, invalid }) => (
                            <Input
                                id={id}
                                aria-describedby={describedBy}
                                aria-invalid={invalid || undefined}
                                value={confirm}
                                onChange={(e) => setConfirm(e.target.value)}
                                inputMode="numeric"
                                maxLength={4}
                                className="tabular"
                            />
                        )}
                    </Field>
                )}
                {error && (
                    <p role="alert" className="t-admin-caption text-feedback-danger">
                        {error}
                    </p>
                )}
                <div className="flex justify-end gap-2 border-t border-line-default pt-4">
                    <Button type="button" variant="ghost" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant={status === 'blacklist' ? 'danger' : 'primary'}
                        disabled={save.isPending || reason.trim().length < 3 || (status === 'blacklist' && confirm.length !== 4)}
                    >
                        {t('risk.status.save')}
                    </Button>
                </div>
            </form>
        </div>
    );
}
