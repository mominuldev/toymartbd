import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { UpdateCommentRulesRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';

/** One Facebook or Instagram comment (F6). The server decided `outcome`; the phone only ever arrives masked. */
export type InboxComment = Schema<'InboxComment'>;
export type CommentOutcome = InboxComment['outcome'];
export type CommentRules = Schema<'InboxCommentRules'>;
/** The PUT body — generated from the FormRequest (rule 27). */
export type CommentRulesInput = UpdateCommentRulesRequestInput;
export type CommentPost = Schema<'InboxCommentPost'>;
export type CommentPlatform = InboxComment['platform'];
/** The platform filter: one platform, or both (`all` sends no `filter[platform]`). */
export type CommentPlatformFilter = CommentPlatform | 'all';
export const commentPlatformFilters: CommentPlatformFilter[] = ['all', 'facebook', 'instagram'];
export type CommentTab = 'to_check' | 'needs_you' | 'complaints' | 'removed' | 'all';
export const commentTabs: CommentTab[] = ['to_check', 'needs_you', 'complaints', 'removed', 'all'];
type CommentPage = {
    data: InboxComment[];
    meta: { per_page: number; next_cursor: string | null; counts: Record<CommentTab, number>; can_act: boolean; can_manage_rules: boolean };
};

export const commentKeys = {
    all: ['inbox', 'comments'] as const,
    list: (tab: CommentTab, platform: CommentPlatformFilter) => ['inbox', 'comments', 'list', tab, platform] as const,
    rules: ['inbox', 'comments', 'rules'] as const,
};

/**
 * One tab of the list, cursor-paginated by the server; `meta.counts` holds every tab's count —
 * for the chosen platform only when one is chosen.
 */
export function useComments(tab: CommentTab, platform: CommentPlatformFilter = 'all') {
    return useInfiniteQuery({
        queryKey: commentKeys.list(tab, platform),
        queryFn: ({ pageParam }) => {
            const params = new URLSearchParams({ 'filter[tab]': tab });
            if (platform !== 'all') params.set('filter[platform]', platform);
            if (pageParam) params.set('cursor', pageParam);
            return api<CommentPage>(`/inbox/comments?${params.toString()}`);
        },
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.meta.next_cursor,
        refetchInterval: 60_000,
    });
}

export type CommentAction = { kind: 'done' | 'hide' | 'unhide' | 'delete' } | { kind: 'reply'; text: string };

/** Done, reply publicly, hide, unhide or delete — the Graph call is queued by the server after commit. */
export function useCommentAction() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ id, action }: { id: number; action: CommentAction }) => {
            if (action.kind === 'delete') return api<InboxComment>(`/inbox/comments/${id}`, { method: 'DELETE' });
            if (action.kind === 'reply') return api<InboxComment>(`/inbox/comments/${id}/reply`, { method: 'POST', body: JSON.stringify({ text: action.text }) });
            return api<InboxComment>(`/inbox/comments/${id}/${action.kind}`, { method: 'POST' });
        },
        onSuccess: () => void client.invalidateQueries({ queryKey: commentKeys.all }),
    });
}

/** "Fix product": the product a post shows; null clears it. */
export function useSetPostProduct() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ postId, productId }: { postId: number; productId: number | null }) =>
            api<CommentPost>(`/inbox/comment-posts/${postId}/product`, { method: 'PUT', body: JSON.stringify({ product_id: productId }) }),
        onSuccess: () => void client.invalidateQueries({ queryKey: commentKeys.all }),
    });
}

export function useCommentRules() {
    return useQuery({ queryKey: commentKeys.rules, queryFn: () => api<CommentRules>('/inbox/comments/settings') });
}

export function useSaveCommentRules() {
    const client = useQueryClient();
    return useMutation({
        mutationFn: (input: CommentRulesInput) => api<CommentRules>('/inbox/comments/settings', { method: 'PUT', body: JSON.stringify(input) }),
        onSuccess: (data) => client.setQueryData(commentKeys.rules, data),
    });
}
