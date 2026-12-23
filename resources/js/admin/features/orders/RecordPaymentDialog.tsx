import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { InfoIcon, MoneyIcon, XIcon } from '@phosphor-icons/react';
import { recordCodReceiptRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { Field, inputClass } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { Input } from '@/components/ui/Input';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import type { Order } from './api';
import { useRecordPayment } from './paymentsApi';
import { TAKA, Taka, dhakaDate, takaText } from './format';
import { methodLabel } from './parts';

type Errors = Partial<Record<'amount' | 'received_on' | 'reference' | 'note' | 'form', string>>;

/**
 * Figma RecordPaymentDialog 827:3133 (Order detail V3, 2026-12-20) — money that reached us
 * outside the courier settlement. 560 wide, e4: a success-subtle money tile with the order,
 * customer and method; to collect / received / still with the courier (the server's ledger figures, `cod_receivable`); amount
 * (up to what is still due), received on (Dhaka date), reference, note; an info notice that
 * it is booked as cash received, not a new sale (rule 10). The server checks the amount
 * against what is outstanding; a refusal comes back as one sentence.
 */
export function RecordPaymentDialog({ open, order, onClose }: { open: boolean; order: Order; onClose: () => void }) {
    const { t } = useI18n();
    const toast = useToast();
    const record = useRecordPayment(order.id);
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    const cod = order.cod_receivable;
    const due = cod?.outstanding ?? '0.00';
    const [amount, setAmount] = useState(due);
    const [receivedOn, setReceivedOn] = useState(() => dhakaDate(0));
    const [reference, setReference] = useState('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [idempotencyKey, setIdempotencyKey] = useState(() => crypto.randomUUID());

    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            setAmount(due);
            setReceivedOn(dhakaDate(0));
            setReference('');
            setNote('');
            setErrors({});
            setIdempotencyKey(crypto.randomUUID());
            record.reset();
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        }
        // Reopening is what resets the form; record.reset and the order's due are read at that moment.
        // eslint-disable-next-line react-hooks/exhaustive-deps -- runs on open/close only (see above)
    }, [open]);

    const cleanAmount = amount.trim().replace(/,/g, '');
    const submit = (event: FormEvent) => {
        event.preventDefault();
        event.stopPropagation();
        const parsed = recordCodReceiptRequestSchema.safeParse({ amount: cleanAmount, received_on: receivedOn, reference: reference.trim() || null, note: note.trim() || null });
        if (!parsed.success) {
            const next: Errors = {};
            for (const issue of parsed.error.issues) {
                const key = issue.path[0];
                if (typeof key === 'string' && !(key in next)) next[key as keyof Errors] = issue.message;
            }
            setErrors(next);
            return;
        }
        setErrors({});
        record.mutate(
            { input: parsed.data, idempotencyKey },
            {
                onSuccess: (receipt) => {
                    toast.notify(t('recordPayment.done', { outstanding: takaText(receipt.order_outstanding) }));
                    onClose();
                },
                onError: (error) => {
                    if (error instanceof ApiError && error.status === 422) {
                        setErrors({ amount: error.fieldError('amount'), received_on: error.fieldError('received_on'), reference: error.fieldError('reference'), note: error.fieldError('note') });
                    } else {
                        setErrors({ form: error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title') });
                    }
                },
            },
        );
    };

    const valid = /^\d{1,12}(\.\d{1,2})?$/.test(cleanAmount) && !/^0+(\.0+)?$/.test(cleanAmount);

    return (
        <dialog ref={ref} aria-labelledby={titleId} onClose={onClose} onCancel={onClose} className="m-auto w-[min(100%-2rem,35rem)] rounded-md bg-surface-raised p-0 text-fg-primary shadow-e4 backdrop:bg-overlay">
            <form noValidate onSubmit={submit}>
                <div className="flex items-center gap-4 p-6">
                    <span aria-hidden className="grid size-11 shrink-0 place-items-center rounded-sm bg-success-subtle text-feedback-success">
                        <MoneyIcon size={22} />
                    </span>
                    <div className="flex min-w-0 flex-1 flex-col gap-1">
                        <h2 id={titleId} className="t-admin-section text-fg-primary">
                            {t('recordPayment.title')}
                        </h2>
                        <p className="truncate t-admin-body text-fg-secondary">{t('recordPayment.sub', { number: order.number, customer: order.customer.name, method: t(methodLabel(order.payment_method)) })}</p>
                    </div>
                    <IconButton variant="ghost" size="sm" aria-label={t('recordPayment.close')} onClick={onClose}>
                        <XIcon size={16} />
                    </IconButton>
                </div>

                <dl className="grid grid-cols-3 gap-3 px-6">
                    {(
                        [
                            ['recordPayment.total', cod?.collectable ?? '0.00', 'text-fg-primary'],
                            ['recordPayment.paid', cod?.received ?? '0.00', 'text-fg-primary'],
                            ['recordPayment.due', due, 'text-feedback-warning'],
                        ] as const
                    ).map(([label, value, tint]) => (
                        <div key={label} className="flex min-w-0 flex-col gap-1 rounded-sm bg-subtle p-3">
                            <dt className="t-admin-caption text-fg-secondary">{t(label)}</dt>
                            <dd className={`t-admin-num-md tabular ${tint}`}>
                                <Taka amount={value} />
                            </dd>
                        </div>
                    ))}
                </dl>

                <div className="flex flex-col gap-4 p-6">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label={t('recordPayment.amount')} required hint={t('recordPayment.amountHint', { due: takaText(due) })} error={errors.amount}>
                            {({ id, describedBy, invalid }) => (
                                <Input id={id} aria-describedby={describedBy} aria-invalid={invalid} inputMode="decimal" prefix={TAKA} value={amount} onChange={(e) => setAmount(e.target.value)} />
                            )}
                        </Field>
                        <Field label={t('recordPayment.receivedOn')} required hint={t('recordPayment.receivedOnHint')} error={errors.received_on}>
                            {({ id, describedBy, invalid }) => (
                                <Input id={id} type="date" max={dhakaDate(0)} aria-describedby={describedBy} aria-invalid={invalid} value={receivedOn} onChange={(e) => setReceivedOn(e.target.value)} />
                            )}
                        </Field>
                    </div>
                    <Field label={t('recordPayment.reference')} hint={t('recordPayment.referenceHint')} error={errors.reference}>
                        {({ id, describedBy, invalid }) => (
                            <Input id={id} maxLength={120} placeholder={t('recordPayment.referencePlaceholder')} aria-describedby={describedBy} aria-invalid={invalid} value={reference} onChange={(e) => setReference(e.target.value)} />
                        )}
                    </Field>
                    <Field label={t('recordPayment.note')} error={errors.note}>
                        {({ id, describedBy, invalid }) => (
                            <textarea id={id} rows={3} maxLength={500} aria-describedby={describedBy} aria-invalid={invalid} value={note} onChange={(e) => setNote(e.target.value)} className={`${inputClass} min-h-22 rounded-md py-2.5`} />
                        )}
                    </Field>
                    <p className="flex items-start gap-2 rounded-sm bg-info-subtle p-3 t-admin-caption text-fg-primary">
                        <InfoIcon size={18} aria-hidden className="shrink-0 text-feedback-info" />
                        {t('recordPayment.booked')}
                    </p>
                    {errors.form && (
                        <p role="alert" className="rounded-sm bg-danger-subtle px-3 py-2 t-admin-body text-fg-primary">
                            {errors.form}
                        </p>
                    )}
                </div>

                <div className="flex justify-end gap-3 border-t border-line-default px-6 py-4">
                    <Button variant="ghost" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" disabled={record.isPending}>
                        {valid ? t('recordPayment.submit', { amount: takaText(cleanAmount) }) : t('recordPayment.submitEmpty')}
                    </Button>
                </div>
            </form>
        </dialog>
    );
}
