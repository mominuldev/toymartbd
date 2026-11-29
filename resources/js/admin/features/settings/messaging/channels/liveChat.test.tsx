import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { LiveChatSettings } from './liveChatApi';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const owner: Me = { ...viewer, roles: ['owner'], permissions: ['dashboard.view', 'settings.view', 'settings.update', 'settings.manage_integrations'] };
const readOnly: Me = { ...viewer, roles: ['viewer'], permissions: ['dashboard.view', 'settings.view'] };

const settings: LiveChatSettings = {
    enabled: true,
    greeting: { bn: 'হ্যালো! স্মার্ট জুনিয়রে স্বাগতম।', en: 'Hello! Welcome to Smart Junior.' },
    team_name: { bn: 'স্মার্ট জুনিয়র টিম', en: 'Smart Junior team' },
    show_staff_names: true,
    quick_questions: { order_status: true, delivery_charge: true, stock: true, talk_to_person: true },
    ask_identity: 'optional',
    office_hours: { open: '09:00', close: '00:00' },
    offline_message: { bn: 'আমরা এখন অফলাইনে। {back_at} থেকে উত্তর দেব।', en: 'We are away. We reply from {back_at}.' },
    allowed_domains: ['smartjunior.com.bd'],
    hide_on_checkout: true,
    ai_enabled: true,
    ai_active: false,
    online_now: true,
    stats: { open: 4, waiting: 1, visitors_online: 2 },
    can: { update: true },
};

function api(me: Me, data: LiveChatSettings = settings) {
    return mockApi((url, init) => {
        const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/settings/live-chat' && (init?.method ?? 'GET') === 'GET') return { status: 200, body: data };
        if (path === '/settings/live-chat') return { status: 200, body: { ...data, ...JSON.parse(String(init?.body)) } };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

const puts = (fetchMock: ReturnType<typeof mockApi>) => fetchMock.mock.calls.filter(([, i]) => i?.method === 'PUT');

describe('Integrations › Live chat (Figma B · 56)', () => {
    it('shows the server figures, the state and the preview', async () => {
        api(owner);
        renderApp('/integrations/live-chat');

        expect(await screen.findByText('Online now')).toBeTruthy();
        expect(screen.getByText('4')).toBeTruthy();
        expect(screen.getByText('2')).toBeTruthy();
        expect(screen.getByText('The AI does not answer yet: switch on Auto-reply itself.')).toBeTruthy();
        const preview = screen.getByRole('region', { name: 'Preview' });
        expect(within(preview).getByText('হ্যালো! স্মার্ট জুনিয়রে স্বাগতম।')).toBeTruthy();
        expect(within(preview).getByText('অর্ডার কোথায় আছে?')).toBeTruthy();

        fireEvent.click(within(preview).getByRole('button', { name: 'English' }));
        fireEvent.click(within(preview).getByRole('button', { name: 'Offline' }));
        expect(within(preview).getByText('We are away. We reply from 09:00.')).toBeTruthy();
        expect(within(preview).getByText('Leave a message')).toBeTruthy();
    });

    it('edits the greeting, hides a quick question, turns hours off, adds a website and saves the whole screen', async () => {
        const fetchMock = api(owner);
        renderApp('/integrations/live-chat');

        fireEvent.change(await screen.findByLabelText('Greeting · English'), { target: { value: 'Hi there!' } });
        fireEvent.click(screen.getByRole('switch', { name: 'Is this in stock?' }));
        fireEvent.click(screen.getByRole('switch', { name: 'Use office hours' }));
        fireEvent.click(screen.getByRole('button', { name: 'Don’t ask' }));

        const add = screen.getByLabelText('Add a website');
        fireEvent.change(add, { target: { value: 'https://bad.example/path' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        expect(screen.getByText('Enter a host such as smartjunior.com.bd (no https:// and no path).')).toBeTruthy();
        fireEvent.change(add, { target: { value: 'WWW.SmartJunior.com.bd' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        fireEvent.click(screen.getByRole('button', { name: 'Remove smartjunior.com.bd' }));

        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
        await waitFor(() => expect(puts(fetchMock)).toHaveLength(1));
        expect(JSON.parse(String(puts(fetchMock)[0]?.[1]?.body))).toEqual({
            enabled: true,
            greeting: { bn: settings.greeting.bn, en: 'Hi there!' },
            team_name: settings.team_name,
            show_staff_names: true,
            quick_questions: { order_status: true, delivery_charge: true, stock: false, talk_to_person: true },
            ask_identity: 'off',
            office_hours: null,
            offline_message: settings.offline_message,
            allowed_domains: ['www.smartjunior.com.bd'],
            hide_on_checkout: true,
            ai_enabled: true,
        });
        expect(await screen.findByText('Saved')).toBeTruthy();
    });

    it('keeps "Talk to a person" always on', async () => {
        api(owner);
        renderApp('/integrations/live-chat');

        const talk = await screen.findByRole('switch', { name: 'Talk to a person' });
        expect(talk.getAttribute('aria-checked')).toBe('true');
        expect(talk.hasAttribute('disabled')).toBe(true);
    });

    it('is read-only without manage integrations', async () => {
        api(readOnly, { ...settings, can: { update: false } });
        renderApp('/integrations/live-chat');

        expect(await screen.findByText('You can see these settings. Changing them needs “Manage integrations”.')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Save changes' })).toBeNull();
        expect(screen.getByRole('switch', { name: 'Show the chat bubble' }).closest('fieldset')?.disabled).toBe(true);
    });

    it('renders in Bangla with Western digits', async () => {
        api(owner);
        renderApp('/integrations/live-chat', { locale: 'bn' });

        expect(await screen.findByRole('heading', { name: 'আপনার স্টোরে চ্যাট বাবল' })).toBeTruthy();
        expect(screen.getByText('4')).toBeTruthy();
    });
});
