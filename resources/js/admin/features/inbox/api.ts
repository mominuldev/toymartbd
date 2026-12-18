import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { AssignConversationRequestInput, SendInboxFileRequestInput, SendInboxReplyRequestInput, SendInboxTemplateRequestInput, SendQuickReplyRequestInput, StoreInboxNoteRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';
import { useLivePollInterval } from '@/lib/realtime';

/**
 * F5 added `not_customer` and `last_inbound_at` to the row. They are optional here only so fixtures
 * written before F5 still type-check; the server always sends both.
 */
type F5Fields = 'not_customer' | 'last_inbound_at';
type WithOptionalF5<T extends Record<F5Fields, unknown>> = Omit<T, F5Fields> & Partial<Pick<T, F5Fields>>;
export type Conversation = WithOptionalF5<Schema<'InboxConversation'>>;
export type ConversationDetail = WithOptionalF5<Schema<'InboxConversationDetail'>>;
/** F1c added these two; optional only so fixtures written before it still type-check (the server always sends both). */
type F1cFields = 'caption' | 'inbound_media';
export type InboxMessage = Omit<Schema<'InboxMessage'>, F1cFields> & Partial<Pick<Schema<'InboxMessage'>, F1cFields>>;
export type Channel = Conversation['channel'];
export type ConversationStatus = Conversation['status'];
export type InboxCustomer = NonNullable<ConversationDetail['customer']>;
export type InboxTemplate = Schema<'InboxTemplate'>;
/** What staff may send now — decided by the server (open, human_agent, template_only, closed). */
export type ReplyState = Conversation['reply']['state'];
/** The POST bodies — generated from the FormRequests (rule 27). */
export type ReplyInput = SendInboxReplyRequestInput;
export type FileInput = SendInboxFileRequestInput;
export type NoteInput = StoreInboxNoteRequestInput;
export type AssignInput = AssignConversationRequestInput;
export type QuickReplyInput = SendQuickReplyRequestInput;
export type TemplateInput = SendInboxTemplateRequestInput;

/** A free-form reply is allowed (inside the window, or the Messenger / Instagram human-agent period). */
export const canReplyFreely = (state: ReplyState): boolean => state === 'open' || state === 'human_agent';

/** The list tabs (F5). The server also accepts `all` and `needs_human` (= waiting) for v1 clients. */
export const views = ['waiting', 'unread', 'mine', 'open', 'done'] as const;
export type View = (typeof views)[number];
export const defaultView: View = 'waiting';
/** What `filter[view]` accepts: the tabs plus the v1 values (`needs_human` = waiting). */
export type ApiView = View | 'all' | 'needs_human';
export const channels: Channel[] = ['whatsapp', 'messenger', 'instagram', 'live_chat', 'web_form'];
/** Inbound only (the storefront Contact page form): staff answer by WhatsApp or a call. */
export const isWebForm = (channel: Channel): boolean => channel === 'web_form';
export const statuses: ConversationStatus[] = ['open', 'resolved'];

/** Every filter is a server allowlist (rule 16); the browser computes nothing (rule 1). */
export type InboxFilters = { view: ApiView; channel: Channel | ''; status: ConversationStatus | ''; search: string };

type CursorMeta = { next_cursor: string | null; prev_cursor: string | null; per_page: number };
/** `meta.counts` has every tab, plus the v1 keys `all` and `needs_human`. */
export type ConversationPage = { data: Conversation[]; meta: CursorMeta & { counts: Record<ApiView, number> } };
export type MessagePage = { data: InboxMessage[]; meta: CursorMeta };
export type Assignee = { id: number; name: string };

export const inboxKeys = {
    all: ['inbox'] as const,
    lists: ['inbox', 'list'] as const,
    list: (f: InboxFilters) => ['inbox', 'list', f] as const,
    detail: (id: number) => ['inbox', 'detail', id] as const,
    messages: (id: number) => ['inbox', 'messages', id] as const,
    assignees: ['inbox', 'assignees'] as const,
    templates: (id: number) => ['inbox', 'templates', id] as const,
};

export function conversationsPath(f: InboxFilters, cursor?: string | null): string {
    const params = new URLSearchParams();
    params.set('filter[view]', f.view);
    if (f.channel) params.set('filter[channel]', f.channel);
    if (f.status) params.set('filter[status]', f.status);
    if (f.search) params.set('filter[search]', f.search);
    if (cursor) params.set('cursor', cursor);
    const text = params.toString();
    return `/inbox/conversations${text ? `?${text}` : ''}`;
}

/** Polled every 30 s — or pushed live over Reverb, with a 5-minute safety poll (features/inbox/live.ts). */
export function useConversations(filters: InboxFilters) {
    const refetchInterval = useLivePollInterval(30_000);
    return useInfiniteQuery({
        queryKey: inboxKeys.list(filters),
        queryFn: ({ pageParam }) => api<ConversationPage>(conversationsPath(filters, pageParam)),
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.meta.next_cursor,
        refetchInterval,
    });
}

export function useConversation(id: number) {
    // A live-chat visitor's presence, page and typing change by the second: poll that thread like
    // the messages (a Reverb push still refetches it at once).
    const liveChatInterval = useLivePollInterval(15_000);
    return useQuery({
        queryKey: inboxKeys.detail(id),
        queryFn: () => api<ConversationDetail>(`/inbox/conversations/${id}`),
        enabled: Number.isInteger(id) && id > 0,
        refetchInterval: (query) => (query.state.data?.channel === 'live_chat' ? liveChatInterval : false),
    });
}

/** Newest first from the API; the thread reverses each page for display. */
export function useMessages(id: number) {
    const refetchInterval = useLivePollInterval(15_000);
    return useInfiniteQuery({
        queryKey: inboxKeys.messages(id),
        queryFn: ({ pageParam }) => api<MessagePage>(`/inbox/conversations/${id}/messages${pageParam ? `?cursor=${encodeURIComponent(pageParam)}` : ''}`),
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.meta.next_cursor,
        enabled: Number.isInteger(id) && id > 0,
        refetchInterval,
    });
}

export function useAssignees(enabled: boolean) {
    return useQuery({
        queryKey: inboxKeys.assignees,
        queryFn: () => api<{ data: Assignee[] }>('/inbox/assignees').then((r) => r.data),
        enabled,
        staleTime: 5 * 60_000,
    });
}

function useInboxMutation<TInput, TResult>(id: number, request: (input: TInput) => Promise<TResult>) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: request,
        onSuccess: (result) => {
            if (result && typeof result === 'object' && 'window' in result) client.setQueryData(inboxKeys.detail(id), result);
            void client.invalidateQueries({ queryKey: inboxKeys.messages(id) });
            void client.invalidateQueries({ queryKey: inboxKeys.detail(id) });
            void client.invalidateQueries({ queryKey: inboxKeys.lists });
        },
    });
}

const post = (body?: unknown): RequestInit => ({ method: 'POST', ...(body === undefined ? {} : { body: JSON.stringify(body) }) });

export const useSendReply = (id: number) => useInboxMutation(id, (input: ReplyInput) => api<InboxMessage>(`/inbox/conversations/${id}/messages`, post(input)));
/** F1c: a one-off file, with an optional text sent before it. */
export const useSendFile = (id: number) => useInboxMutation(id, (input: FileInput) => api<{ data: InboxMessage[] }>(`/inbox/conversations/${id}/files`, post(input)));
export const useAddNote = (id: number) => useInboxMutation(id, (input: NoteInput) => api<InboxMessage>(`/inbox/conversations/${id}/notes`, post(input)));
export const useQuickReply = (id: number) => useInboxMutation(id, (input: QuickReplyInput) => api<InboxMessage>(`/inbox/conversations/${id}/quick-replies`, post(input)));
export const useAssign = (id: number) => useInboxMutation(id, (input: AssignInput) => api<ConversationDetail>(`/inbox/conversations/${id}/assign`, post(input)));
export const useSendTemplate = (id: number) => useInboxMutation(id, (input: TemplateInput) => api<InboxMessage>(`/inbox/conversations/${id}/template`, post(input)));
/** The chat's AI controls (Figma B · 46): `{mode: auto|off}`, Take over, Hand back — inbox.reply. */
export const useSetAiMode = (id: number) => useInboxMutation(id, (mode: 'auto' | 'off') => api<ConversationDetail>(`/inbox/conversations/${id}/ai`, post({ mode })));
export const useTakeOver = (id: number) => useInboxMutation(id, () => api<ConversationDetail>(`/inbox/conversations/${id}/ai/take-over`, post()));
export const useHandBack = (id: number) => useInboxMutation(id, () => api<ConversationDetail>(`/inbox/conversations/${id}/ai/hand-back`, post()));
export type AiState = Conversation['ai']['state'];
export const useResolve = (id: number) => useInboxMutation(id, (resolve: boolean) => api<ConversationDetail>(`/inbox/conversations/${id}/${resolve ? 'resolve' : 'reopen'}`, post()));

/** Approved utility WhatsApp templates in the conversation's language (inbox.reply). Only fetched once the window has closed. */
export function useTemplates(id: number, enabled: boolean) {
    return useQuery({
        queryKey: inboxKeys.templates(id),
        queryFn: () => api<{ data: InboxTemplate[] }>(`/inbox/conversations/${id}/templates`).then((r) => r.data),
        enabled: enabled && Number.isInteger(id) && id > 0,
        staleTime: 60_000,
    });
}

/** "Mark unread" (F5, U): the unread count becomes at least 1 (inbox.view). */
export const useMarkUnread = (id: number) => useInboxMutation(id, () => api<ConversationDetail>(`/inbox/conversations/${id}/unread`, post()));
/** "Mark as not a customer" (true) / "Mark as a customer" — Undo (false); inbox.reply (F5). */
export const useNotCustomer = (id: number) =>
    useInboxMutation(id, (mark: boolean) => api<ConversationDetail>(`/inbox/conversations/${id}/not-customer`, { method: mark ? 'POST' : 'DELETE' }));

/**
 * Link a Messenger / Instagram chat to a customer by phone (or unlink it with `null`); needs
 * inbox.reply + customers.view. Linked chats get order updates as Messenger utility messages.
 */
export const useLinkCustomer = (id: number) =>
    useInboxMutation(id, (phone: string | null) =>
        api<ConversationDetail>(`/inbox/conversations/${id}/customer`, phone === null ? { method: 'DELETE' } : post({ phone })),
    );

/** Opening a thread clears its unread count (inbox.view). */
export function useMarkRead(id: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: () => api<ConversationDetail>(`/inbox/conversations/${id}/read`, post()),
        onSuccess: (detail) => {
            client.setQueryData(inboxKeys.detail(id), detail);
            void client.invalidateQueries({ queryKey: inboxKeys.lists });
        },
    });
}

/** Active products for the product card picker — the existing catalog list (catalog.view). */
export type ProductOption = Pick<Schema<'ProductListItem'>, 'id' | 'name' | 'name_bn' | 'image_url'>;
export function useProductOptions(search: string, enabled: boolean) {
    return useQuery({
        queryKey: ['inbox', 'products', search],
        queryFn: () => api<{ data: ProductOption[] }>(`/products?filter[status]=active${search ? `&filter[search]=${encodeURIComponent(search)}` : ''}`).then((r) => r.data.slice(0, 8)),
        enabled,
    });
}
