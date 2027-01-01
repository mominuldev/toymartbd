import { useState } from 'react';
import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { translate } from '@/i18n/I18nProvider';
import { mockApi } from '@/test/renderApp';
import { renderPanel } from './renderPanel';
import type { CheckResult, Comparison, PublishDialogProps } from '../editor/types';
import { VersionHistoryDialog } from '../VersionHistoryDialog';
import { ProblemList } from './ProblemList';
import { PublishDialog } from './PublishDialog';
import { readMoment, tomorrowMorning } from './ScheduleForm';
import { pathLabel, plainText, valueText, wordDiff, type Translate } from './words';

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

const comparison: Comparison = {
    added: [{ uuid: 'n', type: 'faq', label: 'Delivery questions' }],
    removed: [],
    moved: [{ uuid: 'm', type: 'brand_strip', label: null, from: 4, to: 2 }],
    changed: [
        {
            uuid: 'c', type: 'hero', label: null,
            changes: [
                { path: 'content.slides.0.headline', from: 'Eid sale now', to: 'Winter sale now' },
                { path: 'is_enabled', from: true, to: false },
            ],
        },
    ],
};
const result = (patch: Partial<CheckResult> = {}): CheckResult => ({ lock_version: 7, next_version: 5, errors: [], warnings: [], changes: comparison, schedule: null, ...patch });

type Reply = { status: number; body?: unknown };
function setup(check: () => CheckResult, write: (path: string, init: RequestInit) => Reply = () => ({ status: 500 }), reload = true) {
    const calls = mockApi((url, init) => (url.endsWith('/check') ? { status: 200, body: check() } : write(url.replace('/api/v1/admin', ''), init!)));
    const props = {
        base: '/content/home' as const,
        title: 'Home',
        onClose: vi.fn(),
        onPublished: vi.fn<PublishDialogProps['onPublished']>(),
        onScheduled: vi.fn<PublishDialogProps['onScheduled']>(),
        onProblems: vi.fn<PublishDialogProps['onProblems']>(),
    };
    const onOutdated = vi.fn();
    /** The editor behind the dialog: reloading shows what the last check read. */
    function Host() {
        const [lockVersion, setVersion] = useState(7);
        return <PublishDialog {...props} lockVersion={lockVersion} onOutdated={async () => { onOutdated(); if (!reload) throw new Error('offline'); setVersion(check().lock_version); }} />;
    }
    renderPanel(<Host />);
    const sent = (path: string, method = 'POST') => calls.mock.calls.filter(([url, init]) => String(url).endsWith(path) && init?.method === method).map(([, init]) => (init?.body ? JSON.parse(String(init.body)) : null));
    return { ...props, onOutdated, sent };
}
const publishButton = () => screen.findByRole('button', { name: 'Publish to the store' });

describe('publish dialog', () => {
    it('shows what changes and publishes the checked draft with a note', async () => {
        const version = { id: 9, version: 5 };
        const { sent, onPublished } = setup(result, () => ({ status: 200, body: version }));
        expect(await screen.findByText('3 changes since version 4')).toBeTruthy();
        expect(screen.getByText('Slide 1 · Headline (EN), Show this section')).toBeTruthy();
        fireEvent.change(screen.getByLabelText(/^Note/), { target: { value: ' Winter ' } });
        fireEvent.click(await publishButton());
        await waitFor(() => expect(onPublished).toHaveBeenCalled());
        expect(onPublished.mock.calls[0]![0]).toEqual(version);
        expect(sent('/content/home/publish')).toEqual([{ lock_version: 7, note: 'Winter' }]);
    });

    it('stops at errors and hands them to the editor', async () => {
        const { onProblems } = setup(() => result({ errors: [{ uuid: 'c', type: 'hero', label: null, path: 'slides.0.headline', message: 'Add a headline.' }] }));
        expect(await screen.findByRole('heading', { name: 'Home cannot be published yet' })).toBeTruthy();
        expect(screen.getByText('Add a headline.')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Publish to the store' })).toBeNull();
        expect(onProblems).toHaveBeenCalledTimes(1);
        expect(onProblems).toHaveBeenCalledWith([{ uuid: 'c', label: 'Hero banner', path: 'slides.0.headline', message: 'Add a headline.', severity: 'error' }]);
    });

    it('asks for the warnings to be read first', async () => {
        setup(() => result({ warnings: [{ uuid: 'c', type: 'hero', label: 'Top', path: 'slides.0.headline_bn', message: 'No Bangla copy.' }] }));
        expect(await publishButton()).toHaveProperty('disabled', true);
        fireEvent.click(screen.getByRole('checkbox', { name: 'I have read the warning and want to publish anyway' }));
        expect(await publishButton()).toHaveProperty('disabled', false);
    });

    it('explains a draft that changed meanwhile and checks again', async () => {
        let version = 7;
        const { sent, onPublished, onOutdated } = setup(
            () => result({ lock_version: version }),
            () => (version === 7 ? { status: 409, body: { type: 'https://smartjunior.com.bd/problems/draft-conflict', title: 'Conflict', status: 409 } } : { status: 200, body: { version: 5 } }),
        );
        fireEvent.click(await publishButton());
        expect((await screen.findByRole('alert')).textContent).toContain('The draft changed while this was open.');
        version = 8;
        fireEvent.click(screen.getByRole('button', { name: 'Check again' }));
        // The editor shows the newer draft before anyone can publish it.
        expect(await screen.findByText(t('homeBuilder.editor.publishReloaded'))).toBeTruthy();
        expect(onOutdated).toHaveBeenCalledTimes(1);
        fireEvent.click(await publishButton());
        await waitFor(() => expect(onPublished).toHaveBeenCalled());
        expect(sent('/content/home/publish').map((body) => body.lock_version)).toEqual([7, 8]);
    });

    it('publishes nothing the editor does not show', async () => {
        const { onOutdated } = setup(() => result({ lock_version: 8 }), undefined, false);
        expect((await screen.findByRole('alert')).textContent).toContain(t('homeBuilder.editor.publishUnread'));
        expect(onOutdated).toHaveBeenCalledTimes(1);
        expect(screen.queryByRole('button', { name: 'Publish to the store' })).toBeNull();
    });

    it('schedules in Dhaka time and refuses a time that has passed', async () => {
        const schedule = { id: 3, publish_at: '2099-01-05T04:00:00Z', note: null, created_by: null };
        const { sent, onScheduled } = setup(result, () => ({ status: 201, body: schedule }));
        fireEvent.click(await screen.findByRole('radio', { name: 'Set a date and time' }));
        const when = screen.getByLabelText('Goes live at (Dhaka time)');
        fireEvent.change(when, { target: { value: '2020-01-05T10:00' } });
        fireEvent.click(screen.getByRole('button', { name: 'Schedule' }));
        expect(screen.getByText('Choose a time that has not passed.')).toBeTruthy();
        fireEvent.change(when, { target: { value: '2099-01-05T10:00' } });
        fireEvent.click(screen.getByRole('button', { name: 'Schedule' }));
        await waitFor(() => expect(onScheduled).toHaveBeenCalled());
        expect(onScheduled.mock.calls[0]![0]).toEqual(schedule);
        expect(sent('/content/home/schedule')).toEqual([{ lock_version: 7, note: null, publish_at: '2099-01-05T10:00:00+06:00' }]);
    });

    it('shows a refused date at the field, and a draft identical to the live version as a message', async () => {
        const problem = (slug: string, status: number, errors?: { field: string; message: string }[]) => ({ status, body: { type: `https://smartjunior.com.bd/problems/${slug}`, title: 'Refused', status, errors } });
        setup(result, (path) => (path.endsWith('/schedule') ? problem('validation-failed', 422, [{ field: 'publish_at', message: 'Choose a time within a year.' }]) : problem('conflict', 409)));
        fireEvent.click(await publishButton());
        expect((await screen.findByRole('alert')).textContent).toContain(translate('en', 'homeBuilder.nothingToPublish'));
        fireEvent.click(screen.getByRole('radio', { name: 'Set a date and time' }));
        fireEvent.click(screen.getByRole('button', { name: 'Schedule' }));
        expect(await screen.findByText('Choose a time within a year.')).toBeTruthy();
    });

    it('shows a failed schedule as a warning about the page', async () => {
        setup(() => result({ warnings: [{ uuid: null, type: null, label: null, path: null, message: 'The scheduled publish failed.' }] }));
        const row = (await screen.findByText('The scheduled publish failed.')).closest('li')!;
        expect(within(row).getByText('The page')).toBeTruthy();
    });

    it('cancels a waiting schedule', async () => {
        let schedule: CheckResult['schedule'] = { id: 3, publish_at: '2099-01-05T04:00:00Z', note: null, created_by: null };
        const { sent } = setup(
            () => result({ schedule }),
            () => {
                schedule = null;
                return { status: 200, body: { cancelled: true } };
            },
        );
        expect(await screen.findByText(/set to go live on 5 Jan 2099, 10:00/)).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Cancel that schedule' }));
        await waitFor(() => expect(sent('/content/home/schedule', 'DELETE')).toHaveLength(1));
        await publishButton();
        expect(screen.queryByRole('button', { name: 'Cancel that schedule' })).toBeNull();
    });

    it('says when the schedule had already gone', async () => {
        let schedule: CheckResult['schedule'] = { id: 3, publish_at: '2099-01-05T04:00:00Z', note: null, created_by: null };
        setup(
            () => result({ schedule }),
            () => {
                schedule = null;
                return { status: 200, body: { cancelled: false } };
            },
        );
        fireEvent.click(await screen.findByRole('button', { name: 'Cancel that schedule' }));
        expect(await screen.findByText(t('homeBuilder.editor.scheduleGone'))).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Cancel that schedule' })).toBeNull();
    });

    it('reads the schedule moment', () => {
        const now = Date.parse('2027-01-01T20:00:00Z'); // 02:00 on the 2nd in Dhaka
        expect(tomorrowMorning(now).value).toBe('2027-01-03T09:00');
        expect(readMoment({ value: '', badInput: true }, now)).toEqual({ problem: 'builder.datePartial' });
        expect(readMoment({ value: '2027-01-02T01:59', badInput: false }, now)).toEqual({ problem: 'builder.schedule.past' });
    });
});

describe('problem list', () => {
    it('puts errors first and opens the field', () => {
        const onOpen = vi.fn();
        renderPanel(
            <ProblemList
                problems={[
                    { uuid: 'a', path: 'alt', message: 'No alt text.', severity: 'warning', label: 'Image' },
                    { uuid: 'b', path: 'title', message: 'Add a heading.', severity: 'error', label: 'FAQ' },
                ]}
                onOpen={onOpen}
                onClose={vi.fn()}
            />,
        );
        expect(document.activeElement).toBe(screen.getByRole('heading', { name: '1 problem to fix' }));
        expect(screen.getAllByRole('listitem').map((i) => i.textContent)).toEqual(['FAQAdd a heading.', 'ImageNo alt text.']);
        fireEvent.click(screen.getByRole('button', { name: /FAQ/ }));
        expect(onOpen).toHaveBeenCalledWith('b', 'title');
    });
});

const t: Translate = (key, vars) => translate('en', key, vars);

describe('compare', () => {
    it('names fields and values as the forms do', () => {
        expect(pathLabel('hero', 'content.slides.1.cta_href', t)).toBe('Slide 2 · Button link');
        expect(pathLabel('hero', 'content.proof.rating', t)).toBe('Parents row · Star rating (0–5)');
        expect(pathLabel('video_reel', 'content.items.0.title_bn', t)).toBe('Video 1 · শিরোনাম (বাংলা)');
        expect(pathLabel('product_rail', 'content.slider.speed', t)).toBe('Slider · Slide speed');
        expect(pathLabel('faq', 'ends_at', t)).toBe('Visible until (Dhaka time)');
        expect(pathLabel('faq', 'content.brand_new_field', t)).toBe('Brand new field');
        expect(valueText('cta_band', 'content.tone', 'candy', t, 'en')).toBe('Candy');
        expect(valueText('usp_band', 'content.items.0.icon', 'return', t, 'en')).toBe('Easy return');
        expect(valueText('faq', 'starts_at', '2027-01-05T04:00:00Z', t, 'en')).toBe('5 Jan 2027, 10:00');
        expect(valueText('faq', 'content.items.2', { question: 'COD?', question_bn: null, answer: 'Yes.' }, t, 'en')).toBe('COD?\nYes.');
    });

    it('shows rich text as words and marks the words that differ', () => {
        expect(plainText('<h2>Delivery</h2><p>Two &amp; a <strong>half</strong> days</p><ul><li>Dhaka</li></ul>')).toBe('Delivery\nTwo & a half days\nDhaka');
        expect(wordDiff('Eid sale now', 'Winter sale now')).toEqual([{ text: 'Eid ', kind: 'out' }, { text: 'Winter ', kind: 'in' }, { text: 'sale now', kind: 'same' }]);
    });

    it('compares any two states side by side and restores one to the draft', async () => {
        const version = (id: number, live: boolean) => ({ id, version: id - 10, block_count: 3, published_at: '2026-11-01T06:00:00Z', published_by: null, restored_from_version: null, note: null, is_live: live });
        const calls = mockApi((url) => {
            if (url.endsWith('/versions')) return { status: 200, body: { data: [version(14, true), version(13, false)] } };
            if (url.includes('/compare?')) return { status: 200, body: comparison };
            if (url.endsWith('/versions/13/revert')) return { status: 200, body: {} };
            return { status: 404 };
        });
        const onReplace = vi.fn(async (send: (lockVersion: number) => Promise<unknown>) => (await send(7), 'done' as const));
        const onClose = vi.fn();
        renderPanel(<VersionHistoryDialog base="/content/home" open onClose={onClose} canManage failedMessage="Failed" unpublished={false} onReplace={onReplace} />);
        fireEvent.click(await screen.findByRole('button', { name: /^Compare\s*— Version 3/ }));

        const headline = (await screen.findByText('Slide 1 · Headline (EN)')).closest('li')!;
        expect(within(headline).getByText('Version 3')).toBeTruthy();
        expect(headline.querySelector('del')?.textContent).toBe('Eid ');
        expect(headline.querySelector('ins')?.textContent).toBe('Winter ');
        expect(screen.getByText('From place 4 to place 2.')).toBeTruthy();
        fireEvent.change(screen.getByLabelText('Right side'), { target: { value: '14' } });
        await waitFor(() => expect(calls.mock.calls.some(([url]) => String(url).endsWith('/compare?from=13&to=14'))).toBe(true));

        fireEvent.click(screen.getByRole('button', { name: 'Edit in draft' }));
        await waitFor(() => expect(onClose).toHaveBeenCalled());
        expect(calls.mock.calls.filter(([url]) => String(url).endsWith('/revert')).map(([, init]) => JSON.parse(String(init!.body)))).toEqual([{ publish: false, lock_version: 7 }]);
    });
});
