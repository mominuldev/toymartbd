import { useState, type ComponentType, type ReactNode } from 'react';
import { Link, useNavigate } from 'react-router';
import {
    ArrowClockwiseIcon,
    ArrowRightIcon,
    CalendarBlankIcon,
    ChatTextIcon,
    CheckCircleIcon,
    ClockIcon,
    CursorClickIcon,
    EnvelopeSimpleIcon,
    FacebookLogoIcon,
    HandCoinsIcon,
    LockSimpleIcon,
    MegaphoneIcon,
    MoneyIcon,
    MoonIcon,
    PaperPlaneTiltIcon,
    PencilSimpleIcon,
    PlusIcon,
    ProhibitIcon,
    ReceiptIcon,
    SlidersHorizontalIcon,
    WhatsappLogoIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/features/auth/api';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { ActionMenu, type ActionMenuItem } from '@/components/ui/ActionMenu';
import { Button, buttonClass } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { KpiCard } from '@/components/ui/KpiCard';
import { Select } from '@/components/ui/Select';
import { StatusChip } from '@/components/ui/StatusChip';
import { TabButton, TabList, tabClass } from '@/components/ui/Tabs';
import { TakaAmount } from '@/components/ui/TakaAmount';
import { useToast } from '@/components/ui/Toast';
import { TAKA } from '@/lib/money';
import { dhakaDate, dhakaDay } from '../parts';
import { useCampaigns, useDeleteCampaign, useOverview, usePauseCampaign, useScheduleCampaign, type AudienceCard, type Campaign, type Overview } from './api';
import { CampaignStatusChip, ChannelPill, Notice, audienceLook, audienceName, channelIcon, count, dhakaTime, rtCard } from './parts';

type Tab = 'overview' | 'campaigns' | 'audiences';
type Job = { (): Promise<unknown> };
type Days = '7' | '30' | '90';

/**
 * Retargeting overview (Figma B · 52 694:58856, states B · 54 694:59612): the consent notice,
 * five KPIs, the six audience cards, the campaigns table with the cart-reminder and birthday
 * automations beside the campaigns, channels and guardrails. Every figure is the server's
 * (rule 1); revenue counts delivered orders only.
 */
export function RetargetingPage() {
    const { t } = useI18n();
    const { data: me } = useMe();
    const [tab, setTab] = useState<Tab>('overview');
    const [days, setDays] = useState<Days>('30');
    const from = dhakaDate(-(Number(days) - 1));
    const to = dhakaDate(0);
    const overview = useOverview(from, to);
    const campaigns = useCampaigns();
    const data = overview.data;
    const manage = can(me, 'marketing.manage');
    const hasWhatsAppCampaign = (campaigns.data ?? []).some((c) => c.channel === 'whatsapp' && (c.status === 'live' || c.status === 'scheduled'));

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                title={t('rt.title')}
                breadcrumb={[{ label: t('mkt.crumb.grow') }, { label: t('mkt.crumb.section'), to: '/marketing/coupons' }, { label: t('rt.crumb') }]}
                subtitle={t('rt.subtitle')}
                actions={
                    <>
                        <Link to="/automations/templates" className={buttonClass('ghost')}>
                            <ChatTextIcon size={16} aria-hidden />
                            {t('rt.action.templates')}
                        </Link>
                        <Link to="/automations" className={buttonClass('outline')}>
                            <SlidersHorizontalIcon size={16} aria-hidden />
                            {t('rt.action.limits')}
                        </Link>
                        {manage && (
                            <Link to="/marketing/retargeting/new" className={buttonClass('primary')}>
                                <PlusIcon size={16} aria-hidden />
                                {t('rt.action.new')}
                            </Link>
                        )}
                    </>
                }
            />

            <Notice tone="info">
                {t('rt.notice.marketing', { taka: TAKA })}
            </Notice>
            {data && !data.channels.whatsapp.enabled && hasWhatsAppCampaign && <Notice tone="warning">{t('rt.notice.whatsappOff')}</Notice>}
            {overview.isError && (
                <Notice
                    tone="danger"
                    role="alert"
                    action={
                        <Button variant="outline" size="sm" onClick={() => void overview.refetch()}>
                            <ArrowClockwiseIcon size={16} aria-hidden />
                            {t('rt.retry')}
                        </Button>
                    }
                >
                    {data ? t('rt.notice.failed', { time: dhakaTime(data.generated_at, 'en') }) : t('rt.notice.failedNone')}
                </Notice>
            )}

            <div className="flex flex-wrap items-center gap-1 border-b border-line-default">
                <TabList label={t('rt.tabs')} className="border-b-0">
                    <TabButton active={tab === 'overview'} label={t('rt.tab.overview')} onClick={() => setTab('overview')} />
                    <TabButton active={tab === 'campaigns'} label={t('rt.tab.campaigns')} count={data?.campaign_count} onClick={() => setTab('campaigns')} />
                    <TabButton active={tab === 'audiences'} label={t('rt.tab.audiences')} count={data?.audiences.length} onClick={() => setTab('audiences')} />
                    <Link to="/automations/log" className={tabClass(false)}>
                        {t('rt.tab.log')}
                    </Link>
                </TabList>
                <span className="flex-1" />
                <label className="flex items-center gap-1.5 t-admin-button-sm text-fg-primary">
                    <CalendarBlankIcon size={16} aria-hidden />
                    <span className="sr-only">{t('rt.range')}</span>
                    <Select size="sm" value={days} onChange={(e) => setDays(e.target.value as Days)} className="border-0 bg-transparent">
                        <option value="7">{t('rt.range.7')}</option>
                        <option value="30">{t('rt.range.30')}</option>
                        <option value="90">{t('rt.range.90')}</option>
                    </Select>
                </label>
            </div>

            {!data ? (
                <Skeleton />
            ) : (
                <>
                    {tab === 'overview' && <Kpis data={data} days={days} stale={overview.isError} onCampaigns={() => setTab('campaigns')} />}
                    {(tab === 'overview' || tab === 'audiences') && <Audiences data={data} onAll={() => setTab('audiences')} />}
                    {(tab === 'overview' || tab === 'campaigns') && (
                        <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_400px]">
                            <Campaigns data={data} campaigns={campaigns.data ?? []} manage={manage} send={can(me, 'marketing.send_campaigns')} />
                            {tab === 'overview' && (
                                <div className="flex flex-col gap-6">
                                    <Channels data={data} />
                                    <Guardrails data={data} />
                                </div>
                            )}
                        </div>
                    )}
                </>
            )}
        </div>
    );
}

function Skeleton() {
    const { t } = useI18n();
    return (
        <div aria-busy className="flex flex-col gap-2.5" aria-label={t('rt.state.loading')}>
            <div className="h-3 w-full rounded-xs bg-skeleton" />
            <div className="h-3 w-4/5 rounded-xs bg-skeleton" />
            <div className="h-3 w-11/12 rounded-xs bg-skeleton" />
        </div>
    );
}

function Kpis({ data, days, stale, onCampaigns }: { data: Overview; days: Days; stale: boolean; onCampaigns: () => void }) {
    const { t, locale } = useI18n();
    const k = data.kpis;
    const asOf = stale ? t('rt.kpi.asOf', { time: dhakaTime(data.generated_at, locale) }) : null;
    const figure = (node: ReactNode) => <span className="t-admin-num-lg">{node}</span>;
    return (
        <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
            <KpiCard label={t('rt.kpi.sent', { days })} value={figure(count(k.sent))} hint={asOf ?? t('rt.kpi.sentSub', { whatsapp: count(k.sent_whatsapp), sms: count(k.sent_sms) })} icon={PaperPlaneTiltIcon} tone="brand" />
            <KpiCard label={t('rt.kpi.clicked')} value={figure('—')} hint={asOf ?? t('rt.kpi.clickedSub', { count: count(k.links_opened) })} icon={CursorClickIcon} />
            <KpiCard label={t('rt.kpi.orders')} value={figure(count(k.recovered_orders))} hint={asOf ?? t('rt.kpi.ordersSub', { days: data.guardrails.attribution_days })} icon={ReceiptIcon} tone="info" />
            <KpiCard
                label={t('rt.kpi.revenue')}
                value={figure(<TakaAmount amount={k.revenue_recovered} signClass="t-admin-currency-num-lg" />)}
                hint={asOf ?? t('rt.kpi.revenueSub')}
                icon={HandCoinsIcon}
                onClick={onCampaigns}
            />
            <KpiCard
                label={t('rt.kpi.cost')}
                value={figure(<TakaAmount amount={k.cost} places="fixed" signClass="t-admin-currency-num-lg" />)}
                hint={
                    asOf ??
                    (k.cost_per_order === null ? (
                        t('rt.kpi.costNone')
                    ) : (
                        <>
                            <span className="t-admin-currency-caption">{TAKA}</span>
                            {t('rt.kpi.costSub', { amount: k.cost_per_order })}
                        </>
                    ))
                }
                icon={MoneyIcon}
                onClick={onCampaigns}
            />
        </div>
    );
}

function Audiences({ data, onAll }: { data: Overview; onAll: () => void }) {
    const { t } = useI18n();
    return (
        <section className={`${rtCard} gap-4`} aria-labelledby="rt-audiences">
            <div className="flex items-start gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id="rt-audiences" className="t-admin-card-title text-fg-primary">
                        {t('rt.aud.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('rt.aud.sub')}</p>
                </div>
                <Button variant="ghost" size="sm" onClick={onAll}>
                    <ArrowRightIcon size={16} aria-hidden />
                    {t('rt.aud.all')}
                </Button>
            </div>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {data.audiences.map((a) => (
                    <AudienceTile key={a.audience} card={a} />
                ))}
            </div>
        </section>
    );
}

function AudienceTile({ card }: { card: AudienceCard }) {
    const { t, locale } = useI18n();
    const { icon: Icon, tile } = audienceLook[card.audience];
    const size =
        card.size === null
            ? t('rt.aud.notAvailable')
            : t(card.audience === 'abandoned_cart' ? 'rt.aud.size.cart' : card.audience === 'birthday' ? 'rt.aud.size.birthday' : 'rt.aud.size.segment', {
                  size: count(card.size),
                  reachable: count(card.reachable),
              });
    const desc = t(`rt.aud.desc.${card.audience}` as MessageKey, { days: card.segment_days ?? 0, hours: card.cart_max_age_hours });
    const off = !card.available;
    const perf = card.performance;

    return (
        <article className={`flex flex-col gap-2.5 rounded-sm-plus border border-line-default p-4 ${off ? 'border-dashed bg-subtle' : ''}`}>
            <div className="flex items-center gap-2">
                <span aria-hidden className={`grid size-9 shrink-0 place-items-center rounded-xs-plus ${tile}`}>
                    <Icon size={20} />
                </span>
                <div className="flex min-w-0 flex-1 flex-col">
                    <h3 className="t-admin-body-strong text-fg-primary">{audienceName(t, card.audience)}</h3>
                    <p className={`t-admin-caption ${off ? 'text-fg-tertiary' : 'text-fg-secondary'} tabular`}>{size}</p>
                </div>
                <CampaignStatusChip status={card.status} />
            </div>
            <p className="t-admin-caption text-fg-secondary">{desc}</p>
            <div className="flex flex-wrap gap-1.5">
                {(card.channels.length > 0 ? card.channels : ['whatsapp']).map((c) => (
                    <ChannelPill key={c} channel={c} label={t(c === 'sms' ? 'rt.ch.sms' : c === 'email' ? 'rt.ch.email' : 'rt.ch.whatsapp')} />
                ))}
            </div>
            <div className="flex items-center gap-2 border-t border-line-default pt-2.5">
                {off ? (
                    <>
                        <LockSimpleIcon size={14} aria-hidden className="shrink-0 text-fg-tertiary" />
                        <p className="t-admin-caption text-fg-tertiary">{t(`rt.aud.lock.${card.audience}` as MessageKey)}</p>
                    </>
                ) : card.status === 'paused' ? (
                    <p className="t-admin-caption-strong text-fg-primary">
                        {card.paused_by ? t('rt.aud.paused', { name: card.paused_by, date: dhakaDay(card.paused_at, locale) }) : t('rt.aud.pausedNoName', { date: dhakaDay(card.paused_at, locale) })}
                    </p>
                ) : perf ? (
                    <p className="t-admin-caption-strong tabular text-fg-primary">
                        {perf.links_opened !== null
                            ? t('rt.aud.perfOpened', { sent: count(perf.sent), opened: count(perf.links_opened), orders: count(perf.orders) })
                            : t('rt.aud.perf', { sent: count(perf.sent), orders: count(perf.orders) })}
                        <TakaAmount amount={perf.revenue} signClass="t-admin-currency-caption" />
                    </p>
                ) : (
                    <p className="t-admin-caption text-fg-secondary">{t('rt.aud.none')}</p>
                )}
            </div>
        </article>
    );
}

type Row = {
    key: string;
    name: string;
    audience: AudienceCard['audience'];
    channel: string;
    status: Campaign['status'] | 'automation';
    sent: number | null;
    clicked: number | null;
    orders: number | null;
    revenue: string | null;
    cost: string | null;
    campaign?: Campaign;
};

function Campaigns({ data, campaigns, manage, send }: { data: Overview; campaigns: Campaign[]; manage: boolean; send: boolean }) {
    const { t } = useI18n();
    const navigate = useNavigate();
    const { notify } = useToast();
    const pause = usePauseCampaign();
    const schedule = useScheduleCampaign();
    const remove = useDeleteCampaign();
    const [deleting, setDeleting] = useState<Campaign | null>(null);
    const a = data.automations;

    const rows: Row[] = [
        ...campaigns.map(
            (c): Row => ({
                key: `c${c.id}`,
                name: c.name,
                audience: c.audience,
                channel: c.channel,
                status: c.status,
                sent: c.status === 'draft' || c.status === 'scheduled' ? null : c.stats.sent,
                clicked: null,
                orders: c.stats.sent === 0 ? null : c.stats.orders,
                revenue: c.stats.sent === 0 ? null : c.stats.revenue,
                cost: c.stats.sent === 0 ? null : c.stats.cost,
                campaign: c,
            }),
        ),
        {
            key: 'cart',
            name: t('rt.camp.cart'),
            audience: 'abandoned_cart',
            channel: 'sms',
            status: a.cart_recovery.enabled ? 'automation' : 'paused',
            sent: a.cart_recovery.sent,
            clicked: a.cart_recovery.links_opened,
            orders: a.cart_recovery.orders,
            revenue: a.cart_recovery.revenue,
            cost: a.cart_recovery.cost,
        },
        {
            key: 'birthday',
            name: t('rt.camp.birthday'),
            audience: 'birthday',
            channel: a.birthday.channel,
            status: a.birthday.enabled ? 'automation' : 'paused',
            sent: a.birthday.sent,
            clicked: null,
            orders: null,
            revenue: null,
            cost: a.birthday.cost,
        },
    ];

    const act = (fn: Job, done: MessageKey) =>
        void fn()
            .then(() => notify(t(done)))
            .catch(() => notify(t('mkt.error'), 'danger'));

    const menu = (c: Campaign): ActionMenuItem[] => {
        const items: ActionMenuItem[] = [];
        if (manage && (c.status === 'draft' || c.status === 'paused')) items.push({ key: 'edit', label: t('rt.camp.edit'), onSelect: () => void navigate(`/marketing/retargeting/${c.id}`) });
        if (send && (c.status === 'live' || c.status === 'scheduled')) items.push({ key: 'pause', label: t('rt.camp.pause'), onSelect: () => act(() => pause.mutateAsync(c.id), 'rt.camp.paused') });
        if (send && c.status === 'paused') items.push({ key: 'resume', label: t('rt.camp.resume'), onSelect: () => act(() => schedule.mutateAsync(c.id), 'rt.camp.resumed') });
        if (manage && c.status === 'draft') items.push({ key: 'delete', label: t('rt.camp.delete'), onSelect: () => setDeleting(c) });
        return items;
    };

    const numCell = 'w-14 shrink-0 text-end t-admin-num tabular';
    const dash = <span className="text-fg-tertiary">—</span>;

    return (
        <section className="flex min-w-0 flex-col rounded-md border border-line-default bg-surface pt-5 pb-2 shadow-e1" aria-labelledby="rt-campaigns">
            <div className="flex items-center gap-3 px-6 pb-4">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id="rt-campaigns" className="t-admin-card-title text-fg-primary">
                        {t('rt.camp.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('rt.camp.sub')}</p>
                </div>
                {manage && (
                    <Link to="/marketing/retargeting/new" className={buttonClass('outline', 'sm')}>
                        <PlusIcon size={16} aria-hidden />
                        {t('rt.action.new')}
                    </Link>
                )}
            </div>
            {campaigns.length === 0 ? (
                <NoCampaigns data={data} manage={manage} />
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-160 border-collapse">
                        <thead className="bg-subtle">
                            <tr className="t-admin-overline text-fg-tertiary">
                                <th className="px-6 py-2.5 text-start">{t('rt.camp.col.campaign')}</th>
                                <th className="w-28 py-2.5 text-start">{t('rt.camp.col.status')}</th>
                                <th className={`${numCell} py-2.5`}>{t('rt.camp.col.sent')}</th>
                                <th className={`${numCell} py-2.5`}>
                                    <abbr title={t('rt.camp.clickNotTracked')} className="no-underline">
                                        {t('rt.camp.col.clicked')}
                                    </abbr>
                                </th>
                                <th className={`${numCell} py-2.5`}>{t('rt.camp.col.orders')}</th>
                                <th className="w-20 py-2.5 text-end">{t('rt.camp.col.revenue')}</th>
                                <th className="w-16 py-2.5 pe-6 text-end">{t('rt.camp.col.cost')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => {
                                const Icon = channelIcon[r.channel] ?? ChatTextIcon;
                                const items = r.campaign ? menu(r.campaign) : [];
                                return (
                                    <tr key={r.key} className="border-b border-line-default last:border-b-0">
                                        <td className="px-6 py-3">
                                            <div className="flex items-center gap-2.5">
                                                <span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-xs-plus bg-subtle">
                                                    <Icon size={14} />
                                                </span>
                                                <div className="flex min-w-0 flex-col">
                                                    <span className="t-admin-body-strong text-fg-primary">{r.name}</span>
                                                    <span className="t-admin-caption text-fg-secondary">{audienceName(t, r.audience)}</span>
                                                </div>
                                                {items.length > 0 && r.campaign && (
                                                    <span className="ms-auto">
                                                        <ActionMenu label={t('rt.camp.actions', { name: r.name })} items={items} />
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="py-3">
                                            <CampaignStatusChip status={r.status} />
                                        </td>
                                        <td className={numCell}>{r.sent === null ? dash : count(r.sent)}</td>
                                        <td className={numCell}>{r.clicked === null ? dash : count(r.clicked)}</td>
                                        <td className={numCell}>{r.orders === null ? dash : count(r.orders)}</td>
                                        <td className="w-20 text-end t-admin-num tabular">{r.revenue === null ? dash : <TakaAmount amount={r.revenue} />}</td>
                                        <td className="w-16 pe-6 text-end t-admin-num tabular">{r.cost === null ? dash : <TakaAmount amount={r.cost} />}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
            <ConfirmDialog
                open={deleting !== null}
                title={t('rt.camp.deleteTitle', { name: deleting?.name ?? '' })}
                body={t('rt.camp.deleteBody')}
                confirmLabel={t('rt.camp.delete')}
                pending={remove.isPending}
                onClose={() => setDeleting(null)}
                onConfirm={() => {
                    if (deleting) act(() => remove.mutateAsync(deleting.id).then(() => setDeleting(null)), 'rt.camp.deleted');
                }}
            />
        </section>
    );
}

/** Figma B · 54 "No campaigns yet": three audiences that already have consent. */
function NoCampaigns({ data, manage }: { data: Overview; manage: boolean }) {
    const { t } = useI18n();
    const pick = (['lapsed', 'birthday', 'abandoned_cart'] as const).map((key) => data.audiences.find((a) => a.audience === key)).filter((a): a is AudienceCard => a !== undefined);
    return (
        <div className="flex flex-col items-center gap-3 border-t border-line-default px-8 pt-6 pb-6 text-center">
            <span aria-hidden className="grid size-14 place-items-center rounded-md bg-tile-lavender">
                <MegaphoneIcon size={28} />
            </span>
            <p className="t-admin-card-title text-fg-primary">{t('rt.empty.title')}</p>
            <p className="t-admin-body text-fg-secondary">{t('rt.empty.body')}</p>
            <div className="flex flex-wrap justify-center gap-2">
                {pick.map((a) => {
                    const Icon = audienceLook[a.audience].icon;
                    return (
                        <span key={a.audience} className="inline-flex items-center gap-1.5 rounded-full border border-line-default px-2.5 py-1.5 t-admin-caption-strong text-fg-primary">
                            <Icon size={14} aria-hidden />
                            {t('rt.empty.suggest', { name: audienceName(t, a.audience), count: count(a.reachable) })}
                        </span>
                    );
                })}
            </div>
            {manage && (
                <Link to="/marketing/retargeting/new" className={buttonClass('primary')}>
                    <PlusIcon size={16} aria-hidden />
                    {t('rt.action.new')}
                </Link>
            )}
        </div>
    );
}

function ChannelRow({ icon: Icon, tile, title, chip, body, last = false }: { icon: ComponentType<IconProps>; tile: string; title: string; chip: ReactNode; body: string; last?: boolean }) {
    return (
        <div className={`flex items-start gap-3 py-3 ${last ? '' : 'border-b border-line-default'}`}>
            <span aria-hidden className={`grid size-8 shrink-0 place-items-center rounded-xs-plus ${tile}`}>
                <Icon size={16} />
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <div className="flex items-center gap-2">
                    <span className="t-admin-body-strong text-fg-primary">{title}</span>
                    <span className="flex-1" />
                    {chip}
                </div>
                <p className="t-admin-caption text-fg-secondary">{body}</p>
            </div>
        </div>
    );
}

function Channels({ data }: { data: Overview }) {
    const { t } = useI18n();
    const c = data.channels;
    return (
        <section className={`${rtCard} gap-1`} aria-labelledby="rt-channels">
            <div className="flex flex-col gap-0.5">
                <h2 id="rt-channels" className="t-admin-card-title text-fg-primary">
                    {t('rt.ch.title')}
                </h2>
                <p className="t-admin-caption text-fg-secondary">{t('rt.ch.sub')}</p>
            </div>
            <ChannelRow
                icon={WhatsappLogoIcon}
                tile="bg-tile-mint"
                title={t('rt.ch.whatsapp')}
                chip={c.whatsapp.enabled ? <StatusChip label={t('rt.ch.connected')} tone="success" /> : <StatusChip label={t('rt.ch.notConnected')} showIcon={false} />}
                body={t('rt.ch.whatsappBody', { approved: c.whatsapp.approved, pending: c.whatsapp.pending })}
            />
            <ChannelRow icon={ChatTextIcon} tile="bg-tile-sky" title={t('rt.ch.sms')} chip={<StatusChip label={t('rt.ch.connected')} tone="success" />} body={t('rt.ch.smsBody')} />
            <ChannelRow
                icon={EnvelopeSimpleIcon}
                tile="bg-tile-lavender"
                title={t('rt.ch.email')}
                chip={<StatusChip label={t('rt.ch.lowReach')} showIcon={false} />}
                body={t('rt.ch.emailBody', { percent: c.email.customers_with_email_percent })}
            />
            <ChannelRow
                icon={FacebookLogoIcon}
                tile="bg-subtle"
                title={t('rt.ch.meta')}
                chip={<StatusChip label={t('rt.ch.notConnected')} showIcon={false} />}
                body={t('rt.ch.metaBody')}
                last
            />
            {!c.whatsapp.enabled && (
                <Link to="/integrations/whatsapp" className={`${buttonClass('outline', 'sm')} self-start`}>
                    <ArrowRightIcon size={16} aria-hidden />
                    {t('rt.wa.open')}
                </Link>
            )}
        </section>
    );
}

function Guardrails({ data }: { data: Overview }) {
    const { t } = useI18n();
    const g = data.guardrails;
    const rule = (Icon: typeof MoonIcon, text: string) => (
        <div className="flex items-start gap-2.5">
            <Icon size={16} aria-hidden className="mt-0.5 shrink-0 text-fg-primary" />
            <p className="t-admin-body text-fg-primary">{text}</p>
        </div>
    );
    return (
        <section className={`${rtCard} gap-2.5`} aria-labelledby="rt-guardrails">
            <div className="flex items-start gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id="rt-guardrails" className="t-admin-card-title text-fg-primary">
                        {t('rt.guard.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('rt.guard.sub')}</p>
                </div>
                <Link to="/automations" className={buttonClass('ghost', 'sm')}>
                    <PencilSimpleIcon size={16} aria-hidden />
                    {t('rt.guard.edit')}
                </Link>
            </div>
            {rule(MoonIcon, t('rt.guard.quiet', { from: g.quiet_from, to: g.quiet_to }))}
            {rule(ClockIcon, t('rt.guard.cap', { days: g.frequency_cap_days }))}
            {rule(ProhibitIcon, t('rt.guard.stop'))}
            {rule(CheckCircleIcon, t('rt.guard.optout'))}
        </section>
    );
}
