import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { AdjustLoyaltyPointsRequestInput, UpdateLoyaltySettingsRequestInput } from '@toymart/api-types/zod';
import { api, withIdempotency } from '@/lib/api';

/** Loyalty (Figma B · 49–51). Owner decision 2026-11-28: earn only — no redemption at checkout yet. */
export type LoyaltyOverview = Schema<'LoyaltyOverview'>;
export type LoyaltySettings = Schema<'LoyaltySettings'>;
export type LoyaltyTier = Schema<'LoyaltyTier'>;
export type LoyaltyMember = Schema<'LoyaltyMember'>;
export type LoyaltyEntry = Schema<'LoyaltyEntry'>;
export type CustomerLoyalty = Schema<'CustomerLoyalty'>;
export type CustomerProfile = Schema<'CustomerProfile'>;
/** Generated request bodies (rule 27). */
export type LoyaltySettingsInput = UpdateLoyaltySettingsRequestInput;
export type AdjustInput = AdjustLoyaltyPointsRequestInput;

export type EntryType = LoyaltyEntry['type'];
export type AdjustReason = AdjustInput['reason'];

/** The fixed reason list, in the order the select shows it (App\Domain\Loyalty\Enums\AdjustmentReason). */
export const adjustReasons: readonly AdjustReason[] = ['goodwill_late_delivery', 'goodwill_damaged_item', 'goodwill_complaint', 'missing_points', 'correction', 'abuse', 'other'];

type Page<T> = { data: T[]; meta: { next_cursor?: string | null; total?: number } };
type Paged<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number } };

export const loyaltyKeys = {
    all: ['loyalty'] as const,
    overview: ['loyalty', 'overview'] as const,
    settings: ['loyalty', 'settings'] as const,
    members: (query: string) => ['loyalty', 'members', query] as const,
    ledger: (type: string) => ['loyalty', 'ledger', type] as const,
    customer: (id: number) => ['loyalty', 'customer', id] as const,
    customerLedger: (id: number) => ['loyalty', 'customer', id, 'ledger'] as const,
    profile: (id: number) => ['loyalty', 'profile', id] as const,
};

export function useLoyaltyOverview(enabled = true) {
    return useQuery({ queryKey: loyaltyKeys.overview, queryFn: () => api<LoyaltyOverview>('/loyalty/overview'), enabled });
}

export function useLoyaltySettings(enabled = true) {
    return useQuery({ queryKey: loyaltyKeys.settings, queryFn: () => api<LoyaltySettings>('/loyalty/settings'), enabled });
}

export function useSaveLoyaltySettings() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: LoyaltySettingsInput) => api<LoyaltySettings>('/loyalty/settings', { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (saved) => {
            client.setQueryData(loyaltyKeys.settings, saved);
            void client.invalidateQueries({ queryKey: loyaltyKeys.overview });
        },
    });
}

export function useLoyaltyMembers(params: { search: string; tier: string; sort: string; page: number }) {
    const query = new URLSearchParams();
    if (params.search.trim() !== '') query.set('filter[search]', params.search.trim());
    if (params.tier !== '') query.set('filter[tier]', params.tier);
    query.set('sort', params.sort);
    query.set('page', String(params.page));
    const qs = query.toString();
    return useQuery({ queryKey: loyaltyKeys.members(qs), queryFn: () => api<Paged<LoyaltyMember>>(`/loyalty/members?${qs}`), placeholderData: (previous) => previous });
}

export function useLoyaltyLedger(type: string) {
    return useInfiniteQuery({
        queryKey: loyaltyKeys.ledger(type),
        initialPageParam: '',
        queryFn: ({ pageParam }) => {
            const query = new URLSearchParams();
            if (type !== '') query.set('filter[type]', type);
            if (pageParam !== '') query.set('cursor', pageParam);
            const qs = query.toString();
            return api<Page<LoyaltyEntry>>(`/loyalty/ledger${qs ? `?${qs}` : ''}`);
        },
        getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
    });
}

export function useCustomerLoyalty(customerId: number, enabled = true) {
    return useQuery({ queryKey: loyaltyKeys.customer(customerId), queryFn: () => api<CustomerLoyalty>(`/customers/${customerId}/loyalty`), enabled });
}

export function useCustomerLedger(customerId: number, enabled = true) {
    return useInfiniteQuery({
        queryKey: loyaltyKeys.customerLedger(customerId),
        initialPageParam: '',
        enabled,
        queryFn: ({ pageParam }) => api<Page<LoyaltyEntry>>(`/customers/${customerId}/loyalty/ledger${pageParam !== '' ? `?cursor=${encodeURIComponent(pageParam)}` : ''}`),
        getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
    });
}

/** The customer header on B · 51 (name, masked phone, since) — the Customers API's own profile. */
export function useCustomerProfile(customerId: number) {
    return useQuery({ queryKey: loyaltyKeys.profile(customerId), queryFn: () => api<CustomerProfile>(`/customers/${customerId}`) });
}

export function useAdjustPoints(customerId: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: AdjustInput) => api<CustomerLoyalty>(`/customers/${customerId}/loyalty/adjustments`, withIdempotency({ method: 'POST', body: JSON.stringify(input) })),
        onSuccess: (loyalty) => {
            client.setQueryData(loyaltyKeys.customer(customerId), loyalty);
            void client.invalidateQueries({ queryKey: loyaltyKeys.customerLedger(customerId) });
            void client.invalidateQueries({ queryKey: loyaltyKeys.overview });
        },
    });
}
