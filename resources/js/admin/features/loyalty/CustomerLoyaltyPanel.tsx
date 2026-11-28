import { useState } from 'react';
import { ArrowRightIcon, CoinsIcon, CrownIcon, HourglassIcon, InfoIcon, LockSimpleIcon, PlusIcon, WalletIcon } from '@phosphor-icons/react';
import { Button } from '@/components/ui/Button';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Tag } from '@/components/ui/Tag';
import { can, useMe } from '@/features/auth/api';
import { useI18n } from '@/i18n/I18nProvider';
import { formatCount } from '@/lib/money';
import { useCustomerLedger, useCustomerLoyalty, useLoyaltySettings, type CustomerLoyalty } from './api';
import { AdjustBalancePanel } from './AdjustBalancePanel';
import { LedgerTable } from './LedgerTable';
import { Card, CardHeader, GhostLink, IconTile, Taka, Track, tierName, tierTone } from './parts';

/**
 * A customer's loyalty (Figma B · 51 694:58483, below the customer header): four balances, the
 * append-only ledger, the Adjust balance panel (open by default for loyalty.adjust) and the
 * tier card. Store credit and expiry are not built (earn only, owner decision 2026-11-28).
 * Exported for the customer details page's "Loyalty & credit" tab.
 */
export function CustomerLoyaltyPanel({ customerId, customerName, adjustOpen, onAdjustOpenChange }: { customerId: number; customerName: string; adjustOpen?: boolean; onAdjustOpenChange?: (open: boolean) => void }) {
    const { t } = useI18n();
    const { data: me } = useMe();
    const canAdjust = can(me, 'loyalty.adjust');
    const loyalty = useCustomerLoyalty(customerId);
    const [ownOpen, setOwnOpen] = useState(true);
    const open = canAdjust && (adjustOpen ?? ownOpen);
    const setOpen = onAdjustOpenChange ?? setOwnOpen;

    if (loyalty.isError) return <QueryError error={loyalty.error} onRetry={() => void loyalty.refetch()} />;
    if (!loyalty.data) {
        return (
            <p aria-busy="true" className="sr-only">
                {t('loyalty.loading')}
            </p>
        );
    }
    const data = loyalty.data;

    return (
        <div className="flex flex-col gap-6">
            <Balances loyalty={data} />
            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_25rem]">
                {data.member ? <CustomerLedger customerId={customerId} /> : <NoActivity name={customerName} canAdjust={canAdjust} onAdjust={() => setOpen(true)} />}
                <div className="flex flex-col gap-6">
                    {open && <AdjustBalancePanel customerId={customerId} customerName={customerName} loyalty={data} onClose={() => setOpen(false)} />}
                    <TierCard loyalty={data} />
                </div>
            </div>
        </div>
    );
}

/** The four balance KPIs (698:59379). */
function Balances({ loyalty }: { loyalty: CustomerLoyalty }) {
    const { t, locale } = useI18n();
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
                label={t('loyalty.kpi.balance')}
                icon={CoinsIcon}
                tone="brand"
                value={<span className="t-admin-num-lg">{formatCount(loyalty.points_balance)}</span>}
                hint={t('loyalty.kpi.balanceHint', { earned: formatCount(loyalty.points_earned), reversed: formatCount(loyalty.points_reversed) })}
            />
            <KpiCard label={t('loyalty.kpi.customerCredit')} icon={WalletIcon} tone="info" value={<span className="t-admin-num-lg text-fg-tertiary">—</span>} hint={t('loyalty.kpi.storeCreditHint')} />
            <KpiCard
                label={t('loyalty.kpi.tier')}
                icon={CrownIcon}
                value={<span className="t-admin-num-lg">{tierName(loyalty.tier, locale)}</span>}
                hint={
                    <>
                        <Taka amount={loyalty.spend_12m} /> {t('loyalty.kpi.tierHint')}
                    </>
                }
            />
            <KpiCard label={t('loyalty.kpi.expiring')} icon={HourglassIcon} tone="warning" value={<span className="t-admin-num-lg text-fg-tertiary">—</span>} hint={t('loyalty.kpi.expiringHint')} />
        </div>
    );
}

/** "Points & credit ledger" (698:59427). */
function CustomerLedger({ customerId }: { customerId: number }) {
    const { t } = useI18n();
    const ledger = useCustomerLedger(customerId);
    const rows = ledger.data?.pages.flatMap((page) => page.data) ?? [];
    const total = ledger.data?.pages[0]?.meta.total ?? rows.length;

    return (
        <section aria-label={t('loyalty.ledger.customerTitle')} className="min-w-0 overflow-hidden rounded-md border border-line-default bg-surface pt-5 shadow-e1">
            <div className="px-6 pb-4 max-sm:px-4">
                <CardHeader title={t('loyalty.ledger.customerTitle')} caption={t('loyalty.ledger.customerCaption')}>
                    <SegmentedControl
                        label={t('loyalty.ledger.filter')}
                        value="all"
                        onChange={() => undefined}
                        options={[
                            { value: 'all', label: t('loyalty.ledger.all') },
                            { value: 'points', label: t('loyalty.ledger.points') },
                        ]}
                    />
                </CardHeader>
            </div>
            {ledger.isError ? (
                <div className="px-6 pb-6">
                    <QueryError error={ledger.error} onRetry={() => void ledger.refetch()} />
                </div>
            ) : (
                <LedgerTable entries={rows} />
            )}
            <div className="flex items-center gap-2.5 px-6 pt-3 pb-2 max-sm:px-4">
                <LockSimpleIcon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
                <p className="min-w-0 flex-1 t-admin-caption text-fg-secondary">{t('loyalty.ledger.appendOnly')}</p>
                <span className="t-admin-caption text-fg-tertiary">{t('loyalty.ledger.count', { shown: formatCount(rows.length), total: formatCount(total) })}</span>
                {ledger.hasNextPage && (
                    <Button variant="outline" size="sm" disabled={ledger.isFetchingNextPage} onClick={() => void ledger.fetchNextPage()}>
                        {t('loyalty.ledger.more')}
                    </Button>
                )}
            </div>
        </section>
    );
}

/** B · 54 "B · 51 Customer · No loyalty activity" (702:59782). */
function NoActivity({ name, canAdjust, onAdjust }: { name: string; canAdjust: boolean; onAdjust: () => void }) {
    const { t } = useI18n();
    return (
        <div className="flex flex-col items-center gap-3 rounded-md border border-line-default bg-surface px-2 pt-6 pb-8 text-center shadow-e1">
            <IconTile icon={CoinsIcon} tone="sky" size="lg" />
            <p className="t-admin-card-title text-fg-primary">{t('loyalty.none.title')}</p>
            <p className="max-w-sm t-admin-body text-fg-secondary">{t('loyalty.none.body', { name })}</p>
            {canAdjust && (
                <Button variant="outline" onClick={onAdjust}>
                    <PlusIcon size={16} aria-hidden />
                    {t('loyalty.action.adjustBalance')}
                </Button>
            )}
        </div>
    );
}

/** "Tier" progress card (698:59693). */
function TierCard({ loyalty }: { loyalty: CustomerLoyalty }) {
    const { t, locale } = useI18n();
    const settings = useLoyaltySettings();
    const tiers = settings.data?.tiers ?? [loyalty.tier];
    const next = loyalty.next_tier;

    return (
        <Card label={t('loyalty.tierCard.title')} className="gap-3">
            <CardHeader title={t('loyalty.tierCard.title')} caption={t('loyalty.tierCard.caption')}>
                <Tag label={tierName(loyalty.tier, locale)} tone={tierTone(tiers, loyalty.tier.code)} />
            </CardHeader>
            <div className="flex flex-wrap items-baseline gap-2">
                <span className="t-admin-num-md text-fg-primary">
                    <Taka amount={loyalty.spend_12m} signClass="t-admin-currency-section" />
                </span>
                <span className="t-admin-body text-fg-secondary">
                    · {tierName(loyalty.tier, locale)} {t('loyalty.tiers.from')} <Taka amount={loyalty.tier.threshold} signClass="t-admin-currency-num" />
                </span>
            </div>
            <Track percent={loyalty.progress_percent} fill="bg-feedback-success" label={t('loyalty.tierCard.progress', { percent: loyalty.progress_percent })} />
            <p className="t-admin-caption text-fg-secondary">
                {next && loyalty.to_next_tier !== null ? (
                    <>
                        <Taka amount={loyalty.to_next_tier} /> {t('loyalty.tierCard.toNext', { tier: tierName(next, locale) })}
                    </>
                ) : (
                    t('loyalty.tierCard.top')
                )}{' '}
                {t('loyalty.tierCard.recheck')}
            </p>
        </Card>
    );
}

/**
 * "Loyalty & store credit" summary (Figma B · 55 rail 704:60589) for the customer details page:
 * tier, points balance, store credit (not built), and Open → the B · 51 screen.
 */
export function CustomerLoyaltyCard({ customerId }: { customerId: number }) {
    const { t, locale } = useI18n();
    const loyalty = useCustomerLoyalty(customerId);
    const settings = useLoyaltySettings();
    const data = loyalty.data;
    const tiers = settings.data?.tiers ?? (data ? [data.tier] : []);

    return (
        <Card label={t('loyalty.card.title')} className="gap-3">
            <CardHeader title={t('loyalty.card.title')} as="h3">
                {data && <Tag label={tierName(data.tier, locale)} tone={tierTone(tiers, data.tier.code)} />}
            </CardHeader>
            {loyalty.isError ? (
                <QueryError error={loyalty.error} onRetry={() => void loyalty.refetch()} />
            ) : !data ? (
                <p aria-busy="true" className="sr-only">
                    {t('loyalty.loading')}
                </p>
            ) : (
                <>
                    <div className="flex gap-3">
                        <div className="flex min-w-0 flex-1 items-center gap-2.5 rounded-sm-plus bg-subtle px-3 py-2.5">
                            <IconTile icon={CoinsIcon} tone="butter" />
                            <span className="flex flex-col">
                                <span className="t-admin-num-md text-fg-primary">{formatCount(data.points_balance)}</span>
                                <span className="t-admin-caption text-fg-secondary">{t('loyalty.card.points')}</span>
                            </span>
                        </div>
                        <div className="flex min-w-0 flex-1 items-center gap-2.5 rounded-sm-plus bg-subtle px-3 py-2.5">
                            <IconTile icon={WalletIcon} tone="sky" />
                            <span className="flex flex-col">
                                <span className="t-admin-num-md text-fg-tertiary">—</span>
                                <span className="t-admin-caption text-fg-secondary">{t('loyalty.card.credit')}</span>
                            </span>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <p className="min-w-0 flex-1 t-admin-caption text-fg-secondary">{data.enabled ? t('loyalty.card.earnOnDelivery') : t('loyalty.card.programOff')}</p>
                        <GhostLink to={`/customers/${customerId}/loyalty`} icon={ArrowRightIcon}>
                            {t('loyalty.card.open')}
                        </GhostLink>
                    </div>
                    <p className="flex items-center gap-2 rounded-xs-plus bg-subtle px-2.5 py-2 t-admin-caption text-fg-tertiary">
                        <InfoIcon size={14} aria-hidden className="shrink-0" />
                        {t('loyalty.card.earnOnly')}
                    </p>
                </>
            )}
        </Card>
    );
}
