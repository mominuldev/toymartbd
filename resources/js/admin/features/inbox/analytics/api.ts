import { keepPreviousData, useQuery } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import { api } from '@/lib/api';

/** InboxAnalyticsResource (App\Domain\Ai\Inbox\Analytics\InboxAnalytics has every definition). */
export type InboxAnalytics = Schema<'InboxAnalytics'>;

/** The three presets the page offers; the server's allowlist (DateRange) has more (rule 16). */
export const periods = ['today', '7d', '30d'] as const;
export type Period = (typeof periods)[number];

export const inboxAnalyticsKeys = {
    all: ['inbox', 'analytics'] as const,
    report: (period: Period) => ['inbox', 'analytics', period] as const,
};

/** The browser computes no figure (rule 1): counts, shares, medians and money are the server's. */
export function useInboxAnalytics(period: Period) {
    return useQuery({
        queryKey: inboxAnalyticsKeys.report(period),
        queryFn: () => api<InboxAnalytics>(`/inbox/analytics${period === '7d' ? '' : `?range=${period}`}`),
        placeholderData: keepPreviousData,
    });
}
