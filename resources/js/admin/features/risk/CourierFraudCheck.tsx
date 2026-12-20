import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState, type CSSProperties } from 'react';
import { Link } from 'react-router';
import { ArrowClockwiseIcon, CaretDownIcon, MegaphoneIcon, PlugsIcon, ShieldCheckIcon, WarningIcon, WifiSlashIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/features/auth/api';
import { CourierLogo } from '@/features/couriers/logos/CourierLogo';
import { Button, buttonClass } from '@/components/ui/Button';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { dhakaTime, Meter } from './parts';
import { useOrderFraudCheck, usePhoneFraudCheck, useRecheckFraud, type CourierFraudCheck, type DeliveryBand, type FraudCourierRow } from './api';

/** "+8801922118776" or "01922118776" → "01922-118 776", how staff read a number back; a non-breaking hyphen and space keep it on one line. Display only. */
export function fraudPhone(phone: string): string {
    const local = /^\+8801\d{9}$/.test(phone) ? `0${phone.slice(4)}` : phone;
    return /^01\d{9}$/.test(local) ? `${local.slice(0, 5)}\u2011${local.slice(5, 8)}\u00a0${local.slice(8)}` : phone;
}

/** "2:30 pm" when the answer was fetched today (Dhaka), else "19 Dec, 11:35 pm". Western digits (rule 36). */
export function checkedAt(iso: string, locale: string, now: Date = new Date()): string {
    const tag = locale === 'bn' ? 'bn-BD' : 'en-GB';
    const base = { timeZone: 'Asia/Dhaka', numberingSystem: 'latn' } as const;
    const day = (d: Date) => new Intl.DateTimeFormat('en-CA', { ...base, year: 'numeric', month: '2-digit', day: '2-digit' }).format(d);
    const when = new Date(iso);
    const time = new Intl.DateTimeFormat(tag, { ...base, hour: 'numeric', minute: '2-digit', hour12: true }).format(when).toLowerCase();
    if (day(when) === day(now)) return time;
    return `${new Intl.DateTimeFormat(tag, { ...base, day: 'numeric', month: 'short' }).format(when)}, ${time}`;
}

/** Delivered vs returned as one bar: green for delivered, red for returned (Figma Summary › Split bar). */
function SplitBar({ delivered, returned }: { delivered: number; returned: number }) {
    const total = delivered + returned;
    const share = total > 0 ? (delivered / total) * 100 : 0;
    return (
        <span aria-hidden className="flex h-1.5 w-full gap-0.5 overflow-hidden rounded-full bg-subtle">
            {delivered > 0 && <span className="block h-full rounded-full bg-feedback-success" style={{ width: `${share}%` }} />}
            {returned > 0 && <span className="block h-full flex-1 rounded-full bg-feedback-danger" />}
        </span>
    );
}

/** "• 11 delivered  • 1 returned" with the two tones as dots, as in the CourierRow component. */
function DotSplit({ delivered, returned }: { delivered: number; returned: number }) {
    const { t } = useI18n();
    return (
        <span className="flex items-center gap-3">
            <span className="flex items-center gap-1">
                <span aria-hidden className="size-1.5 rounded-full bg-feedback-success" />
                {t('fraud.dot.delivered', { count: delivered })}
            </span>
            <span className="flex items-center gap-1">
                <span aria-hidden className="size-1.5 rounded-full bg-feedback-danger" />
                {t('fraud.dot.returned', { count: returned })}
            </span>
        </span>
    );
}

function parcelsText(t: ReturnType<typeof useI18n>['t'], count: number): string {
    return t(count === 1 ? 'fraud.parcels.one' : 'fraud.parcels', { count });
}

/*
 * Courier fraud check (Figma `FraudCheck / Panel` 810:2912 — Connected, Not connected, Fallback;
 * screens in "03b · Orders — Variation 2", 810:77700). BD Courier's cross-courier record of a
 * phone, or our connected couriers' own checks when BD Courier cannot answer (plan limit reached,
 * down, no key) and the owner's switch is on. Every number and band is the server's (rule 1);
 * it sits beside our score, never inside it (rule 24); a provider that cannot answer is said in
 * words, never as zeros (rule 33b); nothing here holds or cancels an order (rules 23, 24b).
 */

export const bandTone: Record<DeliveryBand, StatusTone> = {
    trusted: 'success',
    good: 'info',
    watch: 'warning',
    risky: 'danger',
    no_record: 'neutral',
};

const bandText: Record<DeliveryBand, string> = {
    trusted: 'text-feedback-success',
    good: 'text-feedback-success',
    watch: 'text-status-low-stock',
    risky: 'text-feedback-danger',
    no_record: 'text-fg-tertiary',
};

const bandBar: Record<DeliveryBand, string> = {
    trusted: 'bg-feedback-success',
    good: 'bg-feedback-success',
    watch: 'bg-feedback-warning',
    risky: 'bg-feedback-danger',
    no_record: 'bg-subtle',
};

const reasons = ['not_connected', 'credentials_rejected', 'limit_reached', 'provider_error'] as const;
const reasonKey = (reason: string | null | undefined): MessageKey =>
    `fraud.reason.${(reasons as readonly string[]).includes(reason ?? '') ? reason : 'provider_error'}` as MessageKey;

/** One courier (Figma `FraudCheck / CourierCard` 809:2809): mark, name, band, rate, bar, counts. */
function CourierCard({ c }: { c: FraudCourierRow }) {
    const { t } = useI18n();
    const counted = c.parcels > 0;
    return (
        <li className="flex flex-col gap-2 rounded-md border border-line-default bg-surface p-3">
            <div className="flex items-center gap-2">
                <CourierLogo code={c.code} className="size-5" />
                <p className="min-w-0 flex-1 truncate t-admin-body-strong text-fg-primary">{c.name}</p>
                <StatusChip label={t(`fraud.band.${c.band}` as MessageKey)} tone={bandTone[c.band]} />
            </div>
            <p className="flex items-baseline justify-between gap-2">
                <span className="flex items-baseline gap-1">
                    <span className={`t-admin-num tabular ${bandText[c.band]}`}>{c.rate === null ? '—' : `${c.rate}%`}</span>
                    {c.rate !== null && <span className="t-admin-caption text-fg-secondary">{t('fraud.delivered')}</span>}
                </span>
                <span className="t-admin-caption-strong tabular text-fg-primary">
                    {counted ? t('fraud.parcels', { count: c.parcels }) : c.parcel_range ? t('fraud.parcelsRange', { range: c.parcel_range }) : t('fraud.noParcels')}
                </span>
            </p>
            <Meter percent={c.rate ?? 0} tone={bandBar[c.band]} size="md" />
            <p className="t-admin-caption tabular text-fg-secondary">
                {counted ? t('fraud.split', { delivered: c.delivered, returned: c.returned }) : c.rate_only ? t('fraud.rateOnly') : t('fraud.noHistory')}
            </p>
        </li>
    );
}

/** The dropdown's compact courier row (Figma `FraudCheck / CourierRow`): name, rate and band on one line; bar and counts under it. */
function CourierRow({ c }: { c: FraudCourierRow }) {
    const { t } = useI18n();
    const counted = c.parcels > 0;
    return (
        <li className="flex flex-col gap-1.5 rounded-sm border border-line-default bg-surface px-3 py-2">
            <div className="flex items-center gap-2">
                <CourierLogo code={c.code} className="size-4" />
                <p className="min-w-0 flex-1 truncate t-admin-body-strong text-fg-primary">{c.name}</p>
                <span className={`t-admin-body-strong tabular ${bandText[c.band]}`}>{c.rate === null ? '—' : `${c.rate}%`}</span>
                <StatusChip label={t(`fraud.band.${c.band}` as MessageKey)} tone={bandTone[c.band]} />
            </div>
            <Meter percent={c.rate ?? 0} tone={bandBar[c.band]} />
            <p className="flex justify-between gap-2 t-admin-caption tabular text-fg-secondary">
                {counted ? <DotSplit delivered={c.delivered} returned={c.returned} /> : <span>{c.rate_only ? t('fraud.rateOnly') : t('fraud.noHistory')}</span>}
                <span>{counted ? parcelsText(t, c.parcels) : c.parcel_range ? t('fraud.parcelsRange', { range: c.parcel_range }) : ''}</span>
            </p>
        </li>
    );
}

/** Not connected, a refused key, a used-up plan with no fallback: words and a way to fix it, never zeros. */
function Unavailable({ reason }: { reason: string | null }) {
    const { t } = useI18n();
    const { data: me } = useMe();
    return (
        <div className="flex flex-col items-center gap-2 rounded-md border border-dashed border-line-strong bg-subtle px-6 py-6 text-center">
            <WifiSlashIcon size={28} aria-hidden className="text-fg-secondary" />
            <p className="t-admin-section text-fg-primary">{t(`${reasonKey(reason)}.title` as MessageKey)}</p>
            <p className="max-w-xl t-admin-body text-fg-secondary">{t(`${reasonKey(reason)}.body` as MessageKey)}</p>
            {can(me, 'risk.manage_rules') && (
                <Link to="/risk/rules#bdcourier" className={buttonClass('outline')}>
                    <PlugsIcon size={16} aria-hidden />
                    {t(reason === 'not_connected' ? 'fraud.connect' : 'fraud.openSettings')}
                </Link>
            )}
        </div>
    );
}

export function CourierFraudCheckView({
    data,
    phoneLabel,
    onRecheck,
    rechecking,
    bare = false,
}: {
    data: CourierFraudCheck;
    phoneLabel?: string | null;
    onRecheck?: () => void;
    rechecking?: boolean;
    /** Inside the order header's dropdown: no card border or shadow of its own. */
    bare?: boolean;
}) {
    const { t, locale } = useI18n();
    const fallback = data.fallback_from;
    const summary = data.summary;
    const withHistory = data.couriers.filter((c) => c.parcels > 0 || c.rate_only);
    const caption = !data.connected
        ? t('fraud.caption.none')
        : fallback
          ? t('fraud.caption.fallback', { when: data.fetched_at ? dhakaTime(data.fetched_at, locale) : '—' })
          : bare
            ? t('fraud.caption.short', { when: data.fetched_at ? checkedAt(data.fetched_at, locale) : '—' })
            : t('fraud.caption.bdcourier', { when: data.fetched_at ? dhakaTime(data.fetched_at, locale) : '—' });

    return (
        <section aria-labelledby="fraud-check" className={`flex flex-col ${bare ? 'gap-3' : 'gap-4 rounded-md border border-line-default bg-surface p-5 shadow-e1'}`}>
            <div className="flex items-start gap-3">
                <span aria-hidden className={`grid shrink-0 place-items-center rounded-sm bg-brand-subtle text-fg-brand ${bare ? 'size-8' : 'size-9'}`}>
                    <ShieldCheckIcon size={bare ? 18 : 20} />
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id="fraud-check" className={bare ? 't-admin-body-strong text-fg-primary' : 't-admin-section text-fg-primary'}>
                        {phoneLabel ? t('fraud.titleFor', { phone: fraudPhone(phoneLabel) }) : t('fraud.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{caption}</p>
                </div>
                {onRecheck && (
                    <Button variant="outline" size="sm" onClick={onRecheck} disabled={rechecking}>
                        {(!bare || rechecking) && <ArrowClockwiseIcon size={16} aria-hidden className={rechecking ? 'animate-spin motion-reduce:animate-none' : ''} />}
                        {t('fraud.recheck')}
                    </Button>
                )}
            </div>

            {!data.connected && <Unavailable reason={data.reason} />}

            {data.connected && fallback && (
                <div role="status" className="flex items-start gap-2 rounded-sm bg-warning-subtle p-3">
                    <WarningIcon size={18} aria-hidden className="mt-0.5 shrink-0 text-feedback-warning" />
                    <div className="flex flex-col gap-0.5">
                        <p className="t-admin-body-strong text-fg-primary">{t(`${reasonKey(fallback.reason)}.fallbackTitle` as MessageKey)}</p>
                        <p className="t-admin-caption text-fg-secondary">{t('fraud.fallbackBody')}</p>
                    </div>
                </div>
            )}

            {data.connected && summary && !fallback && bare && (
                <div className="flex flex-col gap-1.5 rounded-sm bg-subtle px-3 py-2.5">
                    <p className="flex items-center gap-2">
                        <span className={`t-admin-num-md tabular ${bandText[summary.band]}`}>{summary.rate === null ? '—' : `${summary.rate}%`}</span>
                        <span className="min-w-0 flex-1 t-admin-caption text-fg-secondary">{t('fraud.summary.rate')}</span>
                        <StatusChip label={t(`fraud.verdict.${summary.band}` as MessageKey)} tone={bandTone[summary.band]} />
                    </p>
                    <SplitBar delivered={summary.delivered} returned={summary.returned} />
                    <p className="t-admin-caption tabular text-fg-secondary">
                        {t('fraud.summary.split', { parcels: summary.parcels, delivered: summary.delivered, returned: summary.returned, couriers: summary.couriers_with_history })}
                    </p>
                </div>
            )}

            {data.connected && summary && !fallback && !bare && (
                <div className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-md bg-subtle p-4">
                    <div className="flex flex-col">
                        <span className={`t-admin-num-xl tabular ${bandText[summary.band]}`}>{summary.rate === null ? '—' : `${summary.rate}%`}</span>
                        <span className="t-admin-caption text-fg-secondary">{t('fraud.summary.rate')}</span>
                    </div>
                    <div className="flex min-w-48 flex-1 flex-col gap-1.5">
                        <Meter percent={summary.rate ?? 0} tone={bandBar[summary.band]} size="md" />
                        <p className="t-admin-caption tabular text-fg-secondary">
                            {t('fraud.summary.split', { parcels: summary.parcels, delivered: summary.delivered, returned: summary.returned, couriers: summary.couriers_with_history })}
                        </p>
                    </div>
                    <StatusChip label={t(`fraud.verdict.${summary.band}` as MessageKey)} tone={bandTone[summary.band]} />
                </div>
            )}

            {data.connected && (
                <ul className={`grid grid-cols-1 ${bare ? 'gap-2' : 'gap-3 sm:grid-cols-2 xl:grid-cols-3'}`} aria-label={t('fraud.couriers')}>
                    {(fallback ? data.couriers : [...withHistory, ...data.couriers.filter((c) => !withHistory.includes(c))]).map((c) => {
                        return bare ? <CourierRow key={c.code} c={c} /> : <CourierCard key={c.code} c={c} />;
                    })}
                </ul>
            )}

            {data.reports.length > 0 && (
                <div className="flex flex-col gap-2">
                    <h3 className="t-admin-overline text-fg-secondary">{t('fraud.reports', { count: data.reports.length })}</h3>
                    <ul className="flex flex-col gap-2">
                        {data.reports.map((r, i) => (
                            <li key={i} className="flex items-start gap-2 rounded-sm bg-subtle px-3 py-2">
                                <MegaphoneIcon size={16} aria-hidden className="mt-0.5 shrink-0 text-fg-secondary" />
                                <p className="t-admin-caption text-fg-primary">
                                    {r.courier_name && <span className="t-admin-caption-strong">{r.courier_name} · </span>}
                                    {r.details}
                                    {r.reported_at && <span className="text-fg-tertiary"> · {dhakaTime(r.reported_at, locale)}</span>}
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {data.connected && <p className="t-admin-caption text-fg-tertiary">{t(fallback ? 'fraud.source.couriers' : 'fraud.source.bdcourier')}</p>}
        </section>
    );
}

function Skeleton() {
    const { t } = useI18n();
    return (
        <section aria-busy className="flex flex-col gap-4 rounded-md border border-line-default bg-surface p-5 shadow-e1">
            <p className="t-admin-section text-fg-primary">{t('fraud.title')}</p>
            <p className="t-admin-caption text-fg-secondary">{t('fraud.loading')}</p>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                {[0, 1, 2].map((i) => (
                    <span key={i} className="h-24 animate-pulse rounded-md bg-subtle motion-reduce:animate-none" />
                ))}
            </div>
        </section>
    );
}

function Failed() {
    const { t } = useI18n();
    return (
        <section className="flex items-center gap-2 rounded-md border border-line-default bg-surface p-5">
            <WarningIcon size={18} aria-hidden className="text-feedback-warning" />
            <p className="t-admin-body text-fg-secondary">{t('fraud.failed')}</p>
        </section>
    );
}

/** Create order: the phone just typed (E.164 or 01…); shows nothing until it is a valid number. */
export function PhoneFraudCheck({ phone, phoneLabel }: { phone: string | null; phoneLabel?: string | null }) {
    const query = usePhoneFraudCheck(phone);
    const recheck = useRecheckFraud();
    if (!phone) return null;
    if (query.isPending) return <Skeleton />;
    if (query.isError || !query.data) return <Failed />;
    return <CourierFraudCheckView data={query.data} phoneLabel={phoneLabel} onRecheck={() => recheck.mutate({ phone })} rechecking={recheck.isPending} />;
}

/**
 * Order detail header: "Check fraud", after Edit order. Opens a dropdown with the order phone's
 * courier fraud check. BD Courier is asked only when the dropdown first opens, so viewing an
 * order never spends a plan call; the answer then stays in the query cache. Non-modal
 * disclosure: Escape or a click outside closes it and returns focus to the button.
 */
export function OrderFraudCheckButton({ orderId, phoneLabel }: { orderId: number; phoneLabel?: string | null }) {
    const { t } = useI18n();
    const [open, setOpen] = useState(false);
    const [asked, setAsked] = useState(false);
    const [style, setStyle] = useState<CSSProperties>({ position: 'fixed' });
    const panelId = useId();
    const button = useRef<HTMLButtonElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const query = useOrderFraudCheck(asked ? orderId : null);
    const recheck = useRecheckFraud();

    const close = useCallback((refocus: boolean) => {
        setOpen(false);
        if (refocus) button.current?.focus();
    }, []);

    /** Under the button, end-aligned, kept inside the viewport (8px margin) — it is fixed so no card clips it. */
    const place = useCallback(() => {
        if (!button.current) return;
        const box = button.current.getBoundingClientRect();
        const viewport = document.documentElement.clientWidth;
        const width = Math.min(420, viewport - 16);
        const left = Math.max(8, Math.min(box.right - width, viewport - width - 8));
        const top = box.bottom + 4;
        setStyle({ position: 'fixed', top, left, width, maxHeight: Math.min(560, window.innerHeight - top - 8) });
    }, []);

    useLayoutEffect(() => {
        if (!open) return;
        place();
        panel.current?.focus();
    }, [open, place]);

    useEffect(() => {
        if (!open) return;
        const outside = (e: MouseEvent) => {
            const target = e.target as Node;
            if (!panel.current?.contains(target) && !button.current?.contains(target)) close(false);
        };
        const escape = (e: globalThis.KeyboardEvent) => e.key === 'Escape' && close(true);
        document.addEventListener('mousedown', outside);
        document.addEventListener('keydown', escape);
        window.addEventListener('scroll', place, true);
        window.addEventListener('resize', place);
        return () => {
            document.removeEventListener('mousedown', outside);
            document.removeEventListener('keydown', escape);
            window.removeEventListener('scroll', place, true);
            window.removeEventListener('resize', place);
        };
    }, [open, close, place]);

    return (
        <>
            <Button
                ref={button}
                variant="outline"
                aria-expanded={open}
                aria-controls={open ? panelId : undefined}
                onClick={() => (open ? close(false) : (setAsked(true), setOpen(true)))}
            >
                <ShieldCheckIcon size={16} aria-hidden />
                {t('fraud.checkButton')}
                <CaretDownIcon size={14} aria-hidden className={`transition-transform duration-150 ease-standard ${open ? 'rotate-180' : ''}`} />
            </Button>
            {open && (
                <div
                    ref={panel}
                    id={panelId}
                    role="dialog"
                    aria-label={t('fraud.title')}
                    tabIndex={-1}
                    style={style}
                    className="z-50 overflow-y-auto rounded-md border border-line-default bg-surface-raised p-4 text-start shadow-e3 outline-none"
                >
                    {query.isPending ? (
                        <p aria-busy className="flex flex-col gap-3">
                            <span className="t-admin-section text-fg-primary">{t('fraud.title')}</span>
                            <span className="t-admin-caption text-fg-secondary">{t('fraud.loading')}</span>
                            <span className="grid grid-cols-1 gap-3">
                                {[0, 1, 2].map((i) => (
                                    <span key={i} className="h-24 animate-pulse rounded-md bg-subtle motion-reduce:animate-none" />
                                ))}
                            </span>
                        </p>
                    ) : query.isError || !query.data ? (
                        <p className="flex items-center gap-2 t-admin-body text-fg-secondary">
                            <WarningIcon size={18} aria-hidden className="shrink-0 text-feedback-warning" />
                            {t('fraud.failed')}
                        </p>
                    ) : (
                        <CourierFraudCheckView bare data={query.data} phoneLabel={phoneLabel} onRecheck={() => recheck.mutate({ orderId })} rechecking={recheck.isPending} />
                    )}
                </div>
            )}
        </>
    );
}

/** Orders board, under the RiskPill: "33% · 12 parcels", stored answers only (Figma 810:79355). */
export function CourierDeliveryLine({ delivery }: { delivery: { rate: number | null; parcels: number; band: DeliveryBand } | null | undefined }) {
    const { t } = useI18n();
    if (!delivery) return null;
    return (
        <span className="block t-admin-caption tabular whitespace-nowrap text-fg-secondary">
            <span className={`t-admin-caption-strong ${bandText[delivery.band]}`}>{delivery.rate === null ? '—' : `${delivery.rate}%`}</span>
            {' · '}
            {t('fraud.parcels', { count: delivery.parcels })}
        </span>
    );
}
