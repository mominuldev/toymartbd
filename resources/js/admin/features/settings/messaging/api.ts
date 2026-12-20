import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { SendTestSmsRequestInput, UpdateInboxChannelSettingsRequestInput, UpdateMessagingSettingsRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';
import { integrationKeys } from '@/features/integrations/api';

/** What GET returns: effective values; secrets only as set / source / last-4 hint, never the value. */
export type MessagingSettings = Schema<'MessagingSettings'>;
export type SmsTestResult = Schema<'SmsTestResult'>;
export type SmsBalance = Schema<'SmsBalance'>;
/** The PUT body — the generated request type, never a hand-written copy (rule 27). */
export type MessagingSettingsInput = UpdateMessagingSettingsRequestInput;
export type SmsTestInput = SendTestSmsRequestInput;

/** Drivers the owner can pick here. `sms_net_bd` is an unverified env-only skeleton. */
export const smsDrivers = ['log', 'null', 'reve'] as const;
export type SmsDriver = (typeof smsDrivers)[number];

/** WhatsApp notification drivers selectable here; `null` stays env-only. */
export const whatsAppDrivers = ['log', 'cloud'] as const;
export type WhatsAppDriver = (typeof whatsAppDrivers)[number];
export const isWhatsAppDriver = (value: string): value is WhatsAppDriver => (whatsAppDrivers as readonly string[]).includes(value);

const key = ['settings', 'messaging'] as const;
const balanceKey = ['settings', 'messaging', 'balance'] as const;

export function useMessagingSettings(enabled: boolean) {
    return useQuery({ queryKey: key, queryFn: () => api<MessagingSettings>('/settings/messaging'), enabled });
}

export function useSaveMessagingSettings() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (input: MessagingSettingsInput) => api<MessagingSettings>('/settings/messaging', { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (saved) => {
            client.setQueryData(key, saved);
            // New credentials or a new provider: the balance shown may no longer be theirs.
            void client.invalidateQueries({ queryKey: balanceKey });
        },
    });
}

/**
 * The provider's balance, read live by the server (it never stores it). Not retried: the
 * endpoint is rate-limited and a failure is shown as itself, with a Refresh button.
 */
export function useSmsBalance(enabled: boolean) {
    return useQuery({
        queryKey: balanceKey,
        queryFn: () => api<SmsBalance>('/settings/messaging/balance'),
        enabled,
        staleTime: 60_000,
        retry: false,
        refetchOnWindowFocus: false,
    });
}

/** One real SMS through the configured driver; the server decides acceptance, segments and cost. */
export function useSendTestSms() {
    return useMutation({
        mutationFn: (input: SmsTestInput) => api<SmsTestResult>('/settings/messaging/test', { method: 'POST', body: JSON.stringify(input) }),
    });
}

/* Messenger utility messages — order updates on the Page, made from the WhatsApp copy. */

export type MessengerTemplateRow = Schema<'MessengerTemplateRow'>;
export type MessengerTemplateSync = Schema<'MessengerTemplateSync'>;

const messengerTemplatesKey = ['settings', 'messaging', 'messenger-templates'] as const;

export function useMessengerTemplates(enabled: boolean) {
    return useQuery({
        queryKey: messengerTemplatesKey,
        queryFn: () => api<{ data: MessengerTemplateRow[] }>('/settings/messaging/messenger-templates').then((r) => r.data),
        enabled,
    });
}

/** "Sync to Messenger": creates missing templates on the Page and re-reads the rest (rate-limited). */
export function useSyncMessengerTemplates() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: () => api<MessengerTemplateSync>('/settings/messaging/messenger-templates/sync', { method: 'POST' }),
        onSettled: () => void client.invalidateQueries({ queryKey: messengerTemplatesKey }),
    });
}

/* Inbox channels (WhatsApp Cloud API, Messenger) — `/settings/inbox-channels`, same permission. */

export type InboxChannelSettings = Schema<'InboxChannelSettings'>;
export type InboxChannelCredentials = Schema<'InboxChannelCredentials'>;
/** The PUT body — generated from the FormRequest (rule 27). */
export type InboxChannelSettingsInput = UpdateInboxChannelSettingsRequestInput;

const inboxKey = ['settings', 'inbox-channels'] as const;

export function useInboxChannelSettings(enabled: boolean) {
    return useQuery({ queryKey: inboxKey, queryFn: () => api<InboxChannelSettings>('/settings/inbox-channels'), enabled });
}

export function useSaveInboxChannelSettings() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (input: InboxChannelSettingsInput) => api<InboxChannelSettings>('/settings/inbox-channels', { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (saved) => {
            client.setQueryData(inboxKey, saved);
            // The Integrations hub reads the same readiness.
            void client.invalidateQueries({ queryKey: integrationKeys.all });
        },
    });
}

export type InboxChannelTestResult = Schema<'InboxChannelTestResult'>;

/** "Test connection": one read-only Meta call with the SAVED credentials; the card then shows `last_check`. */
export function useTestInboxChannel() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (channel: 'whatsapp' | 'messenger' | 'instagram') => api<InboxChannelTestResult>(`/settings/inbox-channels/${channel}/test`, { method: 'POST' }),
        onSuccess: () => void client.invalidateQueries({ queryKey: inboxKey }),
    });
}
