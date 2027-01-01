import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import { api } from '@/lib/api';
import { layoutKeys, type CmsLayoutVersion, type LayoutBase } from '../api';
import type { CheckResult, CompareSide, Comparison, Schedule } from '../editor/types';

/*
 * Publishing client — docs/api/cms-blocks-publishing.md. Everything here works on the draft the
 * server has: the editor saves before it opens the publish dialog.
 */

export const publishingKeys = {
    check: (base: LayoutBase) => ['content-layout', base, 'check'] as const,
    compare: (base: LayoutBase, from: CompareSide, to: CompareSide) => ['content-layout', base, 'compare', from, to] as const,
};

/** What stops a publish, what to look at, and what would change. Never from a cache: it is about this moment. */
export function useCheck(base: LayoutBase) {
    return useQuery({ queryKey: publishingKeys.check(base), queryFn: () => api<CheckResult>(`${base}/check`), staleTime: 0, gcTime: 0, refetchOnReconnect: false });
}

export function useCompare(base: LayoutBase, from: CompareSide, to: CompareSide, enabled: boolean) {
    return useQuery({
        queryKey: publishingKeys.compare(base, from, to),
        queryFn: () => api<Comparison>(`${base}/compare?${new URLSearchParams({ from: String(from), to: String(to) }).toString()}`),
        enabled,
        staleTime: 0,
        gcTime: 0,
    });
}

/** The draft's status (live version, waiting schedule) and the history change with every one of these. */
function useRefetch(base: LayoutBase) {
    const client = useQueryClient();
    return () => {
        void client.invalidateQueries({ queryKey: layoutKeys.draft(base) });
        void client.invalidateQueries({ queryKey: layoutKeys.versions(base) });
    };
}

export type PublishInput = { lock_version: number; note: string | null };

export function usePublishNow(base: LayoutBase) {
    const refetch = useRefetch(base);
    return useMutation({ mutationFn: (input: PublishInput) => api<CmsLayoutVersion>(`${base}/publish`, { method: 'POST', body: JSON.stringify(input) }), onSuccess: refetch });
}

/** Freezes the draft now to go live at `publish_at`; a waiting one is replaced. */
export function useSchedulePublish(base: LayoutBase) {
    const refetch = useRefetch(base);
    return useMutation({ mutationFn: (input: PublishInput & { publish_at: string }) => api<Schedule>(`${base}/schedule`, { method: 'POST', body: JSON.stringify(input) }), onSuccess: refetch });
}

/** `cancelled` is false when nothing was waiting any more: it had gone live, or somebody else cancelled it. */
export function useCancelSchedule(base: LayoutBase) {
    const refetch = useRefetch(base);
    return useMutation({ mutationFn: () => api<Schema<'CmsScheduleCancelled'>>(`${base}/schedule`, { method: 'DELETE' }), onSuccess: refetch });
}
