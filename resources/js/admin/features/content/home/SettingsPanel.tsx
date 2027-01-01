import { useEffect, useMemo, useRef, useState } from 'react';
import { CopyIcon, TrashIcon, WarningCircleIcon, WarningIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { controlHeight, Field, inputClass } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { segmentGroupClass } from '@/components/ui/SegmentedControl';
import { tabClass } from '@/components/ui/Tabs';
import { formatDhakaDateTime } from '@/features/content/shared/dhaka';
import { ContentForm, StyleForm } from './BlockForm';
import { typeLabel, type Content } from './content';
import { errorMap, problemsOf, relativePath } from './editor/problems';
import type { EditorBlock, EditorBlockPatch, FieldFocus, SettingsPanelProps } from './editor/types';
import { FieldWarning, LimitNote, SwitchRow, type FieldCtx } from './fields';
import { findField, hasStyle, revealField, tabOf } from './panels/focusPath';
import { limitOf, useLimitNote } from './panels/limits';
import { usePendingDates, type PendingDates } from './panels/pendingDates';
import { languageOf } from './panels/words';
import { WindowFields } from './panels/WindowFields';

export type PanelTab = 'content' | 'style' | 'visibility';

/**
 * Figma B · 26 "Settings" column (241:44279): section name (Admin/section) with the duplicate and
 * delete icon buttons, AdminTab row Content · Style · Visibility, the fields, and the Schedule
 * card on bg/subtle. The panel holds no values: every edit goes straight to the editor's document
 * through `onChange`, and undo, redo and edits made on the canvas show here as they happen.
 */
export function SettingsPanel(props: SettingsPanelProps & { dates?: PendingDates }) {
    const { block, focus, tab, onTab, language, onLanguage } = props;
    const own = usePendingDates([]);
    const panel = useRef<HTMLElement>(null);
    // A request is answered once: choosing another section later must not repeat it.
    const [answered, setAnswered] = useState<number | null>(null);
    const pending = focus && focus.at !== answered ? focus : null;

    useEffect(() => {
        if (!pending) return;
        const target = tabOf(block.type, pending.path);
        if (tab !== target) {
            onTab(target);
            return; // runs again on that tab
        }
        const spoken = target === 'content' ? languageOf(pending.path) : null;
        if (spoken && spoken !== language) {
            onLanguage(spoken);
            return; // and again in that language
        }
        setAnswered(pending.at);
        const root = panel.current;
        if (!root) return;
        const field = findField(root, pending.path);
        if (field) revealField(field);
        else if (!(document.activeElement instanceof HTMLIFrameElement)) root.querySelector<HTMLElement>('[role="tabpanel"]')?.focus();
    }, [pending, tab, block.type, onTab, language, onLanguage]);

    return (
        <section ref={panel} aria-labelledby="home-settings-title" className="relative flex h-full flex-col gap-4 overflow-y-auto border-s border-line-default bg-surface p-4">
            {/* Keyed: open rows and the text editors belong to one section. */}
            <Panel key={block.uuid} {...props} focus={pending} dates={props.dates ?? own} />
        </section>
    );
}

function Panel({ block, tab, onTab, language, onLanguage, readOnly, problems, media, videoLengths, focus, onChange, onDelete, onDuplicate, dates }: SettingsPanelProps & { dates: PendingDates }) {
    const { t, locale } = useI18n();
    const typing = useRef<string | null>(null);
    const mine = useMemo(() => problemsOf(problems, block.uuid), [problems, block.uuid]);
    const errors = useMemo(() => errorMap(mine.filter((p) => p.severity === 'error'), block.uuid), [mine, block.uuid]);
    const warnings = useMemo(() => errorMap(mine.filter((p) => p.severity === 'warning'), block.uuid), [mine, block.uuid]);
    const whole = mine.filter((p) => p.path === null || p.path === '');

    const inForm: FieldFocus | null = focus && { ...focus, path: relativePath(focus.path) };
    const ctx: FieldCtx = { errors, warnings, disabled: readOnly, language, focus: inForm, onTyping: (path) => (typing.current = path), limit: (path) => limitOf(block.type, path) };
    const change = (patch: EditorBlockPatch, group?: string) => onChange(block.uuid, patch, group && `${block.uuid}:${group}`);
    const changeContent = (content: Content) => {
        const group = typing.current ?? undefined;
        typing.current = null;
        change({ content }, group);
    };
    const content = block.content as Content;

    return (
        <>
            <div className="flex items-center gap-2">
                <h2 id="home-settings-title" className="min-w-0 flex-1 truncate t-admin-section text-fg-primary">
                    {t(typeLabel(block.type))}
                </h2>
                {!readOnly && (
                    <>
                        <IconButton size="sm" aria-label={t('homeBuilder.duplicate')} onClick={() => onDuplicate(block.uuid)}>
                            <CopyIcon size={16} aria-hidden />
                        </IconButton>
                        <IconButton
                            size="sm"
                            aria-label={t('homeBuilder.delete')}
                            onClick={() => {
                                onDelete(block.uuid);
                                // This button goes away with its section: continue from the outline.
                                document.getElementById('home-sections')?.focus();
                            }}
                        >
                            <TrashIcon size={16} aria-hidden />
                        </IconButton>
                    </>
                )}
            </div>

            {whole.length > 0 && (
                <ul className="flex flex-col gap-1.5 rounded-sm bg-subtle p-3">
                    {whole.map((problem) => (
                        <li key={problem.message} className="flex items-start gap-1.5 t-admin-caption text-fg-primary">
                            {problem.severity === 'error' ? <WarningCircleIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-danger" /> : <WarningIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-warning" />}
                            {problem.message}
                        </li>
                    ))}
                </ul>
            )}

            <div role="tablist" aria-label={t('homeBuilder.tabs')} className="flex gap-0.5 border-b border-line-default">
                {(['content', 'style', 'visibility'] as const).map((key) => (
                    <button key={key} type="button" role="tab" id={`home-tab-${key}`} aria-selected={tab === key} aria-controls="home-tabpanel" onClick={() => onTab(key)} className={tabClass(tab === key)}>
                        {t(`homeBuilder.tab.${key}`)}
                    </button>
                ))}
            </div>

            <div id="home-tabpanel" role="tabpanel" tabIndex={-1} aria-labelledby={`home-tab-${tab}`} className="flex flex-col gap-4 outline-none">
                {tab === 'content' && (
                    <>
                        <LanguageTabs language={language} onLanguage={onLanguage} problems={mine} />
                        <ContentForm block={block} content={content} onChange={changeContent} onSettings={(patch) => change(patch)} ctx={ctx} media={media} videoLengths={videoLengths} />
                    </>
                )}
                {tab === 'style' && (hasStyle(block.type) ? <StyleForm block={block} content={content} onChange={changeContent} ctx={ctx} /> : <p className="t-admin-body text-fg-secondary">{t('builder.noStyle')}</p>)}
                {tab === 'visibility' && <Visibility block={block} ctx={ctx} change={change} dates={dates} />}
            </div>

            <div className="flex flex-col gap-1.5 rounded-sm bg-subtle p-3">
                <p className="t-admin-overline text-fg-tertiary uppercase">{t('homeBuilder.scheduleCard')}</p>
                <p className="t-admin-body text-fg-primary">{scheduleText(block, t, locale)}</p>
            </div>
        </>
    );
}

/** English · বাংলা: which language every text field of the section shows. Stays in view while the form scrolls. */
function LanguageTabs({ language, onLanguage, problems }: Pick<SettingsPanelProps, 'language' | 'onLanguage' | 'problems'>) {
    const { t } = useI18n();
    return (
        <div className="sticky top-0 z-10 -mx-4 -my-2 bg-surface px-4 py-2">
            <div role="tablist" aria-label={t('builder.textLanguage')} className={segmentGroupClass}>
                {(['en', 'bn'] as const).map((value) => (
                    <button
                        key={value}
                        type="button"
                        role="tab"
                        aria-selected={language === value}
                        aria-controls="home-tabpanel"
                        onClick={() => onLanguage(value)}
                        className="flex h-7 flex-1 items-center justify-center gap-1.5 rounded-xs px-3 t-admin-button-sm text-fg-secondary hover:text-fg-primary aria-selected:bg-surface aria-selected:text-fg-primary aria-selected:shadow-e1"
                    >
                        <span lang={value}>{t(`builder.textLanguage.${value}`)}</span>
                        {problems.some((p) => p.severity === 'error' && p.path !== null && languageOf(p.path) === value) && <WarningIcon size={14} role="img" aria-label={t('builder.hasProblem')} className="shrink-0 text-feedback-danger" />}
                    </button>
                ))}
            </div>
        </div>
    );
}

function Visibility({ block, ctx, change, dates }: { block: EditorBlock; ctx: FieldCtx; dates: PendingDates; change: (patch: EditorBlockPatch, group?: string) => void }) {
    const { t } = useI18n();
    const nameMax = limitOf(block.type, 'label');
    const nameNote = useLimitNote(block.label ?? '', ctx.errors.label ? undefined : nameMax);
    const settings: FieldCtx = { ...ctx, warnings: Object.fromEntries(Object.entries(ctx.warnings ?? {}).map(([key, message]) => [`content.${key}`, message])) };
    const switches = [
        ['is_enabled', 'homeBuilder.v.enabled'],
        ['show_en', 'homeBuilder.v.showEn'],
        ['show_bn', 'homeBuilder.v.showBn'],
        ['show_desktop', 'homeBuilder.v.showDesktop'],
        ['show_mobile', 'homeBuilder.v.showMobile'],
    ] as const;
    return (
        <>
            <div data-field="label" className="rounded-xs data-flash:shadow-focus">
                <Field label={t('homeBuilder.label')} hint={t('homeBuilder.labelHint')} error={ctx.errors.label}>
                    {({ id, describedBy, invalid }) => (
                        <>
                            <input
                                id={id}
                                aria-describedby={[describedBy, nameNote ? `${id}-limit` : null].filter(Boolean).join(' ') || undefined}
                                aria-invalid={invalid || undefined}
                                disabled={ctx.disabled}
                                maxLength={nameMax}
                                className={`${controlHeight.md} ${inputClass}`}
                                value={block.label ?? ''}
                                onChange={(e) => change({ label: e.target.value === '' ? null : e.target.value }, 'label')}
                            />
                            <LimitNote id={`${id}-limit`} note={nameNote} />
                        </>
                    )}
                </Field>
            </div>
            {switches.map(([key, label]) => (
                <div key={key} className="flex flex-col gap-1.5">
                    <SwitchRow label={t(label)} checked={block[key]} onChange={(v) => change({ [key]: v })} disabled={ctx.disabled} path={key} />
                    <FieldWarning ctx={settings} path={key} />
                </div>
            ))}
            <WindowFields startsAt={block.starts_at} endsAt={block.ends_at} typed={dates.typed[block.uuid]} onTyped={(typed) => dates.setTyped(block.uuid, typed)} errors={ctx.errors} disabled={ctx.disabled} onChange={(patch) => change(patch, 'window')} />
            <FieldWarning ctx={settings} path="ends_at" />
        </>
    );
}

function scheduleText(block: EditorBlock, t: ReturnType<typeof useI18n>['t'], locale: string): string {
    const start = block.starts_at ? formatDhakaDateTime(block.starts_at, locale) : null;
    const end = block.ends_at ? formatDhakaDateTime(block.ends_at, locale) : null;
    if (start && end) return t('homeBuilder.scheduleWindow', { start, end });
    if (start) return t('homeBuilder.scheduleFrom', { start });
    if (end) return t('homeBuilder.scheduleUntil', { end });
    return t('homeBuilder.scheduleAlways');
}
