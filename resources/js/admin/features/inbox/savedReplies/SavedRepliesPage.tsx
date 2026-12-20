import { useId, useMemo, useState } from 'react';
import { Link } from 'react-router';
import { ArchiveIcon, ArrowCounterClockwiseIcon, ArrowLeftIcon, BellRingingIcon, PencilSimpleIcon, PlusIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { EmptyState } from '@/components/ui/EmptyState';
import { IconButton } from '@/components/ui/IconButton';
import { QueryError } from '@/components/ui/QueryError';
import { SearchField } from '@/components/ui/SearchField';
import { Select } from '@/components/ui/Select';
import { StatusChip } from '@/components/ui/StatusChip';
import { TabButton, TabList } from '@/components/ui/Tabs';
import { Tag } from '@/components/ui/Tag';
import { useToast } from '@/components/ui/Toast';
import { dhakaDayTime, langProps } from '../parts';
import { splitBlanks, useArchiveSavedReply, useMatchSavedReply, useSavedReplies, type SavedReply } from './api';
import { blankLabel, SavedReplyEditor } from './SavedReplyEditor';
import { WelcomeCard } from './WelcomeCard';
import { UnansweredCard } from './Learning';

type Scope = 'all' | 'team' | 'mine';
const scopes: Scope[] = ['all', 'team', 'mine'];
const tones = ['sky', 'mint', 'lavender', 'peach', 'butter', 'pink'] as const;

/**
 * Inbox › Saved replies (Figma B · 48 "Saved replies · List"): the team's replies and the viewer's
 * own, by folder, with the `/` shortcut and the first message (blanks shown by name). New reply and
 * Edit open {@see SavedReplyEditor}; Archive takes one out of the composer's picker. Folder, scope and
 * the search filter the loaded list on screen — up to 500 replies, no figures computed.
 */
export function SavedRepliesPage({ archived = false }: { archived?: boolean }) {
    const { t } = useI18n();
    const list = useSavedReplies(archived);
    const archive = useArchiveSavedReply();
    const { notify } = useToast();
    const [folder, setFolder] = useState<string | null>(null);
    const [scope, setScope] = useState<Scope>('all');
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<SavedReply | 'new' | null>(null);

    // Memoised so a not-yet-loaded list is the same empty array every render (folders depends on it).
    const replies = useMemo(() => list.data?.data ?? [], [list.data?.data]);
    const canShare = list.data?.meta.can_manage_shared ?? false;
    const canOwn = list.data?.meta.can_create_own ?? false;

    const folders = useMemo(() => {
        const counts = new Map<string, number>();
        for (const r of replies) if (r.folder) counts.set(r.folder, (counts.get(r.folder) ?? 0) + 1);
        return [...counts.entries()].sort(([a], [b]) => a.localeCompare(b));
    }, [replies]);
    const toneOf = (name: string): (typeof tones)[number] => tones[Math.max(0, folders.findIndex(([f]) => f === name)) % tones.length] ?? 'sky';

    const shown = replies.filter((r) => {
        if (folder !== null && r.folder !== folder) return false;
        if (scope === 'team' && !r.shared) return false;
        if (scope === 'mine' && !r.mine) return false;
        const q = search.trim().toLowerCase();
        if (!q) return true;
        return [r.name, r.shortcut, ...r.messages.map((m) => m.body ?? '')].some((text) => text.toLowerCase().includes(q.replace(/^\//, '')));
    });

    const toggleArchive = (reply: SavedReply) =>
        archive.mutate(
            { id: reply.id, restore: reply.archived },
            {
                onSuccess: () => notify(t(reply.archived ? 'savedReplies.toast.restored' : 'savedReplies.toast.archived')),
                onError: () => notify(t('savedReplies.toast.failed'), 'danger'),
            },
        );

    return (
        <div className="flex flex-col gap-6">
            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-1">
                    <p className="t-admin-caption text-fg-secondary">
                        <Link to="/inbox" className="hover:text-fg-primary">
                            {t('savedReplies.breadcrumb')}
                        </Link>
                    </p>
                    <h1 className="t-admin-page-title text-fg-primary">{t(archived ? 'savedReplies.archivedTitle' : 'savedReplies.title')}</h1>
                    <p className="max-w-180 t-admin-body text-fg-secondary">{t('savedReplies.subtitle')}</p>
                </div>
                <div className="flex items-center gap-3">
                    {archived ? (
                        <Link to="/inbox/saved-replies" className="inline-flex h-10 items-center gap-2 rounded-sm border border-line-default bg-surface px-4 t-admin-button text-fg-primary hover:bg-subtle">
                            <ArrowLeftIcon size={16} aria-hidden />
                            {t('savedReplies.backToList')}
                        </Link>
                    ) : (
                        <>
                            {/* F8: the follow-ups page sends these replies as reminders. */}
                            <Link to="/inbox/follow-ups" className="inline-flex h-10 items-center gap-2 rounded-sm border border-line-default bg-surface px-4 t-admin-button text-fg-primary hover:bg-subtle">
                                <BellRingingIcon size={16} aria-hidden />
                                {t('inboxFollowUps.link')}
                            </Link>
                            <Link to="/inbox/saved-replies/archived" className="inline-flex h-10 items-center gap-2 rounded-sm border border-line-default bg-surface px-4 t-admin-button text-fg-primary hover:bg-subtle">
                                <ArchiveIcon size={16} aria-hidden />
                                {t('savedReplies.archivedLink')}
                            </Link>
                            {(canShare || canOwn) && (
                                <Button onClick={() => setEditing('new')}>
                                    <PlusIcon size={16} aria-hidden />
                                    {t('savedReplies.new')}
                                </Button>
                            )}
                        </>
                    )}
                </div>
            </header>

            <div className="flex flex-wrap items-center gap-3">
                <TabList label={t('savedReplies.folders')} className="min-w-0 flex-1 border-b-0">
                    <TabButton active={folder === null} label={t('savedReplies.folderAll')} count={replies.length} onClick={() => setFolder(null)} />
                    {folders.map(([name, count]) => (
                        <TabButton key={name} active={folder === name} label={name} count={count} onClick={() => setFolder(name)} />
                    ))}
                </TabList>
                <SearchField label={t('savedReplies.search')} placeholder={t('savedReplies.search')} value={search} onChange={(e) => setSearch(e.target.value)} className="w-full sm:w-75" />
                <label className="w-full sm:w-auto">
                    <span className="sr-only">{t('savedReplies.scope')}</span>
                    <Select value={scope} onChange={(e) => setScope(e.target.value as Scope)}>
                        {scopes.map((s) => (
                            <option key={s} value={s}>
                                {t(`savedReplies.scope.${s}`)}
                            </option>
                        ))}
                    </Select>
                </label>
            </div>

            {!archived && <WelcomeCard replies={replies} />}

            {!archived && <MatchTester />}

            {!archived && <UnansweredCard replies={replies} />}

            {list.isError ? (
                <QueryError error={list.error} onRetry={() => void list.refetch()} />
            ) : list.isPending ? (
                <div className="h-60 animate-pulse rounded-lg bg-subtle" aria-busy="true" />
            ) : shown.length === 0 ? (
                <EmptyState
                    reason={replies.length === 0 ? 'noDataYet' : 'allClear'}
                    title={t(replies.length > 0 ? 'savedReplies.empty.noMatch' : archived ? 'savedReplies.empty.archived' : 'savedReplies.empty.title')}
                    body={replies.length === 0 && !archived ? t('savedReplies.empty.body') : undefined}
                />
            ) : (
                <div className="overflow-x-auto rounded-lg border border-line-default bg-surface shadow-e1">
                    <table className="w-full min-w-240 border-collapse text-start">
                        <thead className="bg-subtle">
                            <tr className="t-admin-overline text-fg-tertiary uppercase">
                                <th scope="col" className="w-62 px-5 py-3 text-start">{t('savedReplies.col.name')}</th>
                                <th scope="col" className="w-32 px-4 py-3 text-start">{t('savedReplies.col.shortcut')}</th>
                                <th scope="col" className="w-28 px-4 py-3 text-start">{t('savedReplies.col.folder')}</th>
                                <th scope="col" className="px-4 py-3 text-start">{t('savedReplies.col.first')}</th>
                                <th scope="col" className="w-36 px-4 py-3 text-start">{t('savedReplies.col.who')}</th>
                                <th scope="col" className="w-38 px-4 py-3 text-start">{t('savedReplies.col.updated')}</th>
                                <th scope="col" className="w-24 px-4 py-3 text-end">
                                    <span className="sr-only">{t('savedReplies.col.actions')}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {shown.map((r) => (
                                <Row key={r.id} reply={r} tone={r.folder ? toneOf(r.folder) : null} busy={archive.isPending} onEdit={() => setEditing(r)} onArchive={() => toggleArchive(r)} />
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {shown.length > 0 && <p className="t-admin-caption text-fg-tertiary">{t('savedReplies.showing', { shown: shown.length, total: replies.length })}</p>}

            {editing !== null && <SavedReplyEditor reply={editing === 'new' ? null : editing} canShare={canShare} canOwn={canOwn} onClose={() => setEditing(null)} />}
        </div>
    );
}

function Row({ reply, tone, busy, onEdit, onArchive }: { reply: SavedReply; tone: (typeof tones)[number] | null; busy: boolean; onEdit: () => void; onArchive: () => void }) {
    const { t, locale } = useI18n();
    const texts = reply.messages.filter((m) => m.kind === 'text');
    const cards = reply.messages.length - texts.length;
    const first = texts[0]?.body ?? '';
    const counts = [
        reply.messages.length === 1 ? t('savedReplies.count.message') : t('savedReplies.count.messages', { count: reply.messages.length }),
        cards === 0 ? null : cards === 1 ? t('savedReplies.count.card') : t('savedReplies.count.cards', { count: cards }),
    ].filter(Boolean);

    return (
        <tr className="border-t border-line-default align-middle">
            <td className="px-5 py-4">
                <div className="flex flex-wrap items-center gap-2">
                    <p {...langProps(reply.name)} className={`t-admin-body-strong text-fg-primary ${langProps(reply.name).className}`}>
                        {reply.name}
                    </p>
                    {reply.auto_send && <StatusChip label={t('savedReplies.auto.chip')} tone="success" showIcon={false} />}
                </div>
                <p className="t-admin-caption text-fg-tertiary">{counts.join(' · ')}</p>
            </td>
            <td className="px-4 py-4">
                <code className="rounded-xs bg-subtle px-2 py-0.5 t-admin-mono-sm text-fg-brand">/{reply.shortcut}</code>
            </td>
            <td className="px-4 py-4">{reply.folder && tone ? <Tag label={reply.folder} tone={tone} /> : <span className="t-admin-body text-fg-tertiary">—</span>}</td>
            <td className="px-4 py-4">
                <p {...langProps(first)} className={`line-clamp-2 t-admin-body text-fg-secondary ${langProps(first).className}`}>
                    {splitBlanks(first).map((part, i) =>
                        part.blank ? (
                            <strong key={i} className="font-semibold text-fg-brand">
                                {`{${t(blankLabel(part.blank))}}`}
                            </strong>
                        ) : (
                            <span key={i}>{part.text}</span>
                        ),
                    )}
                </p>
            </td>
            <td className="px-4 py-4">
                <StatusChip label={t(reply.shared ? 'savedReplies.who.team' : 'savedReplies.who.mine')} tone={reply.shared ? 'brand' : 'neutral'} showIcon={false} />
            </td>
            <td className="px-4 py-4 t-admin-caption text-fg-secondary tabular">
                {reply.updated_at ? t('savedReplies.updated', { time: dhakaDayTime(reply.updated_at, locale), name: reply.updated_by?.name ?? '—' }) : '—'}
            </td>
            <td className="px-4 py-4">
                {reply.editable && (
                    <div className="flex items-center justify-end gap-1">
                        {!reply.archived && (
                            <IconButton size="sm" aria-label={t('savedReplies.action.edit', { name: reply.name })} onClick={onEdit}>
                                <PencilSimpleIcon size={16} aria-hidden />
                            </IconButton>
                        )}
                        <IconButton size="sm" disabled={busy} aria-label={`${t(reply.archived ? 'savedReplies.action.restore' : 'savedReplies.action.archive')} ${reply.name}`} onClick={onArchive}>
                            {reply.archived ? <ArrowCounterClockwiseIcon size={16} aria-hidden /> : <ArchiveIcon size={16} aria-hidden />}
                        </IconButton>
                    </div>
                )}
            </td>
        </tr>
    );
}

/**
 * Figma B · 48 "List · Auto + test" (734:64874): type a message as a customer would and see whether a
 * saved reply would answer it for free, and by which line or rule — the server's own matcher. Nothing is sent.
 */
function MatchTester() {
    const { t } = useI18n();
    const id = useId();
    const [text, setText] = useState('');
    const match = useMatchSavedReply();
    const result = match.data;

    return (
        <section aria-labelledby={`${id}-title`} className="flex flex-col gap-3 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
            <div className="flex flex-col gap-0.5">
                <h2 id={`${id}-title`} className="t-admin-body-strong text-fg-primary">
                    {t('savedReplies.test.title')}
                </h2>
                <p className="t-admin-caption text-fg-secondary">{t('savedReplies.test.body')}</p>
            </div>
            <form
                className="flex items-center gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (text.trim()) match.mutate({ text });
                }}
            >
                <label htmlFor={id} className="sr-only">
                    {t('savedReplies.test.label')}
                </label>
                <Input id={id} value={text} maxLength={1000} placeholder={t('savedReplies.test.placeholder')} onChange={(e) => setText(e.target.value)} lang={langProps(text).lang} className={`flex-1 ${langProps(text).className}`} />
                <Button type="submit" variant="outline" disabled={!text.trim() || match.isPending}>
                    {t('savedReplies.test.run')}
                </Button>
            </form>
            {result && (
                <p role="status" className="flex flex-wrap items-center gap-2 t-admin-caption text-fg-secondary">
                    {result.matched && result.reply ? (
                        <>
                            <StatusChip label={t('savedReplies.test.yes')} tone="success" showIcon={false} />
                            <span>{t(result.kind === 'words' ? 'savedReplies.test.byWords' : 'savedReplies.test.byExact', { shortcut: result.reply.shortcut, trigger: result.trigger ?? '' })}</span>
                        </>
                    ) : (
                        <>
                            <StatusChip label={t('savedReplies.test.no')} tone="neutral" showIcon={false} />
                            <span>{t(result.filler ? 'savedReplies.test.filler' : 'savedReplies.test.noHint')}</span>
                        </>
                    )}
                </p>
            )}
        </section>
    );
}
