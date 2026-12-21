import { useEffect, useRef, useState, type ChangeEvent, type KeyboardEvent, type PointerEvent, type ReactNode, type RefObject } from 'react';
import { Link } from 'react-router';
import {
    ArrowUUpLeftIcon,
    CheckCircleIcon,
    CheckIcon,
    ClockCounterClockwiseIcon,
    LightningIcon,
    ListChecksIcon,
    MapTrifoldIcon,
    ShieldCheckIcon,
    TrendUpIcon,
    TruckIcon,
    UserPlusIcon,
    WarningCircleIcon,
    XCircleIcon,
    type Icon,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/lib/auth';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button, buttonClass } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { QueryError } from '@/components/ui/QueryError';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { TAKA } from '@/lib/money';
import { factorCodes, useRiskRules, useSaveRules, type RiskRules, type RulesInput } from './api';
import { Meter, RiskTabs, cardClass, crumbs } from './parts';
import { BdCourierCard } from './BdCourierCard';

type Draft = Record<string, string>;
type FactorCode = (typeof factorCodes)[number];

function draftOf(rules: RiskRules): Draft {
    const next: Draft = {
        medium_threshold: String(rules.medium_threshold),
        high_threshold: String(rules.high_threshold),
        first_order_hold_threshold: rules.first_order_hold_threshold,
        value_norm_multiplier: rules.value_norm_multiplier,
        rapid_repeat_minutes: String(rules.rapid_repeat_minutes),
    };
    for (const code of factorCodes) next[`w.${code}`] = String(rules.weights[code] ?? 0);
    return next;
}

/** A setting that lives inside a factor's sentence ("…at least [2] × their usual order"). */
const inlineParam: Partial<Record<FactorCode, { key: 'value_norm_multiplier' | 'rapid_repeat_minutes'; inputMode: 'decimal' | 'numeric' }>> = {
    value_above_norm: { key: 'value_norm_multiplier', inputMode: 'decimal' },
    rapid_repeat: { key: 'rapid_repeat_minutes', inputMode: 'numeric' },
};

/** The signs, grouped the way an owner thinks of them: what this phone did before, and this order itself. */
const groups: { label: MessageKey; codes: FactorCode[] }[] = [
    { label: 'risk.rules.group.history', codes: ['cancellation_rate', 'courier_return_rate', 'failed_delivery'] },
    { label: 'risk.rules.group.order', codes: ['first_order', 'value_above_norm', 'address_quality', 'rapid_repeat'] },
];

const factorIcon: Record<FactorCode, Icon> = {
    cancellation_rate: XCircleIcon,
    courier_return_rate: ArrowUUpLeftIcon,
    failed_delivery: TruckIcon,
    first_order: UserPlusIcon,
    value_above_norm: TrendUpIcon,
    address_quality: MapTrifoldIcon,
    rapid_repeat: LightningIcon,
};

/** One colour per sign on the budget bar; semantic tokens only (rule 26). */
const factorTone: Record<FactorCode, string> = {
    cancellation_rate: 'bg-brand',
    courier_return_rate: 'bg-grape',
    failed_delivery: 'bg-teal',
    first_order: 'bg-feedback-info',
    value_above_norm: 'bg-accent',
    address_quality: 'bg-feedback-warning',
    rapid_repeat: 'bg-line-strong',
};

/**
 * One threshold handle on the 0–100 band: a real `role="slider"` (arrows ±1, Page Up/Down ±10,
 * Home/End) that can also be dragged. Two separate 24 px targets rather than two stacked range
 * inputs, so neither covers the other (WCAG 2.5.8). `min`/`max` keep it from crossing the other
 * handle; the server validates medium < high again on save.
 */
function Handle({ value, min, max, label, disabled, track, onChange }: { value: number; min: number; max: number; label: string; disabled: boolean; track: RefObject<HTMLDivElement | null>; onChange: (next: number) => void }) {
    const clamp = (n: number) => Math.max(min, Math.min(max, Math.round(n)));
    const fromPointer = (e: PointerEvent<HTMLSpanElement>) => {
        const box = track.current?.getBoundingClientRect();
        if (box && box.width > 0) onChange(clamp(((e.clientX - box.left) / box.width) * 100));
    };
    const onKeyDown = (e: KeyboardEvent<HTMLSpanElement>) => {
        const step: Record<string, number> = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1, PageUp: 10, PageDown: -10 };
        let next: number | null = null;
        if (e.key in step) next = value + (step[e.key] ?? 0);
        else if (e.key === 'Home') next = min;
        else if (e.key === 'End') next = max;
        if (next === null) return;
        e.preventDefault();
        onChange(clamp(next));
    };
    return (
        <span
            role="slider"
            tabIndex={disabled ? -1 : 0}
            aria-label={label}
            aria-valuemin={min}
            aria-valuemax={max}
            aria-valuenow={value}
            aria-disabled={disabled || undefined}
            onKeyDown={disabled ? undefined : onKeyDown}
            onPointerDown={
                disabled
                    ? undefined
                    : (e) => {
                          e.currentTarget.setPointerCapture?.(e.pointerId);
                          fromPointer(e);
                      }
            }
            onPointerMove={disabled ? undefined : (e) => e.currentTarget.hasPointerCapture?.(e.pointerId) && fromPointer(e)}
            className={`absolute top-5.5 size-6 -translate-x-1/2 touch-none rounded-full border-3 border-brand bg-surface shadow-e2 outline-none focus-visible:ring-2 focus-visible:ring-line-focus focus-visible:ring-offset-2 ${disabled ? 'cursor-not-allowed opacity-60' : 'cursor-grab active:cursor-grabbing'}`}
            style={{ left: `${Math.max(0, Math.min(100, value))}%` }}
        />
    );
}

function StepHeading({ n, id, title, body, aside }: { n: number; id: string; title: string; body: string; aside?: ReactNode }) {
    return (
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
            <div className="flex min-w-0 flex-1 items-start gap-3">
                <span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-full bg-brand-subtle t-admin-caption-strong text-fg-brand">
                    {n}
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <h2 id={id} className="t-admin-section text-fg-primary">
                        {title}
                    </h2>
                    <p className="t-admin-body text-fg-secondary">{body}</p>
                </div>
            </div>
            {aside}
        </div>
    );
}

/**
 * Risk rules (Figma "B · 40 Risk rules · V3" 839:83656). Three questions in order — where the
 * bands begin, when a big first order is always checked, what raises the score — with the point
 * budget, the BD Courier connection and the audit note in the rail. The browser only shows what
 * is being typed (the points used and left, each sign's share of 100); the server validates
 * (points total ≤ 100, medium < high) and scores only new orders with the new values (rule 1).
 * Nothing here cancels an order: a high score pauses it for a person to call (rule 23).
 */
export function RiskRulesPage() {
    const { t } = useI18n();
    const { notify } = useToast();
    const { data: me } = useMe();
    const rules = useRiskRules();
    const save = useSaveRules();
    const [draft, setDraft] = useState<Draft>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const track = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (rules.data) setDraft(draftOf(rules.data));
    }, [rules.data]);

    if (rules.isError) return <QueryError error={rules.error} onRetry={() => void rules.refetch()} />;
    const editable = rules.data?.can_edit === true;
    const value = (key: string) => draft[key] ?? '';
    const setValue = (key: string, next: string) => setDraft((d) => ({ ...d, [key]: next }));
    const set = (key: string) => (e: ChangeEvent<HTMLInputElement>) => setValue(key, e.target.value);
    const err = (key: string) => errors[key];
    // Display-only: what the owner is typing. The server checks the total again on save.
    const points = (code: FactorCode) => Number(value(`w.${code}`)) || 0;
    const used = factorCodes.reduce((sum, c) => sum + points(c), 0);
    const left = 100 - used;
    const medium = Number(value('medium_threshold')) || 0;
    const high = Number(value('high_threshold')) || 0;
    const saved = rules.data ? draftOf(rules.data) : null;
    const changes = saved ? Object.keys(saved).filter((k) => saved[k] !== draft[k]).length : 0;

    const submit = () => {
        const input: RulesInput = {
            weights: Object.fromEntries(factorCodes.map((c) => [c, Number(value(`w.${c}`))])) as RulesInput['weights'],
            medium_threshold: Number(value('medium_threshold')),
            high_threshold: Number(value('high_threshold')),
            first_order_hold_threshold: value('first_order_hold_threshold'),
            value_norm_multiplier: Number(value('value_norm_multiplier')),
            rapid_repeat_minutes: Number(value('rapid_repeat_minutes')),
        };
        save.mutate(input, {
            onSuccess: () => (setErrors({}), notify(t('risk.rules.saved'))),
            onError: (e) => {
                if (e instanceof ApiError && e.problem.errors) setErrors(Object.fromEntries(e.problem.errors.map((x) => [x.field, x.message])));
                else notify(t('risk.error'), 'danger');
            },
        });
    };

    const numberInput = (key: string, label: string, opts: { width?: string; inputMode?: 'decimal' | 'numeric'; prefix?: string; suffix?: string } = {}) => (
        <Input
            prefix={opts.prefix}
            suffix={opts.suffix}
            aria-label={label}
            aria-invalid={err(key) ? true : undefined}
            inputMode={opts.inputMode ?? 'numeric'}
            value={value(key)}
            onChange={set(key)}
            disabled={!editable}
            className={`tabular ${opts.width ?? 'w-20'}`}
        />
    );
    const fieldError = (key: string) =>
        err(key) && (
            <p role="alert" className="t-admin-caption text-feedback-danger">
                {err(key)}
            </p>
        );

    const zones: { key: 'ships' | 'look' | 'pause'; dot: string; fill: string; from: number; to: number; body: MessageKey; input?: 'medium_threshold' | 'high_threshold' }[] = [
        { key: 'ships', dot: 'bg-feedback-success', fill: 'bg-success-subtle', from: 0, to: Math.max(medium - 1, 0), body: 'risk.rules.zone.shipsBody' },
        { key: 'look', dot: 'bg-feedback-warning', fill: 'bg-warning-subtle', from: medium, to: Math.max(high - 1, medium), body: 'risk.rules.mediumHint', input: 'medium_threshold' },
        { key: 'pause', dot: 'bg-feedback-danger', fill: 'bg-danger-subtle', from: high, to: 100, body: 'risk.rules.highHint', input: 'high_threshold' },
    ];
    const zoneLabel = { ships: 'risk.rules.zone.ships', look: 'risk.rules.zone.look', pause: 'risk.rules.zone.pause' } as const;
    const thresholdLabel = { medium_threshold: 'risk.rules.medium', high_threshold: 'risk.rules.high' } as const;
    const pct = (n: number) => Math.max(0, Math.min(100, n));

    return (
        <div className="flex flex-col gap-6 pb-36 sm:pb-0">
            <ContentHeader
                title={t('risk.rules.title')}
                breadcrumb={crumbs(t, 'risk.tab.rules')}
                subtitle={t('risk.rules.subtitle')}
                actions={
                    <Link to="/risk/queue" className={buttonClass('outline', 'md')}>
                        <ListChecksIcon size={16} aria-hidden />
                        {t('risk.tab.queue')}
                    </Link>
                }
            />
            <RiskTabs />
            <form
                className="flex flex-col gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_23rem]">
                    <div className="flex min-w-0 flex-col gap-6">
                        {/* 1 · Where the bands begin */}
                        <section className={`${cardClass} gap-5 sm:p-6`} aria-labelledby="rules-pause">
                            <StepHeading n={1} id="rules-pause" title={t('risk.rules.pause.title')} body={t('risk.rules.pause.body')} />
                            <div className="rounded-md bg-subtle px-5 pt-5 pb-4">
                                <div ref={track} className="relative h-12">
                                    {(
                                        [
                                            ['medium_threshold', medium],
                                            ['high_threshold', high],
                                        ] as const
                                    ).map(([key, at]) => (
                                        <span key={key} aria-hidden className="absolute top-0 -translate-x-1/2 rounded-xs bg-brand px-2 py-0.5 t-admin-mono-sm tabular text-fg-on-brand" style={{ left: `${pct(at)}%` }}>
                                            {at}
                                        </span>
                                    ))}
                                    <span aria-hidden className="absolute inset-x-0 top-7.5 flex h-2.5 gap-0.5 overflow-hidden rounded-full">
                                        <span className="h-full bg-feedback-success" style={{ width: `${pct(medium)}%` }} />
                                        <span className="h-full bg-feedback-warning" style={{ width: `${pct(high - medium)}%` }} />
                                        <span className="h-full flex-1 bg-feedback-danger" />
                                    </span>
                                    <Handle
                                        value={medium}
                                        min={0}
                                        max={Math.max(high - 1, 0)}
                                        label={t('risk.rules.sliderMedium')}
                                        disabled={!editable}
                                        track={track}
                                        onChange={(n) => setValue('medium_threshold', String(n))}
                                    />
                                    <Handle
                                        value={high}
                                        min={Math.min(medium + 1, 100)}
                                        max={100}
                                        label={t('risk.rules.sliderHigh')}
                                        disabled={!editable}
                                        track={track}
                                        onChange={(n) => setValue('high_threshold', String(n))}
                                    />
                                </div>
                                <div className="mt-2 flex justify-between t-admin-mono-sm tabular text-fg-tertiary">
                                    <span>0</span>
                                    <span>100</span>
                                </div>
                            </div>
                            <div className="grid gap-3 md:grid-cols-3">
                                {zones.map((z) => (
                                    <div key={z.key} className={`flex flex-col gap-3 rounded-md ${z.fill} p-4`}>
                                        <div className="flex flex-col gap-0.5">
                                            <p className="flex items-center gap-2 t-admin-body-strong text-fg-primary">
                                                <span aria-hidden className={`size-2.5 shrink-0 rounded-full ${z.dot}`} />
                                                {t(zoneLabel[z.key])}
                                            </p>
                                            <p className="t-admin-mono-sm tabular text-fg-secondary">{t('risk.rules.zone.range', { from: z.from, to: z.to })}</p>
                                        </div>
                                        <p className="flex-1 t-admin-body text-fg-secondary">{t(z.body)}</p>
                                        {z.input ? (
                                            <div className="flex flex-col gap-1">
                                                <span className="flex items-center gap-2">
                                                    <span className="t-admin-caption-strong text-fg-primary">{t('risk.rules.startsAt')}</span>
                                                    {numberInput(z.input, t(thresholdLabel[z.input]), { width: 'w-full', suffix: t('risk.rules.pts') })}
                                                </span>
                                                {fieldError(z.input)}
                                            </div>
                                        ) : (
                                            <p className="flex h-9 items-center t-admin-caption-strong text-fg-secondary">{t('risk.rules.zone.below')}</p>
                                        )}
                                    </div>
                                ))}
                            </div>
                            <div className="flex items-start gap-3 rounded-sm border border-line-default px-4 py-3">
                                <ShieldCheckIcon size={18} aria-hidden className="mt-px shrink-0 text-feedback-success" />
                                <div className="flex flex-col gap-0.5">
                                    <p className="t-admin-body-strong text-fg-primary">{t('risk.rules.neverCancel')}</p>
                                    <p className="t-admin-caption text-fg-secondary">{t('risk.rules.neverCancelBody')}</p>
                                </div>
                            </div>
                        </section>

                        {/* 2 · Big first orders */}
                        <section className={`${cardClass} sm:p-6`} aria-labelledby="rules-first">
                            <StepHeading
                                n={2}
                                id="rules-first"
                                title={t('risk.rules.firstOrder')}
                                body={t('risk.rules.firstOrderHint')}
                                aside={<div className="ps-10 sm:ps-0">{numberInput('first_order_hold_threshold', t('risk.rules.firstOrder'), { width: 'w-full sm:w-44', inputMode: 'decimal', prefix: TAKA })}</div>}
                            />
                            <div className="flex flex-wrap items-center gap-2 ps-10">
                                <StatusChip label={t('risk.rules.firstOrderChip')} tone="warning" />
                                <span className="t-admin-caption text-fg-tertiary">{t('risk.rules.firstOrderOnly')}</span>
                            </div>
                            {fieldError('first_order_hold_threshold')}
                        </section>

                        {/* 3 · What raises the score */}
                        <section className="flex flex-col overflow-hidden rounded-md border border-line-default bg-surface shadow-e1" aria-labelledby="rules-factors">
                            <div className="flex flex-col gap-2 p-5 sm:p-6">
                                <StepHeading
                                    n={3}
                                    id="rules-factors"
                                    title={t('risk.rules.weights')}
                                    body={t('risk.rules.weightsHint')}
                                    aside={
                                        <span
                                            className={`inline-flex shrink-0 items-center gap-1 self-start rounded-full px-3 py-1 t-admin-caption-strong text-fg-primary ${left < 0 ? 'bg-danger-subtle' : 'bg-success-subtle'}`}
                                        >
                                            {left < 0 ? <WarningCircleIcon size={14} aria-hidden className="text-feedback-danger" /> : <CheckCircleIcon size={14} aria-hidden className="text-feedback-success" />}
                                            {left < 0 ? t('risk.rules.overBudget') : t('risk.rules.left', { n: left })}
                                        </span>
                                    }
                                />
                                {fieldError('weights')}
                            </div>
                            {groups.map((g) => (
                                <div key={g.label} role="group" aria-label={t(g.label)}>
                                    <div className="flex items-center gap-4 border-t border-line-default bg-subtle px-5 py-3 sm:px-6">
                                        <span className="flex-1 t-admin-overline text-fg-secondary">{t(g.label)}</span>
                                        <span className="hidden t-admin-overline text-fg-secondary sm:inline">{t('risk.rules.col.points')}</span>
                                    </div>
                                    <ul>
                                        {g.codes.map((code) => {
                                            const param = inlineParam[code];
                                            const FactorIcon = factorIcon[code];
                                            const name = t(`risk.rules.factor.${code}` as MessageKey);
                                            return (
                                                <li key={code} className="flex flex-wrap items-center gap-4 border-t border-line-default px-5 py-4 sm:flex-nowrap sm:px-6">
                                                    <span aria-hidden className="hidden size-10 shrink-0 place-items-center rounded-sm bg-subtle text-fg-secondary sm:grid">
                                                        <FactorIcon size={20} />
                                                    </span>
                                                    <div className="flex min-w-0 flex-1 basis-full flex-col gap-1 sm:basis-auto">
                                                        <p className="t-admin-body-strong text-fg-primary">{name}</p>
                                                        {param ? (
                                                            <p className="flex flex-wrap items-center gap-2 t-admin-body text-fg-secondary">
                                                                <span>{t(`risk.rules.factorBefore.${code}` as MessageKey)}</span>
                                                                {numberInput(param.key, t(`risk.rules.factorParam.${code}` as MessageKey), { width: 'w-16', inputMode: param.inputMode })}
                                                                <span>{t(`risk.rules.factorAfter.${code}` as MessageKey)}</span>
                                                            </p>
                                                        ) : (
                                                            <p className="t-admin-body text-fg-secondary">{t(`risk.rules.factorHint.${code}` as MessageKey)}</p>
                                                        )}
                                                        {param && fieldError(param.key)}
                                                        {fieldError(`weights.${code}`)}
                                                    </div>
                                                    <span className="flex w-24 shrink-0 flex-col items-end gap-1 max-sm:flex-1 max-sm:items-start">
                                                        <Meter percent={points(code)} tone="bg-brand" />
                                                        <span className="t-admin-caption tabular text-fg-tertiary">{t('risk.rules.share', { n: points(code) })}</span>
                                                    </span>
                                                    {numberInput(`w.${code}`, t('risk.rules.pointsFor', { factor: name }), { width: 'w-24', suffix: t('risk.rules.pts') })}
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </div>
                            ))}
                        </section>
                    </div>

                    <aside className="flex flex-col gap-4 lg:sticky lg:top-6">
                        <ScoreBudget used={used} left={left} points={points} />
                        <BdCourierCard />
                        <section className={cardClass} aria-labelledby="rules-audit">
                            <div className="flex items-start gap-3">
                                <ShieldCheckIcon size={18} aria-hidden className="mt-px shrink-0 text-feedback-success" />
                                <div className="flex flex-col gap-1">
                                    <h2 id="rules-audit" className="t-admin-body-strong text-fg-primary">
                                        {t('risk.rules.confirmed')}
                                    </h2>
                                    <p className="t-admin-caption text-fg-secondary">{t('risk.rules.confirmedBody')}</p>
                                    {!editable && rules.data && <p className="t-admin-caption text-fg-secondary">{t('risk.rules.readOnly')}</p>}
                                </div>
                            </div>
                            {can(me, 'audit.view') && (
                                <Link to="/staff/activity" className={`${buttonClass('ghost', 'sm')} self-start`}>
                                    <ClockCounterClockwiseIcon size={16} aria-hidden />
                                    {t('risk.rules.history')}
                                </Link>
                            )}
                        </section>
                    </aside>
                </div>

                {editable && (
                    <div className="fixed inset-x-0 bottom-0 z-30 flex flex-col gap-3 border-t border-line-default bg-surface p-4 sm:sticky sm:bottom-4 sm:flex-row sm:items-center sm:gap-3 sm:rounded-md sm:border sm:px-6 sm:shadow-e3">
                        <div className="flex min-w-0 flex-1 items-start gap-3">
                            <span aria-hidden className={`mt-1.5 size-2 shrink-0 rounded-full ${changes > 0 ? 'bg-feedback-warning' : 'bg-feedback-success'}`} />
                            <div className="flex min-w-0 flex-col gap-0.5" aria-live="polite">
                                <p className="t-admin-body-strong text-fg-primary">
                                    {changes === 0 ? t('risk.rules.allSaved') : changes === 1 ? t('risk.rules.unsavedOne') : t('risk.rules.unsavedMany', { n: changes })}
                                </p>
                                <p className="t-admin-caption text-fg-secondary">{t('risk.rules.newOnly')}</p>
                            </div>
                        </div>
                        <span className="flex gap-2">
                            <Button type="button" variant="outline" className="flex-1 sm:flex-none" disabled={changes === 0 || save.isPending} onClick={() => rules.data && (setDraft(draftOf(rules.data)), setErrors({}))}>
                                {t('risk.rules.discard')}
                            </Button>
                            <Button type="submit" className="flex-1 sm:flex-none" disabled={save.isPending}>
                                <CheckIcon size={16} aria-hidden />
                                {t('risk.rules.save')}
                            </Button>
                        </span>
                    </div>
                )}
            </form>
        </div>
    );
}

/** The rail's point budget: what is being typed, as a stacked bar by sign. Display only — the server checks ≤ 100 on save. */
function ScoreBudget({ used, left, points }: { used: number; left: number; points: (code: FactorCode) => number }) {
    const { t } = useI18n();
    const over = left < 0;
    const scale = Math.max(used, 100);
    return (
        <section className={cardClass} aria-labelledby="rules-budget">
            <h2 id="rules-budget" className="t-admin-overline text-fg-secondary">
                {t('risk.rules.budget')}
            </h2>
            <p className="flex items-baseline gap-2" aria-live="polite">
                <span className={`t-admin-num-xl tabular ${over ? 'text-feedback-danger' : 'text-fg-primary'}`}>{used}</span>
                <span className="t-admin-body text-fg-secondary">{t('risk.rules.givenOut')}</span>
            </p>
            <span aria-hidden className="flex h-2.5 w-full gap-0.5 overflow-hidden rounded-full bg-subtle">
                {factorCodes.map((code) => (points(code) > 0 ? <span key={code} className={`h-full ${factorTone[code]}`} style={{ width: `${(points(code) / scale) * 100}%` }} /> : null))}
            </span>
            <ul className="flex flex-col gap-2">
                {factorCodes.map((code) => (
                    <li key={code} className="flex items-center gap-2">
                        <span aria-hidden className={`size-2 shrink-0 rounded-xs ${factorTone[code]}`} />
                        <span className="min-w-0 flex-1 t-admin-body text-fg-secondary">{t(`risk.rules.factor.${code}` as MessageKey)}</span>
                        <span className="t-admin-num tabular text-fg-primary">{points(code)}</span>
                    </li>
                ))}
            </ul>
            <p className={`flex items-start gap-2 rounded-sm px-3 py-2.5 t-admin-caption text-fg-primary ${over ? 'bg-danger-subtle' : 'bg-success-subtle'}`}>
                {over ? (
                    <WarningCircleIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-danger" />
                ) : (
                    <CheckCircleIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-success" />
                )}
                {over ? t('risk.rules.overBudget') : left === 0 ? t('risk.rules.allGiven') : t('risk.rules.leftBody', { n: left })}
            </p>
        </section>
    );
}
