import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { RetargetingTestRequestInput, StoreRetargetingCampaignRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';

/**
 * Retargeting campaigns (Figma B · 52 / B · 53, docs/api/retargeting.md). Every count, cost and
 * revenue figure is the server's (rule 1): the browser sends the builder's fields and formats the
 * decimal strings it gets back. Request bodies are the generated types (rule 27).
 */

export type Campaign = Schema<'RetargetingCampaign'>;
export type CampaignInput = StoreRetargetingCampaignRequestInput;
export type TestInput = RetargetingTestRequestInput;
export type Audience = Campaign['audience'];
export type CampaignStatus = Campaign['status'];
export type Blocker = NonNullable<Campaign['blocker']>;
export type LastOrder = NonNullable<Campaign['filters']['last_order']>;

export const audiences: Audience[] = ['abandoned_cart', 'lapsed', 'birthday', 'vip_at_risk', 'back_in_stock', 'viewed_not_bought'];
export const lastOrders: LastOrder[] = ['any', '90_180', '180_365', '365_plus'];

export type AudienceCard = {
    audience: Audience;
    available: boolean;
    status: 'live' | 'scheduled' | 'paused' | 'none' | 'unavailable';
    size: number | null;
    reachable: number | null;
    channels: string[];
    delay: { unit: 'days' | 'hours'; min: number; max: number; default: number };
    segment_days: number | null;
    cart_max_age_hours: number;
    paused_by: string | null;
    paused_at: string | null;
    performance: { sent: number; clicked: null; links_opened: number | null; orders: number; revenue: string } | null;
};

export type Overview = {
    from: string;
    to: string;
    kpis: {
        sent: number;
        sent_whatsapp: number;
        sent_sms: number;
        clicked: null;
        links_opened: number;
        recovered_orders: number;
        revenue_recovered: string;
        cost: string;
        cost_per_order: string | null;
    };
    audiences: AudienceCard[];
    automations: {
        cart_recovery: { enabled: boolean; sent: number; links_opened: number; orders: number; revenue: string; cost: string };
        birthday: { enabled: boolean; channel: 'sms' | 'whatsapp'; sent: number; cost: string };
    };
    channels: {
        whatsapp: { enabled: boolean; approved: number; pending: number; rate_confirmed: boolean };
        sms: { driver: string; cost_per_segment: string; marketing_templates: number };
        email: { available: false; customers_with_email_percent: number };
        meta_audience: { connected: false };
    };
    guardrails: { quiet_from: string; quiet_to: string; frequency_cap_days: number; attribution_days: number };
    campaign_count: number;
    generated_at: string;
};

export type Reach = {
    in_audience: number;
    reachable: number;
    no_consent: number;
    opted_out: number;
    recently_messaged: number;
    unreachable: number;
    with_email: number;
    frequency_cap_days: number;
    estimated_cost: string | null;
    rate_confirmed: boolean;
    first_send_at: string | null;
    blocker: Blocker | null;
    link: string;
    preview: { bn: string | null; en: string | null; sample_name: { bn: string; en: string } };
    counted_at: string;
};

export type Options = {
    templates: { key: string; channel: 'sms' | 'whatsapp'; name_en: string | null; name_bn: string | null; is_active: boolean; whatsapp_status: string | null; segments_en: number | null; segments_bn: number | null }[];
    coupons: { id: number; code: string }[];
    districts: { id: number; name: string; name_bn: string | null }[];
    audiences: { audience: Audience; available: boolean; allows_once: boolean; delay: { unit: 'days' | 'hours'; min: number; max: number; default: number } }[];
    frequency_cap_floor: number;
    window: { from: string; to: string };
};

export type TestResult = { accepted: boolean; channel: string; recipient: string; error: string | null };

export const retargetingKeys = {
    all: ['retargeting'] as const,
    overview: (from: string, to: string) => ['retargeting', 'overview', from, to] as const,
    campaigns: ['retargeting', 'campaigns'] as const,
    campaign: (id: number) => ['retargeting', 'campaign', id] as const,
    options: ['retargeting', 'options'] as const,
    reach: (input: string) => ['retargeting', 'reach', input] as const,
};

export function useOverview(from: string, to: string) {
    return useQuery({
        queryKey: retargetingKeys.overview(from, to),
        queryFn: () => api<Overview>(`/retargeting/overview?from=${from}&to=${to}`),
        placeholderData: keepPreviousData,
    });
}

export function useCampaigns() {
    return useQuery({
        queryKey: retargetingKeys.campaigns,
        queryFn: () => api<{ data: Campaign[] }>('/retargeting/campaigns').then((r) => r.data),
    });
}

export function useCampaign(id: number | null) {
    return useQuery({
        queryKey: retargetingKeys.campaign(id ?? 0),
        queryFn: () => api<Campaign>(`/retargeting/campaigns/${id}`),
        enabled: id !== null,
    });
}

export function useOptions() {
    return useQuery({ queryKey: retargetingKeys.options, queryFn: () => api<Options>('/retargeting/options'), staleTime: 60_000 });
}

/** The server's reach count for the builder's current fields; re-counted as they change. */
export function useReach(input: CampaignInput | null) {
    const body = input === null ? '' : JSON.stringify(input);
    return useQuery({
        queryKey: retargetingKeys.reach(body),
        queryFn: () => api<Reach>('/retargeting/reach', { method: 'POST', body }),
        enabled: input !== null,
        placeholderData: keepPreviousData,
    });
}

function useInvalidate() {
    const client = useQueryClient();
    return () => void client.invalidateQueries({ queryKey: retargetingKeys.all });
}

export function useSaveCampaign(id: number | null) {
    const invalidate = useInvalidate();
    return useMutation({
        mutationFn: (input: CampaignInput) =>
            api<Campaign>(id === null ? '/retargeting/campaigns' : `/retargeting/campaigns/${id}`, { method: id === null ? 'POST' : 'PUT', body: JSON.stringify(input) }),
        onSuccess: invalidate,
    });
}

export function useScheduleCampaign() {
    const invalidate = useInvalidate();
    return useMutation({
        mutationFn: (id: number) => api<Campaign>(`/retargeting/campaigns/${id}/schedule`, { method: 'POST' }),
        onSuccess: invalidate,
    });
}

export function usePauseCampaign() {
    const invalidate = useInvalidate();
    return useMutation({
        mutationFn: (id: number) => api<Campaign>(`/retargeting/campaigns/${id}/pause`, { method: 'POST' }),
        onSuccess: invalidate,
    });
}

export function useDeleteCampaign() {
    const invalidate = useInvalidate();
    return useMutation({
        mutationFn: (id: number) => api<void>(`/retargeting/campaigns/${id}`, { method: 'DELETE' }),
        onSuccess: invalidate,
    });
}

export function useTestSend() {
    return useMutation({ mutationFn: (input: TestInput) => api<TestResult>('/retargeting/test', { method: 'POST', body: JSON.stringify(input) }) });
}
