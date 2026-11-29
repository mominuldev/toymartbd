import { act, cleanup, fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import { kindOf } from './ComposerAttachment';
import type { ConversationDetail, InboxMessage } from './api';
import type { InboxMediaFile } from './savedReplies/api';

/* F1c — customers' files in the thread, and one-off files from the composer (§20). */

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    localStorage.clear();
});

const operator: Me = { ...viewer, permissions: ['dashboard.view', 'inbox.view', 'inbox.reply'] };
const now = new Date().toISOString();
const soon = new Date(Date.now() + 3600_000).toISOString();

const chat = (id: number, name: string): ConversationDetail => ({
    id,
    channel: 'whatsapp',
    status: 'open',
    contact: { name, phone_masked: null, phone: null },
    customer_id: null,
    customer: null,
    assignee: null,
    needs_human: true,
    unread_count: 0,
    last_message_at: now,
    last_message_preview: '[image]',
    last_message_direction: 'in',
    window: { applies: true, open: true, expires_at: soon },
    reply: { state: 'open', window_closes_at: soon },
    ai: { state: 'unavailable', mode: 'auto', paused_until: null, handover_reason: null, typing: false },
    visitor: null,
});

type Media = NonNullable<InboxMessage['inbound_media']>[number];
const media = (m: Partial<Media> & Pick<Media, 'id'>): Media => ({ show: 'image', type: 'image', status: 'stored', failure: null, url: `/api/v1/admin/inbox/inbound-media/${m.id}`, name: 'photo.jpg', size_bytes: 1048576, ...m });

const message: InboxMessage = {
    id: 11, direction: 'in', attachment: null, author: 'customer', ai: null, auto: null, welcome: null, follow_up: null, broadcast: null, reason: null, until: null,
    kind: 'text', body: null, system_event: null, assignee_name: null, actor: null, unsupported_type: 'image', template: null, tag: null, sender: null,
    delivery_status: null, failure_code: null, failure_reason: null, at: now, read_at: null,
    caption: 'এটার দাম কত?',
    inbound_media: [
        media({ id: 1 }),
        media({ id: 2, type: 'video', show: 'video', name: 'clip.mp4' }),
        media({ id: 3, type: 'audio', show: 'audio', name: 'voice.ogg' }),
        // Sent as a "photo", really an SVG: the server says it is only a file.
        media({ id: 4, show: 'file', name: 'evil.bin' }),
        media({ id: 5, status: 'pending', url: null }),
        media({ id: 6, type: 'file', show: 'file', status: 'failed', failure: 'too_large', url: null }),
        media({ id: 7, status: 'failed', failure: 'gone', url: null }),
        media({ id: 8, status: 'failed', failure: 'expired', url: null, name: null }),
    ],
};

const stored = (over: Partial<InboxMediaFile> = {}): InboxMediaFile => ({
    id: 31, kind: 'image', url: 'https://cdn.example/a.jpg', mime: 'image/jpeg', filename: 'a.jpg', size_bytes: 10, duration_ms: null, recorded: false,
    channels: { whatsapp: true, messenger: true, instagram: true, live_chat: true },
    ...over,
});

function inboxApi(upload: InboxMediaFile = stored()) {
    return mockApi((url, init) => {
        const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
        const id = Number(/conversations\/(\d+)/.exec(path)?.[1]);
        if (path === '/auth/me') return { status: 200, body: operator };
        if (path === '/inbox/conversations') return { status: 200, body: { data: [], meta: { next_cursor: null, prev_cursor: null, per_page: 30, counts: { waiting: 0, unread: 0, mine: 0, open: 0, done: 0, all: 0, needs_human: 0 } } } };
        if (path.endsWith('/media-files')) return { status: 201, body: upload };
        if (path.endsWith('/files')) return { status: 202, body: { data: [] } };
        if (path.endsWith('/messages') && (init?.method ?? 'GET') === 'GET') return { status: 200, body: { data: id === 1 ? [message] : [], meta: { next_cursor: null, prev_cursor: null, per_page: 50 } } };
        if (/conversations\/\d+(\/read)?$/.test(path)) return { status: 200, body: chat(id, id === 1 ? 'Nusrat Jahan' : 'Farhana Yasmin') };
        return { status: 200, body: { data: [] } };
    });
}

const pick = async (name = 'a.png', type = 'image/png') => {
    const input = (await screen.findByLabelText('Attach a file', { selector: 'input' }, { timeout: 4000 })) as HTMLInputElement;
    fireEvent.change(input, { target: { files: [new File(['x'], name, { type })] } });
};

describe('customer files in the thread', () => {
    it('shows photos, players, download links and honest states, with the caption', async () => {
        inboxApi();
        const { container } = renderApp('/inbox/1');

        expect((await screen.findByRole('img', { name: 'Photo' }, { timeout: 4000 })).getAttribute('src')).toBe('/api/v1/admin/inbox/inbound-media/1');
        expect(container.querySelector('video')?.getAttribute('src')).toContain('/inbound-media/2');
        expect(container.querySelector('audio')?.getAttribute('src')).toContain('/inbound-media/3');
        expect(screen.getAllByRole('img', { name: 'Photo' })).toHaveLength(1);
        expect(screen.getByRole('link', { name: /evil\.bin/ }).hasAttribute('download')).toBe(true);
        expect(screen.getByText('Saving the photo…')).toBeTruthy();
        expect(screen.getByText(/too large to save here/)).toBeTruthy();
        expect(screen.getByText(/storage period ended/)).toBeTruthy();
        expect(screen.getByText(/This photo could not be saved/)).toBeTruthy();
        expect(screen.getByText('এটার দাম কত?').getAttribute('lang')).toBe('bn');
    });
});

describe('attaching a file in the composer', () => {
    it('knows what a picked file is sent as', () => {
        expect(kindOf({ name: 'a.png', type: 'image/png' })).toBe('image');
        expect(kindOf({ name: 'a.mp4', type: 'video/mp4' })).toBe('video');
        expect(kindOf({ name: 'a.m4a', type: '' })).toBe('audio');
        expect(kindOf({ name: 'a.pdf', type: 'application/pdf' })).toBeNull();
    });

    it('uploads the file and sends it with the text', async () => {
        const fetchMock = inboxApi();
        renderApp('/inbox/1');
        await pick();
        await screen.findByText('a.jpg');

        fireEvent.change(screen.getByPlaceholderText(/reply/i), { target: { value: 'এই যে' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));

        await waitFor(() => expect(fetchMock.mock.calls.some(([u]) => String(u).endsWith('/conversations/1/files'))).toBe(true));
        const sent = fetchMock.mock.calls.find(([u]) => String(u).endsWith('/conversations/1/files'));
        expect(JSON.parse(String(sent?.[1]?.body))).toEqual({ inbox_media_file_id: 31, body: 'এই যে' });
        await waitFor(() => expect(screen.queryByText('a.jpg')).toBeNull());
    });

    it('will not send a format this channel cannot carry', async () => {
        inboxApi(stored({ kind: 'audio', mime: 'audio/webm', filename: 'v.webm', channels: { whatsapp: false, messenger: true, instagram: false, live_chat: true } }));
        renderApp('/inbox/1');
        await pick('v.webm', 'audio/webm');

        expect(await screen.findByText(/WhatsApp cannot send this file/)).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Send' }).hasAttribute('disabled')).toBe(true);
        fireEvent.click(screen.getByRole('button', { name: 'Remove the file' }));
        expect(screen.queryByText(/WhatsApp cannot send this file/)).toBeNull();
    });

    it('never puts an upload that finishes late into another customer’s chat', async () => {
        const fetchMock = inboxApi();
        const answer = fetchMock.getMockImplementation();
        let finish: () => void = () => undefined;
        const held = new Promise<void>((resolve) => (finish = resolve));
        fetchMock.mockImplementation(async (input, init) => {
            if (String(input).endsWith('/media-files')) await held;
            if (!answer) throw new Error('no mock');
            return answer(input, init);
        });

        const { router } = renderApp('/inbox/1');
        await pick();
        await screen.findByText('Uploading…');
        await act(() => router.navigate('/inbox/2'));
        await screen.findByRole('heading', { name: 'Farhana Yasmin' });
        await act(async () => {
            finish();
            await new Promise((resolve) => setTimeout(resolve, 50));
        });

        expect(screen.queryByText('a.jpg')).toBeNull();
        expect(screen.queryByText('Uploading…')).toBeNull();
        expect(screen.getByRole('button', { name: 'Attach a file' }).hasAttribute('disabled')).toBe(false);
    });
});
