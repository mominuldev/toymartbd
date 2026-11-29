import { useId, useState } from 'react';
import { ArrowCounterClockwiseIcon } from '@phosphor-icons/react';
import { reverseSupplierPaymentRequestSchema } from '@toymart/api-types/zod';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { useToast } from '@/components/ui/Toast';
import { useReverseSupplierPayment, type SupplierPayment } from './api';
import { TAKA, formatDay, formatMoney, useDialog } from './parts';

/**
 * "Reverse this payment?" — undo a mistaken supplier payment with a required reason. No
 * frame is drawn for it; built from the same dialog frame as PaymentDialog and the capital
 * "Reverse entry" pattern (Figma 429:75494): what happens, the reason, a danger button. The
 * server writes the reversal and the mirror ledger entry; nothing is computed here. One
 * Idempotency-Key per opening; a 409 (already reversed) shows the server's own words.
 */
export function ReversePaymentDialog({ payment, supplier, onClose }: { payment: SupplierPayment | null; supplier: { id: number; name: string }; onClose: () => void }) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const titleId = useId();
    const reverse = useReverseSupplierPayment(supplier.id);
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [idempotencyKey, setIdempotencyKey] = useState(() => crypto.randomUUID());
    // Keep the last payment on screen while the dialog closes.
    const [shown, setShown] = useState<SupplierPayment | null>(payment);
    if (payment !== null && payment !== shown) setShown(payment);

    const ref = useDialog(payment !== null, () => {
        setReason('');
        setError(undefined);
        setIdempotencyKey(crypto.randomUUID());
        reverse.reset();
    });

    const amount = shown ? `${TAKA}${formatMoney(shown.amount)}` : '';

    function submit() {
        if (!shown) return;
        const parsed = reverseSupplierPaymentRequestSchema.safeParse({ reason: reason.trim() });
        if (!parsed.success) {
            setError(t('payment.reverse.reasonRequired'));
            return;
        }
        setError(undefined);
        reverse.mutate(
            { paymentId: shown.id, input: parsed.data, idempotencyKey },
            {
                onSuccess: () => {
                    notify(t('payment.reverse.done', { amount }));
                    onClose();
                },
                onError: (failure) => {
                    setIdempotencyKey(crypto.randomUUID());
                    if (failure instanceof ApiError && failure.status === 422) setError(failure.fieldError('reason'));
                    else notify(failure instanceof ApiError ? (failure.problem.detail ?? failure.problem.title) : t('error.title'), 'danger');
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
            className="m-auto w-[min(100%-2rem,30rem)] rounded-lg bg-surface p-0 text-fg-primary shadow-e4 backdrop:bg-overlay"
        >
            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <div className="flex flex-col items-start gap-2.5 px-6 pt-6 pb-4">
                    <span aria-hidden className="grid size-11 place-items-center rounded-sm bg-danger-subtle text-feedback-danger">
                        <ArrowCounterClockwiseIcon size={22} />
                    </span>
                    <h2 id={titleId} className="t-admin-section text-fg-primary">
                        {t('payment.reverse.title')}
                    </h2>
                    {shown && <p className="t-admin-body text-fg-secondary">{t('payment.reverse.body', { amount, date: formatDay(shown.paid_at, locale, true), supplier: supplier.name })}</p>}
                </div>

                <fieldset disabled={reverse.isPending} className="flex min-w-0 flex-col gap-3.5 px-6 pb-5">
                    <Field label={t('payment.reverse.reason')} hint={t('payment.reverse.reasonHint')} error={error} required>
                        {({ id, describedBy, invalid }) => (
                            <Input id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} maxLength={500} autoComplete="off" value={reason} onChange={(e) => setReason(e.target.value)} />
                        )}
                    </Field>
                </fieldset>

                <div className="flex justify-end gap-3 border-t border-line-default px-6 py-4">
                    <Button variant="ghost" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" variant="danger" disabled={reverse.isPending}>
                        {t('payment.reverse.submit')}
                    </Button>
                </div>
            </form>
        </dialog>
    );
}
