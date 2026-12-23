import { useEffect, useId, useLayoutEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import { Link, useLocation } from 'react-router';
import {
    ArrowCounterClockwiseIcon,
    ArrowLeftIcon,
    CheckIcon,
    ClockIcon,
    EnvelopeSimpleIcon,
    EyeSlashIcon,
    HeadsetIcon,
    InfoIcon,
    LightningIcon,
    PaperPlaneRightIcon,
    RobotIcon,
    UserPlusIcon,
    UsersThreeIcon,
    WarningCircleIcon,
    XIcon,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/lib/auth';
import { ApiError } from '@/lib/api';
import { Button } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import { QueryError } from '@/components/ui/QueryError';
import { useToast } from '@/components/ui/Toast';
import { canReplyFreely, isWebForm, useAddNote, useAssign, useAssignees, useHandBack, useMessages, useResolve, useSendFile, useSendReply, useSetAiMode, useTakeOver, type ConversationDetail, type InboxMessage } from './api';
import { canCarry, ComposerAttachment } from './ComposerAttachment';
import { InboundMedia } from './InboundMedia';
import { TemplatePanel } from './TemplatePanel';
import { NotCustomerStrip, ThreadMoreMenu } from './ThreadHeaderExtras';
import { usePickerReplies, useSendSavedReply, type InboxMediaFile, type RenderedSavedReply } from './savedReplies/api';
import { SavedReplyPicker, SLASH } from './savedReplies/SavedReplyPicker';
import { SuggestedReplies, TeachBanner } from './savedReplies/Learning';
import { AttachmentView } from './savedReplies/MediaMessage';
import type { TeachOffer } from './savedReplies/api';
import { AiDraftButton, AiDraftCard } from '@/features/ai/inbox/AiDraftCard';
import { useAiDraft } from '@/features/ai/inbox/api';
import { AiChip, ChannelIcon, ContactAvatar, channelLabel, dhakaDayTime, dhakaTime, displayPhone, langProps, useContactName } from './parts';

type Mode = 'reply' | 'note';

/**
 * Figma B · 22 centre column: the contact header (channel, phone masked unless
 * customers.view_pii, Assign to me, Resolve), the thread — customer bubbles, our replies with
 * their delivery status, internal notes (dashed, never sent), system lines — and the composer
 * with Reply / Internal note and the WhatsApp 24-hour window notice.
 *
 * The composer carries "Draft with AI" and the Suggested reply card (Figma 539:83211,
 * features/ai/inbox). The AI auto-reply (Figma B · 46): the header's AI chip and controls (Turn
 * off / on, Take over, Hand back), AI bubbles marked "sent automatically" for staff only (the
 * customer sees an ordinary reply), an "AI is typing…" bubble while an AI reply waits out its typing
 * pause, and the handover banner. Typing `/` opens the saved-reply picker (Figma B · 49). A
 * customer's files and the composer's attach and voice-note buttons (F1c) have no Figma frame yet.
 */
export function Thread({ detail }: { detail: ConversationDetail }) {
    const { t } = useI18n();
    const { data: me } = useMe();
    const canReply = can(me, 'inbox.reply');
    const name = useContactName()(detail);
    const phone = displayPhone(detail.contact);
    const assign = useAssign(detail.id);
    const resolve = useResolve(detail.id);
    const { notify } = useToast();
    const [picking, setPicking] = useState(false);
    const assignees = useAssignees(canReply && picking);
    const mine = me !== undefined && me !== null && detail.assignee?.id === me.id;
    // The back link keeps the list's view and filters (F5).
    const { search } = useLocation();

    const doAssign = (userId: number | null) =>
        assign.mutate({ user_id: userId }, { onSuccess: () => notify(t('inbox.toast.assigned')), onError: () => notify(t('inbox.toast.failed'), 'danger') });
    const doResolve = (value: boolean) =>
        resolve.mutate(value, {
            onSuccess: () => notify(t(value ? 'inbox.toast.resolved' : 'inbox.toast.reopened')),
            onError: () => notify(t('inbox.toast.failed'), 'danger'),
        });

    return (
        <section aria-label={t('inbox.threadLabel', { name })} className="flex min-h-0 min-w-0 flex-1 flex-col bg-surface">
            <header className="flex items-center gap-3 border-b border-line-default px-4 py-3 lg:px-5">
                <Link to={{ pathname: '/inbox', search }} aria-label={t('inbox.back')} className="grid size-8 place-items-center rounded-sm text-fg-primary hover:bg-subtle lg:hidden">
                    <ArrowLeftIcon size={18} aria-hidden />
                </Link>
                <ContactAvatar name={name} />
                <div className="flex min-w-0 flex-1 flex-col">
                    <h2 lang={langProps(name).lang} className={`truncate t-admin-body-strong text-fg-primary ${langProps(name).className}`}>
                        {name}
                    </h2>
                    <p className="flex min-w-0 items-center gap-1 overflow-hidden t-admin-caption whitespace-nowrap text-fg-secondary">
                        <ChannelIcon channel={detail.channel} size={13} />
                        <span>{t(channelLabel(detail.channel))}</span>
                        {phone && <span className="tabular">· {phone}</span>}
                        {detail.assignee && <span className="min-w-0 truncate">· {mine ? t('inbox.assignedToMe') : t('inbox.assignedTo', { name: detail.assignee.name })}</span>}
                    </p>
                </div>
                <AiChip state={detail.ai.state} />
                {canReply && (
                    <div className="flex shrink-0 items-center gap-1.5">
                        <AiControls detail={detail} />
                        {!mine && me && (
                            <Button variant="outline" size="sm" disabled={assign.isPending} onClick={() => doAssign(me.id)}>
                                <UserPlusIcon size={16} aria-hidden />
                                {t('inbox.assignToMe')}
                            </Button>
                        )}
                        {picking ? (
                            <select
                                aria-label={t('inbox.assignTo')}
                                className="h-8 rounded-sm border border-line-default bg-surface px-2 t-admin-caption text-fg-primary focus:border-line-focus focus:shadow-none"
                                value={detail.assignee?.id ?? ''}
                                onChange={(e) => {
                                    setPicking(false);
                                    doAssign(e.target.value === '' ? null : Number(e.target.value));
                                }}
                                onBlur={() => setPicking(false)}
                            >
                                <option value="">{t('inbox.unassign')}</option>
                                {(assignees.data ?? []).map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.name}
                                    </option>
                                ))}
                            </select>
                        ) : (
                            <IconButton variant="ghost" size="sm" aria-label={t('inbox.assignTo')} onClick={() => setPicking(true)}>
                                <UsersThreeIcon size={16} aria-hidden />
                            </IconButton>
                        )}
                        {detail.status === 'open' ? (
                            <Button variant="ghost" size="sm" disabled={resolve.isPending} onClick={() => doResolve(true)}>
                                <CheckIcon size={16} aria-hidden />
                                {t('inbox.resolve')}
                            </Button>
                        ) : (
                            <Button variant="ghost" size="sm" disabled={resolve.isPending} onClick={() => doResolve(false)}>
                                <ArrowCounterClockwiseIcon size={16} aria-hidden />
                                {t('inbox.reopen')}
                            </Button>
                        )}
                    </div>
                )}
                <ThreadMoreMenu detail={detail} mine={mine} onAssignToMe={() => me && doAssign(me.id)} />
            </header>
            <NotCustomerStrip detail={detail} />

            <Messages conversationId={detail.id} detail={detail} />

            {detail.ai.state === 'handed_over' && detail.ai.handover_reason !== 'taken_over' && (
                <p role="status" className="mx-4 mb-2 flex items-start gap-2 rounded-sm bg-warning-subtle px-3 py-2 t-admin-caption text-fg-primary lg:mx-5">
                    <HeadsetIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
                    <span>
                        <span className="t-admin-caption-strong">{t('inbox.ai.handoverBanner')}</span>
                        {' · '}
                        {t(`inbox.handover.${detail.ai.handover_reason ?? 'other'}` as MessageKey)}
                    </span>
                </p>
            )}

            {canReply ? (
                <Composer detail={detail} />
            ) : (
                <p className="border-t border-line-default px-5 py-4 t-admin-caption text-fg-secondary">{t('inbox.composer.noPermission')}</p>
            )}
        </section>
    );
}

/** Figma B · 46: Turn off / Take over while the AI answers; Hand back when paused or handed over; Turn on when off. */
function AiControls({ detail }: { detail: ConversationDetail }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const setMode = useSetAiMode(detail.id);
    const takeOver = useTakeOver(detail.id);
    const handBack = useHandBack(detail.id);
    const busy = setMode.isPending || takeOver.isPending || handBack.isPending;
    const failed = { onError: () => notify(t('inbox.ai.toast.failed'), 'danger') };
    const state = detail.ai.state;

    if (state === 'unavailable') return null;
    if (state === 'active') {
        return (
            <>
                <Button variant="outline" size="sm" disabled={busy} onClick={() => takeOver.mutate(undefined, failed)}>
                    <HeadsetIcon size={16} aria-hidden />
                    {t('inbox.ai.takeOver')}
                </Button>
                <Button variant="ghost" size="sm" disabled={busy} onClick={() => setMode.mutate('off', failed)}>
                    {t('inbox.ai.turnOff')}
                </Button>
            </>
        );
    }
    if (state === 'off') {
        return (
            <Button variant="ghost" size="sm" disabled={busy} onClick={() => setMode.mutate('auto', failed)}>
                <RobotIcon size={16} aria-hidden />
                {t('inbox.ai.turnOn')}
            </Button>
        );
    }
    return (
        <Button variant="outline" size="sm" disabled={busy} onClick={() => handBack.mutate(undefined, failed)}>
            <RobotIcon size={16} aria-hidden />
            {t('inbox.ai.handBack')}
        </Button>
    );
}

function Messages({ conversationId, detail }: { conversationId: number; detail: ConversationDetail }) {
    const { t } = useI18n();
    const messages = useMessages(conversationId);
    const scroller = useRef<HTMLDivElement>(null);
    const items = [...(messages.data?.pages ?? [])].reverse().flatMap((p) => [...p.data].reverse());
    const newest = items[items.length - 1]?.id;

    useLayoutEffect(() => {
        const el = scroller.current;
        if (el) el.scrollTop = el.scrollHeight;
    }, [newest]);

    return (
        <div ref={scroller} className="min-h-0 flex-1 overflow-y-auto px-4 py-4 lg:px-5" aria-live="polite">
            {messages.isError ? (
                <QueryError error={messages.error} onRetry={() => void messages.refetch()} />
            ) : (
                <ol className="flex flex-col gap-4">
                    {messages.hasNextPage && (
                        <li className="self-center">
                            <Button variant="ghost" size="sm" disabled={messages.isFetchingNextPage} onClick={() => void messages.fetchNextPage()}>
                                {t('inbox.olderMessages')}
                            </Button>
                        </li>
                    )}
                    {items.map((m) => (
                        <MessageItem key={m.id} message={m} channel={detail.channel} />
                    ))}
                    {detail.visitor?.typing && (
                        <li className="flex flex-col items-start gap-1" data-kind="visitor-typing">
                            <div className="flex items-center gap-2 rounded-md border border-line-default bg-surface px-4 py-3" role="status" aria-label={t('visitor.typing')}>
                                <span aria-hidden className="flex items-center gap-1">
                                    {[0, 150, 300].map((delay) => (
                                        <span key={delay} className="size-1.5 animate-bounce rounded-full bg-line-strong motion-reduce:animate-none" style={{ animationDelay: `${delay}ms` }} />
                                    ))}
                                </span>
                                <span className="t-admin-caption text-fg-secondary">{t('visitor.typing')}</span>
                            </div>
                        </li>
                    )}
                </ol>
            )}
        </div>
    );
}

const failureKey = (code: string | null): MessageKey => {
    if (code === 'outside_window' || code === 'not_configured' || code === 'transport' || code === 'unconfirmed' || code === 'template_unavailable' || code === 'template_not_allowed') return `inbox.failure.${code}` as MessageKey;
    return 'inbox.failure.other';
};

export function MessageItem({ message: m, channel }: { message: InboxMessage; channel: ConversationDetail['channel'] }) {
    const { t, locale } = useI18n();
    const time = m.at ? dhakaTime(m.at, locale) : '';
    const body = langProps(m.body ?? m.caption ?? null);

    if (m.kind === 'system') {
        const by = m.actor === 'customer' ? '' : (m.actor ?? '');
        const text =
            m.system_event === 'reopened' && m.actor === 'customer'
                ? t('inbox.system.reopenedByCustomer')
                : m.system_event === 'ai_handed_over' && m.reason === 'taken_over'
                  ? t('inbox.system.ai_taken_over', { by })
                  : t(`inbox.system.${m.system_event ?? 'reopened'}` as MessageKey, {
                        by,
                        name: m.assignee_name ?? '',
                        reason: t(`inbox.handover.${m.reason ?? 'other'}` as MessageKey),
                        time: m.until ? dhakaDayTime(m.until, locale) : '',
                    });
        return (
            <li className="flex justify-center">
                <span className="inline-flex max-w-full items-center gap-1.5 rounded-sm border border-line-default bg-canvas px-3 py-1.5 t-admin-caption text-fg-secondary">
                    <InfoIcon size={14} aria-hidden className="shrink-0" />
                    <span className="min-w-0 truncate">{text}</span>
                    <span className="shrink-0 tabular whitespace-nowrap text-fg-tertiary">· {time}</span>
                </span>
            </li>
        );
    }

    if (m.kind === 'note') {
        return (
            <li className="flex flex-col items-end gap-1" data-kind="note">
                <div className="max-w-[85%] rounded-md border border-dashed border-feedback-warning bg-warning-subtle px-4 py-3">
                    <p className="mb-1 flex items-center gap-1 t-admin-overline text-fg-secondary">
                        <EyeSlashIcon size={14} aria-hidden />
                        {t('inbox.msg.noteTitle')}
                    </p>
                    <p lang={body.lang} className={`t-admin-body whitespace-pre-wrap text-fg-primary ${body.className}`}>
                        {m.body}
                    </p>
                </div>
                <p className="t-admin-caption text-fg-secondary">{t('inbox.msg.noteMeta', { name: m.sender?.name ?? '' })}</p>
            </li>
        );
    }

    const inbound = m.direction === 'in';
    const received = m.inbound_media ?? [];
    const content = m.body ?? m.caption ?? t('inbox.msg.unsupported', { type: m.unsupported_type ?? '' });
    const failed = m.delivery_status === 'failed';
    const ai = m.author === 'ai';
    // A saved reply that answered by itself, free (F2; Figma 735:64549): green, not the AI's brand.
    const auto = m.author === 'auto' ? m.auto : null;
    // The welcome message (F3): a saved reply sent free on a first message or after a quiet gap — info-toned.
    const welcome = m.author === 'welcome' ? m.welcome : null;
    // A follow-up reminder (F8): judged hot or warm by rules, sent free inside the 24-hour window — grape-toned.
    const followUp = m.author === 'follow_up' ? m.follow_up : null;
    // A broadcast to recent chatters (F9): the owner's message to everyone who wrote lately — brand-toned.
    const broadcast = m.author === 'broadcast' ? m.broadcast : null;
    const followUpNth = followUp ? t(followUp.step >= 2 ? 'inboxFollowUps.nth.2' : 'inboxFollowUps.nth.1') : '';

    if (followUp && m.delivery_status === 'queued') {
        return (
            <li className="flex flex-col items-end gap-1" data-kind="follow-up-typing">
                <div className="flex items-center gap-2 rounded-md border border-dashed border-grape bg-grape-subtle px-4 py-3" role="status" aria-label={t('inboxFollowUps.thread.typing')}>
                    <span aria-hidden className="flex items-center gap-1">
                        {[0, 150, 300].map((delay) => (
                            <span key={delay} className="size-1.5 animate-bounce rounded-full bg-grape motion-reduce:animate-none" style={{ animationDelay: `${delay}ms` }} />
                        ))}
                    </span>
                    <span className="t-admin-caption-strong text-fg-primary">{t('inboxFollowUps.thread.typing')}</span>
                </div>
                <p className="max-w-[85%] text-right t-admin-caption text-fg-secondary">{t('inboxFollowUps.thread.typingHint')}</p>
            </li>
        );
    }

    if (welcome && m.delivery_status === 'queued') {
        return (
            <li className="flex flex-col items-end gap-1" data-kind="welcome-typing">
                <div className="flex items-center gap-2 rounded-md border border-dashed border-feedback-info bg-info-subtle px-4 py-3" role="status" aria-label={t('savedReplies.welcome.thread.typing')}>
                    <span aria-hidden className="flex items-center gap-1">
                        {[0, 150, 300].map((delay) => (
                            <span key={delay} className="size-1.5 animate-bounce rounded-full bg-feedback-info motion-reduce:animate-none" style={{ animationDelay: `${delay}ms` }} />
                        ))}
                    </span>
                    <span className="t-admin-caption-strong text-fg-primary">{t('savedReplies.welcome.thread.typing')}</span>
                </div>
                <p className="max-w-[85%] text-right t-admin-caption text-fg-secondary">{t('savedReplies.welcome.thread.typingHint')}</p>
            </li>
        );
    }

    if (auto && m.delivery_status === 'queued') {
        return (
            <li className="flex flex-col items-end gap-1" data-kind="auto-typing">
                <div className="flex items-center gap-2 rounded-md border border-dashed border-feedback-success bg-success-subtle px-4 py-3" role="status" aria-label={t('savedReplies.thread.typing')}>
                    <span aria-hidden className="flex items-center gap-1">
                        {[0, 150, 300].map((delay) => (
                            <span key={delay} className="size-1.5 animate-bounce rounded-full bg-feedback-success motion-reduce:animate-none" style={{ animationDelay: `${delay}ms` }} />
                        ))}
                    </span>
                    <span className="t-admin-caption-strong text-fg-primary">{t('savedReplies.thread.typing')}</span>
                </div>
                <p className="max-w-[85%] text-right t-admin-caption text-fg-secondary">{t('savedReplies.thread.typingHint')}</p>
            </li>
        );
    }

    // An AI reply waiting out its typing pause: the customer sees "typing…", staff see the same.
    if (ai && m.delivery_status === 'queued') {
        return (
            <li className="flex flex-col items-end gap-1" data-kind="ai-typing">
                <div className="flex items-center gap-2 rounded-md border border-dashed border-line-brand bg-brand-subtle px-4 py-3" role="status" aria-label={t('inbox.ai.typing')}>
                    <span aria-hidden className="flex items-center gap-1">
                        {[0, 150, 300].map((delay) => (
                            <span key={delay} className="size-1.5 animate-bounce rounded-full bg-brand motion-reduce:animate-none" style={{ animationDelay: `${delay}ms` }} />
                        ))}
                    </span>
                    <span className="t-admin-caption-strong text-fg-primary">{t('inbox.ai.typing')}</span>
                </div>
                <p className="max-w-[85%] text-right t-admin-caption text-fg-secondary">{t('inbox.ai.typingHint')}</p>
            </li>
        );
    }

    return (
        <li className={`flex flex-col gap-1 ${inbound ? 'items-start' : 'items-end'}`} data-kind={inbound ? 'in' : 'out'}>
            <div
                className={`max-w-[85%] rounded-md px-4 py-3 ${inbound ? 'border border-line-default bg-surface' : auto ? 'border border-feedback-success bg-success-subtle' : followUp ? 'border border-grape bg-grape-subtle' : broadcast ? 'border border-line-brand bg-brand-subtle' : welcome ? 'border border-feedback-info bg-info-subtle' : ai ? 'border border-line-brand bg-brand-subtle' : 'bg-brand-subtle'} ${failed ? 'border border-line-danger' : ''}`}
            >
                {m.kind === 'template' && <p className="mb-1 t-admin-overline text-fg-secondary">{t('inbox.msg.template', { name: m.template?.name ?? '' })}</p>}
                {/* F1c: what the customer sent; its caption follows. */}
                {received.length > 0 && <InboundMedia media={received} />}
                {/* F1b: a photo, video or voice note from a saved reply; the body is only its text fallback. */}
                {m.attachment ? (
                    <AttachmentView type={m.attachment.type} url={m.attachment.url} name={m.attachment.name} />
                ) : received.length > 0 && !m.body && !m.caption ? null : (
                    <p lang={body.lang} className={`t-admin-body whitespace-pre-wrap break-words text-fg-primary ${m.body || m.caption ? body.className : 'italic text-fg-secondary'}`}>
                        {content}
                    </p>
                )}
            </div>
            <p className="flex items-center gap-1 t-admin-caption text-fg-secondary">
                {inbound ? (
                    <>
                        <span>{t(channelLabel(channel))}</span>
                        <span className="tabular">· {time}</span>
                    </>
                ) : (
                    <>
                        {auto ? (
                            <span className="t-admin-caption-strong text-feedback-success">{t('savedReplies.thread.author', { shortcut: auto.shortcut })}</span>
                        ) : broadcast ? (
                            <span className="t-admin-caption-strong text-fg-brand" data-kind="broadcast">
                                {t(broadcast.test ? 'inboxBroadcasts.thread.authorTest' : 'inboxBroadcasts.thread.author', { name: broadcast.name })}
                            </span>
                        ) : followUp ? (
                            <span className="t-admin-caption-strong text-grape">
                                {t('inboxFollowUps.thread.author', {
                                    temperature: t(followUp.temperature === 'hot' ? 'inboxFollowUps.thread.hot' : 'inboxFollowUps.thread.warm'),
                                    nth: followUpNth,
                                    shortcut: followUp.shortcut,
                                })}
                            </span>
                        ) : welcome ? (
                            <span className="t-admin-caption-strong text-feedback-info">
                                {t(welcome.returning ? 'savedReplies.welcome.thread.authorBack' : 'savedReplies.welcome.thread.author', { shortcut: welcome.shortcut })}
                            </span>
                        ) : ai ? (
                            <span className="inline-flex items-center gap-1 text-fg-brand">
                                <RobotIcon size={13} weight="fill" aria-hidden />
                                {t('inbox.ai.author')} · {t(m.ai?.holding ? 'inbox.ai.holding' : 'inbox.ai.sentAuto')}
                                {m.ai?.confidence != null && !m.ai.holding && <span className="tabular text-fg-secondary">· {t('inbox.ai.confidence', { n: m.ai.confidence })}</span>}
                            </span>
                        ) : (
                            <span>{m.sender?.name ?? t('inbox.msg.you')}</span>
                        )}
                        <span className="tabular">· {time}</span>
                        {m.tag === 'HUMAN_AGENT' && <span>· {t('inbox.msg.humanAgent')}</span>}
                        {m.delivery_status && (
                            <span className={failed ? 'inline-flex items-center gap-1 text-feedback-danger' : ''}>
                                {failed && <WarningCircleIcon size={14} aria-hidden />}· {t(`inbox.delivery.${m.delivery_status}` as MessageKey)}
                            </span>
                        )}
                    </>
                )}
            </p>
            {failed && <p className="t-admin-caption text-feedback-danger">{t(failureKey(m.failure_code))}</p>}
            {followUp && (
                <p className="max-w-[85%] text-right t-admin-caption text-fg-tertiary" data-kind="follow-up-note">
                    {t(followUp.temperature === 'hot' ? 'inboxFollowUps.thread.judgedHot' : 'inboxFollowUps.thread.judgedWarm')}{' '}
                    {t(followUp.temperature === 'hot' && followUp.step < 2 ? 'inboxFollowUps.thread.next' : 'inboxFollowUps.thread.last')}
                </p>
            )}
            {welcome && (
                <p className="max-w-[85%] text-right t-admin-caption text-fg-tertiary">
                    {t(welcome.returning ? 'savedReplies.welcome.thread.noteBack' : 'savedReplies.welcome.thread.note')}
                </p>
            )}
            {auto && (
                <p className="max-w-[85%] text-right t-admin-caption text-fg-tertiary">
                    {t(auto.match === 'words' ? 'savedReplies.thread.matchWords' : 'savedReplies.thread.matchExact', { trigger: auto.trigger })}
                </p>
            )}
        </li>
    );
}

/** "24-hour window open" in the channel's own words. */
function windowOpenKey(channel: ConversationDetail['channel']): MessageKey {
    if (channel === 'messenger') return 'inbox.window.openMessenger';
    if (channel === 'instagram') return 'inboxInstagram.window.open';
    return 'inbox.window.open';
}

/** Why nothing can be sent (reply state `closed`). Messenger: 24 h passed with the human-agent tag off, or 7 days passed. */
function closedReason(detail: ConversationDetail): MessageKey {
    const closedAt = detail.reply.window_closes_at;
    if ((detail.channel !== 'messenger' && detail.channel !== 'instagram') || !closedAt) return 'inbox.window.never';
    // The 24-hour window closed at `closedAt`; Meta's human-agent tag reaches 6 days further.
    const humanOff = Date.now() < new Date(closedAt).getTime() + 6 * 86_400_000;
    if (detail.channel === 'instagram') return humanOff ? 'inboxInstagram.closed.humanOff' : 'inboxInstagram.closed.tooOld';
    return humanOff ? 'inbox.closed.messenger' : 'inbox.closed.tooOld';
}

/**
 * Reply / Internal note. The server's reply state decides the reply side: `open` is a normal
 * reply; `human_agent` (Messenger 24 h – 7 days, switch on) is a normal reply with a notice that
 * it goes with Meta's human-agent tag; `template_only` (WhatsApp after the window) replaces the
 * reply box with {@see TemplatePanel}; `closed` disables it with the reason — on the web form
 * (inbound only) that is "reply by WhatsApp or call {phone}". A note is always allowed.
 */
export function Composer({ detail }: { detail: ConversationDetail }) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const [mode, setMode] = useState<Mode>('reply');
    const [text, setText] = useState('');
    const [error, setError] = useState<string | null>(null);
    const reply = useSendReply(detail.id);
    const sendFile = useSendFile(detail.id);
    const note = useAddNote(detail.id);
    // F1c: one attached file, sent with the reply (never with a note or a picked saved reply).
    const [file, setFile] = useState<InboxMediaFile | null>(null);
    const [uploading, setUploading] = useState(false);
    const sendSaved = useSendSavedReply(detail.id);
    const state = detail.reply.state;
    const replyBlocked = mode === 'reply' && !canReplyFreely(state);
    const pending = reply.isPending || sendFile.isPending || note.isPending || sendSaved.isPending;
    const aiDraft = useAiDraft(detail.id);
    const contactName = useContactName();
    const boxRef = useRef<HTMLTextAreaElement>(null);
    const pickerId = useId();

    // Saved replies (Figma B · 49): `/word` alone in the box opens the picker; a picked reply is
    // sent through its own endpoint, which refuses an unfilled blank and adds its product cards.
    const [picked, setPicked] = useState<RenderedSavedReply | null>(null);
    const [pickerIndex, setPickerIndex] = useState(0);
    const [pickerDismissed, setPickerDismissed] = useState(false);
    const slash = mode === 'reply' && !replyBlocked && !file ? SLASH.exec(text) : null;
    const pickerOpen = slash !== null && !pickerDismissed;
    const query = slash?.[1] ?? '';
    const picker = usePickerReplies(detail.id, query, pickerOpen);
    const pickerRows = pickerOpen ? (picker.data ?? []) : [];
    const unfilled = picked ? picked.missing.filter((b) => text.includes(`{${b}}`)) : [];
    // A picked reply that sends product cards or files (F1b) may go with an empty text box.
    const productsOnly = picked !== null && (picked.products.length > 0 || picked.attachments.length > 0);
    // F4: suggested replies while the box is empty, and the offer to teach a reply after sending it.
    const [teach, setTeach] = useState<TeachOffer | null>(null);
    const suggest = mode === 'reply' && !replyBlocked && text === '' && picked === null && file === null && !uploading;
    const fileToSend = mode === 'reply' ? file : null;
    const fileBlocked = mode === 'reply' && (uploading || (file !== null && !canCarry(file, detail.channel)));

    useEffect(() => {
        setText('');
        setError(null);
        setPicked(null);
        setTeach(null);
        setFile(null);
        setUploading(false);
    }, [detail.id]);

    const pick = (row: RenderedSavedReply) => {
        setText(row.text);
        setPicked(row);
        setPickerIndex(0);
        setError(null);
        requestAnimationFrame(() => boxRef.current?.focus());
    };

    const openPicker = () => {
        setMode('reply');
        setText('/');
        setPicked(null);
        setPickerDismissed(false);
        setPickerIndex(0);
        requestAnimationFrame(() => boxRef.current?.focus());
    };

    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        const body = text.trim();
        const savedReply = mode === 'reply' ? picked : null;
        if ((!body && !fileToSend && !(savedReply && productsOnly)) || fileBlocked || replyBlocked || pending || pickerOpen) return;
        const done = {
            onSuccess: () => {
                setText('');
                setError(null);
                setPicked(null);
                if (fileToSend) setFile(null);
                notify(t(mode === 'reply' ? 'inbox.toast.sent' : 'inbox.toast.noted'));
            },
            onError: (e: unknown) =>
                setError(e instanceof ApiError ? (e.fieldError('text') ?? e.problem.detail ?? e.fieldError('body') ?? t('inbox.toast.failed')) : t('inbox.toast.failed')),
        };
        if (savedReply)
            sendSaved.mutate(
                { id: savedReply.id, input: { text: body } },
                {
                    ...done,
                    onSuccess: (result) => {
                        done.onSuccess();
                        setTeach(result.meta?.teach ?? null);
                    },
                },
            );
        else if (fileToSend) sendFile.mutate({ inbox_media_file_id: fileToSend.id, body: body || null }, done);
        else if (mode === 'reply') reply.mutate({ body }, done);
        else note.mutate({ body }, done);
    };

    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (pickerOpen) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                const n = pickerRows.length;
                if (n > 0) setPickerIndex((i) => (i + (e.key === 'ArrowDown' ? 1 : n - 1)) % n);
                return;
            }
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                const row = pickerRows[pickerIndex];
                if (row) pick(row);
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                setPickerDismissed(true);
                return;
            }
        }
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) submit();
    };

    const closesAt = detail.reply.window_closes_at;
    const webFormPhone = displayPhone(detail.contact);
    const notice =
        mode === 'reply' && state === 'human_agent' && closesAt
            ? t(detail.channel === 'instagram' ? 'inboxInstagram.window.humanAgent' : 'inbox.window.humanAgent', { time: dhakaDayTime(closesAt, locale) })
            : detail.window.applies && state === 'open' && closesAt
              ? t(windowOpenKey(detail.channel), { time: dhakaDayTime(closesAt, locale) })
              : null;

    return (
        <div className="flex flex-col gap-2 border-t border-line-default px-4 py-3 lg:px-5">
            <AiDraftCard
                state={aiDraft}
                onUse={(draft) => {
                    setMode('reply');
                    setText(draft);
                    aiDraft.discard();
                }}
            />
            <div className="flex items-center gap-1">
                <div role="radiogroup" aria-label={t('inbox.composer.modes')} className="flex items-center gap-1">
                    {(['reply', 'note'] as const).map((m) => (
                        <button
                            key={m}
                            type="button"
                            role="radio"
                            aria-checked={mode === m}
                            onClick={() => setMode(m)}
                            className={`h-7 rounded-sm px-2.5 ${mode === m ? 'bg-subtle t-admin-caption-strong text-fg-primary' : 't-admin-caption text-fg-secondary hover:text-fg-primary'}`}
                        >
                            {t(m === 'reply' ? 'inbox.composer.reply' : 'inbox.composer.note')}
                        </button>
                    ))}
                </div>
                <span className="ml-auto flex items-center gap-1">
                    {!replyBlocked && !file && !uploading && (
                        <Button type="button" size="sm" variant="ghost" onClick={openPicker}>
                            <LightningIcon size={16} aria-hidden />
                            {t('savedReplies.composer.open')}
                        </Button>
                    )}
                    <AiDraftButton state={aiDraft} />
                </span>
            </div>
            {mode === 'reply' && state === 'template_only' ? (
                <TemplatePanel detail={detail} />
            ) : (
                <form onSubmit={submit} className="flex flex-col gap-2">
                    {mode === 'reply' && state === 'closed' && isWebForm(detail.channel) && (
                        <p role="status" className="flex items-start gap-2 rounded-sm bg-info-subtle px-3 py-2 t-admin-caption text-fg-primary">
                            <EnvelopeSimpleIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-info" />
                            {webFormPhone ? t('inbox.closed.webForm', { phone: webFormPhone }) : t('inbox.closed.webFormNoPhone')}
                        </p>
                    )}
                    {mode === 'reply' && state === 'closed' && !isWebForm(detail.channel) && (
                        <p role="status" className="flex items-start gap-2 rounded-sm bg-warning-subtle px-3 py-2 t-admin-caption text-fg-primary">
                            <ClockIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
                            {t(closedReason(detail))}
                        </p>
                    )}
                    {mode === 'reply' && detail.visitor && !detail.visitor.online && detail.visitor.left_at && (
                        <p role="status" className="flex items-start gap-2 rounded-sm bg-info-subtle px-3 py-2 t-admin-caption text-fg-primary">
                            <InfoIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-info" />
                            {t('visitor.composerLeft')}
                        </p>
                    )}
                    {mode === 'reply' && state === 'human_agent' && (
                        <p role="status" className="flex items-start gap-2 rounded-sm bg-info-subtle px-3 py-2 t-admin-caption text-fg-primary">
                            <InfoIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-info" />
                            {t('inbox.humanAgent.notice')}
                        </p>
                    )}
                    {pickerOpen && (
                        <SavedReplyPicker
                            id={pickerId}
                            query={query}
                            rows={pickerRows}
                            loading={picker.isPending}
                            active={Math.min(pickerIndex, Math.max(0, pickerRows.length - 1))}
                            contactName={contactName(detail)}
                            onPick={pick}
                            onHover={setPickerIndex}
                        />
                    )}
                    {mode === 'reply' && picked && (
                        <div className="flex flex-col gap-1 rounded-sm bg-brand-subtle px-3 py-2">
                            <p className="flex items-center gap-2 t-admin-caption-strong text-fg-brand">
                                <LightningIcon size={14} aria-hidden />
                                <span className="min-w-0 flex-1 truncate">{t('savedReplies.picker.attached', { shortcut: picked.shortcut })}</span>
                                <IconButton type="button" size="sm" aria-label={t('savedReplies.picker.detach')} onClick={() => setPicked(null)}>
                                    <XIcon size={14} aria-hidden />
                                </IconButton>
                            </p>
                            {picked.products.length > 0 && (
                                <p className="t-admin-caption text-fg-secondary">{t('savedReplies.picker.alsoSends', { names: picked.products.map((p) => p.name).join(', ') })}</p>
                            )}
                            {picked.attachments.length > 0 && (
                                <div className="flex flex-wrap items-center gap-2">
                                    {picked.attachments.map((a, i) => (
                                        <AttachmentView key={i} type={a.type} url={a.url} name={a.name} />
                                    ))}
                                </div>
                            )}
                            {unfilled.length > 0 && (
                                <p className="t-admin-caption text-fg-primary">{t('savedReplies.picker.missing', { blanks: unfilled.map((b) => `{${b}}`).join(', ') })}</p>
                            )}
                        </div>
                    )}
                    {mode === 'reply' && !replyBlocked && !picked && (
                        <ComposerAttachment key={detail.id} channel={detail.channel} file={file} uploading={uploading} onFile={setFile} onUploading={setUploading} />
                    )}
                    <SuggestedReplies conversationId={detail.id} lastMessageAt={detail.last_message_at} enabled={suggest} onPick={pick} />
                    <label className="sr-only" htmlFor={`composer-${detail.id}`}>
                        {t(mode === 'reply' ? 'inbox.composer.reply' : 'inbox.composer.note')}
                    </label>
                    <textarea
                        ref={boxRef}
                        id={`composer-${detail.id}`}
                        rows={2}
                        value={text}
                        disabled={replyBlocked}
                        onChange={(e) => {
                            setText(e.target.value);
                            setPickerDismissed(false);
                            setPickerIndex(0);
                        }}
                        onKeyDown={onKeyDown}
                        role={pickerOpen ? 'combobox' : undefined}
                        aria-expanded={pickerOpen ? true : undefined}
                        aria-controls={pickerOpen ? pickerId : undefined}
                        aria-activedescendant={pickerOpen && pickerRows[pickerIndex] ? `${pickerId}-${pickerRows[pickerIndex].id}` : undefined}
                        aria-autocomplete={pickerOpen ? 'list' : undefined}
                        placeholder={t(mode === 'reply' ? 'inbox.composer.replyPlaceholder' : 'inbox.composer.notePlaceholder')}
                        aria-invalid={error ? true : undefined}
                        className={`min-h-15 w-full resize-y rounded-sm border-2 px-3 py-2 t-admin-body text-fg-primary outline-none placeholder:text-fg-tertiary focus:border-line-focus disabled:cursor-not-allowed disabled:bg-disabled ${
                            mode === 'note' ? 'border-dashed border-feedback-warning bg-warning-subtle' : 'border-line-brand bg-surface'
                        }`}
                    />
                    {error && <p className="t-admin-caption text-feedback-danger">{error}</p>}
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="flex min-w-0 items-center gap-1.5 t-admin-caption text-fg-secondary">
                            {notice && (
                                <>
                                    <ChannelIcon channel={detail.channel} size={14} />
                                    <span className="truncate">{notice}</span>
                                </>
                            )}
                            {!notice && <span>{t('inbox.composer.sendHint')}</span>}
                        </p>
                        <Button type="submit" size="sm" variant={mode === 'note' ? 'outline' : 'primary'} disabled={(!text.trim() && !fileToSend && !(mode === 'reply' && productsOnly)) || fileBlocked || replyBlocked || pending || pickerOpen}>
                            {mode === 'reply' && <PaperPlaneRightIcon size={16} aria-hidden />}
                            {t(mode === 'reply' ? 'inbox.composer.send' : 'inbox.composer.addNote')}
                        </Button>
                    </div>
                </form>
            )}
            {teach && <TeachBanner offer={teach} onClose={() => setTeach(null)} />}
        </div>
    );
}
