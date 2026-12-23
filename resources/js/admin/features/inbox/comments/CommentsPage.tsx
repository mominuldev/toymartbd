import { useId, useState } from 'react';
import { Link } from 'react-router';
import { ArrowSquareOutIcon, CheckIcon, EyeIcon, EyeSlashIcon, FacebookLogoIcon, InstagramLogoIcon, PackageIcon, TrashIcon, ChatTextIcon, XIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { IconButton } from '@/components/ui/IconButton';
import { QueryError } from '@/components/ui/QueryError';
import { SearchField } from '@/components/ui/SearchField';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { StatusChip } from '@/components/ui/StatusChip';
import { TabButton, TabList } from '@/components/ui/Tabs';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { useProductOptions } from '../api';
import { Chip, dhakaDayTime, langProps } from '../parts';
import { CommentRulesCard } from './CommentRulesCard';
import {
    commentPlatformFilters,
    commentTabs,
    useCommentAction,
    useComments,
    useSetPostProduct,
    type CommentAction,
    type CommentPlatform,
    type CommentPlatformFilter,
    type CommentTab,
    type InboxComment,
} from './api';

type Tone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'brand';

/** The chip's tone per outcome — the label says it; the tone only adds the icon shape and tint. */
const outcomeTone: Record<InboxComment['outcome'], Tone> = {
    answered_free: 'success',
    thanked: 'success',
    answered_by_staff: 'success',
    hidden_phone: 'warning',
    hidden_blocked: 'warning',
    hidden_complaint: 'danger',
    hidden_by_staff: 'neutral',
    deleted_blocked: 'neutral',
    deleted: 'neutral',
    flagged_complaint: 'danger',
    needs_you: 'brand',
    done: 'neutral',
    waiting: 'info',
    checking: 'info',
};

/** Copy that names the platform: the Facebook key, or its `…Instagram` twin for an Instagram comment. */
type PlatformCopy =
    | 'inboxComments.empty.all'
    | 'inboxComments.post.untitled'
    | 'inboxComments.post.open'
    | 'inboxComments.outcome.waiting'
    | 'inboxComments.row.private'
    | 'inboxComments.delete.body'
    | 'inboxComments.toast.reply'
    | 'inboxComments.toast.hide'
    | 'inboxComments.toast.unhide'
    | 'inboxComments.toast.delete';
const onPlatform = (key: PlatformCopy, platform: CommentPlatform | CommentPlatformFilter): MessageKey => (platform === 'instagram' ? (`${key}Instagram` as MessageKey) : key);

/** The platform chip — icon plus word, never colour alone. */
const platformLook: Record<CommentPlatform, { icon: typeof FacebookLogoIcon; tile: string; tint: string }> = {
    facebook: { icon: FacebookLogoIcon, tile: 'bg-tile-sky', tint: 'text-feedback-info' },
    instagram: { icon: InstagramLogoIcon, tile: 'bg-tile-pink', tint: 'text-fg-ink-pink' },
};

function PlatformChip({ platform }: { platform: CommentPlatform }) {
    const { t } = useI18n();
    const look = platformLook[platform];
    return (
        <Chip icon={look.icon} tile={look.tile} tint={look.tint}>
            {t(`inboxComments.platform.${platform}`)}
        </Chip>
    );
}

/**
 * Inbox › Comments (F6): every comment under the Facebook Page's and the linked Instagram account's posts, what the free rules answered or
 * hid, and what needs a person. The server decides every rule and every outcome; this page shows them,
 * and sends Done / Reply publicly / Hide / Unhide / Delete, each queued by the server.
 */
export function CommentsPage() {
    const { t } = useI18n();
    const [tab, setTab] = useState<CommentTab>('to_check');
    const [platform, setPlatform] = useState<CommentPlatformFilter>('all');
    const list = useComments(tab, platform);
    const rows = list.data?.pages.flatMap((p) => p.data) ?? [];
    const counts = list.data?.pages[0]?.meta.counts;
    const [rulesOpen, setRulesOpen] = useState(false);

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                breadcrumb={[{ label: t('inboxComments.crumbInbox'), to: '/inbox' }, { label: t('inboxComments.title') }]}
                title={t('inboxComments.title')}
                subtitle={t('inboxComments.subtitle')}
                actions={
                    <div className="flex flex-wrap items-center gap-3">
                        <Link to="/inbox/saved-replies" className="inline-flex h-10 items-center gap-2 rounded-sm border border-line-default bg-surface px-4 t-admin-button text-fg-primary hover:bg-subtle">
                            {t('inboxComments.savedReplies')}
                        </Link>
                        <Button variant="outline" onClick={() => setRulesOpen(true)}>
                            {t('inboxComments.rules.title')}
                        </Button>
                    </div>
                }
            />
            {/* Figma 748:67256: the comments full width; the rules in a drawer (748:69100). */}
            <div className="flex flex-col gap-6">
                <section aria-label={t('inboxComments.title')} className="flex flex-col gap-3 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <TabList label={t('inboxComments.tabs')}>
                            {commentTabs.map((key) => (
                                <TabButton key={key} active={tab === key} label={t(`inboxComments.tab.${key}` as MessageKey)} count={counts?.[key]} onClick={() => setTab(key)} />
                            ))}
                        </TabList>
                        <SegmentedControl
                            label={t('inboxComments.platform.label')}
                            options={commentPlatformFilters.map((value) => ({ value, label: t(`inboxComments.platform.${value}`) }))}
                            value={platform}
                            onChange={setPlatform}
                        />
                    </div>
                    {list.isError ? (
                        <QueryError error={list.error} onRetry={() => void list.refetch()} />
                    ) : list.isPending ? (
                        <div className="h-40 animate-pulse rounded-md bg-subtle" aria-busy="true" />
                    ) : rows.length === 0 ? (
                        <p className="py-6 text-center t-admin-body text-fg-secondary">{t(tab === 'all' ? onPlatform('inboxComments.empty.all', platform) : (`inboxComments.empty.${tab}` as MessageKey))}</p>
                    ) : (
                        <ul className="flex flex-col divide-y divide-line-default">
                            {rows.map((row) => (
                                <CommentRow key={row.id} row={row} />
                            ))}
                        </ul>
                    )}
                    {list.hasNextPage && (
                        <div className="flex justify-center">
                            <Button variant="ghost" size="sm" disabled={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
                                {t('inboxComments.loadMore')}
                            </Button>
                        </div>
                    )}
                </section>
            </div>
            {rulesOpen && <RulesDrawer onClose={() => setRulesOpen(false)} />}
        </div>
    );
}

/** Figma 748:69197: the comment rules in a right-hand drawer over the page. */
function RulesDrawer({ onClose }: { onClose: () => void }) {
    const { t } = useI18n();
    const titleId = useId();
    return (
        <div
            className="fixed inset-0 z-50 flex justify-end bg-canvas/80"
            onKeyDown={(e) => {
                if (e.key === 'Escape') onClose();
            }}
        >
            <button type="button" aria-hidden tabIndex={-1} className="flex-1 cursor-default" onClick={onClose} />
            <div role="dialog" aria-modal="true" aria-labelledby={titleId} className="flex h-full w-full max-w-150 flex-col border-s border-line-default bg-surface shadow-e4">
                <div className="flex items-center gap-3 border-b border-line-default px-6 py-5">
                    <h2 id={titleId} className="flex-1 t-admin-section text-fg-primary">
                        {t('inboxComments.rules.title')}
                    </h2>
                    <IconButton aria-label={t('inboxComments.rules.close')} onClick={onClose} autoFocus>
                        <XIcon size={20} aria-hidden />
                    </IconButton>
                </div>
                <div className="min-h-0 flex-1 overflow-y-auto px-6 py-5">
                    <CommentRulesCard bare />
                </div>
            </div>
        </div>
    );
}

export function OutcomeChip({ row }: { row: InboxComment }) {
    const { t } = useI18n();
    const label =
        row.outcome === 'answered_free'
            ? row.saved_reply
                ? t('inboxComments.outcome.answered_free', { shortcut: row.saved_reply.shortcut })
                : t('inboxComments.outcome.answered_freePlain')
            : row.outcome === 'answered_by_staff'
              ? row.public_reply?.by
                  ? t('inboxComments.outcome.answered_by_staff', { name: row.public_reply.by })
                  : t('inboxComments.outcome.answered_by_staffPlain')
              : row.outcome === 'waiting'
                ? t(onPlatform('inboxComments.outcome.waiting', row.platform))
                : t(`inboxComments.outcome.${row.outcome}` as MessageKey);

    return <StatusChip tone={outcomeTone[row.outcome]} label={label} />;
}

function CommentRow({ row }: { row: InboxComment }) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const act = useCommentAction();
    const [replying, setReplying] = useState(false);
    const [text, setText] = useState('');
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [fixing, setFixing] = useState(false);
    const replyId = useId();
    const instagram = row.platform === 'instagram';
    // Instagram commenters are usernames; Facebook's are display names.
    const name = instagram ? (row.commenter_name ? `@${row.commenter_name.replace(/^@/, '')}` : t('inboxComments.instagramUser')) : (row.commenter_name ?? t('inboxComments.facebookUser'));
    const caption = row.post.caption;

    const run = (action: CommentAction, done: PlatformCopy | 'inboxComments.toast.done') =>
        act.mutate(
            { id: row.id, action },
            {
                onSuccess: () => {
                    notify(t(done === 'inboxComments.toast.done' ? done : onPlatform(done, row.platform)));
                    if (action.kind === 'reply') {
                        setReplying(false);
                        setText('');
                    }
                    setConfirmDelete(false);
                },
                onError: (e) => notify(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.detail ?? t('inboxComments.toast.failed')) : t('inboxComments.toast.failed'), 'danger'),
            },
        );

    return (
        <li className="flex flex-col gap-2 py-4" data-comment={row.id}>
            <div className="flex items-start gap-2">
                <PlatformChip platform={row.platform} />
                <p {...langProps(caption)} className={`line-clamp-2 min-w-0 flex-1 t-admin-caption text-fg-secondary ${langProps(caption).className}`}>
                    {caption ?? t(onPlatform('inboxComments.post.untitled', row.platform))}
                </p>
                {row.post.permalink && (
                    <a href={row.post.permalink} target="_blank" rel="noreferrer" aria-label={t(onPlatform('inboxComments.post.open', row.platform))} title={t(onPlatform('inboxComments.post.open', row.platform))} className="text-fg-tertiary hover:text-fg-primary">
                        <ArrowSquareOutIcon size={16} aria-hidden />
                    </a>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2 t-admin-caption text-fg-tertiary">
                <PackageIcon size={14} aria-hidden />
                <span>{row.post.product ? t('inboxComments.post.product', { name: row.post.product.name }) : t('inboxComments.post.noProduct')}</span>
                {row.can_act && (
                    <button type="button" className="t-admin-caption-strong text-fg-brand hover:underline" onClick={() => setFixing(true)}>
                        {t('inboxComments.post.fix')}
                    </button>
                )}
            </div>

            <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <span className="t-admin-body-strong text-fg-primary">{name}</span>
                {row.is_reply && <span className="t-admin-caption text-fg-tertiary">{t('inboxComments.replyToComment')}</span>}
                <span className="t-admin-caption text-fg-tertiary tabular">{dhakaDayTime(row.commented_at, locale)}</span>
                <span className="ms-auto">
                    <OutcomeChip row={row} />
                </span>
            </div>
            {row.message && (
                <p {...langProps(row.message)} className={`t-admin-body whitespace-pre-wrap text-fg-primary ${langProps(row.message).className}`}>
                    {row.message}
                </p>
            )}
            {(row.public_reply || row.private_replied || row.phone_masked) && (
                <div className="flex flex-col gap-1 rounded-xs bg-subtle px-3 py-2 t-admin-caption text-fg-secondary">
                    {row.public_reply && <span {...langProps(row.public_reply.text)}>{t('inboxComments.row.ourReply', { text: row.public_reply.text })}</span>}
                    {row.private_replied && <span>{t(onPlatform('inboxComments.row.private', row.platform))}</span>}
                    {row.phone_masked && <span className="tabular">{t('inboxComments.row.phone', { phone: row.phone_masked })}</span>}
                </div>
            )}

            {row.can_act && !row.removed && (
                <div role="group" aria-label={t('inboxComments.row.actions')} className="flex flex-wrap gap-2">
                    {row.status !== 'done' && (
                        <Button size="sm" variant="outline" disabled={act.isPending} onClick={() => run({ kind: 'done' }, 'inboxComments.toast.done')}>
                            <CheckIcon size={16} aria-hidden />
                            {t('inboxComments.action.done')}
                        </Button>
                    )}
                    <Button size="sm" variant="outline" aria-expanded={replying} aria-controls={replyId} onClick={() => setReplying((r) => !r)}>
                        <ChatTextIcon size={16} aria-hidden />
                        {t('inboxComments.action.reply')}
                    </Button>
                    {row.is_hidden ? (
                        <Button size="sm" variant="ghost" disabled={act.isPending} onClick={() => run({ kind: 'unhide' }, 'inboxComments.toast.unhide')}>
                            <EyeIcon size={16} aria-hidden />
                            {t('inboxComments.action.unhide')}
                        </Button>
                    ) : (
                        <Button size="sm" variant="ghost" disabled={act.isPending} onClick={() => run({ kind: 'hide' }, 'inboxComments.toast.hide')}>
                            <EyeSlashIcon size={16} aria-hidden />
                            {t('inboxComments.action.hide')}
                        </Button>
                    )}
                    <Button size="sm" variant="ghost" disabled={act.isPending} onClick={() => setConfirmDelete(true)}>
                        <TrashIcon size={16} aria-hidden />
                        {t('inboxComments.action.delete')}
                    </Button>
                </div>
            )}

            {replying && (
                <form
                    id={replyId}
                    className="flex flex-col gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (text.trim() !== '') run({ kind: 'reply', text: text.trim() }, 'inboxComments.toast.reply');
                    }}
                >
                    <label htmlFor={`${replyId}-text`} className="t-admin-caption-strong text-fg-secondary">
                        {t('inboxComments.reply.label', { name })}
                    </label>
                    <textarea
                        id={`${replyId}-text`}
                        rows={2}
                        maxLength={1000}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        {...langProps(text)}
                        className={`w-full resize-y rounded-sm border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary outline-none focus:border-line-focus focus:shadow-none ${langProps(text).className}`}
                    />
                    <div className="flex justify-end gap-2">
                        <Button type="button" size="sm" variant="ghost" onClick={() => setReplying(false)}>
                            {t('inboxComments.reply.cancel')}
                        </Button>
                        <Button type="submit" size="sm" disabled={act.isPending || text.trim() === ''}>
                            {t('inboxComments.reply.send')}
                        </Button>
                    </div>
                </form>
            )}

            <ConfirmDialog
                open={confirmDelete}
                title={t('inboxComments.delete.title')}
                body={t(onPlatform('inboxComments.delete.body', row.platform))}
                confirmLabel={t('inboxComments.delete.confirm')}
                pending={act.isPending}
                onConfirm={() => run({ kind: 'delete' }, 'inboxComments.toast.delete')}
                onClose={() => setConfirmDelete(false)}
            />
            {fixing && <FixProduct postId={row.post.id} onClose={() => setFixing(false)} />}
        </li>
    );
}

/** "Fix product": pick the product this post shows (or none). Server-side link; the browser fills no blank. */
function FixProduct({ postId, onClose }: { postId: number; onClose: () => void }) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const titleId = useId();
    const [search, setSearch] = useState('');
    const options = useProductOptions(search.trim(), true);
    const save = useSetPostProduct();

    const pick = (productId: number | null) =>
        save.mutate(
            { postId, productId },
            {
                onSuccess: () => {
                    notify(t('inboxComments.fix.saved'));
                    onClose();
                },
                onError: () => notify(t('inboxComments.toast.failed'), 'danger'),
            },
        );

    return (
        <div role="dialog" aria-modal="true" aria-labelledby={titleId} className="flex flex-col gap-2 rounded-sm border border-line-default bg-surface p-3 shadow-e3" onKeyDown={(e) => e.key === 'Escape' && onClose()}>
            <div className="flex items-start gap-2">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h3 id={titleId} className="t-admin-body-strong text-fg-primary">
                        {t('inboxComments.fix.title')}
                    </h3>
                    <p className="t-admin-caption text-fg-secondary">{t('inboxComments.fix.hint', { post_product: '{post_product}', post_link: '{post_link}' })}</p>
                </div>
                <IconButton type="button" size="sm" aria-label={t('inboxComments.fix.close')} onClick={onClose}>
                    <XIcon size={16} aria-hidden />
                </IconButton>
            </div>
            <SearchField label={t('inboxComments.fix.search')} placeholder={t('inboxComments.fix.search')} value={search} onChange={(e) => setSearch(e.target.value)} />
            <ul className="flex max-h-48 flex-col overflow-y-auto">
                {(options.data ?? []).map((p) => (
                    <li key={p.id}>
                        <button type="button" disabled={save.isPending} onClick={() => pick(p.id)} className="w-full truncate rounded-xs px-2 py-1.5 text-start t-admin-body text-fg-primary hover:bg-subtle">
                            {locale === 'bn' && p.name_bn ? p.name_bn : p.name}
                        </button>
                    </li>
                ))}
                {options.data?.length === 0 && <li className="px-2 py-1.5 t-admin-caption text-fg-secondary">{t('inboxComments.fix.none')}</li>}
            </ul>
            <div className="flex justify-end">
                <Button type="button" size="sm" variant="ghost" disabled={save.isPending} onClick={() => pick(null)}>
                    {t('inboxComments.fix.clear')}
                </Button>
            </div>
        </div>
    );
}
