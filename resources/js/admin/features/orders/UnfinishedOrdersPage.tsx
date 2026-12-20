import { useEffect, useId, useMemo, useRef, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router';
import { CurrencyCircleDollarIcon, InfoIcon, PhoneIcon, PlusCircleIcon, ShoppingCartSimpleIcon, TrendUpIcon, WarningIcon, XIcon } from '@phosphor-icons/react';
import { storeCartFollowUpRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/features/auth/api';
import { Button, buttonClass } from '@/components/ui/Button';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { DataTableFooter, dataTable } from '@/components/ui/DataTable';
import { EmptyState } from '@/components/ui/EmptyState';
import { Field, inputClass } from '@/components/ui/Field';
import { IconButton, iconButtonClass } from '@/components/ui/IconButton';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { SearchField } from '@/components/ui/SearchField';
import { Select } from '@/components/ui/Select';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { TabButton, TabList } from '@/components/ui/Tabs';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { Taka, ageLabel, dhakaParts } from './format';
import {
    followUpOutcomes,
    unfinishedStatuses,
    useLogFollowUp,
    useUnfinishedOrder,
    useUnfinishedOrders,
    useUnfinishedSummary,
    type CartFollowUp,
    type FollowUpOutcome,
    type UnfinishedOrder,
    type UnfinishedOrderDetail,
    type UnfinishedStatus,
} from './unfinishedApi';

type Tab = 'all' | UnfinishedStatus;
const tabs: Tab[] = ['all', ...unfinishedStatuses];

const statusTone: Record<UnfinishedStatus, StatusTone> = {
    not_contacted: 'neutral',
    follow_up: 'warning',
    converted: 'success',
    dropped: 'danger',
};

function useDebounced<T>(value: T, ms = 250): T {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const id = window.setTimeout(() => setDebounced(value), ms);
        return () => window.clearTimeout(id);
    }, [value, ms]);
    return debounced;
}

/** "18m ago" under a day, else "07 Dec, 3:10 pm" — Dhaka time, Western digits (rules 11, 36). */
function useWhen() {
    const { t, locale } = useI18n();
    return (iso: string | null | undefined): string => {
        if (!iso) return '—';
        const age = ageLabel(iso);
        if (age) return t(age.key, age.vars);
        const at = dhakaParts(iso, locale);
        return `${at.day}, ${at.time}`;
    };
}

/**
 * Unfinished orders (Figma B · 02b 789:76264): checkouts that left a phone and were never
 * placed. Four KpiCards (open · not contacted · recovered · open value), status tabs with the
 * server's counts, a search, and one table — Call, Create order (the composer prefilled from
 * the cart), and a drawer with the lines and the call log. Nothing here messages a customer.
 * The URL carries the view: `?tab=not_contacted&q=0171&cart=42`.
 */
export function UnfinishedOrdersPage() {
    const { t } = useI18n();
    const [params, setParams] = useSearchParams();
    const tab = (tabs.includes(params.get('tab') as Tab) ? params.get('tab') : 'all') as Tab;
    const [search, setSearch] = useState(params.get('q') ?? '');
    const debounced = useDebounced(search.trim());
    const openId = Number(params.get('cart') ?? '') || null;
    const summary = useUnfinishedSummary();
    const list = useUnfinishedOrders(tab === 'all' ? '' : tab, debounced);
    const rows = useMemo(() => list.data?.pages.flatMap((p) => p.data) ?? [], [list.data]);

    const set = (key: string, value: string) =>
        setParams(
            (current) => {
                const next = new URLSearchParams(current);
                if (value) next.set(key, value);
                else next.delete(key);
                return next;
            },
            { replace: key === 'q' },
        );
    useEffect(() => {
        if ((params.get('q') ?? '') !== debounced) set('q', debounced);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- debounced search to URL; the setter is rebuilt each render
    }, [debounced]);

    const s = summary.data;
    const total = s ? unfinishedStatuses.reduce((sum, key) => sum + s.counts[key], 0) : undefined;

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                title={t('unfinished.title')}
                breadcrumb={[{ label: t('unfinished.crumbSell') }, { label: t('unfinished.crumbOrders'), to: '/orders' }, { label: t('unfinished.title') }]}
                subtitle={s ? t('unfinished.subtitle', { minutes: s.idle_minutes, days: s.window_days }) : undefined}
                actions={
                    <Link to="/marketing/abandoned-carts" className={buttonClass('outline')}>
                        {t('unfinished.abandonedLink')}
                    </Link>
                }
            />

            {summary.isError ? <QueryError error={summary.error} onRetry={() => void summary.refetch()} /> : <Kpis tab={tab} onTab={(next) => set('tab', next === 'all' ? '' : next)} />}

            <TabList label={t('unfinished.tabs')}>
                {tabs.map((key) => (
                    <TabButton
                        key={key}
                        active={tab === key}
                        label={t(`unfinished.tab.${key}` as MessageKey)}
                        count={key === 'all' ? total : s?.counts[key]}
                        onClick={() => set('tab', key === 'all' ? '' : key)}
                    />
                ))}
            </TabList>

            <div className={dataTable.card}>
                <div className="flex flex-wrap items-center gap-2 border-b border-line-default px-4 py-3">
                    <SearchField
                        label={t('unfinished.search')}
                        placeholder={t('unfinished.searchPlaceholder')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full sm:w-72"
                    />
                </div>
                {list.isError ? (
                    <div className="p-4">
                        <QueryError error={list.error} onRetry={() => void list.refetch()} />
                    </div>
                ) : list.isSuccess && rows.length === 0 ? (
                    <EmptyState
                        reason="allClear"
                        title={t('unfinished.empty.title')}
                        body={tab === 'all' && debounced === '' ? t('unfinished.empty.body') : t('unfinished.empty.filtered')}
                        className="py-12"
                    />
                ) : (
                    <>
                        <div className="overflow-x-auto">
                            <table className={dataTable.table} aria-busy={list.isFetching}>
                                <thead className={dataTable.head}>
                                    <tr>
                                        <th className={dataTable.th}>{t('unfinished.col.customer')}</th>
                                        <th className={dataTable.th}>{t('unfinished.col.cart')}</th>
                                        <th className={`${dataTable.th} text-end`}>{t('unfinished.col.value')}</th>
                                        <th className={dataTable.th}>{t('unfinished.col.active')}</th>
                                        <th className={dataTable.th}>{t('unfinished.col.history')}</th>
                                        <th className={dataTable.th}>{t('unfinished.col.followUp')}</th>
                                        <th className={dataTable.th}>
                                            <span className="sr-only">{t('unfinished.col.actions')}</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <Row key={row.id} row={row} onOpen={() => set('cart', String(row.id))} />
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <DataTableFooter summary={t('unfinished.shown', { count: rows.length })}>
                            {list.hasNextPage && (
                                <Button variant="outline" size="sm" onClick={() => void list.fetchNextPage()} disabled={list.isFetchingNextPage}>
                                    {t('unfinished.loadMore')}
                                </Button>
                            )}
                        </DataTableFooter>
                    </>
                )}
            </div>

            <p className="flex items-start gap-2 rounded-md border border-line-default bg-info-subtle px-4 py-3 t-admin-caption text-fg-secondary">
                <InfoIcon size={16} aria-hidden className="mt-0.5 shrink-0 text-feedback-info" />
                {t('unfinished.note')}
            </p>

            <UnfinishedDrawer id={openId} onClose={() => set('cart', '')} />
        </div>
    );
}

function Kpis({ tab, onTab }: { tab: Tab; onTab: (tab: Tab) => void }) {
    const { t, locale } = useI18n();
    const { data } = useUnfinishedSummary();
    const value = (v: number | undefined) => <span className="t-admin-num-xl">{v ?? '—'}</span>;
    const oldest = (() => {
        if (!data) return '';
        if (!data.oldest_not_contacted_at) return t('unfinished.kpi.allCalled');
        const age = ageLabel(data.oldest_not_contacted_at);
        return age ? t('unfinished.kpi.oldest', { age: t(age.key, age.vars) }) : t('unfinished.kpi.oldestDays', { day: dhakaParts(data.oldest_not_contacted_at, locale).day });
    })();
    const taka = (amount: string) => <Taka amount={amount} />;

    return (
        <section aria-label={t('unfinished.kpi.label')} aria-busy={!data} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label={t('unfinished.kpi.open')} value={value(data?.open)} hint={t('unfinished.kpi.openHint')} icon={ShoppingCartSimpleIcon} tone="brand" />
            <KpiCard
                label={t('unfinished.kpi.notContacted')}
                value={value(data?.counts.not_contacted)}
                hint={oldest}
                icon={WarningIcon}
                tone="warning"
                onClick={() => onTab('not_contacted')}
                active={tab === 'not_contacted'}
            />
            <KpiCard
                label={t('unfinished.kpi.recovered')}
                value={value(data?.recovered)}
                hint={
                    data ? (
                        <span className="tabular">
                            {taka(data.recovered_placed)} {t('unfinished.kpi.placed')} · {taka(data.recovered_delivered)} {t('unfinished.kpi.delivered')}
                        </span>
                    ) : (
                        ''
                    )
                }
                icon={TrendUpIcon}
                tone="info"
                onClick={() => onTab('converted')}
                active={tab === 'converted'}
            />
            <KpiCard
                label={t('unfinished.kpi.value')}
                value={<span className="t-admin-num-xl">{data ? taka(data.open_value) : '—'}</span>}
                hint={data ? t('unfinished.kpi.valueHint', { count: data.open }) : ''}
                icon={CurrencyCircleDollarIcon}
                tone="neutral"
            />
        </section>
    );
}

function HistoryChip({ history }: { history: UnfinishedOrder['history'] }) {
    const { t } = useI18n();
    if (history.orders === 0) return <StatusChip label={t('unfinished.history.new')} tone="neutral" showIcon={false} />;
    if (history.returned > 0)
        return <StatusChip label={t('unfinished.history.returned', { returned: history.returned, orders: history.orders })} tone={history.returned * 2 >= history.orders ? 'danger' : 'warning'} />;
    if (history.delivered > 0) return <StatusChip label={t('unfinished.history.delivered', { count: history.delivered })} tone="success" />;
    return <StatusChip label={t('unfinished.history.orders', { count: history.orders })} tone="neutral" showIcon={false} />;
}

function followUpLine(row: UnfinishedOrder, t: (key: MessageKey, vars?: Record<string, string | number>) => string, when: (iso: string | null | undefined) => string): string {
    if (row.status === 'converted' && row.order) return row.order.number;
    const last = row.last_follow_up;
    if (!last) return t('unfinished.unassigned');
    if (last.outcome === 'call_back' && last.callback_at) return t('unfinished.callbackAt', { when: when(last.callback_at) });
    return t('unfinished.by', { name: last.by ?? '—', when: when(last.created_at) });
}

function Row({ row, onOpen }: { row: UnfinishedOrder; onOpen: () => void }) {
    const { t } = useI18n();
    const { data: me } = useMe();
    const when = useWhen();
    const name = row.customer_name ?? t('unfinished.guest');
    const open = row.status === 'not_contacted' || row.status === 'follow_up';
    const last = row.last_follow_up;
    const chipLabel = row.status === 'follow_up' && last ? t(`unfinished.outcome.${last.outcome}` as MessageKey) : t(`unfinished.status.${row.status}` as MessageKey);
    const extra = row.line_preview.length < row.line_count ? ` ${t('unfinished.more', { count: row.line_count - row.line_preview.length })}` : '';

    return (
        <tr className={dataTable.row}>
            <td className={dataTable.td}>
                <button type="button" onClick={onOpen} className="block text-start t-admin-body-strong text-fg-primary hover:underline" aria-label={t('unfinished.action.open', { name })}>
                    {name}
                </button>
                <span className="block t-admin-caption tabular text-fg-secondary">{[row.phone ?? '—', row.area].filter(Boolean).join(' · ')}</span>
            </td>
            <td className={dataTable.td}>
                <span className="block t-admin-body text-fg-primary">{row.item_count === 1 ? t('unfinished.item') : t('unfinished.items', { count: row.item_count })}</span>
                <span className="block max-w-56 truncate t-admin-caption text-fg-secondary">
                    {row.line_preview.join(', ')}
                    {extra}
                </span>
            </td>
            <td className={`${dataTable.td} text-end t-admin-body-strong tabular`}>
                <Taka amount={row.cart_value} />
            </td>
            <td className={dataTable.td}>
                <span className="block t-admin-body tabular text-fg-primary">{when(row.last_active_at)}</span>
                {row.locale && <span className="block t-admin-caption uppercase text-fg-secondary">{row.locale}</span>}
            </td>
            <td className={dataTable.td}>
                <HistoryChip history={row.history} />
            </td>
            <td className={dataTable.td}>
                <StatusChip label={chipLabel} tone={row.status === 'follow_up' && last?.outcome === 'call_back' ? 'info' : statusTone[row.status]} />
                <span className="mt-1 block t-admin-caption tabular text-fg-secondary">
                    {row.status === 'converted' && row.order ? (
                        <Link to={`/orders/${row.order.id}`} className="text-fg-link hover:underline">
                            {row.order.number}
                        </Link>
                    ) : (
                        followUpLine(row, t, when)
                    )}
                </span>
            </td>
            <td className={dataTable.td}>
                <div className="flex items-center justify-end gap-1">
                    {open &&
                        (row.phone_e164 ? (
                            <a href={`tel:${row.phone_e164}`} className={iconButtonClass('outline', 'sm')} aria-label={t('unfinished.action.call', { name })} title={t('unfinished.action.call', { name })}>
                                <PhoneIcon size={16} aria-hidden />
                            </a>
                        ) : (
                            <IconButton variant="outline" size="sm" disabled aria-label={t('unfinished.action.callNoPii')} title={t('unfinished.action.callNoPii')}>
                                <PhoneIcon size={16} aria-hidden />
                            </IconButton>
                        ))}
                    {open && can(me, 'orders.create') && (
                        <Link to={`/orders/new?cart_id=${row.id}`} className={iconButtonClass('outline', 'sm')} aria-label={t('unfinished.action.create')} title={t('unfinished.action.create')}>
                            <PlusCircleIcon size={16} aria-hidden />
                        </Link>
                    )}
                </div>
            </td>
        </tr>
    );
}

/** The 480 right drawer (EventDetailDrawer pattern): lines, consent, the call log, and the log-a-call form. */
function UnfinishedDrawer({ id, onClose }: { id: number | null; onClose: () => void }) {
    const { t } = useI18n();
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    const open = id !== null;
    const detail = useUnfinishedOrder(id);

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

    const head = detail.data?.unfinished;

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onClose={onClose}
            onCancel={onClose}
            className="m-0 ms-auto h-dvh max-h-dvh w-full max-w-120 overflow-hidden rounded-s-lg bg-surface p-0 text-fg-primary shadow-e4 backdrop:bg-overlay max-md:max-w-none max-md:rounded-none"
        >
            {open && (
                <div className="flex h-full flex-col">
                    <div className="flex shrink-0 items-center gap-2 border-b border-line-default py-4 ps-5 pe-4">
                        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <h2 id={titleId} className="truncate t-admin-section text-fg-primary">
                                {head ? (head.customer_name ?? t('unfinished.guest')) : t('unfinished.title')}
                            </h2>
                            {head && <p className="truncate t-admin-caption tabular text-fg-secondary">{[head.phone, head.area].filter(Boolean).join(' · ')}</p>}
                        </div>
                        <IconButton aria-label={t('unfinished.drawer.close')} onClick={onClose}>
                            <XIcon size={18} aria-hidden />
                        </IconButton>
                    </div>
                    <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-5">
                        {detail.isError ? (
                            <QueryError error={detail.error} onRetry={() => void detail.refetch()} />
                        ) : !detail.data ? (
                            <p className="t-admin-body text-fg-tertiary" aria-busy="true">
                                {t('common.loading')}
                            </p>
                        ) : (
                            <Detail detail={detail.data} />
                        )}
                    </div>
                </div>
            )}
        </dialog>
    );
}

function Detail({ detail }: { detail: UnfinishedOrderDetail }) {
    const { t, locale } = useI18n();
    const { data: me } = useMe();
    const when = useWhen();
    const head = detail.unfinished;
    const open = head.status === 'not_contacted' || head.status === 'follow_up';

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                <StatusChip label={t(`unfinished.status.${head.status}` as MessageKey)} tone={statusTone[head.status]} />
                <StatusChip label={head.marketing_consent ? t('unfinished.drawer.consentYes') : t('unfinished.drawer.consentNo')} tone="neutral" showIcon={false} />
                <HistoryChip history={head.history} />
            </div>

            {open && (
                <div className="flex flex-wrap gap-2">
                    {head.phone_e164 && (
                        <a href={`tel:${head.phone_e164}`} className={buttonClass('outline', 'sm')}>
                            <PhoneIcon size={16} aria-hidden />
                            {t('unfinished.action.call', { name: head.customer_name ?? t('unfinished.guest') })}
                        </a>
                    )}
                    {can(me, 'orders.create') && (
                        <Link to={`/orders/new?cart_id=${head.id}`} className={buttonClass('primary', 'sm')}>
                            <PlusCircleIcon size={16} aria-hidden />
                            {t('unfinished.action.create')}
                        </Link>
                    )}
                </div>
            )}
            {head.order && (
                <Link to={`/orders/${head.order.id}`} className="t-admin-body-strong text-fg-link hover:underline">
                    {t('unfinished.drawer.converted', { number: head.order.number })}
                </Link>
            )}

            <section className="flex flex-col gap-2" aria-labelledby="unfinished-lines">
                <h3 id="unfinished-lines" className="t-admin-overline text-fg-secondary">
                    {t('unfinished.drawer.lines')}
                </h3>
                <ul className="flex flex-col divide-y divide-line-default rounded-md border border-line-default">
                    {detail.lines.map((line) => (
                        <li key={line.variant_id} className="flex items-center gap-3 px-3 py-2">
                            {line.image_url ? (
                                <img src={line.image_url} alt="" className="size-10 shrink-0 rounded-sm object-cover" />
                            ) : (
                                <span aria-hidden className="size-10 shrink-0 rounded-sm bg-subtle" />
                            )}
                            <span className="flex min-w-0 flex-1 flex-col">
                                <span className="truncate t-admin-body-strong text-fg-primary">{locale === 'bn' && line.product_name_bn ? line.product_name_bn : line.product_name}</span>
                                <span className="truncate t-admin-caption tabular text-fg-secondary">
                                    {[line.variant_name, line.sku].filter(Boolean).join(' · ')} ·{' '}
                                    {line.sellable ? t('unfinished.drawer.stock', { count: line.available }) : t('unfinished.drawer.unavailable')}
                                </span>
                            </span>
                            <span className="shrink-0 text-end t-admin-body tabular">
                                {line.quantity} × <Taka amount={line.price} />
                            </span>
                        </li>
                    ))}
                </ul>
                <p className="flex justify-between gap-2 t-admin-caption text-fg-secondary">
                    <span>{t('unfinished.drawer.value')}</span>
                    <span className="t-admin-body-strong tabular text-fg-primary">
                        <Taka amount={head.cart_value} />
                    </span>
                </p>
            </section>

            <section className="flex flex-col gap-2" aria-labelledby="unfinished-log">
                <h3 id="unfinished-log" className="t-admin-overline text-fg-secondary">
                    {t('unfinished.drawer.log')}
                </h3>
                {detail.follow_ups.length === 0 ? (
                    <p className="t-admin-caption text-fg-tertiary">{t('unfinished.drawer.noCalls')}</p>
                ) : (
                    <ol className="flex flex-col gap-3">
                        {[...detail.follow_ups].reverse().map((f) => (
                            <LogEntry key={f.id} entry={f} when={when} />
                        ))}
                    </ol>
                )}
            </section>

            {open ? can(me, 'orders.update') && <FollowUpForm cartId={head.id} /> : <p className="t-admin-caption text-fg-tertiary">{t('unfinished.drawer.closed')}</p>}
        </>
    );
}

function LogEntry({ entry, when }: { entry: CartFollowUp; when: (iso: string | null | undefined) => string }) {
    const { t } = useI18n();
    return (
        <li className="flex flex-col gap-0.5 border-s-2 border-line-default ps-3">
            <span className="t-admin-body-strong text-fg-primary">
                {t(`unfinished.outcome.${entry.outcome}` as MessageKey)}
                {entry.outcome === 'call_back' && entry.callback_at ? ` · ${t('unfinished.callbackAt', { when: when(entry.callback_at) })}` : ''}
            </span>
            {entry.note && <span className="t-admin-body text-fg-secondary">{entry.note}</span>}
            <span className="t-admin-caption tabular text-fg-tertiary">{t('unfinished.by', { name: entry.by ?? '—', when: when(entry.created_at) })}</span>
        </li>
    );
}

function FollowUpForm({ cartId }: { cartId: number }) {
    const { t } = useI18n();
    const toast = useToast();
    const log = useLogFollowUp(cartId);
    const [outcome, setOutcome] = useState<FollowUpOutcome>('no_answer');
    const [callbackAt, setCallbackAt] = useState('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const parsed = storeCartFollowUpRequestSchema.safeParse({
            outcome,
            note: note.trim() || null,
            // datetime-local is the browser's wall clock (staff work in Dhaka); the API stores UTC.
            callback_at: outcome === 'call_back' && callbackAt ? new Date(callbackAt).toISOString() : null,
        });
        if (!parsed.success) {
            const map: Record<string, string> = {};
            for (const issue of parsed.error.issues) map[String(issue.path[0] ?? 'form')] ??= issue.message;
            setErrors(map);
            return;
        }
        log.mutate(parsed.data, {
            onSuccess: () => {
                toast.notify(t('unfinished.form.saved'));
                setNote('');
                setCallbackAt('');
                setErrors({});
            },
            onError: (error) => {
                if (error instanceof ApiError) {
                    if (error.problem.status === 409) {
                        toast.notify(t('unfinished.form.closed'), 'danger');
                        return;
                    }
                    const map: Record<string, string> = {};
                    for (const e of error.problem.errors ?? []) map[e.field] ??= e.message;
                    setErrors(map);
                    if (!error.problem.errors?.length) toast.notify(error.problem.detail ?? error.problem.title, 'danger');
                    return;
                }
                toast.notify(t('error.title'), 'danger');
            },
        });
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-4 rounded-md border border-line-default p-4" aria-labelledby="unfinished-form">
            <h3 id="unfinished-form" className="t-admin-section text-fg-primary">
                {t('unfinished.form.title')}
            </h3>
            <Field label={t('unfinished.form.outcome')} error={errors.outcome}>
                {({ id, describedBy, invalid }) => (
                    <Select id={id} aria-describedby={describedBy} aria-invalid={invalid} value={outcome} onChange={(e) => setOutcome(e.target.value as FollowUpOutcome)}>
                        {followUpOutcomes.map((o) => (
                            <option key={o} value={o}>
                                {t(`unfinished.outcome.${o}` as MessageKey)}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
            {outcome === 'call_back' && (
                <Field label={t('unfinished.form.callbackAt')} hint={t('unfinished.form.callbackHint')} error={errors.callback_at} required>
                    {({ id, describedBy, invalid }) => (
                        <input
                            id={id}
                            type="datetime-local"
                            aria-describedby={describedBy}
                            aria-invalid={invalid}
                            value={callbackAt}
                            onChange={(e) => setCallbackAt(e.target.value)}
                            className={`${inputClass} tabular`}
                            required
                        />
                    )}
                </Field>
            )}
            <Field label={t('unfinished.form.note')} hint={t('unfinished.form.noteHint')} error={errors.note}>
                {({ id, describedBy, invalid }) => (
                    <textarea id={id} aria-describedby={describedBy} aria-invalid={invalid} value={note} maxLength={500} rows={3} onChange={(e) => setNote(e.target.value)} className={`${inputClass} min-h-10 py-2`} />
                )}
            </Field>
            <div className="flex justify-end">
                <Button type="submit" disabled={log.isPending}>
                    {t('unfinished.form.save')}
                </Button>
            </div>
        </form>
    );
}
