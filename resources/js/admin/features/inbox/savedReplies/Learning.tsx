import { useId, useState } from 'react';
import { LightningIcon, XIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { ApiError } from '@/lib/api';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { IconButton } from '@/components/ui/IconButton';
import { QueryError } from '@/components/ui/QueryError';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { langProps } from '../parts';
import {
    useAddQuestionToReply,
    useAddTriggerLine,
    useDismissQuestion,
    useSuggestedReplies,
    useUnansweredQuestions,
    type RenderedSavedReply,
    type SavedReply,
    type TeachOffer,
    type UnansweredQuestion,
} from './api';

/** "just now", "5 min ago", "2 h ago", "3 d ago" — Western digits (rule 36). */
function useAgo(): (iso: string, now?: number) => string {
    const { t } = useI18n();
    return (iso, now = Date.now()) => {
        const minutes = Math.max(0, Math.floor((now - new Date(iso).getTime()) / 60_000));
        if (minutes < 1) return t('inboxLearning.ago.now');
        if (minutes < 60) return t('inboxLearning.ago.minutes', { n: minutes });
        if (minutes < 1440) return t('inboxLearning.ago.hours', { n: Math.floor(minutes / 60) });
        return t('inboxLearning.ago.days', { n: Math.floor(minutes / 1440) });
    };
}

/** The server's reason a line could not be added (a conflict names the other reply's shortcut), or a generic failure. */
function problemOf(e: unknown, field: string, fallback: string): string {
    return e instanceof ApiError ? (e.fieldError(field) ?? e.problem.detail ?? fallback) : fallback;
}

/**
 * Figma B · 48 "Saved replies · Questions nobody answered (F4)": the customer messages no saved reply
 * matched in the last 30 days, most asked first. Pick a shared reply and add the question to it as an
 * exact line, or dismiss it — it comes back if customers keep asking. The server records, ranks and
 * validates (the editor's conflict rules); this card only lists and acts.
 */
export function UnansweredCard({ replies }: { replies: SavedReply[] }) {
    const { t } = useI18n();
    const id = useId();
    const list = useUnansweredQuestions();
    const targets = replies.filter((r) => r.shared && !r.archived);
    const canManage = list.data?.meta.can_manage ?? false;
    const rows = list.data?.data ?? [];

    return (
        <section aria-labelledby={`${id}-title`} className="flex flex-col gap-3 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
            <div className="flex flex-col gap-0.5">
                <h2 id={`${id}-title`} className="t-admin-body-strong text-fg-primary">
                    {t('inboxLearning.card.title')}
                </h2>
                <p className="t-admin-caption text-fg-secondary">{t('inboxLearning.card.body')}</p>
            </div>
            {list.isError ? (
                <QueryError error={list.error} onRetry={() => void list.refetch()} />
            ) : list.isPending ? (
                <div className="h-24 animate-pulse rounded-md bg-subtle" aria-busy="true" />
            ) : rows.length === 0 ? (
                <EmptyState reason="allClear" title={t('inboxLearning.card.empty')} />
            ) : (
                <ul className="flex flex-col divide-y divide-line-default">
                    {rows.map((q) => (
                        <QuestionRow key={q.id} question={q} targets={targets} canManage={canManage} />
                    ))}
                </ul>
            )}
            {rows.length > 0 && <p className="t-admin-caption text-fg-tertiary">{t('inboxLearning.card.footer')}</p>}
        </section>
    );
}

function QuestionRow({ question, targets, canManage }: { question: UnansweredQuestion; targets: SavedReply[]; canManage: boolean }) {
    const { t } = useI18n();
    const ago = useAgo();
    const { notify } = useToast();
    const selectId = useId();
    const [replyId, setReplyId] = useState('');
    const add = useAddQuestionToReply();
    const dismiss = useDismissQuestion();
    const busy = add.isPending || dismiss.isPending;
    const lang = langProps(question.text);

    const addLine = () => {
        const target = targets.find((r) => String(r.id) === replyId);
        if (!target) return;
        add.mutate(
            { id: question.id, input: { saved_reply_id: target.id } },
            {
                onSuccess: (reply) => notify(t(reply.auto_send ? 'inboxLearning.toast.added' : 'inboxLearning.toast.addedOff', { shortcut: reply.shortcut })),
                onError: (e) => notify(problemOf(e, 'saved_reply_id', t('inboxLearning.toast.failed')), 'danger'),
            },
        );
    };

    return (
        <li className="flex flex-wrap items-center gap-3 py-3">
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <p lang={lang.lang} className={`t-admin-body text-fg-primary ${lang.className}`}>
                    {question.text}
                </p>
                <p className="t-admin-caption text-fg-tertiary tabular">
                    {t(question.count === 1 ? 'inboxLearning.card.askedOnce' : 'inboxLearning.card.asked', { count: question.count, relative: ago(question.last_seen_at) })}
                </p>
            </div>
            {canManage && (
                <div className="flex items-center gap-2">
                    <label htmlFor={selectId} className="sr-only">
                        {t('inboxLearning.card.pick')}
                    </label>
                    <Select id={selectId} size="sm" value={replyId} onChange={(e) => setReplyId(e.target.value)} className="w-56">
                        <option value="">{t('inboxLearning.card.pick')}</option>
                        {targets.map((r) => (
                            <option key={r.id} value={String(r.id)}>
                                {t('inboxLearning.card.option', { name: r.name, shortcut: r.shortcut })}
                            </option>
                        ))}
                    </Select>
                    <Button size="sm" variant="outline" disabled={!replyId || busy} onClick={addLine}>
                        {t('inboxLearning.card.add')}
                    </Button>
                    <IconButton
                        size="sm"
                        disabled={busy}
                        aria-label={t('inboxLearning.card.dismiss', { text: question.text })}
                        onClick={() => dismiss.mutate(question.id, { onSuccess: () => notify(t('inboxLearning.toast.dismissed')), onError: () => notify(t('inboxLearning.toast.failed'), 'danger') })}
                    >
                        <XIcon size={16} aria-hidden />
                    </IconButton>
                </div>
            )}
        </li>
    );
}

/**
 * Figma B · 49 composer "Suggested" (F4): up to 3 saved replies sharing words with the customer's latest
 * messages, ranked by the server (free, no AI). Picking one is exactly like picking it from the `/` picker.
 */
export function SuggestedReplies({ conversationId, lastMessageAt, enabled, onPick }: { conversationId: number; lastMessageAt: string | null; enabled: boolean; onPick: (row: RenderedSavedReply) => void }) {
    const { t } = useI18n();
    const suggestions = useSuggestedReplies(conversationId, lastMessageAt, enabled);
    const rows = enabled ? (suggestions.data ?? []) : [];
    if (rows.length === 0) return null;

    return (
        <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('inboxLearning.suggested.label')}>
            <span className="t-admin-overline text-fg-tertiary uppercase">{t('inboxLearning.suggested.title')}</span>
            {rows.map((row) => (
                <button key={row.id} type="button" onClick={() => onPick(row)} className="flex min-w-0 items-center gap-1.5 rounded-xs bg-subtle px-2 py-1 hover:bg-brand-subtle">
                    <code className="t-admin-mono-sm text-fg-brand">/{row.shortcut}</code>
                    <span {...langProps(row.name)} className={`truncate t-admin-caption text-fg-primary ${langProps(row.name).className}`}>
                        {row.name}
                    </span>
                </button>
            ))}
        </div>
    );
}

/**
 * Figma B · 49 "Answer this by itself next time?" (F4): after staff answered with a shared saved reply,
 * add the customer's message to it as a line. The server made the offer (shared reply, the viewer manages
 * shared replies, the line is new); turning on "Answer automatically" stays in the editor.
 */
export function TeachBanner({ offer, onClose }: { offer: TeachOffer; onClose: () => void }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const add = useAddTriggerLine();
    const lang = langProps(offer.text);

    return (
        <div role="status" className="flex flex-wrap items-center gap-2 rounded-sm bg-success-subtle px-3 py-2">
            <p lang={lang.lang} className={`flex min-w-0 flex-1 items-center gap-1.5 t-admin-caption text-fg-primary ${lang.className}`}>
                <LightningIcon size={14} aria-hidden className="shrink-0 text-feedback-success" />
                <span>{t('inboxLearning.teach.question', { text: offer.text, shortcut: offer.shortcut })}</span>
            </p>
            <Button
                size="sm"
                disabled={add.isPending}
                onClick={() =>
                    add.mutate(
                        { id: offer.saved_reply_id, input: { text: offer.text } },
                        {
                            onSuccess: () => {
                                notify(t(offer.auto_send ? 'inboxLearning.toast.added' : 'inboxLearning.toast.addedOff', { shortcut: offer.shortcut }));
                                onClose();
                            },
                            onError: (e) => notify(problemOf(e, 'text', t('inboxLearning.toast.failed')), 'danger'),
                        },
                    )
                }
            >
                {t('inboxLearning.card.add')}
            </Button>
            <Button size="sm" variant="ghost" onClick={onClose}>
                {t('inboxLearning.teach.notNow')}
            </Button>
        </div>
    );
}
