import { useEffect, useId, useRef, useState, type KeyboardEvent } from 'react';
import { FilmStripIcon, ImageIcon, MicrophoneIcon, PackageIcon, PlusIcon, TrashIcon, XIcon } from '@phosphor-icons/react';
import { saveSavedReplyRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { Input } from '@/components/ui/Input';
import { SearchField } from '@/components/ui/SearchField';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { Switch } from '@/components/ui/Switch';
import { langProps } from '../parts';
import { useProductOptions } from '../api';
import { MAX_BODY, MAX_MEDIA, MAX_MESSAGES, MAX_PRODUCTS, splitBlanks, useBlanks, useSaveSavedReply, type Blank, type BlankGroup, type SavedReply } from './api';
import { AttachmentView, FileMessage, PhotoMessage, type PickedFile, type PickedPhoto } from './MediaMessage';

type MessageKind = SavedReply['messages'][number]['kind'];
/** One message being edited. F1b: `photo` for an image message, `file` for a video or voice note. */
type DraftMessage = { key: number; kind: MessageKind; body: string; product: { id: number; name: string } | null; photo: PickedPhoto | null; file: PickedFile | null };
type Draft = {
    name: string;
    shortcut: string;
    folder: string;
    shared: boolean;
    messages: DraftMessage[];
    autoSend: boolean;
    exact: string;
    words: string;
    /** F6: answer Facebook comments with this reply. */
    comment: boolean;
    commentText: string;
    commentVariants: string;
};

let nextKey = 1;
const emptyMessage = (kind: MessageKind, body = ''): DraftMessage => ({ key: nextKey++, kind, body, product: null, photo: null, file: null });
const textMessage = (body = ''): DraftMessage => emptyMessage('text', body);
const isMedia = (kind: MessageKind): boolean => kind === 'image' || kind === 'video' || kind === 'audio';

/** The body the server receives for one message (rule 27: checked with the generated schema). */
function inputOf(m: DraftMessage) {
    switch (m.kind) {
        case 'text':
            return { kind: 'text' as const, body: m.body };
        case 'product':
            return { kind: 'product' as const, product_id: m.product?.id ?? null };
        case 'image':
            return { kind: 'image' as const, media_id: m.photo?.id ?? null };
        default:
            return { kind: m.kind, inbox_media_file_id: m.file?.id ?? null };
    }
}

function draftOf(reply: SavedReply | null, shared: boolean): Draft {
    if (!reply) return { name: '', shortcut: '', folder: '', shared, messages: [textMessage()], autoSend: false, exact: '', words: '', comment: false, commentText: '', commentVariants: '' };
    return {
        name: reply.name,
        shortcut: reply.shortcut,
        folder: reply.folder ?? '',
        shared: reply.shared,
        messages: reply.messages.map((m) => ({
            key: nextKey++,
            kind: m.kind,
            body: m.body ?? '',
            product: m.product,
            photo: m.media ? { id: m.media.id, url: m.media.url, filename: m.media.filename } : null,
            file: m.file,
        })),
        autoSend: reply.auto_send,
        exact: reply.triggers.exact.join('\n'),
        words: reply.triggers.words.join('\n'),
        comment: reply.comment_enabled,
        commentText: reply.comment_public_text ?? '',
        commentVariants: reply.comment_variants.join('\n'),
    };
}

const groups: BlankGroup[] = ['customer', 'shop', 'order'];
/** The non-blank lines of a textarea, as the server receives them (error indices follow this list). */
const lines = (text: string): string[] =>
    text
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean);
/** The first error under `prefix` (`triggers.exact.2` → shown under the lines field). */
const firstError = (errors: Record<string, string>, prefix: string): string | undefined => Object.entries(errors).find(([k]) => k === prefix || k.startsWith(`${prefix}.`))?.[1];
export const blankLabel = (key: string): MessageKey => `savedReplies.blank.${key}` as MessageKey;

/**
 * Figma B · 48 "Saved replies · Editor (drawer)": name, `/` shortcut, folder, who can use it
 * (shared needs inbox.manage_saved_replies — the option is disabled without it), the messages in
 * order (text with blanks, product cards), and a preview whose blanks show as labels — the server
 * fills them when the reply is used (rule 1). The body is checked with the generated Zod schema
 * (rule 27) and then by the server, whose field errors land under each field.
 */
export function SavedReplyEditor({ reply, canShare, canOwn, onClose }: { reply: SavedReply | null; canShare: boolean; canOwn: boolean; onClose: () => void }) {
    const { t } = useI18n();
    const titleId = useId();
    const { notify } = useToast();
    const save = useSaveSavedReply();
    const [draft, setDraft] = useState<Draft>(() => draftOf(reply, canShare));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const nameRef = useRef<HTMLInputElement>(null);

    useEffect(() => nameRef.current?.focus(), []);

    const set = (next: Partial<Draft>) => setDraft((d) => ({ ...d, ...next }));
    const setMessage = (key: number, next: Partial<DraftMessage>) => setDraft((d) => ({ ...d, messages: d.messages.map((m) => (m.key === key ? { ...m, ...next } : m)) }));
    const products = draft.messages.filter((m) => m.kind === 'product').length;
    const files = draft.messages.filter((m) => isMedia(m.kind)).length;
    const remove = (key: number) => set({ messages: draft.messages.filter((x) => x.key !== key) });

    const submit = () => {
        const input = {
            name: draft.name.trim(),
            shortcut: draft.shortcut.trim().replace(/^\//, '').toLowerCase(),
            folder: draft.folder.trim() || null,
            shared: draft.shared,
            messages: draft.messages.map(inputOf),
            auto_send: draft.shared && draft.autoSend,
            triggers: { exact: lines(draft.exact), words: lines(draft.words) },
            comment_enabled: draft.shared && draft.comment,
            comment_public_text: draft.commentText.trim() || null,
            comment_variants: lines(draft.commentVariants),
        };
        const parsed = saveSavedReplyRequestSchema.safeParse(input);
        if (!parsed.success) {
            setErrors(Object.fromEntries(parsed.error.issues.map((i) => [i.path.join('.'), i.message])));
            return;
        }
        setErrors({});
        save.mutate(
            { id: reply?.id ?? null, input: parsed.data },
            {
                onSuccess: () => {
                    notify(t('savedReplies.toast.saved'));
                    onClose();
                },
                onError: (e) => {
                    if (e instanceof ApiError && e.problem.errors) setErrors(Object.fromEntries(e.problem.errors.map((x) => [x.field, x.message])));
                    else notify(e instanceof ApiError ? (e.problem.detail ?? t('savedReplies.toast.failed')) : t('savedReplies.toast.failed'), 'danger');
                },
            },
        );
    };

    const onKeyDown = (e: KeyboardEvent) => {
        if (e.key === 'Escape') onClose();
    };

    return (
        <div className="fixed inset-0 z-50 flex justify-end bg-canvas/80" onKeyDown={onKeyDown}>
            <button type="button" aria-hidden tabIndex={-1} className="flex-1 cursor-default" onClick={onClose} />
            <form
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                className="flex h-full w-full max-w-150 flex-col border-s border-line-default bg-surface shadow-e4"
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                <div className="flex items-center gap-3 border-b border-line-default px-6 py-5">
                    <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                        <h2 id={titleId} className="t-admin-section text-fg-primary">
                            {t(reply ? 'savedReplies.editor.edit' : 'savedReplies.editor.new')}
                        </h2>
                        <p className="t-admin-caption text-fg-secondary">{t('savedReplies.editor.sub')}</p>
                    </div>
                    <IconButton type="button" aria-label={t('savedReplies.editor.close')} onClick={onClose}>
                        <XIcon size={20} aria-hidden />
                    </IconButton>
                </div>

                <div className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-6 py-5">
                    <Field label={t('savedReplies.field.name')} error={errors.name}>
                        {({ id, describedBy, invalid }) => (
                            <Input ref={nameRef} id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} maxLength={80} value={draft.name} onChange={(e) => set({ name: e.target.value })} />
                        )}
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('savedReplies.field.shortcut')} hint={t('savedReplies.field.shortcutHint')} error={errors.shortcut}>
                            {({ id, describedBy, invalid }) => (
                                <Input
                                    id={id}
                                    aria-describedby={describedBy}
                                    aria-invalid={invalid || undefined}
                                    prefix="/"
                                    maxLength={40}
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={draft.shortcut}
                                    onChange={(e) => set({ shortcut: e.target.value.toLowerCase().replace(/\s+/g, '-') })}
                                />
                            )}
                        </Field>
                        <Field label={t('savedReplies.field.folder')} hint={t('savedReplies.field.folderHint')} error={errors.folder} optional>
                            {({ id, describedBy, invalid }) => (
                                <Input id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} maxLength={40} value={draft.folder} onChange={(e) => set({ folder: e.target.value })} />
                            )}
                        </Field>
                    </div>

                    <fieldset className="flex flex-col gap-2">
                        <legend className="mb-2 t-admin-body-strong text-fg-primary">{t('savedReplies.field.who')}</legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {(
                                [
                                    [true, 'savedReplies.who.sharedTitle', 'savedReplies.who.sharedHint', canShare],
                                    [false, 'savedReplies.who.mineTitle', 'savedReplies.who.mineHint', canOwn],
                                ] as const
                            ).map(([value, title, hint, allowed]) => (
                                <label
                                    key={String(value)}
                                    className={`flex items-start gap-3 rounded-sm border px-4 py-3 ${
                                        draft.shared === value ? 'border-2 border-line-brand bg-brand-subtle' : 'border-line-default'
                                    } ${allowed ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'}`}
                                >
                                    <input type="radio" name="shared" className="mt-1 accent-brand" checked={draft.shared === value} disabled={!allowed} onChange={() => set({ shared: value })} />
                                    <span className="flex flex-col gap-0.5">
                                        <span className="t-admin-body-strong text-fg-primary">{t(title)}</span>
                                        <span className="t-admin-caption text-fg-secondary">{t(hint)}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    <section className="flex flex-col gap-3" aria-labelledby={`${titleId}-messages`}>
                        <div className="flex items-baseline justify-between gap-2">
                            <h3 id={`${titleId}-messages`} className="t-admin-body-strong text-fg-primary">
                                {t('savedReplies.messages.title')}
                            </h3>
                            <p className="t-admin-caption text-fg-tertiary">{t('savedReplies.messages.hint')}</p>
                        </div>
                        {errors.messages && <p className="t-admin-caption text-feedback-danger">{errors.messages}</p>}
                        {draft.messages.map((m, i) =>
                            m.kind === 'text' ? (
                                <TextMessage
                                    key={m.key}
                                    n={i + 1}
                                    body={m.body}
                                    error={errors[`messages.${i}.body`]}
                                    removable={draft.messages.length > 1}
                                    onChange={(body) => setMessage(m.key, { body })}
                                    onRemove={() => remove(m.key)}
                                />
                            ) : m.kind === 'image' ? (
                                <PhotoMessage key={m.key} n={i + 1} photo={m.photo} error={errors[`messages.${i}.media_id`]} onPick={(photo) => setMessage(m.key, { photo })} onRemove={() => remove(m.key)} />
                            ) : m.kind === 'video' || m.kind === 'audio' ? (
                                <FileMessage
                                    key={m.key}
                                    n={i + 1}
                                    kind={m.kind}
                                    file={m.file}
                                    error={errors[`messages.${i}.inbox_media_file_id`]}
                                    onChange={(file) => setMessage(m.key, { file })}
                                    onRemove={() => remove(m.key)}
                                />
                            ) : (
                                <ProductMessage
                                    key={m.key}
                                    n={i + 1}
                                    product={m.product}
                                    error={errors[`messages.${i}.product_id`]}
                                    onPick={(product) => setMessage(m.key, { product })}
                                    onRemove={() => remove(m.key)}
                                />
                            ),
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Button type="button" size="sm" variant="ghost" disabled={draft.messages.length >= MAX_MESSAGES} onClick={() => set({ messages: [...draft.messages, textMessage()] })}>
                                <PlusIcon size={16} aria-hidden />
                                {t('savedReplies.addMessage')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                disabled={draft.messages.length >= MAX_MESSAGES || products >= MAX_PRODUCTS}
                                onClick={() => set({ messages: [...draft.messages, emptyMessage('product')] })}
                            >
                                <PlusIcon size={16} aria-hidden />
                                {t('savedReplies.addProduct')}
                            </Button>
                            {(
                                [
                                    ['image', ImageIcon, 'inboxMedia.add.image'],
                                    ['video', FilmStripIcon, 'inboxMedia.add.video'],
                                    ['audio', MicrophoneIcon, 'inboxMedia.add.audio'],
                                ] as const
                            ).map(([kind, Icon, label]) => (
                                <Button
                                    key={kind}
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    disabled={draft.messages.length >= MAX_MESSAGES || files >= MAX_MEDIA}
                                    onClick={() => set({ messages: [...draft.messages, emptyMessage(kind)] })}
                                >
                                    <Icon size={16} aria-hidden />
                                    {t(label)}
                                </Button>
                            ))}
                        </div>
                    </section>

                    <AutoCard draft={draft} errors={errors} onChange={set} />

                    {draft.shared && <CommentCard draft={draft} errors={errors} onChange={set} />}

                    <Preview messages={draft.messages} />
                </div>

                <div className="flex items-center justify-end gap-3 border-t border-line-default px-6 py-4">
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('savedReplies.cancel')}
                    </Button>
                    <Button type="submit" disabled={save.isPending}>
                        {t('savedReplies.save')}
                    </Button>
                </div>
            </form>
        </div>
    );
}

function TextMessage({ n, body, error, removable, onChange, onRemove }: { n: number; body: string; error?: string; removable: boolean; onChange: (body: string) => void; onRemove: () => void }) {
    const { t } = useI18n();
    const id = useId();
    const ref = useRef<HTMLTextAreaElement>(null);

    const insert = (key: string) => {
        const el = ref.current;
        const token = `{${key}}`;
        const start = el?.selectionStart ?? body.length;
        const end = el?.selectionEnd ?? body.length;
        onChange(body.slice(0, start) + token + body.slice(end));
        requestAnimationFrame(() => {
            el?.focus();
            el?.setSelectionRange(start + token.length, start + token.length);
        });
    };

    return (
        <div className="flex flex-col rounded-sm border border-line-default bg-surface">
            <div className="flex items-center gap-2 border-b border-line-default bg-subtle px-3 py-1.5">
                <label htmlFor={id} className="flex-1 t-admin-caption-strong text-fg-secondary">
                    {t('savedReplies.message.text', { n })}
                </label>
                {removable && (
                    <IconButton type="button" size="sm" aria-label={t('savedReplies.message.remove', { n })} onClick={onRemove}>
                        <TrashIcon size={16} aria-hidden />
                    </IconButton>
                )}
            </div>
            <div className="flex flex-col gap-2 p-3">
                <textarea
                    ref={ref}
                    id={id}
                    rows={3}
                    maxLength={MAX_BODY}
                    value={body}
                    onChange={(e) => onChange(e.target.value)}
                    aria-invalid={error ? true : undefined}
                    {...langProps(body)}
                    className={`w-full resize-y rounded-sm border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary outline-none focus:border-line-focus focus:shadow-none not-focus:aria-invalid:border-line-danger ${langProps(body).className}`}
                />
                {error && <p className="t-admin-caption text-feedback-danger">{error}</p>}
                <div className="flex items-center justify-between gap-2">
                    <BlankMenu onPick={insert} />
                    <span className="t-admin-caption text-fg-tertiary tabular">{t('savedReplies.message.chars', { count: body.length })}</span>
                </div>
            </div>
        </div>
    );
}

/** Figma B · 48 "Add a blank" menu: the blanks by group, each with the shop's current value. */
function BlankMenu({ onPick }: { onPick: (key: string) => void }) {
    const { t } = useI18n();
    const [open, setOpen] = useState(false);
    const blanks = useBlanks(open);
    const menuId = useId();

    return (
        <div className="relative">
            <Button type="button" size="sm" variant="outline" aria-expanded={open} aria-controls={menuId} onClick={() => setOpen((o) => !o)}>
                <PlusIcon size={16} aria-hidden />
                {t('savedReplies.addBlank')}
            </Button>
            {open && (
                <div
                    id={menuId}
                    className="absolute start-0 top-full z-10 mt-1.5 flex w-85 flex-col gap-0.5 rounded-sm border border-line-default bg-surface p-2 shadow-e3"
                    onKeyDown={(e) => {
                        if (e.key === 'Escape') {
                            e.stopPropagation();
                            setOpen(false);
                        }
                    }}
                >
                    {groups.map((group) => (
                        <div key={group} role="group" aria-label={t(`savedReplies.blank.group.${group}` as MessageKey)} className="flex flex-col gap-0.5">
                            <p className="px-2 pt-2 pb-1 t-admin-overline text-fg-tertiary uppercase">{t(`savedReplies.blank.group.${group}` as MessageKey)}</p>
                            {(blanks.data ?? [])
                                .filter((b: Blank) => b.group === group)
                                .map((b) => (
                                    <button
                                        key={b.key}
                                        type="button"
                                        onClick={() => {
                                            onPick(b.key);
                                            setOpen(false);
                                        }}
                                        className="flex items-center gap-3 rounded-xs px-2 py-2 text-start hover:bg-brand-subtle focus-visible:bg-brand-subtle"
                                    >
                                        <span className="flex-1 t-admin-body text-fg-primary">{t(blankLabel(b.key))}</span>
                                        <span className="t-admin-caption text-fg-tertiary tabular">
                                            {b.group === 'shop' ? (b.example ?? t('savedReplies.blank.notSet')) : b.group === 'order' ? t('savedReplies.blank.orderHint') : ''}
                                        </span>
                                    </button>
                                ))}
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

function ProductMessage({ n, product, error, onPick, onRemove }: { n: number; product: DraftMessage['product']; error?: string; onPick: (p: DraftMessage['product']) => void; onRemove: () => void }) {
    const { t, locale } = useI18n();
    const [search, setSearch] = useState('');
    const [picking, setPicking] = useState(product === null);
    const options = useProductOptions(search.trim(), picking);

    return (
        <div className="flex flex-col rounded-sm border border-line-default bg-surface">
            <div className="flex items-center gap-2 border-b border-line-default bg-subtle px-3 py-1.5">
                <span className="flex-1 t-admin-caption-strong text-fg-secondary">{t('savedReplies.message.product', { n })}</span>
                <IconButton type="button" size="sm" aria-label={t('savedReplies.message.remove', { n })} onClick={onRemove}>
                    <TrashIcon size={16} aria-hidden />
                </IconButton>
            </div>
            <div className="flex flex-col gap-2 p-3">
                {product && !picking && (
                    <div className="flex items-center gap-3">
                        <span className="grid size-12 shrink-0 place-items-center rounded-xs bg-subtle text-fg-tertiary">
                            <PackageIcon size={20} aria-hidden />
                        </span>
                        <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span className="truncate t-admin-body-strong text-fg-primary">{product.name}</span>
                            <span className="t-admin-caption text-fg-tertiary">{t('savedReplies.message.productHint')}</span>
                        </span>
                        <Button type="button" size="sm" variant="ghost" onClick={() => setPicking(true)}>
                            {t('savedReplies.message.productChange')}
                        </Button>
                    </div>
                )}
                {picking && (
                    <>
                        <SearchField label={t('savedReplies.message.productPick')} placeholder={t('savedReplies.message.productPick')} value={search} onChange={(e) => setSearch(e.target.value)} />
                        <ul className="flex max-h-48 flex-col overflow-y-auto">
                            {(options.data ?? []).map((p) => {
                                const name = locale === 'bn' && p.name_bn ? p.name_bn : p.name;
                                return (
                                    <li key={p.id}>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                onPick({ id: p.id, name: p.name });
                                                setPicking(false);
                                            }}
                                            className="w-full truncate rounded-xs px-2 py-1.5 text-start t-admin-body text-fg-primary hover:bg-subtle"
                                        >
                                            {name}
                                        </button>
                                    </li>
                                );
                            })}
                            {options.data?.length === 0 && <li className="px-2 py-1.5 t-admin-caption text-fg-secondary">{t('savedReplies.message.productNone')}</li>}
                        </ul>
                    </>
                )}
                {error && <p className="t-admin-caption text-feedback-danger">{error}</p>}
            </div>
        </div>
    );
}

/** The messages as the customer will read them, blanks shown by name — the server fills them. */
function Preview({ messages }: { messages: DraftMessage[] }) {
    const { t } = useI18n();
    const shown = messages.filter((m) => (m.kind === 'text' ? m.body.trim() !== '' : m.kind === 'product' ? m.product !== null : m.kind === 'image' ? m.photo !== null : m.file !== null));

    return (
        <section className="flex flex-col gap-2 rounded-sm bg-subtle p-4" aria-label={t('savedReplies.preview.title')}>
            <p className="t-admin-overline text-fg-tertiary uppercase">{t('savedReplies.preview.title')}</p>
            {shown.map((m) =>
                m.kind === 'text' ? (
                    <p key={m.key} {...langProps(m.body)} className={`max-w-[85%] self-end rounded-md bg-brand-subtle px-3 py-2 t-admin-body whitespace-pre-wrap text-fg-primary ${langProps(m.body).className}`}>
                        {splitBlanks(m.body).map((part, i) =>
                            part.blank ? (
                                <mark key={i} className="rounded-xs bg-surface px-1 t-admin-body-strong text-fg-brand">
                                    {t(blankLabel(part.blank))}
                                </mark>
                            ) : (
                                <span key={i}>{part.text}</span>
                            ),
                        )}
                    </p>
                ) : m.kind === 'image' || m.kind === 'video' || m.kind === 'audio' ? (
                    <div key={m.key} className="max-w-[85%] self-end rounded-md border border-line-default bg-surface p-2">
                        <AttachmentView type={m.kind} url={m.kind === 'image' ? (m.photo?.url ?? null) : (m.file?.url ?? null)} name={m.kind === 'image' ? (m.photo?.filename ?? '') : (m.file?.filename ?? '')} />
                    </div>
                ) : (
                    <p key={m.key} className="flex max-w-[85%] items-center gap-2 self-end rounded-md border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary">
                        <PackageIcon size={16} aria-hidden className="text-fg-brand" />
                        {m.product?.name}
                    </p>
                ),
            )}
            <p className="t-admin-caption text-fg-secondary">{t('savedReplies.preview.hint')}</p>
        </section>
    );
}

/**
 * Figma B · 48 "Editor · Answer automatically" (734:64323): the switch, the lines customers write and
 * the word rules. Free: the server matches them with no AI. Only a shared reply may answer by itself,
 * so the switch is off and disabled on a private one.
 */
function AutoCard({ draft, errors, onChange }: { draft: Draft; errors: Record<string, string>; onChange: (next: Partial<Draft>) => void }) {
    const { t } = useI18n();
    const id = useId();
    const on = draft.shared && draft.autoSend;
    const exactError = firstError(errors, 'triggers.exact') ?? (errors.triggers && !firstError(errors, 'triggers.words') ? errors.triggers : undefined);
    const wordsError = firstError(errors, 'triggers.words');

    return (
        <section aria-labelledby={`${id}-title`} className="flex flex-col gap-3 rounded-sm border-2 border-line-brand bg-surface p-4">
            <div className="flex items-center gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h3 id={`${id}-title`} className="t-admin-body-strong text-fg-primary">
                        {t('savedReplies.auto.title')}
                    </h3>
                    <p className="t-admin-caption text-fg-secondary">{t('savedReplies.auto.body')}</p>
                </div>
                <Switch checked={on} label={t('savedReplies.auto.switch')} disabled={!draft.shared} onChange={(value) => onChange({ autoSend: value })} />
            </div>
            {errors.auto_send && <p className="t-admin-caption text-feedback-danger">{errors.auto_send}</p>}
            <TriggerField label={t('savedReplies.auto.lines')} hint={t('savedReplies.auto.linesHint')} value={draft.exact} error={exactError} rows={4} onChange={(exact) => onChange({ exact })} />
            <TriggerField label={t('savedReplies.auto.words')} hint={t('savedReplies.auto.wordsHint')} value={draft.words} error={wordsError} rows={2} onChange={(words) => onChange({ words })} />
            <p className="rounded-xs bg-info-subtle px-3 py-2 t-admin-caption text-fg-primary">{t('savedReplies.auto.note')}</p>
        </section>
    );
}

function TriggerField({ label, hint, value, error, rows, onChange }: { label: string; hint: string; value: string; error?: string; rows: number; onChange: (value: string) => void }) {
    const id = useId();

    return (
        <div className="flex flex-col gap-1">
            <label htmlFor={id} className="t-admin-body-strong text-fg-primary">
                {label}
            </label>
            <textarea
                id={id}
                rows={rows}
                value={value}
                spellCheck={false}
                onChange={(e) => onChange(e.target.value)}
                aria-invalid={error ? true : undefined}
                aria-describedby={`${id}-hint`}
                className="w-full resize-y rounded-sm border border-line-default bg-surface px-3 py-2 t-admin-mono-input text-fg-primary outline-none focus:border-line-focus focus:shadow-none not-focus:aria-invalid:border-line-danger"
            />
            {error && <p className="t-admin-caption text-feedback-danger">{error}</p>}
            <p id={`${id}-hint`} className="t-admin-caption text-fg-tertiary">
                {hint}
            </p>
        </div>
    );
}

/**
 * F6 "Answer comments with this — free", under the Answer automatically card: the switch, the public line
 * under the comment (blanks {customer_name}, {post_product}, {post_link} only — the server fills them) and
 * its other wordings, rotated. The lines and word rules above decide which comments it answers. Shared
 * replies only.
 */
function CommentCard({ draft, errors, onChange }: { draft: Draft; errors: Record<string, string>; onChange: (next: Partial<Draft>) => void }) {
    const { t } = useI18n();
    const id = useId();
    const blanks = { post_product: '{post_product}', post_link: '{post_link}', customer_name: '{customer_name}' };

    return (
        <section aria-labelledby={`${id}-title`} className="flex flex-col gap-3 rounded-sm border border-line-default bg-surface p-4">
            <div className="flex items-center gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h3 id={`${id}-title`} className="t-admin-body-strong text-fg-primary">
                        {t('inboxComments.editor.title')}
                    </h3>
                    <p className="t-admin-caption text-fg-secondary">{t('inboxComments.editor.body')}</p>
                </div>
                <Switch checked={draft.comment} label={t('inboxComments.editor.switch')} onChange={(value) => onChange({ comment: value })} />
            </div>
            {errors.comment_enabled && <p className="t-admin-caption text-feedback-danger">{errors.comment_enabled}</p>}
            <div className="flex flex-col gap-1">
                <label htmlFor={`${id}-public`} className="t-admin-body-strong text-fg-primary">
                    {t('inboxComments.editor.public')}
                </label>
                <textarea
                    id={`${id}-public`}
                    rows={2}
                    maxLength={500}
                    value={draft.commentText}
                    onChange={(e) => onChange({ commentText: e.target.value })}
                    aria-invalid={errors.comment_public_text ? true : undefined}
                    aria-describedby={`${id}-public-hint`}
                    {...langProps(draft.commentText)}
                    className={`w-full resize-y rounded-sm border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary outline-none focus:border-line-focus focus:shadow-none not-focus:aria-invalid:border-line-danger ${langProps(draft.commentText).className}`}
                />
                {errors.comment_public_text && <p className="t-admin-caption text-feedback-danger">{errors.comment_public_text}</p>}
                <p id={`${id}-public-hint`} className="t-admin-caption text-fg-tertiary">
                    {t('inboxComments.editor.publicHint', blanks)}
                </p>
            </div>
            <TriggerField
                label={t('inboxComments.editor.variants')}
                hint={t('inboxComments.editor.variantsHint')}
                value={draft.commentVariants}
                error={firstError(errors, 'comment_variants')}
                rows={3}
                onChange={(commentVariants) => onChange({ commentVariants })}
            />
        </section>
    );
}
