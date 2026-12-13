import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { StoreCartFollowUpRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';

/**
 * Unfinished orders (Figma B · 02b 789:76264, docs/api/unfinished-orders.md): checkouts that
 * left a phone but were never placed. Every count, value and status is the server's (rule 1).
 */

export type UnfinishedOrder = Schema<'UnfinishedOrder'>;
export type UnfinishedOrderDetail = Schema<'UnfinishedOrderDetail'>;
export type CartFollowUp = Schema<'CartFollowUp'>;
export type UnfinishedStatus = UnfinishedOrder['status'];
export type FollowUpOutcome = CartFollowUp['outcome'];
export type FollowUpInput = StoreCartFollowUpRequestInput;

export type UnfinishedSummary = {
    counts: Record<UnfinishedStatus, number>;
    open: number;
    open_value: string;
    oldest_not_contacted_at: string | null;
    recovered: number;
    recovered_placed: string;
    recovered_delivered: string;
    idle_minutes: number;
    window_days: number;
};

export const unfinishedStatuses: UnfinishedStatus[] = ['not_contacted', 'follow_up', 'converted', 'dropped'];
export const followUpOutcomes: FollowUpOutcome[] = ['no_answer', 'switched_off', 'call_back', 'will_order', 'not_interested', 'wrong_number'];

type Page<T> = { data: T[]; meta: { next_cursor?: string | null } };

export const unfinishedKeys = {
    all: ['unfinished'] as const,
    summary: ['unfinished', 'summary'] as const,
    list: (status: string, search: string) => ['unfinished', 'list', status, search] as const,
    detail: (id: number) => ['unfinished', 'detail', id] as const,
};

export function unfinishedPath(status: string, search: string, cursor: string | null): string {
    const params = new URLSearchParams();
    if (status) params.set('filter[status]', status);
    if (search) params.set('filter[search]', search);
    if (cursor) params.set('cursor', cursor);
    const text = params.toString();
    return `/unfinished-orders${text ? `?${text}` : ''}`;
}

export function useUnfinishedSummary() {
    return useQuery({
        queryKey: unfinishedKeys.summary,
        queryFn: () => api<UnfinishedSummary>('/unfinished-orders/summary'),
        refetchInterval: 60_000,
    });
}

export function useUnfinishedOrders(status: string, search: string) {
    return useInfiniteQuery({
        queryKey: unfinishedKeys.list(status, search),
        queryFn: ({ pageParam }) => api<Page<UnfinishedOrder>>(unfinishedPath(status, search, pageParam)),
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.meta.next_cursor ?? null,
        placeholderData: keepPreviousData,
    });
}

/** One unfinished order with its lines and call log; also prefills the create-order screen. */
export function useUnfinishedOrder(id: number | null) {
    return useQuery({
        queryKey: unfinishedKeys.detail(id ?? 0),
        queryFn: () => api<UnfinishedOrderDetail>(`/unfinished-orders/${id}`),
        enabled: id !== null && id > 0,
    });
}

export function useLogFollowUp(cartId: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: FollowUpInput) => api<CartFollowUp>(`/unfinished-orders/${cartId}/follow-ups`, { method: 'POST', body: JSON.stringify(input) }),
        onSuccess: () => void client.invalidateQueries({ queryKey: unfinishedKeys.all }),
    });
}
