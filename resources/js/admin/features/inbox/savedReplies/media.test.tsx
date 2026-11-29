import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { InboxMediaFile, SavedReply } from './api';
import { recorderMimeType } from './VoiceRecorder';

/* F1b — photos, videos and voice notes in saved replies (docs/_design/10-inbox-free-replies.md §19). */

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const manager: Me = { ...viewer, id: 2, name: 'Mominul Islam', roles: ['manager'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'inbox.manage_saved_replies', 'catalog.view'] };

const webmNote: InboxMediaFile & { kind: 'audio' } = {
    id: 31,
    kind: 'audio',
    url: 'https://cdn.example/inbox/media/01jvoice.webm',
    mime: 'audio/webm',
    filename: 'voice-note-20261129-101500.webm',
    size_bytes: 52_428,
    duration_ms: 6_400,
    recorded: true,
    channels: { whatsapp: false, messenger: true, instagram: false, live_chat: true },
};

const withFiles: SavedReply = {
    id: 4,
    name: 'Gym mat photo',
    shortcut: 'mat',
    folder: null,
    shared: true,
    mine: false,
    editable: true,
    archived: false,
    auto_send: false,
    comment_enabled: false,
    comment_public_text: null,
    comment_variants: [],
    triggers: { exact: [], words: [] },
    use_count: 0,
    last_used_at: null,
    updated_by: null,
    updated_at: '2026-11-29T04:12:00Z',
    messages: [
        { kind: 'text', body: 'এই যে ম্যাটটা 👇', product: null, media: null, file: null },
        { kind: 'image', body: null, product: null, media: { id: 7, url: 'https://cdn.example/media/abc/480.webp', filename: 'gym-mat.jpg' }, file: null },
        { kind: 'audio', body: null, product: null, media: null, file: { ...webmNote, channels: { whatsapp: true, messenger: true, instagram: true, live_chat: true }, mime: 'audio/mp4', filename: 'how-to-fold.m4a' } },
    ],
};

function mediaApi() {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: manager };
        if (path === '/inbox/saved-replies' && method === 'GET') return { status: 200, body: { data: [withFiles], meta: { can_manage_shared: true, can_create_own: true } } };
        if (path === '/inbox/welcome') return { status: 200, body: { enabled: false, new_reply_id: null, returning_reply_id: null, quiet_hours: 168, channels: { whatsapp: true, messenger: true, instagram: false }, can_update: true } };
        if (path === '/inbox/unanswered-questions') return { status: 200, body: { data: [], meta: { can_manage: true } } };
        if (path === '/inbox/saved-replies/media-files' && method === 'POST') return { status: 201, body: webmNote };
        if (path === '/inbox/saved-replies' && method === 'POST') return { status: 201, body: { ...withFiles, id: 9 } };
        if (/^\/inbox\/saved-replies\/\d+$/.test(path) && method === 'PUT') return { status: 200, body: withFiles };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

describe('F1b media in saved replies', () => {
    it('records M4A when the browser can, then Ogg Opus, then WebM', () => {
        expect(recorderMimeType(() => true)).toBe('audio/mp4');
        expect(recorderMimeType((t) => t !== 'audio/mp4')).toBe('audio/ogg;codecs=opus');
        expect(recorderMimeType((t) => t.startsWith('audio/webm'))).toBe('audio/webm;codecs=opus');
        expect(recorderMimeType(() => false)).toBeNull();
    });

    it('uploads a voice note, warns about the channels its format cannot reach, and saves its id', async () => {
        const fetchMock = mediaApi();
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'New reply' }, { timeout: 4000 }));
        const dialog = await screen.findByRole('dialog', { name: 'New saved reply' });
        fireEvent.change(within(dialog).getByLabelText('Name'), { target: { value: 'Voice hello' } });
        fireEvent.change(within(dialog).getByLabelText(/^Shortcut/), { target: { value: 'voice' } });
        fireEvent.change(within(dialog).getByLabelText('Message 1 · Text'), { target: { value: 'হ্যালো!' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Add voice note' }));
        expect(within(dialog).getByText('Message 2 · Voice note')).toBeTruthy();
        expect(within(dialog).getByRole('button', { name: 'Record' })).toBeTruthy();

        const input = dialog.querySelector('input[type="file"]') as HTMLInputElement;
        fireEvent.change(input, { target: { files: [new File(['RIFF'], 'hello.webm', { type: 'audio/webm' })] } });

        expect(await within(dialog).findByText(/Cannot be sent on: WhatsApp, Instagram/, {}, { timeout: 4000 })).toBeTruthy();
        const upload = fetchMock.mock.calls.find(([u]) => String(u).endsWith('/media-files'));
        const form = upload?.[1]?.body as FormData;
        expect(form.get('kind')).toBe('audio');
        expect((form.get('file') as File).name).toBe('hello.webm');

        fireEvent.click(within(dialog).getByRole('button', { name: 'Save reply' }));
        await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => i?.method === 'POST' && String(u).endsWith('/inbox/saved-replies'))).toBe(true));
        const post = fetchMock.mock.calls.find(([u, i]) => i?.method === 'POST' && String(u).endsWith('/inbox/saved-replies'));
        expect((JSON.parse(String(post?.[1]?.body)) as { messages: unknown[] }).messages).toEqual([
            { kind: 'text', body: 'হ্যালো!' },
            { kind: 'audio', inbox_media_file_id: 31 },
        ]);
    });

    it('opens a reply with a photo and a voice note, previews both, and saves them back by id', async () => {
        const fetchMock = mediaApi();
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'Edit Gym mat photo' }, { timeout: 4000 }));
        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).getByText('Message 2 · Photo')).toBeTruthy();
        expect(within(dialog).getByText('gym-mat.jpg')).toBeTruthy();
        expect(within(dialog).getByRole('img', { name: 'Photo' })).toBeTruthy();
        expect(within(dialog).queryByText(/Cannot be sent on/)).toBeNull();

        fireEvent.click(within(dialog).getByRole('button', { name: 'Save reply' }));
        await waitFor(() => expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'PUT')).toBe(true));
        const put = fetchMock.mock.calls.find(([, i]) => i?.method === 'PUT');
        expect((JSON.parse(String(put?.[1]?.body)) as { messages: unknown[] }).messages).toEqual([
            { kind: 'text', body: 'এই যে ম্যাটটা 👇' },
            { kind: 'image', media_id: 7 },
            { kind: 'audio', inbox_media_file_id: 31 },
        ]);
    });
});
