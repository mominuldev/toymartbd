import { useState } from 'react';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { controlHeight, Field, inputClass } from '@/components/ui/Field';
import { endsBeforeStart, fromDhakaInput, toDhakaInput } from '@/features/content/shared/dhaka';
import { dateState, readDate } from './dateInput';
import { datesShown, type DateInput, type TypedDates } from './pendingDates';

/**
 * When a section shows, in Dhaka time. The pair reaches the document only when both dates are
 * whole and in order; until then the typed text is held in `typed` (pendingDates.ts), where a
 * button gives the saved dates back.
 */
export function WindowFields({
    startsAt,
    endsAt,
    typed,
    onTyped,
    errors,
    disabled,
    onChange,
}: {
    startsAt: string | null;
    endsAt: string | null;
    typed: TypedDates | undefined;
    onTyped: (typed: TypedDates | null) => void;
    errors: Record<string, string>;
    disabled: boolean;
    onChange: (patch: { starts_at: string | null; ends_at: string | null }) => void;
}) {
    const { t } = useI18n();
    // A half-filled date input has the value '', so only a new element empties it.
    const [resets, setResets] = useState(0);
    const shown = datesShown({ starts_at: startsAt, ends_at: endsAt }, typed);
    const waiting = shown === typed;

    const edit = (side: 'starts' | 'ends', element: HTMLInputElement) => {
        const next: TypedDates = { ...shown, [side]: readDate(element) };
        const partial = dateState(next.starts) === 'partial' || dateState(next.ends) === 'partial';
        if (partial || endsBeforeStart(next.starts.value, next.ends.value)) return onTyped(next);
        onTyped(null);
        // An untouched side is sent back as it was stored, not rewritten in another notation.
        const keep = (value: string, before: string | null) => (value === toDhakaInput(before) ? before : fromDhakaInput(value));
        onChange({ starts_at: keep(next.starts.value, startsAt), ends_at: keep(next.ends.value, endsAt) });
    };

    /** The browser reports no input while an empty field is being filled in, only that what is there is not a date. */
    const look = (side: 'starts' | 'ends', element: HTMLInputElement) => {
        if (readDate(element).badInput !== shown[side].badInput) edit(side, element);
    };

    const partial = (side: DateInput) => (dateState(side) === 'partial' ? t('builder.datePartial') : undefined);
    const reversed = endsBeforeStart(shown.starts.value, shown.ends.value) ? t('homeBuilder.v.endBeforeStart') : undefined;
    const fields = [
        { side: 'starts', path: 'starts_at', label: t('homeBuilder.v.startsAt'), hint: t('homeBuilder.v.scheduleHint'), error: partial(shown.starts) ?? errors.starts_at },
        { side: 'ends', path: 'ends_at', label: t('homeBuilder.v.endsAt'), hint: undefined, error: partial(shown.ends) ?? (partial(shown.starts) ? undefined : reversed) ?? errors.ends_at },
    ] as const;

    return (
        <>
            {fields.map(({ side, path, label, hint, error }) => (
                <div key={`${side}${resets}`} data-field={path} className="rounded-xs data-flash:shadow-focus">
                    <Field label={label} hint={hint} error={error}>
                        {({ id, describedBy, invalid }) => (
                            <input
                                id={id}
                                type="datetime-local"
                                aria-describedby={describedBy}
                                aria-invalid={invalid || undefined}
                                disabled={disabled}
                                className={`${controlHeight.md} ${inputClass}`}
                                value={shown[side].value}
                                onChange={(e) => edit(side, e.target)}
                                onKeyUp={(e) => look(side, e.currentTarget)}
                                onBlur={(e) => look(side, e.currentTarget)}
                            />
                        )}
                    </Field>
                </div>
            ))}
            {waiting && (
                <div className="flex flex-col items-start gap-2 rounded-sm bg-warning-subtle p-3">
                    <p className="t-admin-caption text-fg-primary">{t('builder.datesWaiting')}</p>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={disabled}
                        onClick={() => {
                            onTyped(null);
                            setResets((n) => n + 1);
                        }}
                    >
                        {t('builder.datesReset')}
                    </Button>
                </div>
            )}
        </>
    );
}
