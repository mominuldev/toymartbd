import { useId, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { ArrowRightIcon, CheckIcon, ClockCounterClockwiseIcon, XIcon } from '@phosphor-icons/react';
import { adjustLoyaltyPointsRequestSchema } from '@toymart/api-types/zod';
import { Button } from '@/components/ui/Button';
import { Field, inputClass } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { Input } from '@/components/ui/Input';
import { segmentGroupClass } from '@/components/ui/SegmentedControl';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { can, useMe } from '@/features/auth/api';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ApiError } from '@/lib/api';
import { formatCount } from '@/lib/money';
import { adjustReasons, useAdjustPoints, type AdjustReason, type CustomerLoyalty } from './api';
import { CardHeader } from './parts';

type Option<T extends string> = { value: T; label: string; disabled?: boolean; hint?: string };

/** Figma SegmentedControl at full width, with a disabled item (Store credit: not built). */
function Segments<T extends string>({ label, value, options, onChange }: { label: string; value: T; options: Option<T>[]; onChange: (value: T) => void }) {
    return (
        <div role="group" aria-label={label} className={`${segmentGroupClass} h-8 w-full`}>
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    aria-pressed={value === option.value}
                    disabled={option.disabled}
                    title={option.hint}
                    onClick={() => onChange(option.value)}
                    className="h-7 min-w-0 flex-1 rounded-xs px-3 t-admin-button-sm whitespace-nowrap text-fg-secondary hover:text-fg-primary disabled:cursor-not-allowed disabled:text-fg-disabled aria-pressed:bg-surface aria-pressed:text-fg-primary aria-pressed:shadow-e1"
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}

/**
 * Adjust balance (Figma B · 51 698:59611): Points (Store credit is not built), Add or Deduct, the
 * amount, a reason from the fixed list, a staff-only note. The balance after is a preview —
 * the server confirms it, refuses an amount above the limit for anyone but the owner, and
 * never lets a deduction go below zero. Needs loyalty.adjust; audited.
 */
export function AdjustBalancePanel({ customerId, customerName, loyalty, onClose }: { customerId: number; customerName: string; loyalty: CustomerLoyalty; onClose: () => void }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const { data: me } = useMe();
    const adjust = useAdjustPoints(customerId);
    const noteId = useId();
    const [direction, setDirection] = useState<'add' | 'deduct'>('add');
    const [points, setPoints] = useState('');
    const [reason, setReason] = useState<AdjustReason | ''>('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<{ points?: string; reason?: string; note?: string; form?: string }>({});

    const amount = /^\d+$/.test(points.trim()) ? Number(points.trim()) : 0;
    const after = loyalty.points_balance + (direction === 'add' ? amount : -amount);
    const roleKey = me?.roles[0] ? (`role.${me.roles[0]}` as MessageKey) : null;

    const reset = () => {
        setPoints('');
        setReason('');
        setNote('');
        setErrors({});
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const parsed = adjustLoyaltyPointsRequestSchema.safeParse({ direction, points: amount, reason, note: note.trim() === '' ? null : note.trim() });
        if (!parsed.success || amount < 1) {
            setErrors({ points: amount < 1 ? t('loyalty.adjust.pointsInvalid') : undefined, reason: reason === '' ? t('loyalty.adjust.reasonRequired') : undefined });
            return;
        }
        setErrors({});
        adjust.mutate(parsed.data, {
            onSuccess: () => {
                notify(t(direction === 'add' ? 'loyalty.adjust.added' : 'loyalty.adjust.deducted', { n: formatCount(amount) }), 'success');
                reset();
            },
            onError: (error) => {
                if (error instanceof ApiError && error.status === 422) {
                    setErrors({
                        points: error.fieldError('points'),
                        reason: error.fieldError('reason'),
                        note: error.fieldError('note'),
                        form: error.problem.detail ?? error.problem.title,
                    });
                } else notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger');
            },
        });
    };

    const limitHint = loyalty.can_exceed_limit ? t('loyalty.adjust.ownerHint') : t('loyalty.adjust.limitHint', { n: formatCount(loyalty.adjust_limit_points) });

    return (
        <form
            onSubmit={submit}
            aria-label={t('loyalty.adjust.title')}
            className="flex flex-col gap-4 rounded-md border border-line-brand bg-surface ring-1 ring-inset ring-line-brand px-6 pt-5 pb-6 shadow-e1 max-sm:px-4"
        >
            <CardHeader title={t('loyalty.adjust.title')} caption={t('loyalty.adjust.caption', { name: customerName, n: formatCount(loyalty.points_balance) })}>
                <IconButton aria-label={t('loyalty.adjust.close')} size="sm" onClick={onClose}>
                    <XIcon size={16} />
                </IconButton>
            </CardHeader>
            <Segments
                label={t('loyalty.adjust.kind')}
                value="points"
                onChange={() => undefined}
                options={[
                    { value: 'points', label: t('loyalty.adjust.points') },
                    { value: 'credit', label: t('loyalty.adjust.storeCredit'), disabled: true, hint: t('loyalty.credit.notBuilt') },
                ]}
            />
            <Segments
                label={t('loyalty.adjust.direction')}
                value={direction}
                onChange={setDirection}
                options={[
                    { value: 'add', label: t('loyalty.adjust.add') },
                    { value: 'deduct', label: t('loyalty.adjust.deduct') },
                ]}
            />
            <Field label={t('loyalty.adjust.points')} hint={limitHint} error={errors.points}>
                {({ id, describedBy, invalid }) => (
                    <Input
                        id={id}
                        inputMode="numeric"
                        aria-describedby={describedBy}
                        aria-invalid={invalid || undefined}
                        value={points}
                        onChange={(event) => setPoints(event.target.value)}
                        suffix={t('loyalty.adjust.pointsUnit')}
                    />
                )}
            </Field>
            <Field label={t('loyalty.adjust.reason')} hint={t('loyalty.adjust.reasonHint')} error={errors.reason}>
                {({ id, describedBy, invalid }) => (
                    <Select id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} value={reason} onChange={(event) => setReason(event.target.value as AdjustReason)}>
                        <option value="" disabled>
                            {t('loyalty.adjust.reasonPick')}
                        </option>
                        {adjustReasons.map((code) => (
                            <option key={code} value={code}>
                                {t(`loyalty.reason.${code}` as MessageKey)}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
            <div className="flex flex-col gap-1.5">
                <label htmlFor={noteId} className="t-admin-body-strong text-fg-primary">
                    {t('loyalty.adjust.note')}
                </label>
                <textarea
                    id={noteId}
                    value={note}
                    maxLength={500}
                    aria-describedby={`${noteId}-hint`}
                    onChange={(event) => setNote(event.target.value)}
                    className={`${inputClass} min-h-22 rounded-md py-2.5`}
                />
                <p id={`${noteId}-hint`} className="t-admin-caption text-fg-secondary">
                    {errors.note ?? t('loyalty.adjust.noteHint')}
                </p>
            </div>
            <div className="flex flex-col gap-1 rounded-sm bg-subtle px-3.5 py-3">
                <div className="flex items-center gap-2">
                    <span className="t-admin-body text-fg-secondary">{t('loyalty.adjust.after')}</span>
                    <span className="flex-1" />
                    <span className="t-admin-num text-fg-tertiary">{formatCount(loyalty.points_balance)}</span>
                    <ArrowRightIcon size={14} aria-hidden className="text-fg-tertiary" />
                    <span className="t-admin-num text-fg-primary">{t('loyalty.adjust.afterPoints', { n: after < 0 ? `−${formatCount(-after)}` : formatCount(after) })}</span>
                </div>
                <p className="t-admin-caption text-fg-tertiary">{t('loyalty.adjust.confirmed')}</p>
            </div>
            {errors.form && (
                <p role="alert" className="t-admin-caption text-fg-primary">
                    {errors.form}
                </p>
            )}
            <div className="flex gap-3">
                <Button
                    variant="outline"
                    className="flex-1"
                    onClick={() => {
                        reset();
                        onClose();
                    }}
                >
                    {t('loyalty.adjust.cancel')}
                </Button>
                <Button type="submit" className="flex-1" disabled={adjust.isPending}>
                    <CheckIcon size={16} aria-hidden />
                    {amount > 0 ? t(direction === 'add' ? 'loyalty.adjust.submitAdd' : 'loyalty.adjust.submitDeduct', { n: formatCount(amount) }) : t('loyalty.adjust.submit')}
                </Button>
            </div>
            <p className="flex items-start gap-2 border-t border-line-default pt-3 t-admin-caption text-fg-secondary">
                <ClockCounterClockwiseIcon size={16} aria-hidden className="mt-px shrink-0" />
                <span>
                    {t('loyalty.adjust.audit', { name: me?.name ?? '', role: roleKey ? t(roleKey) : '' })}{' '}
                    {can(me, 'audit.view') && (
                        <Link to="/staff/activity" className="text-fg-link hover:underline">
                            {t('loyalty.adjust.activityLog')}
                        </Link>
                    )}
                </span>
            </p>
        </form>
    );
}
