import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { UpdateLiveChatSettingsRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';
import { integrationKeys } from '@/features/integrations/api';

/** Integrations › Live chat (Figma B · 56, docs/api/live-chat.md). */
export type LiveChatSettings = Schema<'LiveChatSettings'>;
export type LiveChatSettingsInput = UpdateLiveChatSettingsRequestInput;

export const liveChatSettingsKey = ['settings', 'live-chat'] as const;
const PATH = '/settings/live-chat';

/** GET (settings.view). */
export function useLiveChatSettings(enabled: boolean) {
    return useQuery({ queryKey: liveChatSettingsKey, queryFn: () => api<LiveChatSettings>(PATH), enabled });
}

/** PUT (settings.manage_integrations) — the whole screen, audited. */
export function useSaveLiveChatSettings() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: LiveChatSettingsInput) => api<LiveChatSettings>(PATH, { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (next) => {
            client.setQueryData(liveChatSettingsKey, next);
            // The Integrations hub row and the Auto-reply live-chat switch read the same settings.
            void client.invalidateQueries({ queryKey: integrationKeys.all });
            void client.invalidateQueries({ queryKey: ['ai', 'auto-reply'] });
        },
    });
}
