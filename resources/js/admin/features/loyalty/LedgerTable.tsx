import { Link } from 'react-router';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { formatCount } from '@/lib/money';
import type { LoyaltyEntry } from './api';
import { EntryChip, Taka, clockTime, dayMonth, entryTitle, signedPoints, trimDecimal } from './parts';

/** The second line of a ledger row's Detail (B · 51): who and why, or the goods counted. */
function entrySubline(entry: LoyaltyEntry, t: (key: MessageKey, vars?: Record<string, string | number>) => string): React.ReactNode {
    switch (entry.type) {
        case 'earned':
            return (
                <>
                    <Taka amount={entry.basis_amount} /> {t('loyalty.detail.goods')}
                    {entry.multiplier ? ` · ${t('loyalty.tiers.multiplier', { x: trimDecimal(entry.multiplier) })}` : ''}
                </>
            );
        case 'bonus':
            return t('loyalty.detail.bonusSub');
        case 'reversed':
            return t('loyalty.detail.reversedSub');
        case 'adjusted': {
            const by = entry.created_by?.name ? t('loyalty.detail.by', { name: entry.created_by.name }) : t('loyalty.detail.bySystem');
            return entry.note ? `${by} · “${entry.note}”` : by;
        }
    }
}

/**
 * The append-only points ledger table (Figma B · 51 698:59427): When, Entry, Detail, Points,
 * Credit, Balance. Credit is always "—": store credit is not built. `showCustomer` (the
 * store-wide Points ledger tab) adds the member's name to each row.
 */
export function LedgerTable({ entries, showCustomer = false }: { entries: LoyaltyEntry[]; showCustomer?: boolean }) {
    const { t, locale } = useI18n();
    const th = 'px-3 py-2.5 t-admin-overline text-fg-secondary';

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-160 border-collapse">
                <thead className="bg-subtle">
                    <tr>
                        <th scope="col" className={`${th} w-28 ps-6 text-start`}>
                            {t('loyalty.col.when')}
                        </th>
                        <th scope="col" className={`${th} w-32 text-start`}>
                            {t('loyalty.col.entry')}
                        </th>
                        <th scope="col" className={`${th} text-start`}>
                            {t('loyalty.col.detail')}
                        </th>
                        <th scope="col" className={`${th} w-20 text-end`}>
                            {t('loyalty.col.points')}
                        </th>
                        <th scope="col" className={`${th} w-20 text-end`}>
                            {t('loyalty.col.credit')}
                        </th>
                        <th scope="col" className={`${th} w-24 pe-6 text-end`}>
                            {t('loyalty.col.balance')}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {entries.map((entry) => (
                        <tr key={entry.id} className="border-b border-line-default last:border-b-0">
                            <td className="py-3 ps-6 pe-3 align-middle">
                                <span className="flex flex-col">
                                    <span className="t-admin-body-strong text-fg-primary">{entry.created_at ? dayMonth(entry.created_at, locale) : entry.occurred_on}</span>
                                    {entry.created_at && <span className="t-admin-caption text-fg-secondary">{clockTime(entry.created_at, locale)}</span>}
                                </span>
                            </td>
                            <td className="px-3 py-3 align-middle">
                                <EntryChip type={entry.type} />
                            </td>
                            <td className="px-3 py-3 align-middle">
                                <span className="flex min-w-0 flex-col">
                                    {showCustomer && (
                                        <Link to={`/customers/${entry.customer.id}/loyalty`} className="t-admin-body-strong text-fg-primary hover:underline">
                                            {entry.customer.name}
                                        </Link>
                                    )}
                                    <span className="t-admin-body text-fg-primary">{entryTitle(entry, t)}</span>
                                    <span className="t-admin-caption text-fg-secondary">{entrySubline(entry, t)}</span>
                                </span>
                            </td>
                            <td className={`px-3 py-3 text-end align-middle t-admin-num ${entry.points > 0 ? 'text-feedback-success' : 'text-fg-primary'}`}>{signedPoints(entry.points)}</td>
                            <td className="px-3 py-3 text-end align-middle t-admin-num text-fg-tertiary">—</td>
                            <td className="py-3 ps-3 pe-6 text-end align-middle t-admin-body text-fg-secondary">{t('loyalty.points.short', { n: formatCount(entry.balance_after) })}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
