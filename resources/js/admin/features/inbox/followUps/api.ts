import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema, operations } from '@toymart/api-types';
import type { UpdateInboxFollowUpSettingsRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';

/** One visit's follow-up plan (F8): judged by rules on the server, never in the browser. */
export type FollowUp = Schema<'InboxFollowUp'>;
export type FollowUpSettings = Schema<'InboxFollowUpSettings'>;
/** The PUT body — generated from the FormRequest (rule 27). */
export type FollowUpSettingsInput = UpdateInboxFollowUpSettingsRequestInput;
/** The KPI tiles: counts only. */
export type FollowUpStats = operations['v1.admin.inbox.follow-ups.stats']['responses'][200]['content']['application/json'];
export type FollowUpTab = 'watching' | 'upcoming' | 'sent' | 'skipped';
export const followUpTabs: FollowUpTab[] = ['watching', 'upcoming', 'sent', 'skipped'];
type FollowUpPage = { data: FollowUp[]; meta: { per_page: number; next_cursor: string | null } };

export const followUpKeys = {
    all: ['inbox', 'follow-ups'] as const,
    settings: ['inbox', 'follow-ups', 'settings'] as const,
    stats: ['inbox', 'follow-ups', 'stats'] as const,
    list: (tab: FollowUpTab) => ['inbox', 'follow-ups', 'list', tab] as const,
};

export function useFollowUpSettings() {
    return useQuery({ queryKey: followUpKeys.settings, queryFn: () => api<FollowUpSettings>('/inbox/follow-ups/settings') });
}

export function useSaveFollowUpSettings() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: FollowUpSettingsInput) => api<FollowUpSettings>('/inbox/follow-ups/settings', { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (data) => {
            client.setQueryData(followUpKeys.settings, data);
            void client.invalidateQueries({ queryKey: followUpKeys.all });
        },
    });
}

export function useFollowUpStats() {
    return useQuery({ queryKey: followUpKeys.stats, queryFn: () => api<FollowUpStats>('/inbox/follow-ups/stats'), refetchInterval: 60_000 });
}

/** One tab of the list, cursor-paginated by the server. */
export function useFollowUps(tab: FollowUpTab) {
    return useInfiniteQuery({
        queryKey: followUpKeys.list(tab),
        queryFn: ({ pageParam }) => {
            const params = new URLSearchParams({ 'filter[status]': tab });
            if (pageParam) params.set('cursor', pageParam);
            return api<FollowUpPage>(`/inbox/follow-ups?${params.toString()}`);
        },
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.meta.next_cursor,
        refetchInterval: 60_000,
    });
}
