import { useEffect, useId, useState, type CSSProperties, type FormEvent } from 'react';
import { updatePrintSettingsRequestSchema } from '@toymart/api-types/zod';
import { QueryError } from '@/components/ui/QueryError';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { useToast } from '@/components/ui/Toast';
import { StickySaveBar, UnsavedChangesGuard, useChangeSummary, useSavedFlash, useSettingsAccess } from '@/features/storeSettings/parts';
import { translate, useI18n, type Locale, useCatalog } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ApiError } from '@/lib/api';
import { usePrintSettings, useSavePrintSettings, type CourierLabelPrint } from './api';
import { ChoiceRow, OptionSection, PreviewPanel, PrintLayout, PrintTabs, ToggleRow } from './parts';

const FORM_ID = 'print-courier-labels-form';

type Paper = CourierLabelPrint['paper'];

/** Label sizes in mm — CourierLabelPdf::SIZES. Display only: the server lays out the PDF. */
const PAPER: Record<Paper, { width: number; height: number }> = {
    '100x150': { width: 100, height: 150 },
    '100x100': { width: 100, height: 100 },
    '75x100': { width: 75, height: 100 },
};
const PAPERS = Object.keys(PAPER) as Paper[];

/** The "Also show" toggles, in print order. */
const SHOWS = [
    { field: 'show_hotline', label: 'courierLabel.shows.hotline', hint: 'courierLabel.shows.hotlineHint' },
    { field: 'show_order_barcode', label: 'courierLabel.shows.orderBarcode', hint: 'courierLabel.shows.orderBarcodeHint' },
    { field: 'show_items', label: 'courierLabel.shows.items', hint: 'courierLabel.shows.itemsHint' },
    { field: 'show_weight', label: 'courierLabel.shows.weight', hint: 'courierLabel.shows.weightHint' },
    { field: 'show_note', label: 'courierLabel.shows.note' },
] as const;

/**
 * Settings › Invoices, receipts & labels › Courier labels (owner request 2026-12-19): the label
 * size, caption language and the optional lines of the courier parcel label printed from Order
 * detail and the Orders board — read with settings.view, saved whole with settings.update
 * (PUT {courier_label}). Beside them, a sample label at true proportions, before or after booking.
 */
export function CourierLabelsPrintTab() {
    const { t } = useI18n();
    const { me, canView, canEdit } = useSettingsAccess();
    const settings = usePrintSettings(canView);

    let body;
    if (me && !canView) body = <p className="t-admin-body text-fg-secondary">{t('error.forbidden')}</p>;
    else if (settings.isError) body = <QueryError error={settings.error} onRetry={() => void settings.refetch()} />;
    else if (!settings.data) body = <p aria-busy="true" className="sr-only" />;
    else body = <CourierLabelForm saved={settings.data.courier_label} editable={canEdit} />;

    return (
        <section className="flex min-w-0 flex-col gap-6">
            <PrintTabs />
            {body}
        </section>
    );
}

function CourierLabelForm({ saved, editable }: { saved: CourierLabelPrint; editable: boolean }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const save = useSavePrintSettings();
    const [draft, setDraft] = useState<CourierLabelPrint>(saved);
    const [booked, setBooked] = useState<'before' | 'after'>('before');
    const [justSaved, flashSaved] = useSavedFlash();
    useEffect(() => setDraft(saved), [saved]);

    const set = <K extends keyof CourierLabelPrint>(field: K, value: CourierLabelPrint[K]) => setDraft((current) => ({ ...current, [field]: value }));
    const paperChanged = draft.paper !== saved.paper;
    const languageChanged = draft.language !== saved.language;
    const showsChanged = SHOWS.some(({ field }) => draft[field] !== saved[field]);
    const dirty = paperChanged || languageChanged || showsChanged;
    const summary = useChangeSummary(
        [paperChanged && t('courierLabel.changed.paper'), languageChanged && t('courierLabel.changed.language'), showsChanged && t('courierLabel.changed.shows')].filter(
            (x): x is string => typeof x === 'string',
        ),
    );
    const disabled = !editable || save.isPending;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const parsed = updatePrintSettingsRequestSchema.safeParse({ courier_label: draft });
        if (!parsed.success) {
            notify(t('error.title'), 'danger');
            return;
        }
        save.mutate(parsed.data, {
            onSuccess: () => flashSaved(),
            onError: (e) => notify(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.title) : t('error.title'), 'danger'),
        });
    };

    return (
        <>
            {editable && <UnsavedChangesGuard when={dirty} />}
            {editable && (
                <StickySaveBar
                    section={t('print.tab.courier')}
                    dirty={dirty}
                    saved={justSaved}
                    savedLabel={t('courierLabel.saved')}
                    summary={summary}
                    saving={save.isPending}
                    onDiscard={() => setDraft(saved)}
                    form={FORM_ID}
                />
            )}
            <PrintLayout
                options={
                    <form id={FORM_ID} onSubmit={submit} noValidate aria-label={t('courierLabel.form')} className="flex flex-col">
                        <OptionSection title={t('courierLabel.paper.title')} hint={t('courierLabel.paper.hint')}>
                            <PaperChoice value={draft.paper} onChange={(value) => set('paper', value)} disabled={disabled} />
                            <fieldset disabled={disabled} className="contents">
                                <ChoiceRow
                                    label={t('courierLabel.language.label')}
                                    value={draft.language}
                                    options={[
                                        { value: 'en', label: t('courierLabel.language.en'), lang: 'en' },
                                        { value: 'bn', label: t('courierLabel.language.bn'), lang: 'bn' },
                                    ]}
                                    onChange={(value) => set('language', value)}
                                />
                            </fieldset>
                        </OptionSection>
                        <OptionSection title={t('courierLabel.always.title')} hint={t('courierLabel.always.body')}>
                            {null}
                        </OptionSection>
                        <OptionSection title={t('courierLabel.shows.title')}>
                            {SHOWS.map((row) => (
                                <ToggleRow
                                    key={row.field}
                                    label={t(row.label)}
                                    hint={'hint' in row ? t(row.hint) : undefined}
                                    checked={draft[row.field]}
                                    onChange={(value) => set(row.field, value)}
                                    disabled={disabled}
                                />
                            ))}
                        </OptionSection>
                    </form>
                }
                preview={
                    <PreviewPanel
                        title={t('courierLabel.preview.title')}
                        action={
                            <SegmentedControl
                                label={t('courierLabel.preview.title')}
                                value={booked}
                                onChange={setBooked}
                                options={[
                                    { value: 'before', label: t('courierLabel.preview.before') },
                                    { value: 'after', label: t('courierLabel.preview.after') },
                                ]}
                            />
                        }
                    >
                        <figure className="flex min-w-0 flex-col gap-3">
                            <figcaption className="t-admin-caption tabular text-fg-secondary">{t('courierLabel.preview.caption', { paper: t(`courierLabel.paper.${draft.paper}` as MessageKey) })}</figcaption>
                            <CourierLabelPreview value={draft} booked={booked === 'after'} />
                        </figure>
                    </PreviewPanel>
                }
            />
        </>
    );
}

/** The three label sizes as radio cards (the same accessible radio group as Barcode labels). */
function PaperChoice({ value, onChange, disabled }: { value: Paper; onChange: (value: Paper) => void; disabled: boolean }) {
    const { t } = useI18n();
    const name = useId();
    return (
        <div role="radiogroup" aria-label={t('courierLabel.paper.title')} className="flex flex-col gap-3">
            {PAPERS.map((option) => {
                const checked = value === option;
                return (
                    <label
                        key={option}
                        className={`flex min-h-11 items-center gap-3 rounded-sm px-4 py-3 transition-colors duration-150 ease-standard has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-line-focus ${
                            checked ? 'border-(length:--tm-border-width-control) border-line-brand bg-brand-subtle' : 'border border-line-default bg-surface hover:bg-subtle'
                        } ${disabled ? 'cursor-default' : 'cursor-pointer'}`}
                    >
                        <input type="radio" name={name} value={option} checked={checked} disabled={disabled} onChange={() => onChange(option)} className="sr-only" />
                        <span aria-hidden className={`grid size-4.5 shrink-0 place-items-center rounded-full ${checked ? 'bg-brand' : 'border-(length:--tm-border-width-control) border-line-strong bg-surface'}`}>
                            {checked && <span className="size-1.75 rounded-full bg-surface" />}
                        </span>
                        <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span className="t-admin-body-strong tabular text-fg-primary">{t(`courierLabel.paper.${option}` as MessageKey)}</span>
                            <span className="t-admin-caption text-fg-secondary">{t(`courierLabel.paper.${option}.hint` as MessageKey)}</span>
                        </span>
                    </label>
                );
            })}
        </div>
    );
}

/** Sample values only — the preview never computes money (rule 1). Western digits (rule 36). */
const SAMPLE = {
    shop: 'Smart Junior',
    hotline: '09610-000000',
    order: 'TMB-26-00142',
    consignment: '7654321',
    courier: 'Steadfast',
    name: { en: 'Tanzila Akter', bn: 'তানজিলা আক্তার' },
    phone: '01922-118776',
    address: { en: 'House 11, Rajashon Road', bn: 'বাড়ি 11, রাজাশন রোড' },
    place: { en: 'Savar, Dhaka', bn: 'সাভার, ঢাকা' },
    landmark: { en: 'Beside Savar Bazar bus stand', bn: 'সাভার বাজার বাস স্ট্যান্ডের পাশে' },
    cod: '৳1,330',
    items: [
        { qty: 1, name: { en: 'Plush Teddy Bear 45cm', bn: 'প্লাশ টেডি বিয়ার 45cm' } },
        { qty: 1, name: { en: 'Foam Blaster X2', bn: 'ফোম ব্লাস্টার X2' } },
    ],
};

/** Preview scale: 0.75 spacing units (3 px at the default root size) per millimetre. */
const mm = (value: number) => `calc(${(value * 0.75).toFixed(3)} * var(--spacing))`;

/**
 * The courier label at its real proportions, in the language it would print in, following the
 * draft toggles — resources/views/labels/courier.blade.php, mirrored. Black hairlines, as the
 * thermal printer prints them.
 */
export function CourierLabelPreview({ value, booked }: { value: CourierLabelPrint; booked: boolean }) {
    useCatalog('bn'); // its Bangla text needs the Bangla catalog in an English session
    const lang: Locale = value.language;
    const tr = (key: MessageKey, params?: Record<string, string | number>) => translate(lang, key, params);
    const size = PAPER[value.paper];
    const small = size.height <= 100;
    const code = booked ? SAMPLE.consignment : SAMPLE.order;
    const box: CSSProperties = { width: mm(size.width), minHeight: mm(size.height) };
    const cell = `border border-fg-primary ${small ? 'p-1.5' : 'p-2'}`;
    return (
        <div lang={lang} className={`${lang === 'bn' ? 'lang-bn' : ''} mx-auto flex flex-col bg-surface p-2 text-fg-primary shadow-e1 ${small ? 'text-[0.85em]' : ''}`} style={box}>
            <div className="grid grid-cols-[58fr_42fr]">
                <div className={cell}>
                    <p className="t-admin-caption text-fg-secondary">{tr('courierLabel.sample.from')}</p>
                    <p className="t-admin-body-strong">{SAMPLE.shop}</p>
                    {value.show_hotline && <p className="t-admin-caption tabular text-fg-secondary">{tr('courierLabel.sample.hotline', { phone: SAMPLE.hotline })}</p>}
                </div>
                <div className={`${cell} border-l-0 text-end`}>
                    {booked ? (
                        <>
                            <p className="t-admin-section">{SAMPLE.courier}</p>
                            <p className="t-admin-caption tabular text-fg-secondary">{tr('courierLabel.sample.booked')}</p>
                        </>
                    ) : (
                        <>
                            <p className="t-admin-caption text-fg-secondary">{tr('courierLabel.sample.courier')}</p>
                            <p className="t-admin-body-strong">{tr('courierLabel.sample.notBooked')}</p>
                        </>
                    )}
                </div>
            </div>
            {(booked || value.show_order_barcode) && (
                <div className={`${cell} border-t-0 flex flex-col items-center gap-1`}>
                    <p className="t-admin-caption text-fg-secondary">{tr(booked ? 'courierLabel.sample.consignment' : 'courierLabel.sample.order')}</p>
                    <Bars code={code} />
                    <p className="font-mono t-admin-body-strong tabular">{code}</p>
                </div>
            )}
            <div className={`${cell} border-t-0`}>
                <p className="t-admin-caption text-fg-secondary">{tr('courierLabel.sample.to')}</p>
                <p className="t-admin-section">{SAMPLE.name[lang]}</p>
                <p className="t-admin-body-strong tabular">
                    {tr('courierLabel.sample.phone')}: {SAMPLE.phone}
                </p>
                <p className="t-admin-body">{SAMPLE.address[lang]}</p>
                <p className="t-admin-body">{SAMPLE.place[lang]}</p>
                <p className="t-admin-body">
                    <b>{tr('courierLabel.sample.landmark')}:</b> {SAMPLE.landmark[lang]}
                </p>
            </div>
            <div className={`${cell} border-t-0 bg-subtle text-center`}>
                <p className="t-admin-caption text-fg-secondary">{tr('courierLabel.sample.collect')}</p>
                <p className="t-admin-num-md tabular">{SAMPLE.cod}</p>
            </div>
            <div className="grid grid-cols-2">
                <div className={`${cell} border-t-0`}>
                    <p className="t-admin-caption text-fg-secondary">{tr('courierLabel.sample.order')}</p>
                    <p className="font-mono t-admin-caption-strong tabular">{SAMPLE.order}</p>
                </div>
                <div className={`${cell} border-t-0 border-l-0`}>
                    <p className="t-admin-caption tabular">{tr('courierLabel.sample.items')}</p>
                    {value.show_weight && booked && <p className="t-admin-caption tabular">{tr('courierLabel.sample.weight')}</p>}
                </div>
            </div>
            {value.show_items && (
                <div className={`${cell} border-t-0`}>
                    {SAMPLE.items.map((item) => (
                        <p key={item.name.en} className="t-admin-caption tabular">
                            {item.qty} × {item.name[lang]}
                        </p>
                    ))}
                </div>
            )}
            {value.show_note && (
                <div className={`${cell} border-t-0`}>
                    <p className="t-admin-caption">
                        <b>{tr('courierLabel.sample.note')}:</b> {tr('courierLabel.sample.noteText')}
                    </p>
                </div>
            )}
        </div>
    );
}

/** A decorative barcode drawn from the code's characters (not scannable — the PDF's Code 128 is). */
function Bars({ code }: { code: string }) {
    const widths = Array.from(code).flatMap((ch) => {
        const n = ch.charCodeAt(0);
        return [1 + (n % 3), 1 + ((n >> 2) % 2), 1 + ((n >> 1) % 3), 1];
    });
    let x = 4;
    const rects = widths.map((w, i) => {
        const r = i % 2 === 0 ? <rect key={i} x={x} y={0} width={w} height={28} className="fill-fg-primary" /> : null;
        x += w;
        return r;
    });
    return (
        <svg aria-hidden viewBox={`0 0 ${x + 4} 28`} preserveAspectRatio="none" className="h-8 w-4/5">
            {rects}
        </svg>
    );
}
