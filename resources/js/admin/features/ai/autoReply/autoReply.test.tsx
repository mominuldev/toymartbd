import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { AutoReplySettings } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const owner: Me = { ...viewer, roles: ['owner'], permissions: ['dashboard.view', 'settings.view', 'settings.update', 'settings.manage_integrations'] };
const readOnly: Me = { ...viewer, roles: ['viewer'], permissions: ['dashboard.view', 'settings.view'] };

const settings: AutoReplySettings = {
    enabled: false,
    channels: { whatsapp: true, messenger: true, live_chat: true, instagram: false },
    skills: { orders: true, delivery: true, products: true, returns: true },
    tone: 'friendly',
    language: 'customer',
    resume_hours: 12,
    confidence: 75,
    order_facts: false,
    office_hours: null,
    custom_instructions: '',
    provider_connected: true,
    stats: { conversations: 398, replied: 312, handed_over: 41, reasons: { unsure: 30, asks_for_person: 11 }, median_first_reply_seconds: { ai: 8, humans: 840 } },
    sources: { products: 186, knowledge: 0, rate_card: 'Steadfast' },
    can: { update: true },
};

function api(me: Me, data: AutoReplySettings = settings) {
    return mockApi((url, init) => {
        const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/settings/inbox-auto-reply' && (init?.method ?? 'GET') === 'GET') return { status: 200, body: data };
        if (path === '/settings/inbox-auto-reply/knowledge' && (init?.method ?? 'GET') === 'GET') return { status: 200, body: { data: knowledge } };
        if (path === '/settings/inbox-auto-reply/knowledge') return { status: 201, body: { id: 9, ...JSON.parse(String(init?.body)), updated_at: null } };
        if (path.startsWith('/settings/inbox-auto-reply/knowledge/') && init?.method === 'DELETE') return { status: 204 };
        if (path === '/settings/inbox-auto-reply/test') {
            const { message } = JSON.parse(String(init?.body)) as { message: string };
            return message.includes('refund')
                ? { status: 200, body: { reply: null, handover_reason: 'refund_return_payment', confidence: 90, language: 'en', model: 'claude-opus-5-5', used: [] } }
                : { status: 200, body: { reply: 'জি, জিম ম্যাট ৳1,250, স্টকে আছে।', handover_reason: null, confidence: 92, language: 'bn', model: 'claude-opus-5-5', used: ['Baby Activity Gym Mat · ৳1,250 · in stock', 'Sylhet → outside Dhaka'] } };
        }
        if (path === '/settings/inbox-auto-reply') return { status: 200, body: { ...data, ...JSON.parse(String(init?.body)) } };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

const knowledge = [
    { id: 1, title: 'Gift wrapping', keywords: 'gift wrap, উপহার', body: 'We gift-wrap any order for 50 taka, with a handwritten card.', is_active: true, updated_at: null },
    { id: 2, title: 'পুরোনো নীতি', keywords: null, body: 'আর ব্যবহার হয় না।', is_active: false, updated_at: null },
];

const puts = (fetchMock: ReturnType<typeof mockApi>) => fetchMock.mock.calls.filter(([, i]) => i?.method === 'PUT');

describe('AI auto-reply settings (Figma B · 45)', () => {
    it('shows the four 7-day figures and the knowledge sources from the server', async () => {
        api(owner);
        renderApp('/integrations/ai/auto-reply');

        expect(await screen.findByText('312')).toBeTruthy();
        expect(screen.getByText('of 398 conversations (78%)')).toBeTruthy();
        expect(screen.getByText('AI was not sure, customer asked for a person')).toBeTruthy();
        expect(screen.getByText('8 sec')).toBeTruthy();
        expect(screen.getByText('humans: 14 min')).toBeTruthy();
        expect(screen.getByText('Not collected yet')).toBeTruthy();
        expect(screen.getByText('186 products on the store · live')).toBeTruthy();
        expect(screen.getByText('Steadfast · 3 zones · live')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Conversation log' }).getAttribute('href')).toBe('/inbox');
    });

    it('switches it on, turns a skill off, picks tone, pause and office hours, and saves the exact body', async () => {
        const fetchMock = api(owner);
        renderApp('/integrations/ai/auto-reply');

        fireEvent.click(await screen.findByRole('switch', { name: 'Answer customers automatically' }));
        fireEvent.click(screen.getByRole('switch', { name: 'Stock & price' }));
        expect(screen.getByRole('switch', { name: 'Refunds, payments, complaints' }).hasAttribute('disabled')).toBe(true);
        fireEvent.change(screen.getByLabelText('Tone'), { target: { value: 'formal' } });
        fireEvent.change(screen.getByLabelText('Resume AI after staff reply'), { target: { value: '6' } });
        fireEvent.change(screen.getByLabelText('Office hours'), { target: { value: 'set' } });
        fireEvent.change(screen.getByLabelText('Team out at'), { target: { value: '19:30' } });
        fireEvent.change(screen.getByRole('textbox', { name: 'Custom instructions' }), { target: { value: 'ঢাকার ভিতরে ডেলিভারি 60 টাকা।' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));

        await waitFor(() => expect(puts(fetchMock)).toHaveLength(1));
        expect(JSON.parse(String(puts(fetchMock)[0]![1]!.body))).toEqual({
            enabled: true,
            channels: { whatsapp: true, messenger: true, live_chat: true, instagram: false },
            skills: { orders: true, delivery: true, products: false, returns: true },
            tone: 'formal',
            language: 'customer',
            resume_hours: 6,
            confidence: 75,
            order_facts: false,
            office_hours: { open: '10:00', close: '19:30' },
            custom_instructions: 'ঢাকার ভিতরে ডেলিভারি 60 টাকা।',
        });
    });

    it('runs the test console as a dry run: a chat with the reply or the handover, and why', async () => {
        const fetchMock = api(owner);
        renderApp('/integrations/ai/auto-reply');

        const box = await screen.findByRole('textbox', { name: 'Test message' });
        fireEvent.change(box, { target: { value: 'gym mat er dam koto?' } });
        fireEvent.keyDown(box, { key: 'Enter' });
        expect((await screen.findByText('জি, জিম ম্যাট ৳1,250, স্টকে আছে।')).getAttribute('lang')).toBe('bn');
        const log = screen.getByRole('log');
        expect(within(log).getByText('gym mat er dam koto?')).toBeTruthy();
        expect(screen.getByText('Sylhet → outside Dhaka')).toBeTruthy();
        expect(screen.getByText('Dry run — nothing is sent to the customer')).toBeTruthy();
        expect(JSON.parse(String(fetchMock.mock.calls.find(([u]) => String(u).includes('/test'))![1]!.body))).toEqual({ message: 'gym mat er dam koto?' });
        expect(puts(fetchMock)).toHaveLength(0);

        fireEvent.change(screen.getByRole('textbox', { name: 'Test message' }), { target: { value: 'I want a refund' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send test' }));
        expect(await screen.findByText(/Would hand this to your team · refund, return or payment/)).toBeTruthy();
    });

    it('lists, adds and deletes knowledge-base articles without touching the settings form', async () => {
        const fetchMock = api(owner);
        renderApp('/integrations/ai/auto-reply');

        expect(await screen.findByText('Gift wrapping')).toBeTruthy();
        expect(screen.getByText('1 of 2 articles on')).toBeTruthy();
        expect(screen.getByText('Also matches: gift wrap, উপহার')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Add article' }));
        const editor = screen.getByRole('group', { name: 'Add article' });
        fireEvent.change(within(editor).getByLabelText('Question or topic'), { target: { value: 'Exchange' } });
        fireEvent.keyDown(within(editor).getByLabelText('Question or topic'), { key: 'Enter' });
        fireEvent.change(within(editor).getByLabelText('Answer'), { target: { value: 'Unused toys can be exchanged within 7 days.' } });
        fireEvent.click(within(editor).getByRole('button', { name: 'Save article' }));

        await waitFor(() => expect(fetchMock.mock.calls.filter(([u, i]) => String(u).endsWith('/knowledge') && i?.method === 'POST')).toHaveLength(1));
        const post = fetchMock.mock.calls.find(([u, i]) => String(u).endsWith('/knowledge') && i?.method === 'POST')!;
        expect(JSON.parse(String(post[1]!.body))).toEqual({ title: 'Exchange', keywords: null, body: 'Unused toys can be exchanged within 7 days.', is_active: true });
        // Enter in the article form never saved the settings.
        expect(puts(fetchMock)).toHaveLength(0);

        fireEvent.click(screen.getByRole('button', { name: 'Delete Gift wrapping' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Delete article' }));
        await waitFor(() => expect(fetchMock.mock.calls.filter(([, i]) => i?.method === 'DELETE')).toHaveLength(1));
    });

    it('is read-only without settings.manage_integrations, and warns when nothing is connected', async () => {
        api(readOnly, { ...settings, provider_connected: false, sources: { products: 0, knowledge: 0, rate_card: null }, can: { update: false } });
        renderApp('/integrations/ai/auto-reply');
        expect(await screen.findByText('You can see these settings but not change them.')).toBeTruthy();
        expect(screen.getByText(/No AI provider is connected/)).toBeTruthy();
        expect(screen.getByText('No courier rate card yet — delivery questions go to a person')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Save changes' })).toBeNull();
        expect(screen.queryByRole('textbox', { name: 'Test message' })).toBeNull();
        expect(await screen.findByText('Gift wrapping')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Add article' })).toBeNull();
    });
});
