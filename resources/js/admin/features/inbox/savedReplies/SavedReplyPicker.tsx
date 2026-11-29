import { useEffect, useRef } from 'react';
import { Link } from 'react-router';
import { useI18n } from '@/i18n/I18nProvider';
import { Kbd } from '@/components/ui/Kbd';
import { langProps } from '../parts';
import type { RenderedSavedReply } from './api';

/** What the composer has typed that opens the picker: `/` then a word, alone in the box. */
export const SLASH = /^\/(\S*)$/;

/**
 * Figma B · 49 "Saved reply picker": opens above the composer when the box holds `/word`. Rows are
 * filled in by the server for this conversation (best match first); the focus stays in the
 * composer, which drives ↑ ↓ Enter Esc and tells this list which row is active.
 */
export function SavedReplyPicker({
    id,
    query,
    rows,
    loading,
    active,
    contactName,
    onPick,
    onHover,
}: {
    id: string;
    query: string;
    rows: RenderedSavedReply[];
    loading: boolean;
    active: number;
    contactName: string | null;
    onPick: (row: RenderedSavedReply) => void;
    onHover: (index: number) => void;
}) {
    const { t } = useI18n();
    const listRef = useRef<HTMLUListElement>(null);

    useEffect(() => {
        listRef.current?.querySelector<HTMLElement>(`[data-index="${active}"]`)?.scrollIntoView?.({ block: 'nearest' });
    }, [active]);

    return (
        <div className="flex flex-col overflow-hidden rounded-sm border border-line-default bg-surface shadow-e3">
            <p className="flex flex-wrap items-baseline gap-2 px-4 pt-3 pb-2">
                <span className="t-admin-overline text-fg-tertiary uppercase">{t('savedReplies.picker.label')}</span>
                <span className="t-admin-caption text-fg-tertiary">
                    {[query ? t('savedReplies.picker.matching', { q: query }) : null, contactName ? t('savedReplies.picker.filled', { name: contactName }) : null].filter(Boolean).join(' · ')}
                </span>
            </p>
            <ul ref={listRef} id={id} role="listbox" aria-label={t('savedReplies.picker.label')} className="flex max-h-72 flex-col gap-0.5 overflow-y-auto px-2 pb-1">
                {rows.map((row, i) => {
                    const blocked = row.products.find((p) => !p.available);
                    return (
                        <li
                            key={row.id}
                            id={`${id}-${row.id}`}
                            data-index={i}
                            role="option"
                            aria-selected={i === active}
                            onMouseDown={(e) => {
                                // Keep the composer focused: pick on mouse down, before the blur.
                                e.preventDefault();
                                onPick(row);
                            }}
                            onMouseEnter={() => onHover(i)}
                            className={`flex cursor-pointer items-start gap-3 rounded-xs px-3 py-2 ${i === active ? 'bg-brand-subtle' : 'hover:bg-subtle'}`}
                        >
                            <code className={`shrink-0 rounded-xs px-2 py-0.5 t-admin-mono-sm text-fg-brand ${i === active ? 'bg-surface' : 'bg-subtle'}`}>/{row.shortcut}</code>
                            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span className={`t-admin-body-strong ${i === active ? 'text-fg-brand' : 'text-fg-primary'}`}>{row.name}</span>
                                <span {...langProps(row.text)} className={`line-clamp-2 t-admin-body text-fg-secondary ${langProps(row.text).className}`}>
                                    {row.text}
                                </span>
                                {row.missing.length > 0 && (
                                    <span className="t-admin-caption text-fg-secondary">{t('savedReplies.picker.missing', { blanks: row.missing.map((b) => `{${b}}`).join(', ') })}</span>
                                )}
                                {blocked && <span className="t-admin-caption text-feedback-danger">{t('savedReplies.picker.unavailable', { name: blocked.name })}</span>}
                                {row.attachments.length > 0 && <span className="t-admin-caption text-fg-secondary">{t('inboxMedia.picker.files', { count: row.attachments.length })}</span>}
                                {row.attachments.some((a) => !a.available) && <span className="t-admin-caption text-feedback-danger">{t('inboxMedia.picker.unavailable')}</span>}
                            </span>
                        </li>
                    );
                })}
                {!loading && rows.length === 0 && (
                    <li className="px-3 py-3 t-admin-body text-fg-secondary">{query ? t('savedReplies.picker.none', { q: query }) : t('savedReplies.picker.noneYet')}</li>
                )}
            </ul>
            <div className="flex flex-wrap items-center gap-3 border-t border-line-default bg-subtle px-4 py-2 t-admin-caption text-fg-secondary">
                <span className="flex items-center gap-1">
                    <Kbd>↑ ↓</Kbd> {t('savedReplies.picker.choose')}
                </span>
                <span className="flex items-center gap-1">
                    <Kbd>{t('savedReplies.picker.keyEnter')}</Kbd> {t('savedReplies.picker.insert')}
                </span>
                <span className="flex items-center gap-1">
                    <Kbd>{t('savedReplies.picker.keyEsc')}</Kbd> {t('savedReplies.picker.close')}
                </span>
                <Link to="/inbox/saved-replies" className="ms-auto t-admin-caption-strong text-fg-brand hover:underline">
                    {t('savedReplies.picker.manage')}
                </Link>
            </div>
        </div>
    );
}
