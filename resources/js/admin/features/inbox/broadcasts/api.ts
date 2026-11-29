import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema, operations } from '@toymart/api-types';
import type { InboxBroadcastReachRequestInput, SaveInboxBroadcastRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';

/**
 * Inbox broadcasts to recent chatters (F9). Every count, every audience decision and every filled-in reply
 * is the server's (rule 1): the browser sends the composer's fields and shows what comes back. Request
 * bodies are the generated types (rule 27). A test, Send now and Schedule carry an Idempotency-Key minted
 * once per dialog (rule 17).
 */
export type Broadcast = Schema<'InboxBroadcast'>;
export type BroadcastInput = SaveInboxBroadcastRequestInput;
export type Audience = BroadcastInput['audience'];
export type ReachInput = InboxBroadcastReachRequestInput;
export type Reach = operations['v1.admin.inbox.broadcasts.reach']['responses'][200]['content']['application/json'];
export type TestChat = Schema<'InboxBroadcastTestChat'>;
export type BroadcastTab = 'drafts' | 'sent';
export const broadcastTabs: BroadcastTab[] = ['drafts', 'sent'];
type BroadcastPage = { data: Broadcast[]; meta: { per_page: number; next_cursor: string | null; can_send?: boolean } };

/** The server's lists (BroadcastAudience::HOURS / SKIP_RECENT_HOURS). */
export const hourOptions = [1, 2, 3, 6, 12, 18, 23] as const;
export const skipOptions = [6, 12, 24, 48, 72, 168] as const;
export const interestOptions = ['hot', 'warm', 'none'] as const;
export const boughtOptions = ['any', 'yes', 'no'] as const;

export const defaultAudience: Audience = {
    channels: ['whatsapp', 'messenger'],
    inbound_within_hours: 23,
    interests: [],
    bought_before: 'any',
    skip_recent_hours: 24,
};

export const broadcastKeys = {
    all: ['inbox', 'broadcasts'] as const,
    list: (tab: BroadcastTab) => ['inbox', 'broadcasts', 'list', tab] as const,
    one: (id: number) => ['inbox', 'broadcasts', 'one', id] as const,
    reach: (input: ReachInput) => ['inbox', 'broadcasts', 'reach', input] as const,
    testChats: (search: string) => ['inbox', 'broadcasts', 'test-chats', search] as const,
};

export function useBroadcasts(tab: BroadcastTab) {
    return useInfiniteQuery({
        queryKey: broadcastKeys.list(tab),
        queryFn: ({ pageParam }) => {
            const params = new URLSearchParams({ 'filter[status]': tab });
            if (pageParam) params.set('cursor', pageParam);
            return api<BroadcastPage>(`/inbox/broadcasts?${params.toString()}`);
        },
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.meta.next_cursor,
        refetchInterval: 30_000,
    });
}

export function useBroadcast(id: number | null) {
    return useQuery({
        queryKey: broadcastKeys.one(id ?? 0),
        queryFn: () => api<Broadcast>(`/inbox/broadcasts/${id}`),
        enabled: id !== null,
        refetchInterval: (query) => (query.state.data?.status === 'sending' ? 5_000 : false),
    });
}

/** The live count and the sample preview, recomputed by the server whenever the audience or the reply changes. */
export function useReach(input: ReachInput, enabled: boolean) {
    return useQuery({
        queryKey: broadcastKeys.reach(input),
        queryFn: () => api<Reach>('/inbox/broadcasts/reach', { method: 'POST', body: JSON.stringify(input) }),
        enabled,
        placeholderData: keepPreviousData,
    });
}

export function useTestChats(search: string, enabled: boolean) {
    return useQuery({
        queryKey: broadcastKeys.testChats(search),
        queryFn: () => {
            const params = new URLSearchParams();
            if (search.trim()) params.set('filter[search]', search.trim());
            const qs = params.toString();
            return api<{ data: TestChat[] }>(`/inbox/broadcasts/test-chats${qs ? `?${qs}` : ''}`);
        },
        enabled,
    });
}

function useBroadcastMutation<V>(fn: (vars: V) => Promise<Broadcast>) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: fn,
        onSuccess: (data) => {
            client.setQueryData(broadcastKeys.one(data.id), data);
            void client.invalidateQueries({ queryKey: broadcastKeys.all });
        },
    });
}

export function useSaveBroadcast() {
    return useBroadcastMutation(({ id, input }: { id: number | null; input: BroadcastInput }) =>
        api<Broadcast>(id === null ? '/inbox/broadcasts' : `/inbox/broadcasts/${id}`, { method: id === null ? 'POST' : 'PUT', body: JSON.stringify(input) }),
    );
}

export function useSendTest(id: number) {
    return useBroadcastMutation(({ conversationId, key }: { conversationId: number; key: string }) =>
        api<Broadcast>(`/inbox/broadcasts/${id}/test`, { method: 'POST', body: JSON.stringify({ conversation_id: conversationId }), headers: { 'Idempotency-Key': key } }),
    );
}

export function useSendNow(id: number) {
    return useBroadcastMutation(({ key }: { key: string }) => api<Broadcast>(`/inbox/broadcasts/${id}/send`, { method: 'POST', headers: { 'Idempotency-Key': key } }));
}

export function useSchedule(id: number) {
    return useBroadcastMutation(({ at, key }: { at: string; key: string }) =>
        api<Broadcast>(`/inbox/broadcasts/${id}/schedule`, { method: 'POST', body: JSON.stringify({ scheduled_at: at }), headers: { 'Idempotency-Key': key } }),
    );
}

export function useCancelBroadcast(id: number) {
    return useBroadcastMutation(() => api<Broadcast>(`/inbox/broadcasts/${id}/cancel`, { method: 'POST' }));
}
