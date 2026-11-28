import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { CoinsIcon, PlusIcon } from '@phosphor-icons/react';
import { Avatar } from '@/components/shell/Avatar';
import { Button, buttonClass } from '@/components/ui/Button';
import { QueryError } from '@/components/ui/QueryError';
import { TabList, TabLink } from '@/components/ui/Tabs';
import { Tag } from '@/components/ui/Tag';
import { can, useMe } from '@/features/auth/api';
import { useI18n } from '@/i18n/I18nProvider';
import { formatCount } from '@/lib/money';
import { useCustomerLoyalty, useCustomerProfile, useLoyaltySettings } from './api';
import { CustomerLoyaltyPanel } from './CustomerLoyaltyPanel';
import { dayMonthYear, tierName, tierTone } from './parts';

/**
 * Customer · Loyalty & store credit (Figma B · 51 694:58483) at /customers/:id/loyalty: the
 * customer header (avatar, name, tier, masked phone, customer since, delivered orders), the
 * tab strip back to the profile, then {@link CustomerLoyaltyPanel}.
 */
export function CustomerLoyaltyPage() {
    const { t, locale } = useI18n();
    const customerId = Number(useParams().customerId);
    const profile = useCustomerProfile(customerId);
    const loyalty = useCustomerLoyalty(customerId);
    const settings = useLoyaltySettings();
    const { data: me } = useMe();
    const [adjustOpen, setAdjustOpen] = useState(true);

    if (profile.isError) return <QueryError error={profile.error} onRetry={() => void profile.refetch()} />;
    if (!profile.data) {
        return (
            <p aria-busy="true" className="sr-only">
                {t('loyalty.loading')}
            </p>
        );
    }
    const c = profile.data;
    const tiers = settings.data?.tiers ?? [];
    const area = c.addresses[0]?.area ?? null;
    const bn = /[ঀ-৿]/.test(c.name);
    const facts = [
        c.phone,
        area,
        c.created_at ? t('loyalty.customer.since', { date: dayMonthYear(c.created_at, locale) }) : null,
        t('loyalty.customer.delivered', { n: formatCount(c.stats.delivered_orders_count) }),
    ].filter((part): part is string => Boolean(part));

    return (
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-start gap-4">
                <div className="flex min-w-0 flex-1 basis-80 items-center gap-4">
                    <Avatar name={c.name} size="lg" />
                    <div className="flex min-w-0 flex-col gap-1">
                        <nav aria-label={t('shell.breadcrumb')}>
                            <ol className="flex flex-wrap items-center gap-1 t-admin-caption text-fg-tertiary">
                                <li>{t('nav.group.sell')}</li>
                                <li aria-hidden>/</li>
                                <li>
                                    <Link to="/customers" className="hover:text-fg-primary hover:underline">
                                        {t('nav.customers')}
                                    </Link>
                                </li>
                                <li aria-hidden>/</li>
                                <li aria-current="page">{c.name}</li>
                            </ol>
                        </nav>
                        <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                            <h1 lang={bn ? 'bn' : undefined} className={`t-admin-page-title text-fg-primary ${bn ? 'lang-bn' : ''}`}>
                                {c.name}
                            </h1>
                            {loyalty.data && <Tag label={tierName(loyalty.data.tier, locale)} tone={tierTone(tiers, loyalty.data.tier.code)} />}
                        </div>
                        <p className="t-admin-body text-fg-secondary">{facts.join(' · ')}</p>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    {can(me, 'orders.create') && (
                        <Link to="/orders/new" className={buttonClass('outline')}>
                            <PlusIcon size={16} aria-hidden />
                            {t('loyalty.customer.newOrder')}
                        </Link>
                    )}
                    {can(me, 'loyalty.adjust') && (
                        <Button onClick={() => setAdjustOpen(true)}>
                            <CoinsIcon size={16} aria-hidden />
                            {t('loyalty.action.adjustBalance')}
                        </Button>
                    )}
                </div>
            </div>
            <TabList label={t('loyalty.customer.tabs')}>
                <TabLink to={`/customers/${customerId}`} end label={t('loyalty.customer.profile')} />
                <TabLink to={`/customers/${customerId}/loyalty`} label={t('loyalty.customer.tab')} />
            </TabList>
            <CustomerLoyaltyPanel customerId={customerId} customerName={c.name} adjustOpen={adjustOpen} onAdjustOpenChange={setAdjustOpen} />
        </div>
    );
}
