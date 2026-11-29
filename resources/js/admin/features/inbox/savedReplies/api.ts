import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type {
    AddSavedReplyTriggerRequestInput,
    AddUnansweredQuestionToReplyRequestInput,
    MatchSavedReplyRequestInput,
    SaveSavedReplyRequestInput,
    SendSavedReplyRequestInput,
    UpdateInboxWelcomeRequestInput,
} from '@toymart/api-types/zod';
import { ApiError, api, apiLocale, csrfToken, isProblem } from '@/lib/api';
import { inboxKeys, type InboxMessage } from '../api';

/** A saved reply as written, blanks still `{key}` (Figma B · 48). */
export type SavedReply = Schema<'InboxSavedReply'>;
/** A saved reply filled in by the server for one conversation (the `/` picker, B · 49). */
export type RenderedSavedReply = Schema<'InboxRenderedSavedReply'>;
/** The POST/PUT body — generated from the FormRequest (rule 27). */
export type SavedReplyInput = SaveSavedReplyRequestInput;
export type SendSavedReplyInput = SendSavedReplyRequestInput;
/** The free-answer tester's verdict (F2). */
export type SavedReplyMatch = Schema<'InboxSavedReplyMatch'>;
/** The welcome message (F3): a shared saved reply sent free on a customer's first message, or after a quiet gap. */
export type WelcomeSettings = Schema<'InboxWelcomeSettings'>;
export type WelcomeInput = UpdateInboxWelcomeRequestInput;
export type BlankGroup = 'customer' | 'shop' | 'order';
/** A blank a text may name, `{key}`. `example`: the shop's current value (shop blanks only). */
export type Blank = { key: string; group: BlankGroup; example: string | null };
export type SavedReplyList = { data: SavedReply[]; meta: { can_manage_shared: boolean; can_create_own: boolean } };
/** F4: a customer question no saved reply answered for free, with its latest wording. */
export type UnansweredQuestion = Schema<'InboxUnansweredQuestion'>;
export type UnansweredList = { data: UnansweredQuestion[]; meta: { can_manage: boolean } };
/** F4: after a saved-reply send, the server's offer to add the customer's message to that reply as a line. */
export type TeachOffer = Schema<'InboxSavedReplyTeachOffer'>;
export type SendSavedReplyResult = { data: InboxMessage[]; meta?: { teach?: TeachOffer | null } };
/** F1b: a voice note or video uploaded (or recorded) for saved replies. Photos come from the media library. */
export type InboxMediaFile = Schema<'InboxMediaFile'>;
export type MediaChannels = InboxMediaFile['channels'];

/** The pattern of a blank in a body — the server's ReplyBlank::PATTERN. */
export const BLANK = /\{([a-z_]+)\}/g;
export const MAX_BODY = 1000;
export const MAX_MESSAGES = 5;
export const MAX_PRODUCTS = 3;
/** F1b: photos, videos and voice notes per reply (SavedReply::MAX_MEDIA). */
export const MAX_MEDIA = 3;
/** The longest voice note the recorder keeps (config inbox.media.max_seconds). */
export const MAX_RECORD_SECONDS = 300;

export const savedReplyKeys = {
    all: ['inbox', 'saved-replies'] as const,
    list: (archived: boolean) => ['inbox', 'saved-replies', 'list', archived] as const,
    blanks: ['inbox', 'saved-replies', 'blanks'] as const,
    welcome: ['inbox', 'welcome'] as const,
    picker: (conversationId: number, search: string) => ['inbox', 'saved-replies', 'picker', conversationId, search] as const,
    unanswered: ['inbox', 'saved-replies', 'unanswered'] as const,
    suggestions: (conversationId: number, lastMessageAt: string | null) => ['inbox', 'saved-replies', 'suggestions', conversationId, lastMessageAt] as const,
};

/** Every reply the viewer may see — the team's and their own. Folder and scope are filtered on screen. */
export function useSavedReplies(archived: boolean) {
    return useQuery({
        queryKey: savedReplyKeys.list(archived),
        queryFn: () => api<SavedReplyList>(`/inbox/saved-replies${archived ? '?filter[archived]=1' : ''}`),
    });
}

export function useBlanks(enabled = true) {
    return useQuery({
        queryKey: savedReplyKeys.blanks,
        queryFn: () => api<{ data: Blank[] }>('/inbox/saved-replies/blanks').then((r) => r.data),
        enabled,
        staleTime: 60_000,
    });
}

export function useSaveSavedReply() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ id, input }: { id: number | null; input: SavedReplyInput }) =>
            api<SavedReply>(id === null ? '/inbox/saved-replies' : `/inbox/saved-replies/${id}`, { method: id === null ? 'POST' : 'PUT', body: JSON.stringify(input) }),
        onSuccess: () => void client.invalidateQueries({ queryKey: savedReplyKeys.all }),
    });
}

export function useArchiveSavedReply() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ id, restore }: { id: number; restore: boolean }) => api<SavedReply>(`/inbox/saved-replies/${id}/${restore ? 'restore' : 'archive'}`, { method: 'POST' }),
        onSuccess: () => void client.invalidateQueries({ queryKey: savedReplyKeys.all }),
    });
}

/** F2 tester: would this customer message get a free answer? Sends nothing. */
export function useMatchSavedReply() {
    return useMutation({
        mutationFn: (input: MatchSavedReplyRequestInput) => api<SavedReplyMatch>('/inbox/saved-replies/match', { method: 'POST', body: JSON.stringify(input) }),
    });
}

/** The welcome message settings (F3). */
export function useWelcome() {
    return useQuery({ queryKey: savedReplyKeys.welcome, queryFn: () => api<WelcomeSettings>('/inbox/welcome') });
}

export function useSaveWelcome() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: WelcomeInput) => api<WelcomeSettings>('/inbox/welcome', { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (data) => {
            client.setQueryData(savedReplyKeys.welcome, data);
            void client.invalidateQueries({ queryKey: savedReplyKeys.welcome });
        },
    });
}

/** The `/` picker: up to 8 replies, best match first, each filled in by the server for this conversation. */
export function usePickerReplies(conversationId: number, search: string, enabled: boolean) {
    return useQuery({
        queryKey: savedReplyKeys.picker(conversationId, search),
        queryFn: () =>
            api<{ data: RenderedSavedReply[] }>(`/inbox/conversations/${conversationId}/saved-replies${search ? `?filter[search]=${encodeURIComponent(search)}` : ''}`).then((r) => r.data),
        enabled,
        placeholderData: keepPreviousData,
    });
}

/** Sends the composer's text as one reply, then the saved reply's product cards (202). */
export function useSendSavedReply(conversationId: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ id, input }: { id: number; input: SendSavedReplyInput }) =>
            api<SendSavedReplyResult>(`/inbox/conversations/${conversationId}/saved-replies/${id}/send`, { method: 'POST', body: JSON.stringify(input) }),
        onSuccess: () => {
            void client.invalidateQueries({ queryKey: inboxKeys.messages(conversationId) });
            void client.invalidateQueries({ queryKey: inboxKeys.detail(conversationId) });
            void client.invalidateQueries({ queryKey: inboxKeys.lists });
            void client.invalidateQueries({ queryKey: savedReplyKeys.all });
        },
    });
}

/**
 * F1b: uploads a voice note or video (multipart; the browser sets the boundary). The server checks the type by
 * content and answers which channels take it. Same RFC 9457 errors as `api()`.
 */
export function useUploadMediaFile() {
    return useMutation({
        mutationFn: async ({ kind, file, durationMs, recorded }: { kind: InboxMediaFile['kind']; file: Blob; durationMs?: number | null; recorded?: boolean }) => {
            const body = new FormData();
            body.append('kind', kind);
            body.append('file', file, file instanceof File ? file.name : `voice-note.${extensionOf(file.type)}`);
            if (durationMs != null) body.append('duration_ms', String(Math.round(durationMs)));
            if (recorded) body.append('recorded', '1');
            const response = await fetch('/api/v1/admin/inbox/saved-replies/media-files', {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Accept-Language': apiLocale(), 'X-XSRF-TOKEN': csrfToken() },
            });
            const payload: unknown = await response.json().catch(() => null);
            if (!response.ok) {
                throw new ApiError(response.status, isProblem(payload) ? payload : { type: 'about:blank', title: response.statusText || 'Upload failed', status: response.status });
            }
            return payload as InboxMediaFile;
        },
    });
}

/** The file extension the server would store for a recording's MIME type (for the upload's file name only). */
export function extensionOf(mime: string): string {
    const base = mime.split(';')[0]?.trim() ?? '';
    if (base === 'audio/mp4' || base === 'audio/x-m4a') return 'm4a';
    if (base === 'audio/ogg') return 'ogg';
    if (base === 'audio/webm') return 'webm';
    if (base === 'audio/mpeg') return 'mp3';
    return 'bin';
}

/** The channels a file cannot be sent on, in a fixed order. */
export function blockedChannels(channels: MediaChannels): (keyof MediaChannels)[] {
    return (['whatsapp', 'messenger', 'instagram', 'live_chat'] as const).filter((c) => !channels[c]);
}

/** F4: the questions no saved reply answered for free in the last 30 days, most asked first (top 50). */
export function useUnansweredQuestions(enabled = true) {
    return useQuery({
        queryKey: savedReplyKeys.unanswered,
        queryFn: () => api<UnansweredList>('/inbox/unanswered-questions'),
        enabled,
    });
}

/** Takes a question off the list; it comes back if customers keep asking (204). */
export function useDismissQuestion() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (id: number) => api<void>(`/inbox/unanswered-questions/${id}/dismiss`, { method: 'POST' }),
        onSuccess: () => void client.invalidateQueries({ queryKey: savedReplyKeys.unanswered }),
    });
}

/** Adds a question's wording as an exact line of a shared reply; the question leaves the list. */
export function useAddQuestionToReply() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ id, input }: { id: number; input: AddUnansweredQuestionToReplyRequestInput }) =>
            api<SavedReply>(`/inbox/unanswered-questions/${id}/add-to-reply`, { method: 'POST', body: JSON.stringify(input) }),
        onSuccess: () => void client.invalidateQueries({ queryKey: savedReplyKeys.all }),
    });
}

/** Adds one exact line to a shared reply (the composer's teach banner). */
export function useAddTriggerLine() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ id, input }: { id: number; input: AddSavedReplyTriggerRequestInput }) =>
            api<SavedReply>(`/inbox/saved-replies/${id}/triggers`, { method: 'POST', body: JSON.stringify(input) }),
        onSuccess: () => void client.invalidateQueries({ queryKey: savedReplyKeys.all }),
    });
}

/** F4: up to 3 saved replies sharing words with the customer's latest messages, filled in for this chat (free, no AI). */
export function useSuggestedReplies(conversationId: number, lastMessageAt: string | null, enabled: boolean) {
    return useQuery({
        queryKey: savedReplyKeys.suggestions(conversationId, lastMessageAt),
        queryFn: () => api<{ data: RenderedSavedReply[] }>(`/inbox/conversations/${conversationId}/saved-reply-suggestions`).then((r) => r.data),
        enabled,
        staleTime: 30_000,
    });
}

/** The parts of a body: plain text and `{key}` blanks — for the editor preview and the list's first-message column. */
export function splitBlanks(body: string): { text: string; blank: string | null }[] {
    const parts: { text: string; blank: string | null }[] = [];
    let last = 0;
    for (const m of body.matchAll(BLANK)) {
        const start = m.index ?? 0;
        if (start > last) parts.push({ text: body.slice(last, start), blank: null });
        parts.push({ text: m[0], blank: m[1] ?? null });
        last = start + m[0].length;
    }
    if (last < body.length) parts.push({ text: body.slice(last), blank: null });
    return parts;
}
