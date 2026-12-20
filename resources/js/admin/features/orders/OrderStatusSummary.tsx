import { useId, useState, type ComponentType } from 'react';
import {
    ArrowClockwiseIcon,
    ArrowCounterClockwiseIcon,
    CaretDownIcon,
    CaretUpIcon,
    CheckCircleIcon,
    CheckIcon,
    ChecksIcon,
    CircleIcon,
    ClockIcon,
    ListIcon,
    MoneyIcon,
    PackageIcon,
    PauseIcon,
    ProhibitIcon,
    TruckIcon,
    WarningCircleIcon,
    XCircleIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import type { Order, OrderStatus } from './api';
import { dhakaParts, isZeroAmount, takaText } from './format';
import { paymentLabel, statusLabel } from './parts';
import { buildTracks, type StepNode } from './Stepper';

type TrackId = 'workflow' | 'money' | 'goods';
/** The colour a track's current step takes: Order follows its status, Payment is info, Parcel is brand. */
type Tone = 'warning' | 'info' | 'brand' | 'success' | 'danger' | 'neutral';

const currentBar: Record<Tone, string> = {
    warning: 'bg-feedback-warning',
    info: 'bg-feedback-info',
    brand: 'bg-brand',
    success: 'bg-feedback-success',
    danger: 'bg-feedback-danger',
    neutral: 'bg-line-strong',
};
const currentText: Record<Tone, string> = {
    warning: 'text-feedback-warning',
    info: 'text-feedback-info',
    brand: 'text-fg-brand',
    success: 'text-feedback-success',
    danger: 'text-feedback-danger',
    neutral: 'text-fg-tertiary',
};

const workflowTone: Record<OrderStatus, Tone> = {
    pending: 'warning',
    on_hold: 'warning',
    confirmed: 'info',
    processing: 'info',
    ready_to_ship: 'info',
    shipped: 'info',
    delivered: 'success',
    completed: 'success',
    cancelled: 'neutral',
    returned: 'danger',
    partially_returned: 'warning',
};

/** The Right now strip's fill and its tile icon, per order status. */
const story: Record<OrderStatus, { fill: string; icon: ComponentType<IconProps>; tint: string }> = {
    pending: { fill: 'bg-warning-subtle', icon: ClockIcon, tint: 'text-feedback-warning' },
    on_hold: { fill: 'bg-warning-subtle', icon: PauseIcon, tint: 'text-feedback-warning' },
    confirmed: { fill: 'bg-info-subtle', icon: CheckIcon, tint: 'text-feedback-info' },
    processing: { fill: 'bg-info-subtle', icon: ArrowClockwiseIcon, tint: 'text-feedback-info' },
    ready_to_ship: { fill: 'bg-info-subtle', icon: PackageIcon, tint: 'text-feedback-info' },
    shipped: { fill: 'bg-info-subtle', icon: TruckIcon, tint: 'text-feedback-info' },
    delivered: { fill: 'bg-success-subtle', icon: CheckCircleIcon, tint: 'text-feedback-success' },
    completed: { fill: 'bg-success-subtle', icon: ChecksIcon, tint: 'text-feedback-success' },
    cancelled: { fill: 'bg-subtle', icon: ProhibitIcon, tint: 'text-fg-secondary' },
    returned: { fill: 'bg-danger-subtle', icon: ArrowCounterClockwiseIcon, tint: 'text-feedback-danger' },
    partially_returned: { fill: 'bg-warning-subtle', icon: ArrowCounterClockwiseIcon, tint: 'text-feedback-warning' },
};

type Step = StepNode & { problem: boolean };
type Summary = { id: TrackId; tone: Tone; steps: Step[]; all: Step[]; current: number };

/**
 * A problem step: a failed one, or a branch (a refusal, a partial delivery) that the track
 * has already moved past — the step the track went wrong at, not where it is now.
 */
function mark(nodes: StepNode[]): Step[] {
    const lastLive = nodes.reduce((at, n, i) => (n.state === 'current' || n.state === 'failed' ? i : at), -1);
    return nodes.map((n, i) => ({ ...n, problem: n.state === 'failed' || (Boolean(n.branch) && n.state !== 'upcoming' && n.state !== 'skipped' && i !== lastLive && lastLive !== -1 && i < lastLive) }));
}

function lastIndex<T>(list: T[], test: (item: T) => boolean): number {
    for (let i = list.length - 1; i >= 0; i--) if (test(list[i]!)) return i;
    return -1;
}

function summarise(order: Order): Summary[] {
    return buildTracks(order).map((track) => {
        const all = mark(track.nodes);
        // The bar counts the steps this order really takes: a skipped one is not a step.
        const steps = all.filter((n) => n.state !== 'skipped');
        let current = lastIndex(steps, (n) => n.state === 'current' || n.state === 'failed');
        if (current === -1) current = Math.max(0, lastIndex(steps, (n) => n.state === 'done'));
        const tone: Tone = track.id === 'workflow' ? workflowTone[order.status] : track.id === 'money' ? 'info' : 'brand';
        return { id: track.id, tone, steps, all, current };
    });
}

const trackIcon: Record<TrackId, ComponentType<IconProps>> = { workflow: ListIcon, money: MoneyIcon, goods: PackageIcon };

const chipTone: Record<Tone, StatusTone> = { warning: 'warning', info: 'info', brand: 'brand', success: 'success', danger: 'danger', neutral: 'neutral' };

/**
 * Figma OrderStatusSummary 825:3339 (Order detail V3, 2026-12-20) — "Where this order is" in
 * plain words: a Right now strip (what happened, then what happens next), then Order /
 * Payment / Parcel cards, each with a chip, the current step as its title, a segmented step
 * bar, "Step n of m · time", and the step before, now and next. "Show every step" swaps
 * that for each track's whole history (State=Expanded 825:3079). The tracks come from the
 * same three status columns and event log as the old stepper (buildTracks); nothing about
 * money is worked out here (rule 1).
 */
export function OrderStatusSummary({ order }: { order: Order }) {
    const { t, locale } = useI18n();
    const [expanded, setExpanded] = useState(false);
    const titleId = useId();
    const panelId = useId();
    const tracks = summarise(order);
    const when = (iso: string | null | undefined) => {
        if (!iso) return null;
        const p = dhakaParts(iso, locale);
        return t('orders.step.at', { day: p.day, time: p.time });
    };

    const look = story[order.status];
    const StoryIcon = look.icon;
    const due = order.totals.due_total;
    const paid = order.totals.paid_total;
    const placed = order.placed_at ? dhakaParts(order.placed_at, locale) : null;
    const next = nextLine(order, t, takaText(due), takaText(paid));

    return (
        <section aria-labelledby={titleId} className="flex flex-col gap-4 rounded-md border border-line-default bg-surface p-5 shadow-e1 lg:p-6">
            <div className="flex items-center gap-3">
                <h2 id={titleId} className="min-w-0 flex-1 t-admin-section text-fg-primary">
                    {t('orders.step.title')}
                </h2>
                <button
                    type="button"
                    aria-expanded={expanded}
                    aria-controls={panelId}
                    onClick={() => setExpanded((v) => !v)}
                    className="inline-flex shrink-0 items-center gap-1 rounded-xs t-admin-body-strong text-fg-link hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-line-focus"
                >
                    {t(expanded ? 'orderSummary.hideSteps' : 'orderSummary.showSteps')}
                    {expanded ? <CaretUpIcon size={16} aria-hidden /> : <CaretDownIcon size={16} aria-hidden />}
                </button>
            </div>

            <div className={`flex flex-col gap-4 rounded-sm p-4 md:flex-row md:items-center ${look.fill}`}>
                <div className="flex min-w-0 flex-1 items-center gap-4">
                    <span aria-hidden className={`grid size-11 shrink-0 place-items-center rounded-sm bg-surface ${look.tint}`}>
                        <StoryIcon size={22} />
                    </span>
                    <div className="flex min-w-0 flex-1 flex-col gap-1">
                        <p className="t-admin-overline text-fg-secondary">{t('orderSummary.rightNow')}</p>
                        <p className="t-admin-body-strong text-fg-primary">{t(`orderSummary.story.${order.status}.title` as MessageKey)}</p>
                        <p className="t-admin-body text-fg-secondary">
                            {t(`orderSummary.story.${order.status}.body` as MessageKey, { placed: placed ? `${placed.day}, ${placed.time}` : '—' })}
                        </p>
                    </div>
                </div>
                <div className="flex shrink-0 flex-col gap-1 rounded-sm bg-surface p-3 md:w-75">
                    <p className="t-admin-overline text-fg-secondary">{t('orderSummary.whatNext')}</p>
                    <p className="t-admin-body-strong tabular text-fg-primary">{next}</p>
                </div>
            </div>

            <div id={panelId} className="grid grid-cols-1 items-start gap-4 md:grid-cols-3">
                {tracks.map((track) => (
                    <TrackCard key={track.id} track={track} order={order} expanded={expanded} when={when} />
                ))}
            </div>
        </section>
    );
}

/** What happens next, in one sentence — the server's due and paid figures, never a sum of ours. */
function nextLine(order: Order, t: (key: MessageKey, vars?: Record<string, string | number>) => string, due: string, paid: string): string {
    const s = order.status;
    const owes = !isZeroAmount(order.totals.due_total);
    const hasPaid = !isZeroAmount(order.totals.paid_total) && isZeroAmount(order.totals.refunded_total);
    if (s === 'shipped' && order.payment_method === 'cod' && owes) return t('orderSummary.story.shipped.nextCod', { due });
    if ((s === 'delivered' || s === 'partially_returned') && owes) return t(`orderSummary.story.${s}.nextDue` as MessageKey, { due });
    if ((s === 'cancelled' || s === 'returned') && hasPaid) return t(`orderSummary.story.${s}.nextRefund` as MessageKey, { paid });
    return t(`orderSummary.story.${s}.next` as MessageKey);
}

function TrackCard({ track, order, expanded, when }: { track: Summary; order: Order; expanded: boolean; when: (iso: string | null | undefined) => string | null }) {
    const { t } = useI18n();
    const Icon = trackIcon[track.id];
    const now = track.steps[track.current];
    const before = track.steps[track.current - 1];
    const after = track.steps[track.current + 1];
    const label = (n: StepNode) => (n.held ? `${t(n.label)} · ${t('orders.status.on_hold')}` : t(n.label));
    const chip =
        track.id === 'workflow'
            ? t(statusLabel(order.status))
            : track.id === 'money'
              ? t(paymentLabel(order.payment_status))
              : t(`orders.fulfillment.${order.fulfillment_status}` as MessageKey);
    const chipToneFor: StatusTone = track.id === 'workflow' ? chipTone[track.tone] : track.steps.some((s) => s.problem || s.state === 'failed') ? 'danger' : track.id === 'money' ? 'info' : 'neutral';
    const trackName = t(`orderSummary.track.${track.id}` as MessageKey);
    const position = { n: track.current + 1, total: track.steps.length };

    return (
        <article className="flex min-w-0 flex-col gap-3 rounded-sm border border-line-default bg-surface p-4" aria-label={trackName}>
            <div className="flex items-center gap-2">
                <span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-xs bg-subtle text-fg-primary">
                    <Icon size={16} />
                </span>
                <h3 className="min-w-0 flex-1 truncate t-admin-overline text-fg-secondary">{trackName}</h3>
                <StatusChip label={chip} tone={chipToneFor} />
            </div>
            {now && <p className="t-admin-card-title text-fg-primary">{label(now)}</p>}
            <div role="img" aria-label={t('orderSummary.bar', { label: trackName, ...position })} className="flex gap-1">
                {track.steps.map((step, i) => (
                    <span
                        key={step.key}
                        className={`h-1.5 min-w-0 flex-1 rounded-full ${step.problem || step.state === 'failed' ? 'bg-feedback-danger' : i === track.current && step.state !== 'done' ? currentBar[track.tone] : step.state === 'done' ? 'bg-feedback-success' : 'bg-subtle'}`}
                    />
                ))}
            </div>
            <p className="t-admin-caption tabular text-fg-secondary">{[t('orderSummary.stepOf', position), now?.sub, when(now?.at)].filter(Boolean).join(' · ')}</p>
            <div aria-hidden className="h-px bg-line-default" />
            {expanded ? (
                <Timeline track={track} label={label} when={when} />
            ) : (
                <ul className="flex flex-col gap-2">
                    {before && (
                        <li className="flex items-center gap-2 t-admin-body text-fg-secondary">
                            {before.problem ? <WarningCircleIcon size={14} aria-hidden className="shrink-0 text-feedback-danger" /> : <CheckIcon size={14} aria-hidden className="shrink-0 text-feedback-success" />}
                            <span className="min-w-0 flex-1 tabular">{[label(before), when(before.at)].filter(Boolean).join(' · ')}</span>
                        </li>
                    )}
                    {now && (
                        <li className="flex items-center gap-2 t-admin-body-strong text-fg-primary" aria-current="step">
                            {now.state === 'done' ? (
                                <CheckIcon size={14} aria-hidden className="shrink-0 text-feedback-success" />
                            ) : (
                                <CircleIcon size={14} aria-hidden className={`shrink-0 ${now.state === 'failed' ? 'text-feedback-danger' : currentText[track.tone]}`} />
                            )}
                            <span className="min-w-0 flex-1 tabular">{[label(now), when(now.at)].filter(Boolean).join(' · ')}</span>
                        </li>
                    )}
                    {after && (
                        <li className="flex items-center gap-2 t-admin-body text-fg-tertiary">
                            <ClockIcon size={14} aria-hidden className="shrink-0" />
                            <span className="min-w-0 flex-1">{[label(after), t('orderSummary.notYet')].join(' · ')}</span>
                        </li>
                    )}
                </ul>
            )}
        </article>
    );
}

/** State=Expanded: every step of the track, skipped ones included, as a vertical timeline. */
function Timeline({ track, label, when }: { track: Summary; label: (n: StepNode) => string; when: (iso: string | null | undefined) => string | null }) {
    const { t } = useI18n();
    const currentKey = track.steps[track.current]?.key;
    return (
        <ol className="flex flex-col">
            {track.all.map((step, i) => {
                const last = i === track.all.length - 1;
                const isNow = step.key === currentKey && step.state !== 'done';
                const next = track.all[i + 1];
                const lineDone = next !== undefined && step.state === 'done' && (next.state === 'done' || next.state === 'current' || next.state === 'failed');
                let icon;
                if (step.problem || step.state === 'failed') icon = <WarningCircleIcon size={18} aria-hidden className="shrink-0 text-feedback-danger" />;
                else if (isNow) icon = <CircleIcon size={18} aria-hidden className={`shrink-0 ${currentText[track.tone]}`} />;
                else if (step.state === 'done') icon = <CheckCircleIcon size={18} aria-hidden className="shrink-0 text-feedback-success" />;
                else if (step.state === 'skipped') icon = <XCircleIcon size={18} aria-hidden className="shrink-0 text-fg-tertiary" />;
                else icon = <ClockIcon size={18} aria-hidden className="shrink-0 text-fg-tertiary" />;
                const muted = step.state === 'skipped' || step.state === 'upcoming';
                const detail =
                    step.state === 'skipped'
                        ? t('orderSummary.skipped')
                        : step.state === 'upcoming'
                          ? t('orderSummary.notYet')
                          : [when(step.at), step.held ? t('orderSummary.held') : null, step.sub].filter(Boolean).join(' · ');
                return (
                    <li key={step.key} className="flex gap-3" aria-current={isNow ? 'step' : undefined}>
                        <div className="flex flex-col items-center gap-1 self-stretch">
                            {icon}
                            {!last && <span aria-hidden className={`w-0.5 flex-1 ${lineDone ? 'bg-feedback-success' : 'bg-line-default'}`} />}
                        </div>
                        <div className={`flex min-w-0 flex-1 flex-col gap-0.5 ${last ? '' : 'pb-3'}`}>
                            <p className={isNow ? 't-admin-body-strong text-fg-primary' : `t-admin-body ${muted ? 'text-fg-tertiary' : 'text-fg-primary'}`}>
                                {isNow ? t('orderSummary.now', { label: label(step) }) : label(step)}
                            </p>
                            {detail && <p className={`t-admin-caption tabular ${step.problem || step.state === 'failed' ? 'text-feedback-danger' : 'text-fg-secondary'}`}>{detail}</p>}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
