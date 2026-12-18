import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { SavedReply } from '../savedReplies/api';
import type { CommentRules, CommentTab, InboxComment } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const manager: Me = { ...viewer, id: 2, name: 'Mominul Islam', roles: ['manager'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'inbox.manage_saved_replies', 'catalog.view'] };
const viewerOnly: Me = { ...viewer, id: 4, name: 'Sadia Rahman', roles: ['viewer'], permissions: ['dashboard.view', 'inbox.view'] };

const comment = (c: Partial<InboxComment> & Pick<InboxComment, 'id' | 'outcome'>): InboxComment => ({
    platform: 'facebook',
    post: { id: 7, caption: 'নতুন এসেছে! LEGO Classic — কোড SJ-LEGO-11005 🧱 সীমিত স্টক, আজই অর্ডার করুন।', permalink: 'https://www.facebook.com/smartjuniorbd/posts/1', product: { id: 3, name: 'LEGO Classic 11005' }, product_source: 'caption' },
    is_reply: false,
    commenter_name: 'Nusrat Jahan',
    message: 'ডেলিভারি চার্জ কত?',
    commented_at: '2026-11-29T04:00:00Z',
    kind: 'question',
    status: 'answered',
    saved_reply: null,
    public_reply: null,
    private_replied: false,
    is_hidden: false,
    phone_masked: null,
    liked: false,
    removed: false,
    last_error: null,
    checked: null,
    can_act: true,
    ...c,
});

const lists: Record<CommentTab, InboxComment[]> = {
    to_check: [
        comment({ id: 1, outcome: 'answered_free', saved_reply: { id: 5, shortcut: 'delivery' }, public_reply: { text: 'Nusrat, ইনবক্স দেখুন', by: null, sent: true }, private_replied: true }),
        comment({ id: 2, outcome: 'thanked', kind: 'praise', message: 'Mashallah ❤️' }),
        comment({ id: 3, outcome: 'hidden_phone', status: 'hidden', is_hidden: true, message: 'অর্ডার করব 018****5678', phone_masked: '018****5678' }),
        comment({ id: 4, outcome: 'needs_you', status: 'needs_you', commenter_name: null, message: 'Eta ki 3 bochorer baccha khelte parbe?' }),
    ],
    needs_you: [comment({ id: 4, outcome: 'needs_you', status: 'needs_you', commenter_name: null, message: 'Eta ki 3 bochorer baccha khelte parbe?' })],
    complaints: [comment({ id: 5, outcome: 'hidden_complaint', status: 'hidden', kind: 'complaint', is_hidden: true, message: 'Fake page' })],
    removed: [comment({ id: 6, outcome: 'hidden_blocked', status: 'hidden', kind: 'junk', is_hidden: true, message: 'spam link' })],
    all: [],
};
const counts = { to_check: 4, needs_you: 1, complaints: 1, removed: 3, all: 6 };

/** Instagram commenters are usernames; the private reply goes as an Instagram message; Instagram has no like. */
const instagramComments: InboxComment[] = [
    comment({
        id: 11,
        platform: 'instagram',
        post: { id: 9, caption: null, permalink: 'https://www.instagram.com/p/C0abc/', product: null, product_source: null },
        commenter_name: 'nusrat.jahan',
        outcome: 'answered_free',
        saved_reply: { id: 5, shortcut: 'delivery' },
        public_reply: { text: '@nusrat.jahan ইনবক্স দেখুন', by: null, sent: true },
        private_replied: true,
    }),
    comment({ id: 12, platform: 'instagram', post: { id: 9, caption: null, permalink: null, product: null, product_source: null }, commenter_name: null, outcome: 'waiting', status: 'to_check', message: 'price?' }),
];

const rules: CommentRules = { thank_praise: true, hide_phone: true, blocked_words: ['spam'], blocked_action: 'hide', complaints: 'hide', like_comments: false, can_update: true };

function commentsApi(me: Me) {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const parsed = new URL(url, 'http://x');
        const path = parsed.pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/inbox/comments' && method === 'GET') {
            const tab = (parsed.searchParams.get('filter[tab]') ?? 'to_check') as CommentTab;
            const platform = parsed.searchParams.get('filter[platform]');
            const can = me.permissions.includes('inbox.reply');
            const rows = platform === 'instagram' ? (tab === 'to_check' ? instagramComments : []) : lists[tab];
            return { status: 200, body: { data: rows.map((c) => ({ ...c, can_act: can })), meta: { per_page: 25, next_cursor: null, counts, can_act: can, can_manage_rules: can } } };
        }
        if (path === '/inbox/comments/settings' && method === 'GET') return { status: 200, body: { ...rules, can_update: me.permissions.includes('inbox.manage_saved_replies') } };
        if (path === '/inbox/comments/settings' && method === 'PUT') return { status: 200, body: { ...rules, ...(JSON.parse(String(init?.body)) as object) } };
        const act = /^\/inbox\/comments\/(\d+)(?:\/(done|reply|hide|unhide))?$/.exec(path);
        if (act && method !== 'GET') return { status: 200, body: lists.to_check.find((c) => c.id === Number(act[1])) ?? lists.to_check[0] };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

const row = (id: number) => document.querySelector(`[data-comment="${id}"]`) as HTMLElement;

describe('Comments page (F6)', () => {
    it('shows the title, subtitle, tabs with counts and what was done for each comment', async () => {
        commentsApi(manager);
        renderApp('/inbox/comments');

        expect(await screen.findByRole('heading', { level: 1, name: 'Comments' })).toBeTruthy();
        expect(screen.getByText('Every comment under your posts, what was answered for free, and what was hidden. To check holds the ones nobody on your team has looked at yet.')).toBeTruthy();
        const tabs = screen.getByRole('navigation', { name: 'Comment lists' });
        for (const label of ['To check', 'Needs you', 'Complaints', 'Removed', 'All']) expect(within(tabs).getByRole('button', { name: new RegExp(`^${label}`) })).toBeTruthy();
        expect(await within(tabs).findByRole('button', { name: /^To check\s*4/ })).toBeTruthy();

        expect(await screen.findByText('Answered free · /delivery')).toBeTruthy();
        expect(screen.getByText('Thank-you sent')).toBeTruthy();
        expect(screen.getByText('Hidden · phone number')).toBeTruthy();
        expect(within(row(4)).getByText('Needs you')).toBeTruthy();
        expect(within(row(4)).getByText('Facebook user')).toBeTruthy();
        expect(within(row(3)).getByText('Number kept: 018****5678')).toBeTruthy();
        expect(within(row(1)).getByText('Private reply sent')).toBeTruthy();
        // Bangla text is marked for the Bangla line-height (rule 38).
        expect(within(row(1)).getByText('ডেলিভারি চার্জ কত?').className).toContain('lang-bn');
        expect(within(row(1)).getByRole('button', { name: 'Fix product' })).toBeTruthy();
        // Facebook rows keep their Facebook copy.
        expect(within(row(1)).getByText('Facebook')).toBeTruthy();
        expect(within(row(1)).getByText('Nusrat Jahan')).toBeTruthy();
        expect(within(row(1)).getByRole('link', { name: 'Open the post on Facebook' })).toBeTruthy();

        fireEvent.click(within(tabs).getByRole('button', { name: /^Removed/ }));
        expect(await screen.findByText('Hidden · blocked word')).toBeTruthy();
        fireEvent.click(within(tabs).getByRole('button', { name: /^Complaints/ }));
        expect(await screen.findByText('Hidden · complaint')).toBeTruthy();
    });

    it('filters to Instagram and words an Instagram comment for Instagram', async () => {
        const fetchMock = commentsApi(manager);
        renderApp('/inbox/comments');
        await screen.findByText('Answered free · /delivery');
        const filter = screen.getByRole('group', { name: 'Platform' });
        expect(within(filter).getByRole('button', { name: 'All' }).getAttribute('aria-pressed')).toBe('true');
        // Both platforms by default: no platform filter is sent.
        expect(fetchMock.mock.calls.some(([u]) => String(u).includes('filter%5Bplatform%5D') || String(u).includes('filter[platform]'))).toBe(false);

        fireEvent.click(within(filter).getByRole('button', { name: 'Instagram' }));
        await screen.findByText('@nusrat.jahan');
        const sent = fetchMock.mock.calls.map(([u]) => new URL(String(u), 'http://x')).filter((u) => u.pathname.endsWith('/inbox/comments'));
        expect(sent.some((u) => u.searchParams.get('filter[platform]') === 'instagram' && u.searchParams.get('filter[tab]') === 'to_check')).toBe(true);

        expect(within(row(11)).getByText('Instagram')).toBeTruthy();
        expect(within(row(11)).getByText('An Instagram post or reel')).toBeTruthy();
        expect(within(row(11)).getByRole('link', { name: 'Open the post on Instagram' }).getAttribute('href')).toBe('https://www.instagram.com/p/C0abc/');
        expect(within(row(11)).getByText('Private reply sent as an Instagram message')).toBeTruthy();
        expect(within(row(11)).queryByText(/Facebook|Messenger/)).toBeNull();
        expect(within(row(11)).queryByRole('button', { name: /like/i })).toBeNull();
        expect(within(row(12)).getByText('Instagram user')).toBeTruthy();
        expect(within(row(12)).getByText('Waiting for Instagram')).toBeTruthy();
        expect(row(1)).toBeNull();

        fireEvent.click(within(row(11)).getByRole('button', { name: 'Reply publicly' }));
        expect(within(row(11)).getByLabelText('Public reply to @nusrat.jahan')).toBeTruthy();
        fireEvent.click(within(row(11)).getByRole('button', { name: 'Delete' }));
        const confirm = await screen.findByRole('dialog', { name: 'Delete this comment?' });
        expect(within(confirm).getByText('It is removed from Instagram for everyone and cannot be brought back. Hiding keeps it visible to the person who wrote it.')).toBeTruthy();
    });

    it('marks done, replies publicly, hides and deletes after a confirmation', async () => {
        const fetchMock = commentsApi(manager);
        renderApp('/inbox/comments');
        await screen.findByText('Answered free · /delivery');
        const calls = () => fetchMock.mock.calls.filter(([, i]) => i?.method && i.method !== 'GET').map(([u, i]) => `${i?.method} ${new URL(String(u), 'http://x').pathname.replace('/api/v1/admin', '')}`);

        fireEvent.click(within(row(4)).getByRole('button', { name: 'Done' }));
        await waitFor(() => expect(calls()).toContain('POST /inbox/comments/4/done'));

        fireEvent.click(within(row(4)).getByRole('button', { name: 'Reply publicly' }));
        fireEvent.change(within(row(4)).getByLabelText('Public reply to Facebook user'), { target: { value: 'জি, 3 বছর থেকে খেলা যায় 🙂' } });
        fireEvent.click(within(row(4)).getByRole('button', { name: 'Send reply' }));
        await waitFor(() => expect(calls()).toContain('POST /inbox/comments/4/reply'));
        const reply = fetchMock.mock.calls.find(([u]) => String(u).endsWith('/comments/4/reply'));
        expect(JSON.parse(String(reply?.[1]?.body))).toEqual({ text: 'জি, 3 বছর থেকে খেলা যায় 🙂' });

        fireEvent.click(within(row(2)).getByRole('button', { name: 'Hide' }));
        await waitFor(() => expect(calls()).toContain('POST /inbox/comments/2/hide'));
        fireEvent.click(within(row(3)).getByRole('button', { name: 'Unhide' }));
        await waitFor(() => expect(calls()).toContain('POST /inbox/comments/3/unhide'));

        fireEvent.click(within(row(2)).getByRole('button', { name: 'Delete' }));
        expect(calls()).not.toContain('DELETE /inbox/comments/2');
        fireEvent.click(await screen.findByRole('button', { name: 'Delete comment' }));
        await waitFor(() => expect(calls()).toContain('DELETE /inbox/comments/2'));
    });

    it('saves the comment rules card as one body', async () => {
        const fetchMock = commentsApi(manager);
        renderApp('/inbox/comments');
        // Figma 748:69100: the rules open in a drawer from the header.
        fireEvent.click(await screen.findByRole('button', { name: 'Comment rules' }));
        const drawer = await screen.findByRole('dialog', { name: 'Comment rules' });
        const card = await within(drawer).findByRole('region', { name: 'Comment rules' });

        expect(within(card).getByText('When a comment is only a blessing or praise — a short thank-you in public, no private message. It costs nothing.')).toBeTruthy();
        expect(within(card).getByText('When a customer writes their phone number in a comment — hide it and keep the number, so other sellers cannot copy it.')).toBeTruthy();
        expect(within(card).getByText('When a comment attacks your business or complains — hide it and tell us; it is never answered automatically.')).toBeTruthy();
        fireEvent.click(await within(card).findByRole('switch', { name: 'Thank blessings and praise' }));
        fireEvent.change(within(card).getByLabelText('Words you never want under your posts'), { target: { value: 'spam\n\nজুয়া ' } });
        fireEvent.click(within(card).getByRole('radio', { name: 'Delete the comment' }));
        fireEvent.click(within(card).getByRole('radio', { name: 'Leave it up and flag it' }));
        fireEvent.click(within(card).getByRole('switch', { name: 'Like every normal comment (Facebook only)' }));
        fireEvent.click(within(card).getByRole('button', { name: 'Save comment rules' }));

        await waitFor(() => expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'PUT')).toBe(true));
        expect(JSON.parse(String(fetchMock.mock.calls.find(([, i]) => i?.method === 'PUT')?.[1]?.body))).toEqual({
            thank_praise: false,
            hide_phone: true,
            blocked_words: ['spam', 'জুয়া'],
            blocked_action: 'delete',
            complaints: 'flag',
            like_comments: true,
        });
    });

    it('is read-only without inbox.reply and inbox.manage_saved_replies', async () => {
        commentsApi(viewerOnly);
        renderApp('/inbox/comments');
        await screen.findByText('Answered free · /delivery');

        expect(within(row(4)).queryByRole('button', { name: 'Done' })).toBeNull();
        expect(within(row(1)).queryByRole('button', { name: 'Fix product' })).toBeNull();
        // Figma 748:69100: the rules open in a drawer from the header.
        fireEvent.click(await screen.findByRole('button', { name: 'Comment rules' }));
        const drawer = await screen.findByRole('dialog', { name: 'Comment rules' });
        const card = await within(drawer).findByRole('region', { name: 'Comment rules' });
        expect(((await within(card).findByRole('switch', { name: 'Hide phone numbers' })) as HTMLButtonElement).disabled).toBe(true);
        expect(within(card).queryByRole('button', { name: 'Save comment rules' })).toBeNull();
    });
});

describe('Saved reply editor · Answer comments with this (F6)', () => {
    const delivery: SavedReply = {
        id: 1,
        name: 'Delivery charge',
        shortcut: 'delivery',
        folder: null,
        shared: true,
        mine: false,
        editable: true,
        archived: false,
        auto_send: false,
        comment_enabled: false,
        comment_public_text: null,
        comment_variants: [],
        triggers: { exact: ['delivery charge koto'], words: [] },
        use_count: 0,
        last_used_at: null,
        updated_by: null,
        updated_at: null,
        messages: [{ kind: 'text', body: 'ঢাকার ভিতরে 1-2 দিন।', product: null, media: null, file: null }],
    };

    it('saves the switch, the public line and the other wordings', async () => {
        const fetchMock = mockApi((url, init) => {
            const method = init?.method ?? 'GET';
            const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
            if (path === '/auth/me') return { status: 200, body: manager };
            if (path === '/inbox/saved-replies' && method === 'GET') return { status: 200, body: { data: [delivery], meta: { can_manage_shared: true, can_create_own: true } } };
            if (path === '/inbox/saved-replies/1' && method === 'PUT') return { status: 200, body: delivery };
            if (path === '/inbox/welcome') return { status: 200, body: { enabled: false, new_reply_id: null, returning_reply_id: null, quiet_hours: 168, channels: { whatsapp: true, messenger: true, instagram: false }, can_update: true } };
            return { status: 200, body: { data: [], meta: { can_manage: true } } };
        });
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'Edit Delivery charge' }));
        const dialog = await screen.findByRole('dialog', { name: 'Edit saved reply' });
        const section = within(dialog).getByRole('region', { name: 'Answer comments with this — free' });
        expect(within(section).getByText('{post_product} and {post_link} become the product and link of that post; {customer_name} is the person’s first name.')).toBeTruthy();
        fireEvent.click(within(section).getByRole('switch', { name: 'Answer comments with this' }));
        fireEvent.change(within(section).getByLabelText('Reply under the comment'), { target: { value: '{customer_name}, ইনবক্স দেখুন 🙏' } });
        fireEvent.change(within(section).getByLabelText('Other wordings so Facebook never sees the same sentence again and again'), { target: { value: 'মেসেজ দিয়েছি\n\nইনবক্সে উত্তর দিয়েছি' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Save reply' }));

        await waitFor(() => expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'PUT')).toBe(true));
        const put = JSON.parse(String(fetchMock.mock.calls.find(([, i]) => i?.method === 'PUT')?.[1]?.body)) as Record<string, unknown>;
        expect(put.comment_enabled).toBe(true);
        expect(put.comment_public_text).toBe('{customer_name}, ইনবক্স দেখুন 🙏');
        expect(put.comment_variants).toEqual(['মেসেজ দিয়েছি', 'ইনবক্সে উত্তর দিয়েছি']);
    });
});
