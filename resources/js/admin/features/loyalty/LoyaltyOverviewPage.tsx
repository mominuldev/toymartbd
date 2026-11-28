import { Link } from 'react-router';
import {
    ArrowRightIcon,
    ArrowsClockwiseIcon,
    CalendarBlankIcon,
    CaretRightIcon,
    CheckCircleIcon,
    CoinsIcon,
    CrownIcon,
    GearSixIcon,
    HourglassIcon,
    PencilSimpleIcon,
    PlusIcon,
    TicketIcon,
    UsersIcon,
    WalletIcon,
} from '@phosphor-icons/react';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Avatar } from '@/components/shell/Avatar';
import { buttonClass } from '@/components/ui/Button';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { StatusChip } from '@/components/ui/StatusChip';
import { can, useMe } from '@/features/auth/api';
import { useI18n } from '@/i18n/I18nProvider';
import { formatCount } from '@/lib/money';
import { useLoyaltyOverview, useLoyaltySettings, type LoyaltyMember, type LoyaltyOverview, type LoyaltySettings, type LoyaltyTier } from './api';
import {
    Card,
    CardHeader,
    ComingLater,
    EntryTile,
    GhostLink,
    IconTile,
    LOYALTY_PATH,
    LoyaltyTabs,
    Notice,
    Taka,
    TierTag,
    Track,
    clockTime,
    dayMonth,
    entryTitle,
    signedPoints,
    tierBarClass,
    tierName,
    tierPerk,
    tierTone,
    trimDecimal,
    useLoyaltyCrumbs,
} from './parts';

/**
 * Loyalty · Overview (Figma B · 49 694:57737). Every figure is the server's (rule 1). Earn only
 * (owner decision 2026-11-28): redeeming, expiry and store credit show as "coming later",
 * never as invented numbers. With the program off and nobody earned yet, the B · 54
 * "Set up a loyalty program" state replaces the content.
 */
export function LoyaltyOverviewPage() {
    const { t } = useI18n();
    const crumbs = useLoyaltyCrumbs();
    const overview = useLoyaltyOverview();
    const settings = useLoyaltySettings();
    const { data: me } = useMe();
    const canSettings = can(me, 'settings.update');

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                title={t('loyalty.title')}
                breadcrumb={crumbs}
                subtitle={t('loyalty.subtitle')}
                actions={
                    <>
                        <Link to={`${LOYALTY_PATH}/settings`} className={buttonClass('outline')}>
                            <GearSixIcon size={16} aria-hidden />
                            {t('loyalty.action.settings')}
                        </Link>
                        <Link to={`${LOYALTY_PATH}/members`} className={buttonClass('primary')}>
                            <PlusIcon size={16} aria-hidden />
                            {t('loyalty.action.adjust')}
                        </Link>
                    </>
                }
            />
            {overview.data && <ProgramNotice overview={overview.data} />}
            <LoyaltyTabs
                members={overview.data?.members}
                trailing={
                    <span className="inline-flex h-8 items-center gap-1.5 px-3 t-admin-caption-strong text-fg-primary">
                        <CalendarBlankIcon size={16} aria-hidden />
                        {t('loyalty.range')}
                    </span>
                }
            />
            {overview.isError ? (
                <QueryError error={overview.error} onRetry={() => void overview.refetch()} />
            ) : !overview.data || !settings.data ? (
                <p aria-busy="true" className="sr-only">
                    {t('loyalty.loading')}
                </p>
            ) : !overview.data.enabled && overview.data.members === 0 ? (
                <ProgramOff canSettings={canSettings} />
            ) : (
                <Overview overview={overview.data} settings={settings.data} />
            )}
        </div>
    );
}

function ProgramNotice({ overview }: { overview: LoyaltyOverview }) {
    const { t } = useI18n();
    if (!overview.saved) return <Notice chip={t('loyalty.chip.sample')}>{t('loyalty.notice.sample')}</Notice>;
    if (!overview.enabled) return <Notice chip={t('loyalty.chip.off')}>{t('loyalty.notice.off')}</Notice>;
    return <Notice chip={t('loyalty.chip.earnOnly')}>{t('loyalty.notice.earnOnly')}</Notice>;
}

/** B · 54 "B · 49 Loyalty · Program off" (702:59746). */
export function ProgramOff({ canSettings }: { canSettings: boolean }) {
    const { t } = useI18n();
    return (
        <div className="flex flex-col items-center gap-3 rounded-md border border-line-default bg-surface px-2 pt-6 pb-8 text-center shadow-e1">
            <IconTile icon={CrownIcon} tone="butter" size="lg" />
            <p className="t-admin-card-title text-fg-primary">{t('loyalty.off.title')}</p>
            <p className="max-w-sm t-admin-body text-fg-secondary">{t('loyalty.off.body')}</p>
            <div className="flex flex-wrap justify-center gap-3">
                <Link to={`${LOYALTY_PATH}/settings`} className={buttonClass('ghost')}>
                    {t('loyalty.off.how')}
                </Link>
                {canSettings && (
                    <Link to={`${LOYALTY_PATH}/settings`} className={buttonClass('primary')}>
                        <PlusIcon size={16} aria-hidden />
                        {t('loyalty.off.setUp')}
                    </Link>
                )}
            </div>
        </div>
    );
}

function Overview({ overview, settings }: { overview: LoyaltyOverview; settings: LoyaltySettings }) {
    const { t } = useI18n();
    const none = '—';
    const repeat = overview.repeat_rate;

    return (
        <>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <KpiCard
                    label={t('loyalty.kpi.members')}
                    icon={UsersIcon}
                    tone="brand"
                    value={<span className="t-admin-num-lg">{formatCount(overview.members)}</span>}
                    hint={t('loyalty.kpi.membersHint', { percent: overview.members_share_percent })}
                />
                <KpiCard
                    label={t('loyalty.kpi.outstanding')}
                    icon={CoinsIcon}
                    value={<span className="t-admin-num-lg">{formatCount(overview.points_outstanding)}</span>}
                    hint={t('loyalty.kpi.outstandingHint')}
                />
                <KpiCard label={t('loyalty.kpi.redeemed')} icon={TicketIcon} value={<span className="t-admin-num-lg text-fg-tertiary">{none}</span>} hint={t('loyalty.kpi.redeemedHint')} />
                <KpiCard label={t('loyalty.kpi.storeCredit')} icon={WalletIcon} tone="info" value={<span className="t-admin-num-lg text-fg-tertiary">{none}</span>} hint={t('loyalty.kpi.storeCreditHint')} />
                <KpiCard
                    label={t('loyalty.kpi.repeat')}
                    icon={ArrowsClockwiseIcon}
                    value={<span className="t-admin-num-lg">{repeat.overall_percent === null ? none : `${repeat.overall_percent}%`}</span>}
                    hint={t('loyalty.kpi.repeatHint', { members: repeat.members_percent === null ? none : `${repeat.members_percent}%`, others: repeat.others_percent === null ? none : `${repeat.others_percent}%` })}
                />
            </div>

            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_25rem]">
                <HowItWorks overview={overview} settings={settings} />
                <PointsFlow overview={overview} />
            </div>

            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_25rem]">
                <TopMembers overview={overview} />
                <RecentActivity overview={overview} />
            </div>
        </>
    );
}

/** "How the program works" (696:59142): earn → credit → redeem → expire, then the tiers. */
function HowItWorks({ overview, settings }: { overview: LoyaltyOverview; settings: LoyaltySettings }) {
    const { t, locale } = useI18n();
    const steps = [
        { key: 'earn', icon: CoinsIcon, tone: 'butter' as const, title: t('loyalty.how.earnTitle', { n: settings.points_per_100 }), body: t('loyalty.how.earnBody'), later: false },
        { key: 'credit', icon: CheckCircleIcon, tone: 'mint' as const, title: t('loyalty.how.creditTitle'), body: t('loyalty.how.creditBody'), later: false },
        { key: 'redeem', icon: TicketIcon, tone: 'sky' as const, title: t('loyalty.comingLater'), body: t('loyalty.how.redeemBody'), later: true },
        { key: 'expire', icon: HourglassIcon, tone: 'peach' as const, title: t('loyalty.comingLater'), body: t('loyalty.how.expireBody'), later: true },
    ];

    return (
        <Card label={t('loyalty.how.title')}>
            <CardHeader title={t('loyalty.how.title')} caption={t('loyalty.how.caption')}>
                {!settings.saved && <StatusChip label={t('loyalty.chip.sample')} showIcon={false} />}
                <GhostLink to={`${LOYALTY_PATH}/settings`} icon={PencilSimpleIcon}>
                    {t('loyalty.how.edit')}
                </GhostLink>
            </CardHeader>
            <ol className="flex flex-col gap-2 sm:flex-row sm:items-center">
                {steps.map((step, index) => (
                    <li key={step.key} className="flex flex-1 items-center gap-2 self-stretch">
                        <div className="flex h-full min-w-0 flex-1 flex-col gap-2 rounded-sm-plus bg-subtle p-3.5">
                            <span className="flex items-center gap-2">
                                <IconTile icon={step.icon} tone={step.tone} size="sm" />
                                <span className="t-admin-overline text-fg-tertiary">{t(`loyalty.how.${step.key}` as 'loyalty.how.earn')}</span>
                            </span>
                            <span className={`t-admin-body-strong ${step.later ? 'text-fg-tertiary' : 'text-fg-primary'}`}>{step.title}</span>
                            <span className="t-admin-caption text-fg-secondary">{step.body}</span>
                        </div>
                        {index < steps.length - 1 && <CaretRightIcon size={14} aria-hidden className="shrink-0 text-fg-tertiary max-sm:hidden" />}
                    </li>
                ))}
            </ol>
            <div className="flex flex-col gap-3 border-t border-line-default pt-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h3 className="t-admin-body-strong text-fg-primary">{t('loyalty.tiers.title')}</h3>
                    <span className="t-admin-caption text-fg-secondary">{t('loyalty.tiers.basis')}</span>
                    <span className="ms-auto t-admin-caption-strong text-fg-secondary">{t('loyalty.tiers.members', { n: formatCount(overview.members) })}</span>
                </div>
                <div className="flex h-2.5 gap-0.5" role="img" aria-label={t('loyalty.tiers.distribution')}>
                    {overview.tiers.map((tier) => (
                        <span
                            key={tier.code}
                            className={`h-full rounded-full ${tierBarClass(tierTone(overview.tiers, tier.code))}`}
                            style={{ flexGrow: overview.members === 0 ? 1 : Math.max(tier.share_percent, 1), flexBasis: 0 }}
                        />
                    ))}
                </div>
                <ul className="grid grid-cols-1 gap-3 md:grid-cols-3">
                    {overview.tiers.map((tier) => (
                        <li key={tier.code} className="flex items-start gap-2.5 rounded-sm-plus border border-line-default p-3">
                            <IconTile icon={CrownIcon} tone={tierTone(overview.tiers, tier.code)} />
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span className="flex flex-wrap items-baseline gap-1.5">
                                    <span lang={locale} className="t-admin-body-strong text-fg-primary">
                                        {tierName(tier, locale)}
                                    </span>
                                    <span className="t-admin-caption text-fg-secondary">
                                        {t('loyalty.tiers.from')} <Taka amount={tier.threshold} />
                                    </span>
                                </span>
                                <span className="t-admin-caption text-fg-secondary">
                                    {[t('loyalty.tiers.multiplier', { x: trimDecimal(tier.multiplier) }), tierPerk(tier, locale)].filter(Boolean).join(' · ')}
                                </span>
                                <span className="t-admin-caption-strong text-fg-primary">{t('loyalty.tiers.count', { n: formatCount(tier.members), percent: tier.share_percent })}</span>
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </Card>
    );
}

/** "Points flow · last 30 days" (696:59252). Redeemed and expired do not exist yet (earn only). */
function PointsFlow({ overview }: { overview: LoyaltyOverview }) {
    const { t } = useI18n();
    const flow = overview.flow;
    const rows = [
        { key: 'issued', value: flow.issued, fill: 'bg-brand' },
        { key: 'reversed', value: flow.reversed, fill: 'bg-feedback-warning' },
        { key: 'adjusted', value: flow.adjusted, fill: 'bg-line-strong' },
    ] as const;
    const max = Math.max(1, ...rows.map((row) => Math.abs(row.value)));

    return (
        <Card label={t('loyalty.flow.title')}>
            <CardHeader title={t('loyalty.flow.title')} caption={t('loyalty.flow.caption')} />
            {rows.map((row) => (
                <div key={row.key} className="flex flex-col gap-1.5">
                    <div className="flex items-start justify-between gap-3">
                        <span className="t-admin-body text-fg-secondary">{t(`loyalty.flow.${row.key}`)}</span>
                        <span className="t-admin-num text-fg-primary">{t('loyalty.points.short', { n: signedPoints(row.value) })}</span>
                    </div>
                    <Track percent={(Math.abs(row.value) * 100) / max} fill={row.fill} />
                </div>
            ))}
            {(['redeemed', 'expired'] as const).map((key) => (
                <div key={key} className="flex items-center justify-between gap-3">
                    <span className="t-admin-body text-fg-tertiary">{t(`loyalty.flow.${key}`)}</span>
                    <ComingLater />
                </div>
            ))}
            <div className="flex items-start justify-between gap-3 border-t border-line-default pt-3 t-admin-body-strong text-fg-primary">
                <span>{t('loyalty.flow.net')}</span>
                <span className="t-admin-num">{t('loyalty.points.short', { n: signedPoints(flow.net) })}</span>
            </div>
            <p className="t-admin-caption text-fg-tertiary">{t('loyalty.flow.footnote')}</p>
        </Card>
    );
}

/** "Top members" (696:59286): by delivered spend in the last 12 months. */
function TopMembers({ overview }: { overview: LoyaltyOverview }) {
    const { t, locale } = useI18n();

    return (
        <section aria-label={t('loyalty.top.title')} className="min-w-0 overflow-hidden rounded-md border border-line-default bg-surface pt-5 shadow-e1">
            <div className="px-6 pb-2 max-sm:px-4">
                <CardHeader title={t('loyalty.top.title')} caption={t('loyalty.top.caption')}>
                    <GhostLink to={`${LOYALTY_PATH}/members`} icon={ArrowRightIcon}>
                        {t('loyalty.top.all')}
                    </GhostLink>
                </CardHeader>
            </div>
            {overview.top_members.length === 0 ? (
                <p className="px-6 pb-6 t-admin-body text-fg-secondary">{t('loyalty.members.empty')}</p>
            ) : (
                <div className="overflow-x-auto">
                    <MembersTable members={overview.top_members} tiers={overview.tiers} locale={locale} />
                </div>
            )}
        </section>
    );
}

/** The members table (Top members and the Members tab share it). */
export function MembersTable({ members, tiers, locale }: { members: LoyaltyMember[]; tiers: LoyaltyTier[]; locale: string }) {
    const { t } = useI18n();
    const th = 'px-3 py-2.5 t-admin-overline text-fg-secondary';
    return (
        <table className="w-full min-w-160 border-collapse">
            <thead className="bg-subtle">
                <tr>
                    <th scope="col" className={`${th} ps-6 text-start`}>
                        {t('loyalty.col.customer')}
                    </th>
                    <th scope="col" className={`${th} text-start`}>
                        {t('loyalty.col.tier')}
                    </th>
                    <th scope="col" className={`${th} text-end`}>
                        {t('loyalty.col.points')}
                    </th>
                    <th scope="col" className={`${th} text-end`}>
                        {t('loyalty.col.credit')}
                    </th>
                    <th scope="col" className={`${th} text-end`}>
                        {t('loyalty.col.spend')}
                    </th>
                    <th scope="col" className={`${th} pe-6 text-end`}>
                        {t('loyalty.col.lastOrder')}
                    </th>
                </tr>
            </thead>
            <tbody>
                {members.map((member) => {
                    const bn = /[ঀ-৿]/.test(member.name);
                    return (
                        <tr key={member.customer_id} className="border-b border-line-default last:border-b-0">
                            <td className="py-3 ps-6 pe-3">
                                <Link to={`/customers/${member.customer_id}/loyalty`} className="flex items-center gap-2.5 hover:underline">
                                    <Avatar name={member.name} />
                                    <span className="flex min-w-0 flex-col">
                                        <span lang={bn ? 'bn' : undefined} className={`t-admin-body-strong text-fg-primary ${bn ? 'lang-bn' : ''}`}>
                                            {member.name}
                                        </span>
                                        <span className="t-admin-caption text-fg-secondary">{member.phone_masked}</span>
                                    </span>
                                </Link>
                            </td>
                            <td className="px-3 py-3">
                                <TierTag tiers={tiers} tier={tiers.find((tier) => tier.code === member.tier)} locale={locale} />
                            </td>
                            <td className="px-3 py-3 text-end t-admin-num text-fg-primary">{formatCount(member.points_balance)}</td>
                            <td className="px-3 py-3 text-end t-admin-num text-fg-tertiary">—</td>
                            <td className="px-3 py-3 text-end t-admin-num text-fg-primary">
                                <Taka amount={member.spend_12m} signClass="t-admin-currency-num" />
                            </td>
                            <td className="py-3 ps-3 pe-6 text-end t-admin-body text-fg-secondary">{member.last_order_at ? dayMonth(member.last_order_at, locale) : '—'}</td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

/** "Recent activity" (696:59451): the newest ledger rows. */
function RecentActivity({ overview }: { overview: LoyaltyOverview }) {
    const { t, locale } = useI18n();

    return (
        <Card label={t('loyalty.recent.title')} className="gap-1">
            <CardHeader title={t('loyalty.recent.title')} caption={t('loyalty.recent.caption')}>
                <GhostLink to={`${LOYALTY_PATH}/ledger`} icon={ArrowRightIcon}>
                    {t('loyalty.recent.ledger')}
                </GhostLink>
            </CardHeader>
            {overview.recent.length === 0 ? (
                <p className="pt-3 t-admin-body text-fg-secondary">{t('loyalty.ledger.empty')}</p>
            ) : (
                <ul>
                    {overview.recent.map((entry) => (
                        <li key={entry.id} className="flex items-start gap-3 border-b border-line-default py-3 last:border-b-0">
                            <EntryTile type={entry.type} />
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span className="t-admin-body-strong text-fg-primary">
                                    {t(`loyalty.entry.${entry.type}`)} · {entry.customer.name}
                                </span>
                                <span className="t-admin-caption text-fg-secondary">
                                    {entryTitle(entry, t)}
                                    {entry.type === 'adjusted' && entry.created_by?.name ? ` · ${t('loyalty.detail.by', { name: entry.created_by.name })}` : ''}
                                </span>
                            </div>
                            <div className="flex shrink-0 flex-col items-end gap-0.5">
                                <span className={`t-admin-num ${entry.points >= 0 ? 'text-feedback-success' : 'text-fg-primary'}`}>{signedPoints(entry.points)}</span>
                                {entry.created_at && <span className="t-admin-caption text-fg-tertiary">{clockTime(entry.created_at, locale)}</span>}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
