import { useEffect, useId, useRef, useState } from 'react';
import { EditorContent, useEditor, useEditorState, type Editor } from '@tiptap/react';
import { ImageIcon, LinkIcon, ListBulletsIcon, ListNumbersIcon, QuotesIcon, TextBIcon, TextItalicIcon, WarningCircleIcon, type Icon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { controlHeight, inputClass } from '@/components/ui/Field';
import { Select } from '@/components/ui/Select';
import { MediaPickerModal, type InsertFailure } from '@/features/media/picker';
import type { Media } from '@/features/media/api';
import { FieldBox, LimitNote, TextField, type FieldCtx } from '../fields';
import { useLimitNote } from './limits';
import { fingerprint, imagesIn, isPageTextLink, pageTextExtensions, survives, tidy } from './richText';

const contentClass = [
    'min-h-28 flex flex-col gap-2 p-3.5 t-admin-body text-fg-primary outline-none focus-visible:shadow-none',
    '[&_h2]:t-admin-section [&_h3]:t-admin-body-strong',
    '[&_ul]:list-disc [&_ul]:ps-5 [&_ol]:list-decimal [&_ol]:ps-5',
    '[&_blockquote]:border-s-2 [&_blockquote]:border-line-strong [&_blockquote]:ps-3 [&_blockquote]:text-fg-secondary',
    '[&_a]:text-fg-link [&_a]:underline [&_img]:h-auto [&_img]:max-w-full [&_img]:rounded-sm',
].join(' ');

type RichTextProps = { label: string; value: string; onChange: (html: string) => void; path: string; ctx: FieldCtx; lang: 'en' | 'bn' };

/**
 * Formatted text in one language, stored as HTML. A text the visual editor cannot give back whole
 * keeps a plain HTML field instead. That is decided when a text arrives from outside (opening the
 * section, undo), never while somebody is typing in the field.
 */
export function RichTextField(props: RichTextProps) {
    const { t } = useI18n();
    const { value, onChange } = props;
    const handedOut = useRef<string | null>(null);
    const [held, setHeld] = useState(() => ({ value, visual: survives(value) }));
    if (held.value !== value) setHeld({ value, visual: value === handedOut.current ? held.visual : survives(value) });
    const change = (html: string) => {
        handedOut.current = html;
        onChange(html);
    };
    return held.visual ? <VisualField {...props} onChange={change} /> : <TextField {...props} onChange={change} multiline mono rows={10} hint={t('builder.htmlOnly')} />;
}

/**
 * The document owns the value: what the editor last handed out is remembered, so getting the same
 * text back changes nothing (the caret stays), and any other text (undo, a reload) is loaded
 * without being handed out again.
 */
function VisualField({ label, value, onChange, path, ctx, lang }: RichTextProps) {
    const id = useId();
    const error = ctx.errors[`content.${path}`];
    const limitNote = useLimitNote(value, error ? undefined : ctx.limit?.(path));
    const [picking, setPicking] = useState(false);
    const { t } = useI18n();
    const known = useRef(value);
    const [images] = useState(() => new Set(imagesIn(value)));
    const latest = useRef({ onChange, ctx, path });
    latest.current = { onChange, ctx, path };

    const editor = useEditor({
        extensions: pageTextExtensions(images),
        content: value,
        editable: !ctx.disabled,
        immediatelyRender: true,
        shouldRerenderOnTransaction: false,
        editorProps: {
            attributes: { role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': `${id}-label`, 'aria-describedby': `${id}-error ${id}-limit`, lang, class: `${contentClass} ${lang === 'bn' ? 'lang-bn' : ''}` },
        },
        onUpdate: ({ editor: current, transaction }) => {
            if (!transaction.docChanged) return;
            const next = current.isEmpty ? '' : tidy(current.getHTML());
            if (next === known.current) return;
            known.current = next;
            latest.current.ctx.onTyping?.(latest.current.path);
            latest.current.onChange(next);
        },
    });

    useEffect(() => {
        if (!editor || value === known.current) return;
        known.current = value;
        for (const src of imagesIn(value)) images.add(src);
        // The same text as the API writes it (`rel`, a self-closed image) is no reason to redraw.
        if (fingerprint(value) === fingerprint(tidy(editor.getHTML()))) return;
        const { from, to } = editor.state.selection;
        editor.commands.setContent(value, { emitUpdate: false });
        // Undo while writing: keep the caret as near as the new text allows.
        if (editor.isFocused) {
            const end = editor.state.doc.content.size;
            editor.commands.setTextSelection({ from: Math.min(from, end), to: Math.min(to, end) });
        }
    }, [editor, value, images]);

    useEffect(() => {
        editor?.setEditable(!ctx.disabled, false);
    }, [editor, ctx.disabled]);

    const insertImage = async (picked: Media[]): Promise<InsertFailure[]> => {
        const media = picked[0];
        if (!media || !editor) return [];
        if (!media.public_url) return [{ media, reason: t('products.editor.imageNotReady') }];
        const alt = (lang === 'bn' ? (media.alt_text_bn ?? media.alt_text) : (media.alt_text ?? media.alt_text_bn)) ?? '';
        editor
            .chain()
            .focus()
            .setImage({ src: media.public_url, alt, ...(media.width ? { width: media.width } : {}), ...(media.height ? { height: media.height } : {}) })
            .run();
        setPicking(false);
        return [];
    };

    return (
        <FieldBox path={path} ctx={ctx}>
            <span id={`${id}-label`} className="t-admin-body-strong text-fg-primary">
                {label}
            </span>
            <Toolbar editor={editor} label={`${label}: ${t('builder.formatting')}`} disabled={ctx.disabled} onImage={() => setPicking(true)} />
            <div className={`rounded-sm border bg-surface focus-within:border-line-focus ${error ? 'border-line-danger' : 'border-line-default'}`}>
                <EditorContent editor={editor} />
            </div>
            <LimitNote id={`${id}-limit`} note={limitNote} />
            <p id={`${id}-error`} className="flex items-start gap-1 t-admin-caption text-fg-primary empty:hidden">
                {error && (
                    <>
                        <WarningCircleIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-danger" />
                        {error}
                    </>
                )}
            </p>
            {picking && (
                <MediaPickerModal context={{ title: t('homeBuilder.f.pickImage'), multiple: false, max: 1, kinds: ['image'], defaultFolder: 'pages', allowSvg: true }} onInsert={insertImage} onClose={() => setPicking(false)} />
            )}
        </FieldBox>
    );
}

type Chain = ReturnType<Editor['chain']>;

function Toolbar({ editor, label, disabled, onImage }: { editor: Editor | null; label: string; disabled: boolean; onImage: () => void }) {
    const { t } = useI18n();
    const [link, setLink] = useState<{ href: string; wrong: boolean } | null>(null);
    const state = useEditorState({
        editor,
        selector: ({ editor: e }) =>
            e
                ? {
                      bold: e.isActive('bold'),
                      italic: e.isActive('italic'),
                      bulletList: e.isActive('bulletList'),
                      orderedList: e.isActive('orderedList'),
                      blockquote: e.isActive('blockquote'),
                      link: e.isActive('link'),
                      block: e.isActive('heading', { level: 2 }) ? 'h2' : e.isActive('heading', { level: 3 }) ? 'h3' : 'paragraph',
                  }
                : null,
    });
    const run = (command: (chain: Chain) => Chain) => {
        if (editor) command(editor.chain().focus()).run();
    };
    const applyLink = () => {
        const href = link?.href.trim() ?? '';
        if (href !== '' && !isPageTextLink(href)) return setLink({ href, wrong: true });
        run((c) => (href === '' ? c.extendMarkRange('link').unsetLink() : c.extendMarkRange('link').setLink({ href })));
        setLink(null);
    };
    const tools: Array<{ icon: Icon; name: string; on: boolean | undefined; act: () => void }> = [
        { icon: TextBIcon, name: t('products.editor.bold'), on: state?.bold, act: () => run((c) => c.toggleBold()) },
        { icon: TextItalicIcon, name: t('products.editor.italic'), on: state?.italic, act: () => run((c) => c.toggleItalic()) },
        { icon: ListBulletsIcon, name: t('products.editor.bulletList'), on: state?.bulletList, act: () => run((c) => c.toggleBulletList()) },
        { icon: ListNumbersIcon, name: t('products.editor.orderedList'), on: state?.orderedList, act: () => run((c) => c.toggleOrderedList()) },
        { icon: QuotesIcon, name: t('products.editor.quote'), on: state?.blockquote, act: () => run((c) => c.toggleBlockquote()) },
        { icon: LinkIcon, name: t('products.editor.link'), on: state?.link || link !== null, act: () => setLink(link ? null : { href: String(editor?.getAttributes('link').href ?? ''), wrong: false }) },
    ];
    const toolClass =
        'inline-grid size-8 shrink-0 place-items-center rounded-sm text-fg-secondary hover:bg-surface hover:text-fg-primary aria-pressed:bg-surface aria-pressed:text-fg-primary aria-pressed:shadow-e1 disabled:cursor-not-allowed disabled:text-fg-disabled';
    return (
        <>
            <div role="toolbar" aria-label={label} className="flex flex-wrap items-center gap-0.5 rounded-sm border border-line-default bg-subtle p-1">
                <Select
                    size="sm"
                    className="w-32"
                    aria-label={t('products.editor.block')}
                    value={state?.block ?? 'paragraph'}
                    disabled={disabled}
                    onChange={(e) => {
                        const block = e.target.value;
                        run((c) => (block === 'paragraph' ? c.setParagraph() : c.setHeading({ level: block === 'h2' ? 2 : 3 })));
                    }}
                >
                    <option value="paragraph">{t('products.editor.paragraph')}</option>
                    <option value="h2">{t('products.editor.heading2')}</option>
                    <option value="h3">{t('products.editor.heading3')}</option>
                </Select>
                {tools.map(({ icon: ToolIcon, name, on, act }) => (
                    // The toolbar acts on the selection, so a press must not take it away.
                    <button key={name} type="button" aria-label={name} title={name} aria-pressed={on ?? false} disabled={disabled} onMouseDown={(e) => e.preventDefault()} onClick={act} className={toolClass}>
                        <ToolIcon size={16} aria-hidden />
                    </button>
                ))}
                <button type="button" aria-label={t('products.editor.image')} title={t('products.editor.image')} aria-haspopup="dialog" disabled={disabled} onClick={onImage} className={toolClass}>
                    <ImageIcon size={16} aria-hidden />
                </button>
            </div>
            {link && (
                <div className="flex flex-col gap-2 rounded-sm border border-line-default bg-subtle p-2">
                    <input
                        aria-label={t('products.editor.linkUrl')}
                        aria-invalid={link.wrong || undefined}
                        value={link.href}
                        autoFocus
                        className={`${controlHeight.sm} ${inputClass}`}
                        onChange={(e) => setLink({ href: e.target.value, wrong: false })}
                        onKeyDown={(e) => {
                            if (e.key !== 'Enter' && e.key !== 'Escape') return;
                            e.preventDefault();
                            e.stopPropagation();
                            if (e.key === 'Enter') applyLink();
                            else setLink(null);
                        }}
                    />
                    <p role={link.wrong ? 'alert' : undefined} className={`t-admin-caption ${link.wrong ? 'text-fg-primary' : 'text-fg-tertiary'}`}>
                        {t(link.wrong ? 'builder.linkInvalid' : 'builder.linkHint')}
                    </p>
                    <div className="flex gap-2">
                        <Button size="sm" onClick={applyLink}>
                            {t('products.editor.linkApply')}
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => setLink(null)}>
                            {t('products.editor.linkCancel')}
                        </Button>
                    </div>
                </div>
            )}
        </>
    );
}
