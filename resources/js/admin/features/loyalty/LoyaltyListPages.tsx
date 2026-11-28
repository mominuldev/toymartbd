import { useState } from 'react';
import { Link } from 'react-router';
import { GearSixIcon, WalletIcon } from '@phosphor-icons/react';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button, buttonClass } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { QueryError } from '@/components/ui/QueryError';
import { SearchField } from '@/components/ui/SearchField';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Select } from '@/components/ui/Select';
import { useI18n } from '@/i18n/I18nProvider';
import { useLoyaltyLedger, useLoyaltyMembers, useLoyaltyOverview, useLoyaltySettings, type EntryType } from './api';
import { LedgerTable } from './LedgerTable';
import { MembersTable } from './LoyaltyOverviewPage';
import { IconTile, LOYALTY_PATH, LoyaltyTabs, tierName, useLoyaltyCrumbs } from './parts';

/** Header + tabs every loyalty tab shares (B · 49 shell). */
function LoyaltyShell({ children }: { children: React.ReactNode }) {
    const { t } = useI18n();
    const crumbs = useLoyaltyCrumbs();
    const overview = useLoyaltyOverview();
    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                title={t('loyalty.title')}
                breadcrumb={crumbs}
                subtitle={t('loyalty.subtitle')}
                actions={
                    <Link to={`${LOYALTY_PATH}/settings`} className={buttonClass('outline')}>
                        <GearSixIcon size={16} aria-hidden />
                        {t('loyalty.action.settings')}
                    </Link>
                }
            />
            <LoyaltyTabs members={overview.data?.members} />
            {children}
        </div>
    );
}

const sorts = ['-spend', '-points', '-last_order'] as const;
type Sort = (typeof sorts)[number];

/** Members tab: every member, filtered by tier, searched by name or phone digits (no Figma frame; B · 49 table). */
export function LoyaltyMembersPage() {
    const { t, locale } = useI18n();
    const settings = useLoyaltySettings();
    const [search, setSearch] = useState('');
    const [tier, setTier] = useState('');
    const [sort, setSort] = useState<Sort>('-spend');
    const [page, setPage] = useState(1);
    const members = useLoyaltyMembers({ search, tier, sort, page });
    const tiers = settings.data?.tiers ?? [];

    return (
        <LoyaltyShell>
            <p className="t-admin-body text-fg-secondary">{t('loyalty.members.adjustHint')}</p>
            <div className="flex flex-wrap items-center gap-3">
                <SearchField
                    label={t('loyalty.members.search')}
                    placeholder={t('loyalty.members.search')}
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    className="w-72 max-sm:w-full"
                />
                <Select
                    aria-label={t('loyalty.col.tier')}
                    value={tier}
                    onChange={(event) => {
                        setTier(event.target.value);
                        setPage(1);
                    }}
                    size="sm"
                    className="w-44"
                >
                    <option value="">{t('loyalty.members.allTiers')}</option>
                    {tiers.map((row) => (
                        <option key={row.code} value={row.code}>
                            {tierName(row, locale)}
                        </option>
                    ))}
                </Select>
                <Select aria-label={t('loyalty.members.sort')} value={sort} onChange={(event) => setSort(event.target.value as Sort)} size="sm" className="w-56">
                    {sorts.map((value) => (
                        <option key={value} value={value}>
                            {t(`loyalty.members.sort.${value.slice(1)}` as 'loyalty.members.sort.spend')}
                        </option>
                    ))}
                </Select>
            </div>
            {members.isError ? (
                <QueryError error={members.error} onRetry={() => void members.refetch()} />
            ) : !members.data ? (
                <p aria-busy="true" className="sr-only">
                    {t('loyalty.loading')}
                </p>
            ) : members.data.data.length === 0 ? (
                <EmptyState title={t('loyalty.members.empty')} />
            ) : (
                <section aria-label={t('loyalty.tabs.members')} className="overflow-hidden rounded-md border border-line-default bg-surface shadow-e1">
                    <div className="overflow-x-auto">
                        <MembersTable members={members.data.data} tiers={tiers} locale={locale} />
                    </div>
                    <div className="flex items-center justify-between gap-3 border-t border-line-default px-6 py-3">
                        <span className="t-admin-caption text-fg-tertiary">{t('loyalty.members.page', { page: members.data.meta.current_page, pages: members.data.meta.last_page })}</span>
                        <div className="flex gap-2">
                            <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                                {t('loyalty.members.prev')}
                            </Button>
                            <Button variant="outline" size="sm" disabled={page >= members.data.meta.last_page} onClick={() => setPage((p) => p + 1)}>
                                {t('loyalty.members.next')}
                            </Button>
                        </div>
                    </div>
                </section>
            )}
        </LoyaltyShell>
    );
}

const types = ['', 'earned', 'bonus', 'reversed', 'adjusted'] as const;

/** Points ledger tab: every member's rows, newest first (no Figma frame; the B · 51 ledger table). */
export function LoyaltyLedgerPage() {
    const { t } = useI18n();
    const [type, setType] = useState<'' | EntryType>('');
    const ledger = useLoyaltyLedger(type);
    const rows = ledger.data?.pages.flatMap((page) => page.data) ?? [];

    return (
        <LoyaltyShell>
            <SegmentedControl
                label={t('loyalty.ledger.filter')}
                value={type}
                onChange={setType}
                options={types.map((value) => ({ value, label: value === '' ? t('loyalty.ledger.all') : t(`loyalty.entry.${value}`) }))}
                className="self-start"
            />
            {ledger.isError ? (
                <QueryError error={ledger.error} onRetry={() => void ledger.refetch()} />
            ) : !ledger.data ? (
                <p aria-busy="true" className="sr-only">
                    {t('loyalty.loading')}
                </p>
            ) : rows.length === 0 ? (
                <EmptyState title={t('loyalty.ledger.empty')} />
            ) : (
                <section aria-label={t('loyalty.tabs.ledger')} className="overflow-hidden rounded-md border border-line-default bg-surface shadow-e1">
                    <LedgerTable entries={rows} showCustomer />
                    <div className="flex items-center justify-end gap-3 border-t border-line-default px-6 py-3">
                        {ledger.hasNextPage && (
                            <Button variant="outline" size="sm" disabled={ledger.isFetchingNextPage} onClick={() => void ledger.fetchNextPage()}>
                                {t('loyalty.ledger.more')}
                            </Button>
                        )}
                    </div>
                </section>
            )}
        </LoyaltyShell>
    );
}

/** Store credit tab: not built (no store-credit ledger exists; returns refund money only). */
export function LoyaltyStoreCreditPage() {
    const { t } = useI18n();
    return (
        <LoyaltyShell>
            <div className="flex flex-col items-center gap-3 rounded-md border border-line-default bg-surface px-6 pt-6 pb-8 text-center shadow-e1">
                <IconTile icon={WalletIcon} tone="sky" size="lg" />
                <p className="t-admin-card-title text-fg-primary">{t('loyalty.credit.title')}</p>
                <p className="max-w-md t-admin-body text-fg-secondary">{t('loyalty.credit.body')}</p>
            </div>
        </LoyaltyShell>
    );
}
