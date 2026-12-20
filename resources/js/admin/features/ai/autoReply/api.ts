import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { SaveKnowledgeEntryRequestInput, TestInboxAutoReplyRequestInput, UpdateInboxAutoReplyRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';
import { inboxKeys } from '@/features/inbox/api';

/** Integrations › AI › Auto-reply (Figma B · 45). The whole settings document, with 7-day stats and what the viewer may change. */
export type AutoReplySettings = Schema<'InboxAutoReplySettings'>;
export type AutoReplyInput = UpdateInboxAutoReplyRequestInput;
export type AutoReplyTest = Schema<'InboxAutoReplyTest'>;

export const autoReplyKey = ['ai', 'auto-reply'] as const;
const PATH = '/settings/inbox-auto-reply';

/** GET (settings.view). */
export function useAutoReplySettings(enabled: boolean) {
    return useQuery({ queryKey: autoReplyKey, queryFn: () => api<AutoReplySettings>(PATH), enabled });
}

/** PUT (settings.manage_integrations). */
export function useSaveAutoReply() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: AutoReplyInput) => api<AutoReplySettings>(PATH, { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (next) => {
            client.setQueryData(autoReplyKey, next);
            // Every conversation's AI state depends on it.
            void client.invalidateQueries({ queryKey: inboxKeys.all });
        },
    });
}

/** POST /settings/inbox-auto-reply/test — a dry run: never sends or stores a message (settings.manage_integrations). */
export function useAutoReplyTest() {
    return useMutation({
        mutationFn: (input: TestInboxAutoReplyRequestInput) => api<AutoReplyTest>(`${PATH}/test`, { method: 'POST', body: JSON.stringify(input) }),
    });
}

/** The knowledge base: the owner's articles the AI answers from. Read settings.view; write settings.manage_integrations. */
export type KnowledgeEntry = Schema<'InboxKnowledgeEntry'>;
export type KnowledgeInput = SaveKnowledgeEntryRequestInput;
export const knowledgeKey = ['ai', 'auto-reply', 'knowledge'] as const;

export function useKnowledge(enabled: boolean) {
    return useQuery({ queryKey: knowledgeKey, queryFn: () => api<{ data: KnowledgeEntry[] }>(`${PATH}/knowledge`).then((r) => r.data), enabled });
}

function useKnowledgeMutation<T>(request: (input: T) => Promise<unknown>) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: request,
        onSuccess: () => {
            void client.invalidateQueries({ queryKey: knowledgeKey });
            // The Knowledge sources card counts the active articles.
            void client.invalidateQueries({ queryKey: autoReplyKey, exact: true });
        },
    });
}

export const useSaveKnowledge = () =>
    useKnowledgeMutation(({ id, input }: { id: number | null; input: KnowledgeInput }) =>
        api<KnowledgeEntry>(id === null ? `${PATH}/knowledge` : `${PATH}/knowledge/${id}`, { method: id === null ? 'POST' : 'PUT', body: JSON.stringify(input) }),
    );

export const useDeleteKnowledge = () => useKnowledgeMutation((id: number) => api<null>(`${PATH}/knowledge/${id}`, { method: 'DELETE' }));
