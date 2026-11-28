import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { SaveCustomerChildRequestInput, StoreCustomerNoteRequestInput, UpdateMessageConsentRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';

export type CustomerRow = Schema<'CustomerListItem'>;
export type CustomerProfile = Schema<'CustomerProfile'>;
export type CustomerNote = Schema<'CustomerNote'>;
export type NotificationPreference = Schema<'NotificationPreference'>;
export type MessageConsents = Schema<'MessageConsents'>;
export type CustomerChild = Schema<'CustomerChild'>;
/** The PUT bodies — generated from the FormRequests (rule 27). */
export type ConsentInput = UpdateMessageConsentRequestInput;
export type ChildInput = SaveCustomerChildRequestInput;
export type ConfirmationMethod = NonNullable<MessageConsents['birthday']['confirmation_method']>;
export const confirmationMethods: ConfirmationMethod[] = ['phone_call', 'in_person', 'written', 'other'];
export type Segment = CustomerRow['segment'];
export type RiskStatus = NonNullable<CustomerRow['risk']>['status'];
export type RiskLevel = NonNullable<CustomerRow['risk']>['level'];
/** The POST body — the generated request type, never a hand-written copy (rule 27). */
export type NoteInput = StoreCustomerNoteRequestInput;

export const segments: Segment[] = ['new', 'active', 'vip', 'at_risk', 'lapsed', 'no_orders'];
export const riskStatuses: RiskStatus[] = ['normal', 'watch', 'blacklist', 'whitelist'];
export const sorts = ['-last_order', '-lifetime_value', '-orders_count', '-created'] as const;
export type Sort = (typeof sorts)[number];
export const lastOrderRanges = ['30', '90', '180', 'older'] as const;
export type LastOrderRange = (typeof lastOrderRanges)[number];

/** `meta` of GET /customers: page info plus the segment tiles and the thresholds in force. */
export type CustomerListMeta = {
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    counts: Partial<Record<Segment | 'all' | 'blacklisted', number>>;
    thresholds: { vip_min_lifetime_value: string; at_risk_after_days: number; lapsed_after_days: number };
};
export type CustomerList = { data: CustomerRow[]; meta: CustomerListMeta };

/** Every filter is a server allowlist (rule 16); the browser computes nothing (rule 1). */
export type CustomerFilters = {
    search: string;
    segment: Segment | '';
    account: '1' | '0' | '';
    risk: RiskStatus | '';
    district: string;
    /** Dhaka dates; the API takes them as inclusive bounds on the last order. */
    lastOrderFrom: string;
    lastOrderTo: string;
    sort: Sort;
    page: number;
};

export const customerKeys = {
    all: ['customers'] as const,
    list: (f: CustomerFilters) => ['customers', 'list', f] as const,
    detail: (id: number) => ['customers', 'detail', id] as const,
    notes: (id: number) => ['customers', 'notes', id] as const,
    preferences: (id: number) => ['customers', 'preferences', id] as const,
    consents: (id: number) => ['customers', 'consents', id] as const,
    activity: (id: number, group: ActivityGroup | '') => ['customers', 'activity', id, group] as const,
    courierRecord: (id: number) => ['customers', 'courier-record', id] as const,
    conversations: (id: number) => ['customers', 'conversations', id] as const,
};

export function customersPath(f: CustomerFilters): string {
    const params = new URLSearchParams();
    const entries: Record<string, string> = {
        'filter[search]': f.search,
        'filter[segment]': f.segment,
        'filter[has_account]': f.account,
        'filter[risk]': f.risk,
        'filter[district_id]': f.district,
        'filter[last_order_from]': f.lastOrderFrom,
        'filter[last_order_to]': f.lastOrderTo,
    };
    for (const [key, value] of Object.entries(entries)) if (value) params.set(key, value);
    if (f.sort !== '-last_order') params.set('sort', f.sort);
    if (f.page > 1) params.set('page', String(f.page));
    const text = params.toString();
    return `/customers${text ? `?${text}` : ''}`;
}

export function useCustomers(filters: CustomerFilters) {
    return useQuery({
        queryKey: customerKeys.list(filters),
        queryFn: () => api<CustomerList>(customersPath(filters)),
        placeholderData: keepPreviousData,
    });
}

export function useCustomer(id: number) {
    return useQuery({
        queryKey: customerKeys.detail(id),
        queryFn: () => api<CustomerProfile>(`/customers/${id}`),
        enabled: Number.isInteger(id) && id > 0,
    });
}

export function useCustomerNotes(id: number, enabled = true) {
    return useQuery({
        queryKey: customerKeys.notes(id),
        queryFn: () => api<{ data: CustomerNote[] }>(`/customers/${id}/notes`).then((r) => r.data),
        enabled: enabled && id > 0,
    });
}

export function useAddCustomerNote(id: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: NoteInput) => api<CustomerNote>(`/customers/${id}/notes`, { method: 'POST', body: JSON.stringify(input) }),
        onSuccess: () => {
            void client.invalidateQueries({ queryKey: customerKeys.notes(id) });
            void client.invalidateQueries({ queryKey: customerKeys.detail(id) });
            void client.invalidateQueries({ queryKey: ['customers', 'activity', id] });
        },
    });
}

/** The existing notification-preferences endpoint (P4-NOT-03), read here for the profile card. */
export function useNotificationPreferences(id: number, enabled: boolean) {
    return useQuery({
        queryKey: customerKeys.preferences(id),
        queryFn: () => api<{ data: NotificationPreference[] }>(`/notifications/customers/${id}/preferences`).then((r) => r.data),
        enabled: enabled && id > 0,
    });
}

export type District = Schema<'StorefrontDistrict'>;

/** The 64 districts for the filter — the order composer's lookup (needs orders.create). */
export function useDistricts(enabled: boolean) {
    return useQuery({
        queryKey: ['customers', 'districts'],
        queryFn: () => api<{ data: District[] }>('/orders/compose/districts').then((r) => r.data),
        enabled,
        staleTime: Infinity,
    });
}

/** Birthday-reminder consent with its provenance (P8) — customers.view to read. */
export function useMessageConsents(id: number, enabled: boolean) {
    return useQuery({
        queryKey: customerKeys.consents(id),
        queryFn: () => api<MessageConsents>(`/notifications/customers/${id}/consents`),
        enabled: enabled && id > 0,
    });
}

/** Record (with the customer's confirmed agreement and how it was given) or withdraw the birthday-reminder consent — customers.update. */
export function useSetMessageConsent(id: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: ConsentInput) => api<MessageConsents>(`/notifications/customers/${id}/consents`, { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (data) => client.setQueryData(customerKeys.consents(id), data),
    });
}

/** Add, edit or remove a child (P8 batch 3) — customers.update + customers.view_pii. The profile re-reads the list. */
export function useSaveChild(customerId: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ id, input }: { id: number | null; input: ChildInput }) =>
            api<CustomerChild>(id === null ? `/customers/${customerId}/children` : `/customers/${customerId}/children/${id}`, { method: id === null ? 'POST' : 'PATCH', body: JSON.stringify(input) }),
        onSuccess: () => void client.invalidateQueries({ queryKey: customerKeys.detail(customerId) }),
    });
}

export function useRemoveChild(customerId: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (id: number) => api<null>(`/customers/${customerId}/children/${id}`, { method: 'DELETE' }),
        onSuccess: () => void client.invalidateQueries({ queryKey: customerKeys.detail(customerId) }),
    });
}

/* ── Customer details (Figma B · 55 703:59796) ─────────────────────────────────────────── */

export type ActivityEvent = Schema<'CustomerActivityEvent'>;
export type ActivityGroup = ActivityEvent['group'];
export const activityGroups: ActivityGroup[] = ['orders', 'messages', 'returns', 'notes'];
export type ActivityPage = { data: ActivityEvent[]; meta: { per_page: number; next_cursor: string | null } };

/** One line per order, return, refund, note and (with inbox.view) conversation — newest first, cursor-paginated by the server. */
export function useCustomerActivity(id: number, group: ActivityGroup | '') {
    return useInfiniteQuery({
        queryKey: customerKeys.activity(id, group),
        queryFn: ({ pageParam }) => {
            const params = new URLSearchParams();
            if (group) params.set('filter[type]', group);
            if (pageParam) params.set('cursor', pageParam);
            const text = params.toString();
            return api<ActivityPage>(`/customers/${id}/activity${text ? `?${text}` : ''}`);
        },
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.meta.next_cursor,
        enabled: id > 0,
    });
}

export type CustomerCourierRecord = Schema<'CourierRecord'>;
export type CourierProviderRecord = CustomerCourierRecord['providers'][number];

/** What each courier officially reports about the customer's phone (customers.view + risk.view) — beside our score, never added to it (rule 24). */
export function useCustomerCourierRecord(id: number, enabled: boolean) {
    return useQuery({
        queryKey: customerKeys.courierRecord(id),
        queryFn: () => api<CustomerCourierRecord>(`/customers/${id}/courier-record`),
        enabled: enabled && id > 0,
        staleTime: 5 * 60 * 1000,
    });
}

export type CustomerConversation = Schema<'InboxConversation'>;

/** The customer's Inbox conversations (inbox.view) — the Inbox list's allowlisted `filter[customer_id]`. */
export function useCustomerConversations(id: number, enabled: boolean) {
    return useQuery({
        queryKey: customerKeys.conversations(id),
        queryFn: () => api<{ data: CustomerConversation[]; meta: { counts: { all: number } } }>(`/inbox/conversations?filter[customer_id]=${id}`),
        enabled: enabled && id > 0,
    });
}
