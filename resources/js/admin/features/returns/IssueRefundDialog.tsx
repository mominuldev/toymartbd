import { useEffect, useId, useMemo, useRef, useState, type FormEvent } from 'react';
import { ArrowCounterClockwiseIcon, CheckIcon, InfoIcon, MinusIcon, PackageIcon, PlusIcon, XIcon } from '@phosphor-icons/react';
import { storeReturnRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { Field, inputClass } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { returnReasons, useOpenReturn, useRefundPanel, useReturnQuote, type RefundPanel, type ReturnReason } from './api';
import { Taka, reasonLabel } from './parts';
import { isZeroAmount, takaText } from '@/lib/money';

type OrderRef = { id: number; number: string; items: { id: number; image_url: string | null }[] };
type Line = RefundPanel['lines'][number];

/**
 * Figma IssueRefundDialog 829:3180 (Order detail V3, 2026-12-20) — starts a return and its
 * refund from the Payments card. 640 wide, e4: a warning-subtle tile with what was paid and
 * what can still be refunded; the lines that can come back with a quantity stepper (a line
 * with nothing left is greyed with the reason); a required reason from ReturnReason (Other
 * asks for a note); "Also refund the delivery charge" (once per order); and a breakdown the
 * server prices (POST /orders/{order}/returns/quote) — never typed, never added up here
 * (rule 1). Submitting opens the return (POST /orders/{order}/returns); approval, payout and
 * restock follow on the Returns screen.
 */
export function IssueRefundDialog({ open, order, onClose }: { open: boolean; order: OrderRef; onClose: () => void }) {
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        }
    }, [open]);

    return (
        <dialog ref={ref} aria-labelledby={titleId} onClose={onClose} onCancel={onClose} className="m-auto max-h-[calc(100dvh-2rem)] w-[min(100%-2rem,40rem)] rounded-md bg-surface-raised p-0 text-fg-primary shadow-e4 backdrop:bg-overlay">
            {/* Mounted only while open, so every opening starts from a clean form. */}
            {open && <RefundForm titleId={titleId} order={order} onClose={onClose} />}
        </dialog>
    );
}

function RefundForm({ titleId, order, onClose }: { titleId: string; order: OrderRef; onClose: () => void }) {
    const { t, locale } = useI18n();
    const toast = useToast();
    const panel = useRefundPanel(order.id);
    const open = useOpenReturn(order.id);
    const [quantities, setQuantities] = useState<Record<number, number>>({});
    const [reason, setReason] = useState<ReturnReason>('defective');
    const [note, setNote] = useState('');
    const [shipping, setShipping] = useState(false);
    const [errors, setErrors] = useState<{ items?: string; reason_note?: string; form?: string }>({});

    const items = useMemo(
        () =>
            Object.entries(quantities)
                .filter(([, q]) => q > 0)
                .map(([id, quantity]) => ({ order_item_id: Number(id), quantity }))
                .sort((a, b) => a.order_item_id - b.order_item_id),
        [quantities],
    );
    const p = panel.data;
    const seesMoney = p?.refundable !== null && p?.refundable !== undefined;
    const quote = useReturnQuote(order.id, { items, refund_shipping: shipping }, Boolean(p) && seesMoney && (items.length > 0 || shipping));
    const q = items.length > 0 || shipping ? quote.data : undefined;
    const images = new Map(order.items.map((i) => [i.id, i.image_url]));
    const name = (l: Line) => (locale === 'bn' && l.product_name_bn ? l.product_name_bn : l.product_name);

    const set = (line: Line, quantity: number) => {
        setQuantities((s) => ({ ...s, [line.order_item_id]: Math.max(0, Math.min(line.returnable, quantity)) }));
        setErrors((e) => ({ ...e, items: undefined }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        event.stopPropagation();
        const parsed = storeReturnRequestSchema.safeParse({ items, reason, reason_note: note.trim() || null, refund_shipping: shipping });
        const next: typeof errors = {};
        if (items.length === 0) next.items = t('issueRefund.pickFirst');
        if (reason === 'other' && note.trim() === '') next.reason_note = t('issueRefund.noteHint');
        if (!parsed.success || next.items || next.reason_note) {
            setErrors(next.items || next.reason_note ? next : { form: parsed.success ? undefined : parsed.error.issues[0]?.message });
            return;
        }
        setErrors({});
        open.mutate(parsed.data, {
            onSuccess: (created) => {
                toast.notify(t('issueRefund.done', { number: created.number }));
                onClose();
            },
            onError: (error) => {
                if (error instanceof ApiError && error.status === 422) {
                    setErrors({ items: error.fieldError('items') ?? error.fieldError('items.0.quantity'), reason_note: error.fieldError('reason_note'), form: error.fieldError('refund_shipping') });
                } else {
                    setErrors({ form: error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title') });
                }
            },
        });
    };

    const total = q?.total ?? null;
    const breakdownItems = q?.lines
        .map((l) => {
            const line = p?.lines.find((x) => x.order_item_id === l.order_item_id);
            return line ? `${l.quantity} × ${name(line)}` : null;
        })
        .filter(Boolean)
        .join(', ');

    return (
        <form noValidate onSubmit={submit} className="flex max-h-[calc(100dvh-2rem)] flex-col">
            <div className="flex items-center gap-4 p-6">
                <span aria-hidden className="grid size-11 shrink-0 place-items-center rounded-sm bg-warning-subtle text-feedback-warning">
                    <ArrowCounterClockwiseIcon size={22} />
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <h2 id={titleId} className="t-admin-section text-fg-primary">
                        {t('issueRefund.title')}
                    </h2>
                    <p className="t-admin-body tabular text-fg-secondary">
                        {p && seesMoney
                            ? t('issueRefund.sub', { number: order.number, paid: takaText(p.captured ?? '0'), refundable: takaText(p.refundable ?? '0') })
                            : t('issueRefund.subNoMoney', { number: order.number })}
                    </p>
                </div>
                <IconButton variant="ghost" size="sm" aria-label={t('recordPayment.close')} onClick={onClose}>
                    <XIcon size={16} />
                </IconButton>
            </div>

            <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-6 pb-6">
                {panel.isPending && <p className="t-admin-body text-fg-tertiary">{t('common.loading')}</p>}
                {p && !p.accepts_returns && <p className="rounded-sm bg-subtle px-4 py-3 t-admin-body text-fg-secondary">{t('issueRefund.notAccepting')}</p>}
                {p && p.accepts_returns && (
                    <>
                        <fieldset className="flex flex-col gap-2" aria-describedby={errors.items ? `${titleId}-items` : undefined}>
                            <legend className="mb-2 t-admin-body-strong text-fg-primary">{t('issueRefund.what')}</legend>
                            {p.lines.map((line) => {
                                const qty = quantities[line.order_item_id] ?? 0;
                                const disabled = line.returnable === 0;
                                const picked = qty > 0;
                                const amount = q?.lines.find((l) => l.order_item_id === line.order_item_id)?.amount ?? null;
                                const src = images.get(line.order_item_id) ?? null;
                                return (
                                    <div
                                        key={line.order_item_id}
                                        className={`flex flex-wrap items-center gap-3 rounded-sm border p-3 sm:flex-nowrap ${picked ? 'border-line-brand bg-brand-subtle' : 'border-line-default bg-surface'} ${disabled ? 'opacity-60' : ''}`}
                                    >
                                        <button
                                            type="button"
                                            role="checkbox"
                                            aria-checked={picked}
                                            aria-label={t('issueRefund.pick', { name: name(line) })}
                                            disabled={disabled}
                                            onClick={() => set(line, picked ? 0 : line.returnable)}
                                            className={`grid size-4.5 shrink-0 place-items-center rounded-xs ${picked ? 'bg-brand text-fg-on-brand' : 'border-(length:--tm-border-width-control) border-line-strong bg-surface'} disabled:cursor-not-allowed`}
                                        >
                                            {picked && <CheckIcon size={12} weight="bold" aria-hidden />}
                                        </button>
                                        {src ? (
                                            <img src={src} alt="" loading="lazy" className="size-10 shrink-0 rounded-xs border border-line-default bg-subtle object-cover" />
                                        ) : (
                                            <span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-xs bg-subtle text-fg-secondary">
                                                <PackageIcon size={20} />
                                            </span>
                                        )}
                                        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                            <p className="truncate t-admin-body-strong text-fg-primary">{name(line)}</p>
                                            <p className="t-admin-caption tabular text-fg-secondary">
                                                {disabled
                                                    ? t(line.quantity_returned > 0 ? 'issueRefund.cameBack' : 'issueRefund.nothingLeft')
                                                    : line.unit_price
                                                      ? t('issueRefund.bought', { quantity: line.quantity, price: takaText(line.unit_price) })
                                                      : t('issueRefund.boughtNoMoney', { quantity: line.quantity })}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-2">
                                            <IconButton variant="outline" size="sm" aria-label={t('issueRefund.less', { name: name(line) })} disabled={disabled || qty === 0} onClick={() => set(line, qty - 1)}>
                                                <MinusIcon size={16} />
                                            </IconButton>
                                            <span aria-live="polite" className="w-5 text-center t-admin-body-strong tabular text-fg-primary">
                                                {qty}
                                            </span>
                                            <IconButton variant="outline" size="sm" aria-label={t('issueRefund.more', { name: name(line) })} disabled={disabled || qty >= line.returnable} onClick={() => set(line, qty + 1)}>
                                                <PlusIcon size={16} />
                                            </IconButton>
                                            <span className="t-admin-caption tabular whitespace-nowrap text-fg-secondary">{t('issueRefund.of', { max: line.returnable })}</span>
                                        </div>
                                        {seesMoney && (
                                            <p className="w-18 shrink-0 text-end t-admin-body-strong tabular text-fg-primary">{amount && !disabled ? <Taka amount={amount} /> : '—'}</p>
                                        )}
                                    </div>
                                );
                            })}
                            {errors.items && (
                                <p id={`${titleId}-items`} role="alert" className="t-admin-caption text-fg-primary">
                                    {errors.items}
                                </p>
                            )}
                        </fieldset>

                        <div className="flex flex-col gap-2">
                            <Field label={t('issueRefund.why')} required hint={t('issueRefund.whyHint')}>
                                {({ id, describedBy }) => (
                                    <Select id={id} aria-describedby={describedBy} value={reason} onChange={(e) => setReason(e.target.value as ReturnReason)}>
                                        {returnReasons.map((r) => (
                                            <option key={r} value={r}>
                                                {t(reasonLabel(r))}
                                            </option>
                                        ))}
                                    </Select>
                                )}
                            </Field>
                            {reason === 'other' && (
                                <Field label={t('issueRefund.note')} required hint={t('issueRefund.noteHint')} error={errors.reason_note}>
                                    {({ id, describedBy, invalid }) => (
                                        <textarea id={id} rows={2} maxLength={500} aria-describedby={describedBy} aria-invalid={invalid} value={note} onChange={(e) => setNote(e.target.value)} className={`${inputClass} min-h-16 py-2`} />
                                    )}
                                </Field>
                            )}
                        </div>

                        {p.shipping_claimed ? (
                            <p className="rounded-sm border border-line-default p-3 t-admin-caption text-fg-secondary">{t('issueRefund.shippingClaimed')}</p>
                        ) : (
                            <label className="flex cursor-pointer items-center gap-3 rounded-sm border border-line-default p-3">
                                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span className="t-admin-body tabular text-fg-primary">
                                        {p.shipping_charge ? t('issueRefund.shipping', { amount: takaText(p.shipping_charge) }) : t('issueRefund.shippingNoMoney')}
                                    </span>
                                    <span className="t-admin-caption text-fg-secondary">{t('issueRefund.shippingHint')}</span>
                                </span>
                                <input type="checkbox" role="switch" checked={shipping} onChange={(e) => setShipping(e.target.checked)} className="peer sr-only" />
                                <span
                                    aria-hidden
                                    className={`relative h-5 w-9 shrink-0 rounded-full transition-colors duration-150 ease-standard peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-line-focus ${shipping ? 'bg-brand' : 'bg-line-strong'}`}
                                >
                                    <span className={`absolute top-0.5 size-4 rounded-full bg-surface shadow-e1 transition-[inset-inline-start] duration-150 ease-standard ${shipping ? 'start-4.5' : 'start-0.5'}`} />
                                </span>
                            </label>
                        )}

                        {seesMoney && (
                            <div className="flex flex-col gap-2 rounded-sm bg-subtle p-4" aria-live="polite" aria-busy={quote.isFetching}>
                                <div className="flex items-start gap-2 t-admin-body">
                                    <span className="min-w-0 flex-1 text-fg-secondary">{t('issueRefund.lineItems', { items: breakdownItems || '—' })}</span>
                                    <span className="tabular text-fg-primary">
                                        <Taka amount={q?.goods ?? '0'} />
                                    </span>
                                </div>
                                <div className="flex items-start gap-2 t-admin-body">
                                    <span className="min-w-0 flex-1 text-fg-secondary">{t('issueRefund.lineShipping')}</span>
                                    <span className="tabular text-fg-primary">
                                        <Taka amount={q?.shipping ?? '0'} />
                                    </span>
                                </div>
                                <div aria-hidden className="h-px bg-line-default" />
                                <div className="flex items-center gap-2 text-fg-primary">
                                    <span className="min-w-0 flex-1 t-admin-body-strong">{t('issueRefund.total')}</span>
                                    <span className="t-admin-num-md tabular">
                                        <Taka amount={total ?? '0'} />
                                    </span>
                                </div>
                                <p className="t-admin-caption text-fg-tertiary">
                                    {quote.isFetching ? t('issueRefund.pricing') : q?.capped && q.refundable ? t('issueRefund.capped', { refundable: takaText(q.refundable) }) : t('issueRefund.byServer')}
                                </p>
                            </div>
                        )}

                        <p className="flex items-start gap-2 rounded-sm bg-info-subtle p-3 t-admin-caption text-fg-primary">
                            <InfoIcon size={18} aria-hidden className="shrink-0 text-feedback-info" />
                            {t('issueRefund.next')}
                        </p>
                        {errors.form && (
                            <p role="alert" className="rounded-sm bg-danger-subtle px-3 py-2 t-admin-body text-fg-primary">
                                {errors.form}
                            </p>
                        )}
                    </>
                )}
            </div>

            <div className="flex justify-end gap-3 border-t border-line-default px-6 py-4">
                <Button variant="ghost" onClick={onClose}>
                    {t('common.cancel')}
                </Button>
                <Button type="submit" disabled={open.isPending || !p?.accepts_returns || !p.can.create_return}>
                    {total && !isZeroAmount(total) && seesMoney && items.length > 0 && !quote.isFetching ? t('issueRefund.submit', { amount: takaText(total) }) : t('issueRefund.submitEmpty')}
                </Button>
            </div>
        </form>
    );
}
