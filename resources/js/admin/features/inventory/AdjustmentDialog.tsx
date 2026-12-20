import { useEffect, useId, useMemo, useRef, useState, type ComponentType } from 'react';
import { CaretUpDownIcon, InfoIcon, ListChecksIcon, MinusCircleIcon, MinusIcon, PlusCircleIcon, PlusIcon, WarningCircleIcon, XIcon, type IconProps } from '@phosphor-icons/react';
import { storeStockAdjustmentRequestSchema } from '@toymart/api-types/zod';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { Field, inputClass } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { SearchField } from '@/components/ui/SearchField';
import { IconButton } from '@/components/ui/IconButton';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { useAdjustStock, useStock, type AdjustmentInput, type AdjustmentReason, type InventoryLocation, type StockRow } from './api';
import { VariantCell, formatUnits, variantLabel } from './parts';

type Mode = 'change' | 'counted';
type FieldName = 'variant' | 'location' | 'reason' | 'amount' | 'note';
type Errors = Partial<Record<FieldName, string>>;

/**
 * The input side of each reason, so staff type "2 damaged", not "-2". The server is the
 * authority: AdjustStock refuses a reason moving stock the wrong way, whatever is sent.
 */
const fixedSign: Partial<Record<AdjustmentReason, 1 | -1>> = { found: 1, damage: -1, loss: -1, theft: -1, expiry: -1, gift_sample: -1 };

/** The chips in Figma order (B · 48 Adjust stock 691:57576): removals, then additions, then the neutral two. */
const reasonOrder: AdjustmentReason[] = ['damage', 'loss', 'theft', 'expiry', 'gift_sample', 'found', 'recount', 'correction'];

/** The chip's glyph: − removes (danger tint), + adds (success tint), a count or a correction is neutral. */
function reasonLook(reason: AdjustmentReason): { icon: ComponentType<IconProps>; tint: string } {
    if (reason === 'recount') return { icon: ListChecksIcon, tint: 'text-fg-secondary' };
    if (reason === 'correction') return { icon: CaretUpDownIcon, tint: 'text-fg-secondary' };
    return fixedSign[reason] === 1 ? { icon: PlusCircleIcon, tint: 'text-feedback-success' } : { icon: MinusCircleIcon, tint: 'text-feedback-danger' };
}

/** API field → form field, for the server's 422 errors. */
function formField(apiField: string): FieldName | null {
    if (apiField === 'reason') return 'reason';
    if (apiField === 'note') return 'note';
    if (apiField === 'location_id') return 'location';
    if (/^lines\.0\.variant_id$/.test(apiField) || apiField === 'lines') return 'variant';
    if (/^lines\.0\.(quantity|counted)$/.test(apiField)) return 'amount';
    return null;
}

type AdjustmentDialogProps = {
    open: boolean;
    onClose: () => void;
    /** Preselected variant (the row's Adjust button); otherwise the dialog searches. */
    row: StockRow | null;
    /** Opening reason: Stock count opens on `recount`. */
    initialReason: AdjustmentReason;
    locations: InventoryLocation[];
    locationId: number;
    /** After a successful save, with the variant adjusted (the overview highlights its row). */
    onSaved?: (variantId: number) => void;
};

/**
 * Adjust stock (Figma B · 48 "Adjust stock dialog" 691:57269, dialog 691:57522): a header with
 * close; the chosen variant as a card with on hand / reserved / available and Change; Location
 * (several branches only); the reason as chips (− removes, + adds, count and correction
 * neutral); the amount with a Change by / Counted toggle and a − [n units] + stepper; Note; the
 * approval hint. The client never shows a "new on hand": the server works it out (rule 1) — the
 * stepper only steps the number typed. Client validation is the schema generated from the
 * API's FormRequest (rule 27); the server stays the authority and its 422 lands on the same
 * fields. One Idempotency-Key per opening, so a retry never adjusts twice.
 */
export function AdjustmentDialog({ open, onClose, row, initialReason, locations, locationId, onSaved }: AdjustmentDialogProps) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    const amountId = useId();
    const reasonLabelId = useId();
    const save = useAdjustStock();

    const [picked, setPicked] = useState<StockRow | null>(row);
    const [term, setTerm] = useState('');
    const [location, setLocation] = useState(String(locationId));
    const [reason, setReason] = useState<AdjustmentReason>(initialReason);
    const [mode, setMode] = useState<Mode>(initialReason === 'recount' ? 'counted' : 'change');
    const [amount, setAmount] = useState('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [idempotencyKey, setIdempotencyKey] = useState(() => crypto.randomUUID());

    const search = term.trim();
    const results = useStock({ location, state: '', search }, open && !picked && search.length >= 2);
    const options = useMemo(() => results.data?.pages.flatMap((p) => p.data).slice(0, 8) ?? [], [results.data]);

    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            setPicked(row);
            setTerm('');
            setLocation(String(locationId));
            setReason(initialReason);
            setMode(initialReason === 'recount' ? 'counted' : 'change');
            setAmount('');
            setNote('');
            setErrors({});
            setIdempotencyKey(crypto.randomUUID());
            save.reset();
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps -- runs on open/close only; values are read when the dialog opens
    }, [open]);

    const sign = mode === 'change' ? fixedSign[reason] : undefined;
    const amountHint: MessageKey =
        mode === 'counted' ? 'adjust.countedHint' : sign === -1 ? 'adjust.quantityOutHint' : sign === 1 ? 'adjust.quantityInHint' : 'adjust.quantityHint';
    // The label follows the reason ("Units removed" for a damage), so "2" never reads as "+2".
    const amountLabel: MessageKey = mode === 'counted' ? 'adjust.counted' : sign === -1 ? 'adjust.unitsRemoved' : sign === 1 ? 'adjust.unitsAdded' : 'adjust.quantity';
    // A count or a fixed-sign change is a magnitude (never below 0); a correction may go negative.
    const floor = mode === 'counted' || sign !== undefined ? 0 : Number.NEGATIVE_INFINITY;
    const step = (by: 1 | -1) => {
        const current = /^-?\d+$/.test(amount.trim()) ? Number(amount.trim()) : 0;
        setAmount(String(Math.max(floor, current + by)));
    };
    const pickReason = (next: AdjustmentReason) => {
        setReason(next);
        if (next === 'recount') setMode('counted');
        else if (mode === 'counted' && reason === 'recount') setMode('change');
    };
    const amountDescribedBy = errors.amount ? `${amountId}-error` : `${amountId}-hint`;

    function payload(): AdjustmentInput | null {
        if (!picked) return null;
        const n = amount.trim() === '' || !/^-?\d+$/.test(amount.trim()) ? Number.NaN : Number(amount.trim());
        const line =
            mode === 'counted'
                ? { variant_id: picked.variant_id, counted: n }
                : { variant_id: picked.variant_id, quantity: sign === undefined ? n : sign * Math.abs(n) };
        return {
            reason,
            note: note.trim() === '' ? null : note.trim(),
            location_id: locations.length > 1 ? Number(location) : null,
            lines: [line],
        };
    }

    function submit() {
        const input = payload();
        if (!input || amount.trim() === '') {
            // The schema allows either field to be absent (one of the two is required), so
            // "nothing entered" is caught here; everything else is the generated schema's call.
            setErrors({ ...(input ? {} : { variant: t('validation.required') }), ...(amount.trim() === '' ? { amount: t('validation.required') } : {}) });
            return;
        }
        const parsed = storeStockAdjustmentRequestSchema.safeParse(input);
        if (!parsed.success) {
            const next: Errors = {};
            for (const issue of parsed.error.issues) {
                const field = formField(issue.path.join('.'));
                if (field && !next[field]) next[field] = issue.message;
            }
            setErrors(next);
            return;
        }
        setErrors({});
        save.mutate(
            { input, idempotencyKey },
            {
                onSuccess: (adjustment) => {
                    notify(t(adjustment.status === 'pending' ? 'adjust.pendingSaved' : 'adjust.saved', { number: adjustment.number }));
                    onSaved?.(input.lines[0]!.variant_id);
                    onClose();
                },
                onError: (error) => {
                    if (error instanceof ApiError && error.status === 422) {
                        const next: Errors = {};
                        for (const { field, message } of error.problem.errors ?? []) {
                            const name = formField(field);
                            if (name && !next[name]) next[name] = message;
                        }
                        setErrors(next);
                        // Nothing changed on a 422, so the next attempt may use a fresh key.
                        setIdempotencyKey(crypto.randomUUID());
                    } else {
                        notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger');
                    }
                },
            },
        );
    }

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onClose={onClose}
            onCancel={onClose}
            className="m-auto w-[min(100%-2rem,35rem)] rounded-md border border-line-default bg-surface p-0 text-fg-primary shadow-e4 backdrop:bg-overlay"
        >
            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <div className="flex items-start gap-3 border-b border-line-default px-6 pt-5 pb-4">
                    <div className="flex min-w-0 flex-1 flex-col gap-1">
                        <h2 id={titleId} className="t-admin-card-title text-fg-primary">
                            {t('adjust.title')}
                        </h2>
                        <p className="t-admin-body text-fg-secondary">{t('adjust.body')}</p>
                    </div>
                    <IconButton variant="ghost" size="sm" aria-label={t('adjust.close')} onClick={onClose}>
                        <XIcon size={16} aria-hidden />
                    </IconButton>
                </div>

                <fieldset disabled={save.isPending} className="flex min-w-0 flex-col gap-5 px-6 py-5">
                    <Field label={t('adjust.variant')} error={errors.variant}>
                        {({ id, describedBy, invalid }) =>
                            picked ? (
                                <div id={id} aria-describedby={describedBy} className="flex items-center gap-3 rounded-sm-plus border border-line-default bg-subtle p-3">
                                    <div className="flex min-w-0 flex-1 flex-col gap-1">
                                        <VariantCell row={picked} />
                                        {/* The server's figures; the dialog never adds a "new on hand" (rule 1). */}
                                        <dl className="flex flex-wrap gap-x-4 gap-y-1 ps-13 tabular">
                                            {(
                                                [
                                                    ['adjust.onHand', picked.on_hand],
                                                    ['adjust.reserved', picked.reserved],
                                                    ['adjust.available', picked.available],
                                                ] as const
                                            ).map(([label, value]) => (
                                                <div key={label} className="flex items-baseline gap-1">
                                                    <dt className="t-admin-caption text-fg-secondary">{t(label)}</dt>
                                                    <dd className="t-admin-num text-fg-primary">{formatUnits(value)}</dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </div>
                                    {!row && (
                                        <Button variant="ghost" size="sm" onClick={() => setPicked(null)} aria-label={`${t('adjust.change')} — ${variantLabel(picked, locale)}`}>
                                            {t('adjust.change')}
                                        </Button>
                                    )}
                                </div>
                            ) : (
                                <div className="flex flex-col gap-1.5">
                                    <SearchField
                                        id={id}
                                        aria-describedby={describedBy}
                                        aria-invalid={invalid || undefined}
                                        label={t('adjust.variantSearch')}
                                        placeholder={t('adjust.variantSearch')}
                                        value={term}
                                        onChange={(e) => setTerm(e.target.value)}
                                    />
                                    {search.length >= 2 && (
                                        <ul aria-label={t('adjust.variantPick')} className="flex max-h-60 flex-col overflow-y-auto rounded-sm border border-line-default">
                                            {options.length === 0 && !results.isFetching ? (
                                                <li className="px-3 py-2 t-admin-caption text-fg-tertiary">{t('adjust.variantNone')}</li>
                                            ) : (
                                                options.map((option) => (
                                                    <li key={option.variant_id} className="border-t border-line-default first:border-t-0">
                                                        <button type="button" onClick={() => setPicked(option)} className="w-full px-3 py-2 text-start hover:bg-subtle">
                                                            <VariantCell row={option} />
                                                        </button>
                                                    </li>
                                                ))
                                            )}
                                        </ul>
                                    )}
                                </div>
                            )
                        }
                    </Field>

                    {locations.length > 1 && (
                        <Field label={t('adjust.location')} error={errors.location}>
                            {({ id, describedBy, invalid }) => (
                                <Select id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} value={location} onChange={(e) => setLocation(e.target.value)}>
                                    {locations.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {locale === 'bn' ? (l.name_bn ?? l.name) : l.name}
                                        </option>
                                    ))}
                                </Select>
                            )}
                        </Field>
                    )}

                    <div className="flex flex-col gap-2">
                        <p id={reasonLabelId} className="t-admin-body-strong text-fg-primary">
                            {t('adjust.reason')}
                        </p>
                        <div role="radiogroup" aria-labelledby={reasonLabelId} className="flex flex-wrap gap-2">
                            {reasonOrder.map((r) => {
                                const { icon: Icon, tint } = reasonLook(r);
                                const active = reason === r;
                                return (
                                    <button
                                        key={r}
                                        type="button"
                                        role="radio"
                                        aria-checked={active}
                                        tabIndex={active ? 0 : -1}
                                        onClick={() => pickReason(r)}
                                        onKeyDown={(event) => {
                                            const at = reasonOrder.indexOf(r);
                                            const next = event.key === 'ArrowRight' || event.key === 'ArrowDown' ? at + 1 : event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? at - 1 : null;
                                            if (next === null) return;
                                            event.preventDefault();
                                            const target = reasonOrder[(next + reasonOrder.length) % reasonOrder.length]!;
                                            pickReason(target);
                                            (event.currentTarget.parentElement?.querySelector(`[data-reason="${target}"]`) as HTMLElement | null)?.focus();
                                        }}
                                        data-reason={r}
                                        className={`inline-flex items-center gap-1.5 rounded-full py-1.5 ps-2.5 pe-3 t-admin-body-strong whitespace-nowrap transition-colors duration-150 ease-standard ${
                                            active ? 'border border-line-brand bg-brand-subtle text-fg-brand ring-1 ring-inset ring-line-brand' : 'border border-line-default bg-surface text-fg-primary hover:bg-subtle'
                                        }`}
                                    >
                                        <Icon size={16} aria-hidden className={active ? 'text-fg-brand' : tint} />
                                        {t(`adjust.reason.${r}` as MessageKey)}
                                    </button>
                                );
                            })}
                        </div>
                        {errors.reason && <FieldError text={errors.reason} />}
                    </div>

                    <div className="flex flex-col gap-2">
                        <div className="flex flex-wrap items-center gap-3">
                            <label htmlFor={amountId} className="min-w-0 flex-1 t-admin-body-strong text-fg-primary">
                                {t(amountLabel)}
                            </label>
                            <SegmentedControl<Mode>
                                label={t('adjust.mode')}
                                options={[
                                    { value: 'change', label: t('adjust.mode.change') },
                                    { value: 'counted', label: t('adjust.mode.counted') },
                                ]}
                                value={mode}
                                onChange={setMode}
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <IconButton variant="outline" aria-label={t('adjust.decrease')} onClick={() => step(-1)}>
                                <MinusIcon size={18} aria-hidden />
                            </IconButton>
                            <Input
                                id={amountId}
                                aria-describedby={amountDescribedBy}
                                aria-invalid={Boolean(errors.amount) || undefined}
                                inputMode={sign === undefined && mode === 'change' ? 'text' : 'numeric'}
                                autoComplete="off"
                                className="w-30 tabular"
                                suffix={t('adjust.units')}
                                value={amount}
                                onChange={(e) => setAmount(e.target.value)}
                            />
                            <IconButton variant="outline" aria-label={t('adjust.increase')} onClick={() => step(1)}>
                                <PlusIcon size={18} aria-hidden />
                            </IconButton>
                        </div>
                        {errors.amount ? (
                            <FieldError id={`${amountId}-error`} text={errors.amount} />
                        ) : (
                            <p id={`${amountId}-hint`} className="t-admin-caption text-fg-tertiary">
                                {t(amountHint)}
                            </p>
                        )}
                    </div>

                    <Field label={t('adjust.note')} error={errors.note} optional>
                        {({ id, describedBy, invalid }) => (
                            <textarea
                                id={id}
                                aria-describedby={describedBy}
                                aria-invalid={invalid || undefined}
                                rows={2}
                                maxLength={500}
                                placeholder={t('adjust.notePlaceholder')}
                                className={`h-19 py-2.5 ${inputClass}`}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                            />
                        )}
                    </Field>

                    <p className="flex items-start gap-2.5 rounded-sm bg-info-subtle px-3 py-2.5 t-admin-caption text-fg-secondary">
                        <InfoIcon size={18} aria-hidden className="shrink-0 text-feedback-info" />
                        {t('adjust.approvalHint')}
                    </p>
                </fieldset>

                <div className="flex justify-end gap-2 border-t border-line-default px-6 py-4">
                    <Button variant="outline" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" disabled={save.isPending}>
                        {t('adjust.submit')}
                    </Button>
                </div>
            </form>
        </dialog>
    );
}

/** AdminField's error line: a feedback-tinted icon and text/primary text, never colour alone. */
function FieldError({ id, text }: { id?: string; text: string }) {
    return (
        <p id={id} className="flex items-start gap-1 t-admin-caption text-fg-primary">
            <WarningCircleIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-danger" />
            {text}
        </p>
    );
}
