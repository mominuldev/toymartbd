import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { RevertCmsLayoutRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';
import type { LayoutDraftState, LockState, SaveDraftInput } from './editor/types';

/*
 * Section builder client — docs/api/cms-blocks.md. One client for every layout: the homepage
 * (`/content/home`) and each static page (`/content/pages/{id}/layout`, owner decision
 * 2026-11-16) share the same endpoints and shapes under their own base path. Shapes come from the
 * OpenAPI document (rule 27). A block's `content` is per-type JSON whose schema lives server-side
 * (App\Domain\Content\Blocks\Schemas); `content.ts` narrows it for the settings forms, and the
 * server's 422 `errors[]` (`content.slides.0.headline` …) are shown against the fields.
 */

export type CmsBlock = Schema<'CmsBlock'>;
export type BlockType = CmsBlock['type'];
export type CmsLayoutVersion = Schema<'CmsLayoutVersion'>;
export type CmsPreviewToken = Schema<'CmsPreviewToken'>;
export type CmsHomeDraft = Omit<Schema<'CmsHomeDraft'>, 'blocks' | 'live'> & { blocks: CmsBlock[]; live: CmsLayoutVersion | null };

/** Where a layout's endpoints live: the homepage, or one static page. */
export type LayoutBase = '/content/home' | `/content/pages/${number}/layout`;

export const homeLayout: LayoutBase = '/content/home';

export function pageLayout(pageId: number): LayoutBase {
    return `/content/pages/${pageId}/layout`;
}

/** Each layout has its own cache (also used by the publishing panels), so the homepage and a page never share a draft. */
export const layoutKeys = {
    draft: (base: LayoutBase) => ['content-layout', base, 'draft'] as const,
    versions: (base: LayoutBase) => ['content-layout', base, 'versions'] as const,
    previewToken: (base: LayoutBase, locale: 'en' | 'bn') => ['content-layout', base, 'preview-token', locale] as const,
};

export function useLayoutDraft(base: LayoutBase) {
    return useQuery({ queryKey: layoutKeys.draft(base), queryFn: () => api<CmsHomeDraft>(base) });
}

export function useLayoutVersions(base: LayoutBase, enabled: boolean) {
    return useQuery({ queryKey: layoutKeys.versions(base), queryFn: () => api<{ data: CmsLayoutVersion[] }>(`${base}/versions`).then((b) => b.data), enabled });
}

/**
 * The draft the builder starts from. Always read again on opening: starting from a cached copy
 * would make the first save a conflict. Use the data only once `isFetchedAfterMount`.
 */
export function useEditorDraft(base: LayoutBase) {
    return useQuery({ queryKey: layoutKeys.draft(base), queryFn: () => loadDraft(base), refetchOnMount: 'always', refetchOnReconnect: false });
}

export function loadDraft(base: LayoutBase): Promise<LayoutDraftState> {
    return api<LayoutDraftState>(base);
}

/**
 * Autosave's write: the whole ordered draft against the version it was made on. The answer
 * replaces the cached draft, so saved_at, media and video lengths follow; the sections on screen
 * are the editor's own (editor/useLayoutEditor) and never come from here.
 */
export function useSaveDraft(base: LayoutBase) {
    return useMutation({ mutationFn: (input: SaveDraftInput) => api<LayoutDraftState>(`${base}/draft`, { method: 'PUT', body: JSON.stringify(input) }) });
}

/** One heartbeat of the editing lock; `force` takes it over. */
export function postLock(base: LayoutBase, input: { token: string; force?: boolean }): Promise<LockState> {
    return api<LockState>(`${base}/lock`, { method: 'POST', body: JSON.stringify(input) });
}

/** `keepalive` lets it finish while the tab closes. */
export function releaseLock(base: LayoutBase, token: string): Promise<void> {
    return api<void>(`${base}/lock`, { method: 'DELETE', body: JSON.stringify({ token }), keepalive: true });
}

/** Reverting changes the draft's status (a pending schedule too) and the history. */
function useRefetchLayout(base: LayoutBase) {
    const client = useQueryClient();
    return () => {
        void client.invalidateQueries({ queryKey: layoutKeys.draft(base) });
        void client.invalidateQueries({ queryKey: layoutKeys.versions(base) });
    };
}

export function useRevert(base: LayoutBase) {
    const refetch = useRefetchLayout(base);
    return useMutation({
        mutationFn: ({ versionId, ...input }: RevertCmsLayoutRequestInput & { versionId: number }) =>
            api<CmsLayoutVersion | CmsHomeDraft>(`${base}/versions/${versionId}/revert`, { method: 'POST', body: JSON.stringify(input) }),
        // Also after a failure: somebody else may have saved or published.
        onSettled: refetch,
    });
}

/** Mints a one-off preview token + URL, for a preview opened outside the builder (the Pages row menu). */
export function useIssuePreview() {
    return useMutation({
        mutationFn: ({ base, locale }: { base: LayoutBase; locale: 'en' | 'bn' }) =>
            api<CmsPreviewToken>(`${base}/preview-token`, { method: 'POST', body: JSON.stringify({ locale }) }),
    });
}

/** A fresh preview token + URL. Tokens live 10 minutes; the builder re-mints one every 8. */
export function usePreviewToken(base: LayoutBase, locale: 'en' | 'bn', enabled: boolean) {
    return useQuery({
        queryKey: layoutKeys.previewToken(base, locale),
        queryFn: () => api<CmsPreviewToken>(`${base}/preview-token`, { method: 'POST', body: JSON.stringify({ locale }) }),
        enabled,
        staleTime: 8 * 60 * 1000,
        refetchInterval: 8 * 60 * 1000,
        // The interval rests in a background tab, so a return to the tab renews an old token.
        refetchOnWindowFocus: true,
        // A language chosen again later must not open with the expired token of the first time.
        gcTime: 0,
    });
}
