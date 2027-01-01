import { useI18n } from '@/i18n/I18nProvider';
import { controlHeight, Field, inputClass } from '@/components/ui/Field';
import { fromDhakaInput, toDhakaInput } from '@/features/content/shared/dhaka';
import { dateState, readDate } from './dateInput';

/** What the date field holds, half-typed dates included. */
export type Moment = { value: string; badInput: boolean };

const DAY_MS = 24 * 60 * 60 * 1000;

/** Tomorrow at 09:00 in Dhaka. */
export const tomorrowMorning = (now: number = Date.now()): Moment => ({ value: `${toDhakaInput(new Date(now + DAY_MS).toISOString()).slice(0, 10)}T09:00`, badInput: false });

/** The moment as the API takes it, or why it cannot be used. */
export function readMoment(moment: Moment, now: number = Date.now()): { at: string } | { problem: 'builder.datePartial' | 'builder.schedule.past' } {
    const at = dateState(moment) === 'ready' ? fromDhakaInput(moment.value) : null;
    if (at === null) return { problem: 'builder.datePartial' };
    return Date.parse(at) > now ? { at } : { problem: 'builder.schedule.past' };
}

/** When the draft goes live, in Dhaka time, and what scheduling means for later edits. */
export function ScheduleForm({ moment, onChange, error, nextVersion }: { moment: Moment; onChange: (next: Moment) => void; error?: string; nextVersion: number }) {
    const { t } = useI18n();
    return (
        <div className="flex flex-col gap-3">
            <Field label={t('builder.schedule.when')} hint={t('builder.schedule.zone')} error={error}>
                {({ id, describedBy, invalid }) => (
                    <input
                        id={id}
                        type="datetime-local"
                        aria-describedby={describedBy}
                        aria-invalid={invalid || undefined}
                        min={toDhakaInput(new Date().toISOString())}
                        value={moment.value}
                        onChange={(e) => onChange(readDate(e.target))}
                        className={`${controlHeight.md} ${inputClass}`}
                    />
                )}
            </Field>
            <p className="rounded-sm bg-info-subtle p-3 t-admin-body text-fg-primary">{t('builder.schedule.frozen', { version: nextVersion })}</p>
        </div>
    );
}
