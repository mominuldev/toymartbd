import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowDownIcon, ArrowUpIcon, CaretDownIcon, CaretRightIcon, TrashIcon, WarningIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { controlHeight, Field, inputClass } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { Select } from '@/components/ui/Select';
import { MediaField, type PickedImage } from '@/features/content/shared/MediaField';
import { str, type Content } from './content';
import type { FieldFocus } from './editor/types';
import { useLimitNote } from './panels/limits';
import { useRowKeys } from './panels/rowKeys';

/*
 * Form pieces for the B · 26 settings panel (AdminField 185:151, AdminInput 184:338, AdminSelect
 * 184:369, toggle row). Every field is controlled by the editor's document: it shows the value it
 * is given and hands back each edit, so undo and edits made on the canvas appear at once. Each one
 * carries its content path in `data-field`, which is how a problem or the canvas opens it, and
 * shows the problems found at `content.<path>`.
 */

export type FieldCtx = {
    /** First error per field: `content.slides.0.headline`, `starts_at`. */
    errors: Record<string, string>;
    /** Same keys: worth fixing, but they do not stop a publish. */
    warnings?: Record<string, string>;
    disabled: boolean;
    /** The language whose texts the form shows (the English · বাংলা tabs). */
    language: 'en' | 'bn';
    /** A field to open: a repeater expands the row that holds it. */
    focus?: FieldFocus | null;
    /** Called just before a text field hands back an edit, so one burst of typing is one undo step. */
    onTyping?: (path: string) => void;
    /** The longest text the API takes at a path. */
    limit?: (path: string) => number | undefined;
};

const fieldClass = 'flex flex-col gap-1.5 rounded-xs data-flash:shadow-focus';

/** What a check found at a path that is not an error. */
export function FieldWarning({ ctx, path, id }: { ctx: FieldCtx; path: string; id?: string }) {
    const message = warningAt(ctx, path);
    if (!message) return null;
    return (
        <p id={id} className="flex items-start gap-1 t-admin-caption text-fg-primary">
            <WarningIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
            {message}
        </p>
    );
}

const warningAt = (ctx: FieldCtx, path: string): string | undefined => (ctx.errors[`content.${path}`] ? undefined : ctx.warnings?.[`content.${path}`]);

/** Marks a control with its content path and shows its warning. */
export function FieldBox({ path, ctx, children }: { path: string; ctx: FieldCtx; children: ReactNode }) {
    return (
        <div data-field={path} className={fieldClass}>
            {children}
            <FieldWarning ctx={ctx} path={path} />
        </div>
    );
}

/** A switch row: body text left, the 36 × 20 toggle right (Figma "Hide sold-out products"). */
export function SwitchRow({ label, checked, onChange, disabled, path }: { label: string; checked: boolean; onChange: (next: boolean) => void; disabled?: boolean; path?: string }) {
    return (
        <label data-field={path} className="flex items-center gap-2 rounded-xs data-flash:shadow-focus">
            <span className="min-w-0 flex-1 t-admin-body text-fg-primary">{label}</span>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                disabled={disabled}
                onClick={() => onChange(!checked)}
                className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors duration-150 ease-standard disabled:cursor-not-allowed disabled:opacity-60 ${checked ? 'bg-brand' : 'bg-line-strong'}`}
            >
                <span aria-hidden className={`size-4 rounded-full bg-surface shadow-e1 transition-transform duration-150 ease-standard ${checked ? 'translate-x-4' : 'translate-x-0'}`} />
                <span className="sr-only">{label}</span>
            </button>
        </label>
    );
}

/** Shows `useLimitNote`; always in the page, so a screen reader hears it when it appears. */
export function LimitNote({ note, id }: { note: string | null; id?: string }) {
    return (
        <p id={id} role="status" className="t-admin-caption text-fg-primary empty:hidden">
            {note}
        </p>
    );
}

/** One text field. `path` is the content path (`title`, `slides.0.headline`), for errors. */
export function TextField({
    label,
    value,
    onChange,
    path,
    ctx,
    hint,
    lang,
    multiline = false,
    rows = 3,
    mono = false,
    inputMode,
}: {
    label: string;
    value: string;
    onChange: (next: string) => void;
    path: string;
    ctx: FieldCtx;
    hint?: string;
    lang?: 'en' | 'bn';
    multiline?: boolean;
    rows?: number;
    mono?: boolean;
    inputMode?: 'decimal';
}) {
    const change = (next: string) => {
        ctx.onTyping?.(path);
        onChange(next);
    };
    const warned = warningAt(ctx, path) !== undefined;
    // Stops typing at the limit. A text that is already longer stays whole and can be shortened.
    const maxLength = ctx.limit?.(path);
    const error = ctx.errors[`content.${path}`];
    // The error of a text that is too long says so itself.
    const note = useLimitNote(value, error ? undefined : maxLength);
    return (
        <div data-field={path} className={fieldClass}>
            <Field label={label} hint={hint} error={error}>
                {({ id, describedBy, invalid }) => {
                    const warningId = `${id}-warning`;
                    const limitId = `${id}-limit`;
                    const shared = {
                        id,
                        lang,
                        'aria-describedby': [describedBy, warned ? warningId : null, note ? limitId : null].filter(Boolean).join(' ') || undefined,
                        'aria-invalid': invalid || undefined,
                        disabled: ctx.disabled,
                        maxLength,
                        value,
                    };
                    return (
                        <>
                            {multiline ? (
                                <textarea {...shared} rows={rows} className={`py-2 ${inputClass} ${mono ? 't-admin-mono' : ''}`} onChange={(e) => change(e.target.value)} />
                            ) : (
                                <input {...shared} inputMode={inputMode} className={`${controlHeight.md} ${inputClass}`} onChange={(e) => change(e.target.value)} />
                            )}
                            <LimitNote id={limitId} note={note} />
                            <FieldWarning ctx={ctx} path={path} id={warningId} />
                        </>
                    );
                }}
            </Field>
        </div>
    );
}

const toNumber = (text: string): number | string | null => {
    const trimmed = text.trim();
    if (trimmed === '') return null;
    const parsed = Number(trimmed);
    return Number.isNaN(parsed) ? text : parsed;
};

/**
 * A number typed as text. "4." and "4.0" both mean 4, so the typed text is kept for as long as it
 * means the value the document holds; anything else in the document (undo, a reload) replaces it.
 */
export function NumberField({ value, onChange, ...field }: Omit<Parameters<typeof TextField>[0], 'value' | 'onChange' | 'inputMode'> & { value: unknown; onChange: (next: number | string | null) => void }) {
    const [typed, setTyped] = useState('');
    const stored = typeof value === 'number' || typeof value === 'string' ? value : null;
    const meant = toNumber(typed);
    const shown = meant === (stored === '' ? null : stored) ? typed : String(stored ?? '');
    return (
        <TextField
            {...field}
            inputMode="decimal"
            value={shown}
            onChange={(next) => {
                setTyped(next);
                onChange(toNumber(next));
            }}
        />
    );
}

/** A text kept in English and Bangla (`key`, `key_bn`): the field of the chosen language, labelled from `homeBuilder.f.<labelKey>`. */
export function Bilingual({
    content,
    prefix = '',
    keyName,
    labelKey = keyName,
    set,
    ctx,
    multiline,
    hint,
}: {
    content: Content;
    prefix?: string;
    keyName: string;
    labelKey?: string;
    set: (key: string, value: string) => void;
    ctx: FieldCtx;
    multiline?: boolean;
    hint?: string;
}) {
    const { t } = useI18n();
    const suffix = ctx.language === 'bn' ? '_bn' : '';
    const key = `${keyName}${suffix}`;
    return <TextField key={key} label={t(`homeBuilder.f.${labelKey}${suffix}` as MessageKey)} lang={ctx.language} value={str(content[key])} onChange={(v) => set(key, v)} path={`${prefix}${key}`} ctx={ctx} multiline={multiline} hint={hint} />;
}

export function SelectField<T extends string | number>({
    label,
    value,
    options,
    onChange,
    path,
    ctx,
    placeholder,
}: {
    label: string;
    value: T | null;
    options: ReadonlyArray<{ value: T; label: string }>;
    onChange: (next: T) => void;
    path: string;
    ctx: FieldCtx;
    placeholder?: string;
}) {
    return (
        <FieldBox path={path} ctx={ctx}>
            <Field label={label} error={ctx.errors[`content.${path}`]}>
                {({ id, describedBy, invalid }) => (
                    <Select
                        id={id}
                        aria-describedby={describedBy}
                        aria-invalid={invalid || undefined}
                        disabled={ctx.disabled}
                        value={value === null ? '' : String(value)}
                        onChange={(e) => {
                            const picked = options.find((o) => String(o.value) === e.target.value);
                            if (picked) onChange(picked.value);
                        }}
                    >
                        {value === null && <option value="">{placeholder}</option>}
                        {options.map((o) => (
                            <option key={String(o.value)} value={String(o.value)}>
                                {o.label}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
        </FieldBox>
    );
}

/** A library image at a content path. The first slot of a list also shows the list's own error. */
export function ImageField({ path, ctx, ...field }: { path: string; ctx: FieldCtx; label: string; hint?: string; pickerTitle: MessageKey; value: PickedImage | null; onChange: (next: PickedImage | null) => void; ratio?: readonly [number, number] }) {
    const list = path.endsWith('.0') ? ctx.errors[`content.${path.slice(0, -2)}`] : undefined;
    return (
        <FieldBox path={path} ctx={ctx}>
            <MediaField {...field} disabled={ctx.disabled} error={ctx.errors[`content.${path}`] ?? list} />
        </FieldBox>
    );
}

/** Lists up to this long open with every row expanded; longer ones open as a list of headings. */
const OPEN_UP_TO = 3;

/** What a collapsed row is about: its first words, in the chosen language when it has them. */
function rowSummary(row: Content, language: FieldCtx['language']): string {
    for (const key of ['headline', 'title', 'question', 'label', 'text', 'value']) {
        const [en, bn] = [str(row[key]).trim(), str(row[`${key}_bn`]).trim()];
        const text = language === 'bn' ? bn || en : en || bn;
        if (text) return text;
    }
    return '';
}

/**
 * A repeatable group (slides, trust items, FAQ questions). Each row expands, moves up or down and
 * can be removed. Rows keep their identity through edits, moves and undo, and after a move or a
 * removal the focus stays on the list instead of falling back to the page.
 */
export function Rows({
    list,
    path,
    title,
    min,
    ctx,
    onMove,
    onRemove,
    children,
}: {
    list: readonly Content[];
    /** The list's content path (`slides`). */
    path: string;
    title: (n: number) => string;
    /** The list cannot go below this many rows. */
    min: number;
    ctx: FieldCtx;
    onMove: (from: number, to: number) => void;
    onRemove: (index: number) => void;
    children: (row: Content, index: number) => ReactNode;
}) {
    const { t } = useI18n();
    const keys = useRowKeys(list);
    // Only rows the panel opened with start collapsed; one that is added later is there to be filled in.
    const [collapsed, setCollapsed] = useState<ReadonlySet<string>>(() => new Set(list.length > OPEN_UP_TO ? keys : []));
    const [seenFocus, setSeenFocus] = useState<number | null>(null);
    const box = useRef<HTMLDivElement>(null);
    const refocus = useRef<{ key: string; control: 'up' | 'down' | 'toggle' } | null>(null);

    const show = (key: string, open: boolean) =>
        setCollapsed((current) => {
            const next = new Set(current);
            if (open) next.delete(key);
            else next.add(key);
            return next;
        });

    if (ctx.focus && ctx.focus.at !== seenFocus) {
        setSeenFocus(ctx.focus.at);
        const key = ctx.focus.path.startsWith(`${path}.`) ? keys[Number(ctx.focus.path.slice(path.length + 1).split('.')[0])] : undefined;
        if (key) show(key, true);
    }

    useEffect(() => {
        const target = refocus.current;
        if (!target) return;
        refocus.current = null;
        const row = [...(box.current?.children ?? [])].find((child): child is HTMLElement => child instanceof HTMLElement && child.dataset.row === target.key);
        const control = row?.querySelector<HTMLElement>(`[data-control="${target.control}"]:not(:disabled)`) ?? row?.querySelector<HTMLElement>('[data-control="toggle"]');
        control?.focus();
    });

    if (list.length === 0) return null;
    return (
        <div ref={box} className="flex flex-col gap-4">
            {list.map((row, index) => {
                const key = keys[index]!;
                const name = title(index + 1);
                const at = `${path}.${index}`;
                const open = !collapsed.has(key);
                const broken = Object.keys(ctx.errors).some((field) => field === `content.${at}` || field.startsWith(`content.${at}.`));
                const summary = rowSummary(row, ctx.language);
                const move = (to: number, control: 'up' | 'down') => {
                    refocus.current = { key, control };
                    onMove(index, to);
                };
                return (
                    <fieldset key={key} data-row={key} data-field={at} className="flex min-w-0 flex-col gap-3 rounded-sm border border-line-default p-3 data-flash:shadow-focus">
                        <legend className="sr-only">{name}</legend>
                        <div className="flex items-center gap-1">
                            <button type="button" data-control="toggle" aria-expanded={open} onClick={() => show(key, !open)} className="flex min-w-0 flex-1 items-center gap-1.5 rounded-xs text-start">
                                {open ? <CaretDownIcon size={14} aria-hidden className="shrink-0" /> : <CaretRightIcon size={14} aria-hidden className="shrink-0" />}
                                <span className="shrink-0 t-admin-body-strong text-fg-primary">{name}</span>
                                {!open && summary && <span className="min-w-0 truncate t-admin-caption text-fg-tertiary">{summary}</span>}
                            </button>
                            {broken && !open && <WarningIcon size={16} role="img" aria-label={t('builder.hasProblem')} className="shrink-0 text-feedback-danger" />}
                            <IconButton size="sm" data-control="up" aria-label={t('homeBuilder.f.moveUp', { name })} disabled={ctx.disabled || index === 0} onClick={() => move(index - 1, 'up')}>
                                <ArrowUpIcon size={16} aria-hidden />
                            </IconButton>
                            <IconButton size="sm" data-control="down" aria-label={t('homeBuilder.f.moveDown', { name })} disabled={ctx.disabled || index === list.length - 1} onClick={() => move(index + 1, 'down')}>
                                <ArrowDownIcon size={16} aria-hidden />
                            </IconButton>
                            <IconButton
                                size="sm"
                                aria-label={t('homeBuilder.f.remove', { name })}
                                disabled={ctx.disabled || list.length <= min}
                                onClick={() => {
                                    const neighbour = keys[index + 1] ?? keys[index - 1];
                                    refocus.current = neighbour ? { key: neighbour, control: 'toggle' } : null;
                                    onRemove(index);
                                }}
                            >
                                <TrashIcon size={16} aria-hidden />
                            </IconButton>
                        </div>
                        {open && children(row, index)}
                    </fieldset>
                );
            })}
        </div>
    );
}

/** The error of a whole list ("add at least one slide"). */
export function ListError({ ctx, path }: { ctx: FieldCtx; path: string }) {
    const error = ctx.errors[`content.${path}`];
    return error ? <p className="t-admin-caption text-fg-primary">{error}</p> : null;
}

/** Move one entry of a list. */
export function moved<T>(list: readonly T[], from: number, to: number): T[] {
    const next = [...list];
    const [item] = next.splice(from, 1);
    if (item !== undefined) next.splice(to, 0, item);
    return next;
}
