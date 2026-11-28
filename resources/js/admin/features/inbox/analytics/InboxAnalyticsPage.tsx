import { useId, type ReactNode } from 'react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { ChatsCircleIcon, CoinsIcon, LightningIcon, TimerIcon } from '@phosphor-icons/react';
import { useSearchParams } from 'react-router';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { formatCount, takaText } from '@/lib/money';
import { periods, useInboxAnalytics, type InboxAnalytics, type Period } from './api';
import { useHandoverAlerts } from './HandoverAlerts';

type T = (key: MessageKey, vars?: Record<string, string | number>) => string;

/** Display only: a server median in seconds as "9 s", "14 min" or "2 h"; a dash when there is none. */
export function durationText(seconds: number | null, t: T): string {
    if (seconds === null) return t('inboxAnalytics.dash');
    if (seconds < 60) return t('inboxAnalytics.seconds', { n: formatCount(seconds) });
    const minutes = Math.round(seconds / 60);
    if (minutes < 60) return t('inboxAnalytics.minutes', { n: formatCount(minutes) });
    return t('inboxAnalytics.hours', { n: formatCount(Math.round(seconds / 3600)) });
}

/** Chart colours: semantic tokens (rule 26) — free answers green like the "free" bubble, the AI brand, the team teal. */
const SERIES = [
    { key: 'free', label: 'inboxAnalytics.chart.free', fill: 'var(--color-feedback-success)', swatch: 'bg-feedback-success' },
    { key: 'ai', label: 'inboxAnalytics.chart.ai', fill: 'var(--color-brand)', swatch: 'bg-brand' },
    { key: 'team', label: 'inboxAnalytics.chart.team', fill: 'var(--color-teal)', swatch: 'bg-teal' },
] as const;

/**
 * Inbox › Analytics (F10, docs/_design/10-inbox-free-replies.md): who answered the customers who
 * wrote — free saved replies, the AI or the team — how fast, the AI spend and what the free layer
 * saved, plus this device's handover alerts. reports.view (it shows AI spend). Every figure is the
 * server's (rule 1); days are Dhaka days (rule 11).
 */
export function InboxAnalyticsPage() {
    const { t } = useI18n();
    const [params, setParams] = useSearchParams();
    const raw = params.get('range');
    const period: Period = raw && (periods as readonly string[]).includes(raw) ? (raw as Period) : '7d';
    const report = useInboxAnalytics(period);
    const data = report.data;

    return (
        <section className="flex flex-col gap-6">
            <ContentHeader
                breadcrumb={[{ label: t('inboxAnalytics.crumb.inbox'), to: '/inbox' }, { label: t('inboxAnalytics.crumb.self') }]}
                title={t('inboxAnalytics.title')}
                subtitle={t('inboxAnalytics.subtitle')}
                actions={
                    <SegmentedControl
                        label={t('inboxAnalytics.period')}
                        options={periods.map((p) => ({ value: p, label: t(`inboxAnalytics.period.${p}` as MessageKey) }))}
                        value={period}
                        onChange={(next) => setParams(next === '7d' ? {} : { range: next }, { replace: true })}
                    />
                }
            />

            {report.isError ? (
                <QueryError error={report.error} onRetry={() => void report.refetch()} />
            ) : !data ? (
                <p className="t-admin-body text-fg-tertiary" aria-busy="true">
                    {t('inboxAnalytics.loading')}
                </p>
            ) : (
                <>
                    <Kpis data={data} />
                    <DailyChart data={data} />
                    <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-2">
                        <TopReplies data={data} />
                        <div className="flex min-w-0 flex-col gap-4">
                            <OrdersCard data={data} />
                            <AlertsCard />
                        </div>
                    </div>
                </>
            )}
            {!data && !report.isError && <AlertsCard />}
        </section>
    );
}

function Kpis({ data }: { data: InboxAnalytics }) {
    const { t } = useI18n();
    const usd = (amount: string) => t('inboxAnalytics.usd', { amount });
    const share = data.automatic_share;
    const first = data.first_reply_seconds;
    return (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">
            <KpiCard
                icon={ChatsCircleIcon}
                tone="brand"
                label={t('inboxAnalytics.kpi.wrote')}
                value={<span className="t-admin-num-lg">{formatCount(data.customers_who_wrote)}</span>}
                hint={t('inboxAnalytics.kpi.wroteHint', { welcomes: formatCount(data.welcomes_sent), followUps: formatCount(data.follow_ups_sent) })}
            />
            <KpiCard
                icon={LightningIcon}
                tone="info"
                label={t('inboxAnalytics.kpi.auto')}
                value={<span className="t-admin-num-lg">{share ? t('inboxAnalytics.percent', { value: share.total }) : t('inboxAnalytics.dash')}</span>}
                hint={share ? t('inboxAnalytics.kpi.autoHint', { free: share.free, ai: share.ai, unanswered: formatCount(data.answered.unanswered) }) : t('inboxAnalytics.kpi.autoNone')}
            />
            <KpiCard
                icon={TimerIcon}
                tone="neutral"
                label={t('inboxAnalytics.kpi.first')}
                value={<span className="t-admin-num-lg">{t('inboxAnalytics.kpi.firstValue', { auto: durationText(first.automatic_median, t), team: durationText(first.team_median, t) })}</span>}
                hint={t('inboxAnalytics.kpi.firstHint')}
            />
            <KpiCard
                icon={CoinsIcon}
                tone="warning"
                label={t('inboxAnalytics.kpi.spend')}
                value={<span className="t-admin-num-lg">{usd(data.ai_spend_usd)}</span>}
                hint={data.saved_by_free_usd === null ? t('inboxAnalytics.kpi.spendHintNone') : t('inboxAnalytics.kpi.spendHint', { saved: usd(data.saved_by_free_usd) })}
            />
        </div>
    );
}

/** A card panel: radius/md, hairline, e1; title Admin/card-title + caption. */
function Card({ title, caption, actions, children }: { title: string; caption?: string; actions?: ReactNode; children?: ReactNode }) {
    const id = useId();
    return (
        <section aria-labelledby={id} className="flex min-w-0 flex-col gap-3 rounded-md border border-line-default bg-surface p-4 shadow-e1 sm:p-5">
            <header className="flex flex-wrap items-start gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id={id} className="t-admin-card-title text-fg-primary">
                        {title}
                    </h2>
                    {caption && <p className="t-admin-caption text-fg-tertiary">{caption}</p>}
                </div>
                {actions}
            </header>
            {children}
        </section>
    );
}

/** "16 Nov" for one Dhaka day, Western digits (rule 36). */
function dayLabel(ymd: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', { timeZone: 'UTC', numberingSystem: 'latn', day: 'numeric', month: 'short' }).format(new Date(`${ymd}T00:00:00Z`));
}

function DailyChart({ data }: { data: InboxAnalytics }) {
    const { t, locale } = useI18n();
    const points = data.daily.map((d) => ({ ...d, label: dayLabel(d.date, locale) }));
    return (
        <Card
            title={t('inboxAnalytics.chart.title')}
            actions={
                <ul className="flex items-center gap-4 t-admin-caption text-fg-secondary" aria-hidden>
                    {SERIES.map((s) => (
                        <li key={s.key} className="flex items-center gap-1.5">
                            <span className={`size-2.5 rounded-xs ${s.swatch}`} />
                            {t(s.label)}
                        </li>
                    ))}
                </ul>
            }
        >
            <div className="h-64" aria-hidden data-testid="inbox-analytics-chart">
                <ResponsiveContainer width="100%" height="100%">
                    <BarChart accessibilityLayer={false} data={points} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
                        <CartesianGrid vertical={false} stroke="var(--color-line-default)" />
                        <XAxis dataKey="label" axisLine={false} tickLine={false} tick={<Tick anchor="middle" />} minTickGap={8} />
                        <YAxis axisLine={false} tickLine={false} width={40} allowDecimals={false} tick={<Tick anchor="end" />} />
                        <Tooltip
                            cursor={{ fill: 'var(--color-subtle)' }}
                            content={({ active, payload }) => {
                                const point = active ? (payload?.[0]?.payload as (typeof points)[number] | undefined) : undefined;
                                return point ? (
                                    <div className="rounded-sm border border-line-default bg-surface px-3 py-2 shadow-e2">
                                        <p className="t-admin-caption text-fg-secondary">{point.label}</p>
                                        {SERIES.map((s) => (
                                            <p key={s.key} className="t-admin-caption tabular text-fg-primary">
                                                {t(s.label)}: {formatCount(point[s.key])}
                                            </p>
                                        ))}
                                    </div>
                                ) : null;
                            }}
                        />
                        {SERIES.map((s, i) => (
                            <Bar key={s.key} dataKey={s.key} stackId="answers" fill={s.fill} maxBarSize={36} radius={i === SERIES.length - 1 ? [4, 4, 0, 0] : 0} isAnimationActive={false} />
                        ))}
                    </BarChart>
                </ResponsiveContainer>
            </div>
            <table className="sr-only">
                <caption>{t('inboxAnalytics.chart.table')}</caption>
                <thead>
                    <tr>
                        <th scope="col">{t('inboxAnalytics.chart.day')}</th>
                        {SERIES.map((s) => (
                            <th key={s.key} scope="col">
                                {t(s.label)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {points.map((p) => (
                        <tr key={p.date}>
                            <th scope="row">{p.label}</th>
                            <td>{formatCount(p.free)}</td>
                            <td>{formatCount(p.ai)}</td>
                            <td>{formatCount(p.team)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Card>
    );
}

function Tick({ x, y, payload, anchor }: { x?: number; y?: number; payload?: { value: string | number }; anchor: 'middle' | 'end' }) {
    return (
        <text x={x} y={(y ?? 0) + (anchor === 'middle' ? 12 : 4)} dx={anchor === 'end' ? -4 : 0} textAnchor={anchor} className="t-admin-caption tabular" fill="var(--color-fg-secondary)">
            {String(payload?.value ?? '')}
        </text>
    );
}

function TopReplies({ data }: { data: InboxAnalytics }) {
    const { t } = useI18n();
    const rows = data.top_saved_replies;
    return (
        <Card title={t('inboxAnalytics.replies.title')} caption={rows.length > 0 ? t('inboxAnalytics.replies.staffNote') : undefined}>
            {rows.length === 0 ? (
                <p className="t-admin-body text-fg-tertiary">{t('inboxAnalytics.replies.empty')}</p>
            ) : (
                <table className="w-full table-fixed border-collapse">
                    <thead>
                        <tr className="border-b border-line-default">
                            <th scope="col" className="w-1/4 py-2 text-start t-admin-overline text-fg-secondary">
                                {t('inboxAnalytics.replies.shortcut')}
                            </th>
                            <th scope="col" className="py-2 text-start t-admin-overline text-fg-secondary">
                                {t('inboxAnalytics.replies.name')}
                            </th>
                            <th scope="col" className="w-1/5 py-2 text-end t-admin-overline text-fg-secondary">
                                {t('inboxAnalytics.replies.free')}
                            </th>
                            <th scope="col" className="w-1/5 py-2 text-end t-admin-overline text-fg-secondary">
                                {t('inboxAnalytics.replies.staff')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.saved_reply_id} className="border-b border-line-default last:border-b-0">
                                <td className="truncate py-3 t-admin-body-strong text-fg-primary">/{r.shortcut}</td>
                                <th scope="row" className="truncate py-3 text-start font-normal t-admin-body text-fg-primary">
                                    {r.name}
                                </th>
                                <td className="py-3 text-end t-admin-num tabular text-fg-primary">{formatCount(r.free)}</td>
                                <td className="py-3 text-end t-admin-num tabular text-fg-tertiary">{r.sent_by_staff === null ? t('inboxAnalytics.dash') : formatCount(r.sent_by_staff)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </Card>
    );
}

function OrdersCard({ data }: { data: InboxAnalytics }) {
    const { t } = useI18n();
    const orders = data.orders_from_chat;
    return <Card title={t('inboxAnalytics.orders.title', { count: formatCount(orders.count), total: takaText(orders.total) })} caption={t('inboxAnalytics.orders.basis')} />;
}

function AlertsCard() {
    const { t } = useI18n();
    const { enabled, permission, setEnabled } = useHandoverAlerts();
    const blocked = permission === 'denied' || permission === 'unsupported';
    return (
        <Card title={t('inboxAnalytics.alerts.title')}>
            <div className="flex items-start justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <p className="t-admin-body text-fg-primary">{t('inboxAnalytics.alerts.toggle')}</p>
                    <p className="t-admin-caption text-fg-secondary">{t('inboxAnalytics.alerts.caption')}</p>
                    {blocked && (
                        <p role="status" className="t-admin-caption text-feedback-warning">
                            {t(permission === 'denied' ? 'inboxAnalytics.alerts.denied' : 'inboxAnalytics.alerts.unsupported')}
                        </p>
                    )}
                </div>
                <Switch checked={enabled} label={t('inboxAnalytics.alerts.toggle')} disabled={permission === 'unsupported'} onChange={(on) => void setEnabled(on)} />
            </div>
        </Card>
    );
}

/** Figma toggle: 36×20 track, bg/brand on, border/strong off. */
function Switch({ checked, label, onChange, disabled = false }: { checked: boolean; label: string; onChange: (value: boolean) => void; disabled?: boolean }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors duration-150 ease-standard disabled:cursor-not-allowed disabled:opacity-60 ${checked ? 'bg-brand' : 'bg-line-strong'}`}
        >
            <span aria-hidden className={`size-4 rounded-full bg-surface shadow-e1 transition-transform duration-150 ease-standard ${checked ? 'translate-x-4 rtl:-translate-x-4' : 'translate-x-0'}`} />
        </button>
    );
}
