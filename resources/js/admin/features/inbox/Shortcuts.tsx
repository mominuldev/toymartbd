import { Fragment, useEffect, useId, useRef, useState, type RefObject } from 'react';
import { createPortal } from 'react-dom';
import { useLocation, useNavigate } from 'react-router';
import { XIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/features/auth/api';
import { IconButton } from '@/components/ui/IconButton';
import { Kbd } from '@/components/ui/Kbd';
import { useToast } from '@/components/ui/Toast';
import { useConversation, useMarkUnread, useResolve } from './api';

/**
 * Inbox keyboard shortcuts (F5, docs/_design/10-inbox-free-replies.md): J / ↓ next, K / ↑ previous,
 * Enter open, E mark done, U mark unread, R reply, / search, Esc back to the list, ? this list.
 * They are off while focus is in a box (input, textarea, select, contenteditable), while a dialog
 * or menu is open, and with Ctrl / ⌘ / Alt held.
 */

/** The row link of a conversation in the list — the shortcuts move focus between them. */
export const rowSelector = (id: number) => `[data-conversation-row="${id}"]`;
/** The composer's textarea (Thread.tsx) — R focuses it. */
const composerId = (id: number) => `composer-${id}`;
/** Where the list and the thread stop taking turns (Tailwind `lg`). */
const SIDE_BY_SIDE = '(min-width: 1024px)';

function typingIn(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) return false;
    return target.isContentEditable || target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])') !== null;
}

/** A modal, a menu or a listbox owns the keyboard while it is open. */
const somethingOpen = (): boolean => document.querySelector('dialog[open], [aria-modal="true"], [role="menu"], [role="listbox"]') !== null;

type Options = {
    /** The list's rows, top to bottom. */
    ids: number[];
    selectedId: number | null;
    search: RefObject<HTMLInputElement | null>;
    onHelp: () => void;
};

/** Wires the shortcuts to the document; returns the highlighted row (null = none yet). */
export function useInboxShortcuts({ ids, selectedId, search, onHelp }: Options): number | null {
    const { t } = useI18n();
    const { notify } = useToast();
    const navigate = useNavigate();
    const location = useLocation();
    const { data: me } = useMe();
    const id = selectedId ?? 0;
    // The open thread's detail is already cached by the page; this shares that query.
    const open = useConversation(id);
    const resolve = useResolve(id);
    const unread = useMarkUnread(id);
    const [highlight, setHighlight] = useState<number | null>(null);

    // The listener is attached once; it reads the latest values from here.
    const latest = useRef({
        ids,
        selectedId,
        highlight,
        search: location.search,
        detail: open.data,
        canReply: can(me, 'inbox.reply'),
    });
    latest.current = {
        ids,
        selectedId,
        highlight,
        search: location.search,
        detail: open.data,
        canReply: can(me, 'inbox.reply'),
    };
    const actions = useRef({ resolve, unread, onHelp });
    actions.current = { resolve, unread, onHelp };

    useEffect(() => {
        const move = (delta: 1 | -1) => {
            const { ids: list, highlight: at, selectedId: sel } = latest.current;
            if (list.length === 0) return;
            const index = list.indexOf(at ?? sel ?? -1);
            const next = index === -1 ? (delta > 0 ? 0 : list.length - 1) : Math.min(Math.max(index + delta, 0), list.length - 1);
            const nextId = list[next];
            if (nextId === undefined) return;
            setHighlight(nextId);
            document.querySelector<HTMLElement>(rowSelector(nextId))?.focus();
        };
        const failed = () => notify(t('inbox.toast.failed'), 'danger');

        const onKey = (event: KeyboardEvent) => {
            if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) return;
            if (typingIn(event.target) || somethingOpen()) return;
            const { selectedId: sel, highlight: at, detail, canReply, search: query } = latest.current;
            const key = event.key.length === 1 ? event.key.toLowerCase() : event.key;

            switch (key) {
                case 'j':
                case 'ArrowDown':
                    event.preventDefault();
                    move(1);
                    return;
                case 'k':
                case 'ArrowUp':
                    event.preventDefault();
                    move(-1);
                    return;
                case 'Enter': {
                    // A focused row link (or any button) opens by itself.
                    if (event.target instanceof HTMLElement && event.target.closest('a, button, summary, [role="button"]')) return;
                    if (at === null) return;
                    event.preventDefault();
                    void navigate({ pathname: `/inbox/${at}`, search: query });
                    return;
                }
                case 'e':
                    if (sel === null || !canReply || !detail || detail.id !== sel) return;
                    event.preventDefault();
                    if (detail.status === 'resolved') {
                        notify(t('inboxViews.toast.alreadyDone'), 'info');
                        return;
                    }
                    actions.current.resolve.mutate(true, {
                        onSuccess: () => notify(t('inbox.toast.resolved')),
                        onError: failed,
                    });
                    return;
                case 'u':
                    if (sel === null) return;
                    event.preventDefault();
                    actions.current.unread.mutate(undefined, {
                        onSuccess: () => notify(t('inboxViews.toast.unread')),
                        onError: failed,
                    });
                    return;
                case 'r': {
                    if (sel === null || !canReply) return;
                    const box = document.getElementById(composerId(sel));
                    if (!(box instanceof HTMLTextAreaElement) || box.disabled) return;
                    // Stop the "r" itself from landing in the box.
                    event.preventDefault();
                    box.focus();
                    return;
                }
                case '/':
                    if (!search.current) return;
                    event.preventDefault();
                    search.current.focus();
                    return;
                case '?':
                    event.preventDefault();
                    actions.current.onHelp();
                    return;
                case 'Escape': {
                    const sideBySide = typeof window.matchMedia === 'function' && window.matchMedia(SIDE_BY_SIDE).matches;
                    if (sel !== null && !sideBySide) {
                        event.preventDefault();
                        void navigate({ pathname: '/inbox', search: query });
                        return;
                    }
                    if (document.activeElement instanceof HTMLElement && document.activeElement !== document.body) document.activeElement.blur();
                    return;
                }
            }
        };

        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
        // Changing values are read through `latest`/`actions`; these re-attach the listener, so a
        // language switch reaches the toasts (it kept the first `t` before AUDIT F-4).
    }, [t, notify, navigate, search]);

    // Esc and the search box blur the field, which turns the shortcuts back on.
    useEffect(() => {
        const input = search.current;
        if (!input) return;
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && input.value === '') input.blur();
        };
        input.addEventListener('keydown', onKey);
        return () => input.removeEventListener('keydown', onKey);
    }, [search]);

    return highlight;
}

/** The hint row at the bottom of the list column (≥ lg): ↑ ↓ move · Enter open · E done · / search · ? shortcuts. */
export function ShortcutHints({ onHelp }: { onHelp: () => void }) {
    const { t } = useI18n();
    const hints: { keys: string[]; label: MessageKey }[] = [
        { keys: ['↑', '↓'], label: 'inboxViews.hint.move' },
        { keys: ['Enter'], label: 'inboxViews.hint.open' },
        { keys: ['E'], label: 'inboxViews.hint.done' },
        { keys: ['/'], label: 'inboxViews.hint.search' },
    ];
    return (
        <div
            role="note"
            aria-label={t('inboxViews.hint.label')}
            className="hidden flex-wrap items-center gap-x-2 gap-y-1 border-t border-line-default px-4 py-2 t-admin-caption text-fg-tertiary lg:flex"
        >
            {hints.map((hint, i) => (
                <Fragment key={hint.label}>
                    {i > 0 && <span aria-hidden>·</span>}
                    <span className="inline-flex items-center gap-1">
                        {hint.keys.map((key) => (
                            <Kbd key={key}>{key}</Kbd>
                        ))}
                        {t(hint.label)}
                    </span>
                </Fragment>
            ))}
            <span aria-hidden>·</span>
            <button type="button" onClick={onHelp} className="inline-flex items-center gap-1 rounded-xs text-fg-tertiary hover:text-fg-primary">
                <Kbd>?</Kbd>
                {t('inboxViews.hint.shortcuts')}
            </button>
        </div>
    );
}

const SHORTCUTS: { keys: string[]; label: MessageKey }[] = [
    { keys: ['J', '↓'], label: 'inboxViews.key.next' },
    { keys: ['K', '↑'], label: 'inboxViews.key.previous' },
    { keys: ['Enter'], label: 'inboxViews.key.open' },
    { keys: ['E'], label: 'inboxViews.key.done' },
    { keys: ['U'], label: 'inboxViews.key.unread' },
    { keys: ['R'], label: 'inboxViews.key.reply' },
    { keys: ['/'], label: 'inboxViews.key.search' },
    { keys: ['Esc'], label: 'inboxViews.key.back' },
    { keys: ['?'], label: 'inboxViews.key.help' },
];

/**
 * "Keyboard shortcuts" (?). A modal <dialog> (showModal: a real focus trap, Esc closes, the page
 * behind is inert), like ConfirmDialog; focus returns to where it was.
 */
export function ShortcutsDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const { t } = useI18n();
    const ref = useRef<HTMLDialogElement>(null);
    const close = useRef<HTMLButtonElement>(null);
    const returnTo = useRef<Element | null>(null);
    const titleId = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            returnTo.current = document.activeElement;
            // jsdom has no showModal; the attribute keeps tests meaningful.
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
            close.current?.focus();
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
            if (returnTo.current instanceof HTMLElement) returnTo.current.focus();
        }
    }, [open]);

    return createPortal(
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onClose={onClose}
            onCancel={(event) => {
                event.preventDefault();
                onClose();
            }}
            onKeyDown={(event) => {
                // jsdom (and the attribute fallback) has no native Esc-to-cancel.
                if (event.key === 'Escape') {
                    event.preventDefault();
                    onClose();
                }
            }}
            className="m-auto w-[min(100%-2rem,26rem)] rounded-lg bg-surface p-0 text-fg-primary shadow-e4 backdrop:bg-overlay"
        >
            {open && (
                <>
                    <div className="flex items-center justify-between gap-3 border-b border-line-default px-5 py-4">
                        <h2 id={titleId} className="t-admin-section text-fg-primary">
                            {t('inboxViews.dialog.title')}
                        </h2>
                        <IconButton ref={close} variant="ghost" size="sm" aria-label={t('inboxViews.dialog.close')} onClick={onClose}>
                            <XIcon size={16} aria-hidden />
                        </IconButton>
                    </div>
                    <dl className="flex flex-col px-5 py-3">
                        {SHORTCUTS.map((row) => (
                            <div key={row.label} className="flex items-center justify-between gap-4 py-1.5">
                                <dt className="flex items-center gap-1 t-admin-caption text-fg-tertiary">
                                    {row.keys.map((key, i) => (
                                        <Fragment key={key}>
                                            {i > 0 && <span>{t('inboxViews.dialog.or')}</span>}
                                            <Kbd>{key}</Kbd>
                                        </Fragment>
                                    ))}
                                </dt>
                                <dd className="t-admin-body text-fg-primary">{t(row.label)}</dd>
                            </div>
                        ))}
                    </dl>
                    <p className="border-t border-line-default px-5 py-3 t-admin-caption text-fg-secondary">{t('inboxViews.dialog.footer')}</p>
                </>
            )}
        </dialog>,
        document.body
    );
}
