import { useEffect, useRef, useState } from 'react';
import { CheckCircleIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { ApiError } from '@/lib/api';
import { Button } from '@/components/ui/Button';
import { Field, inputClass } from '@/components/ui/Field';
import { QueryError } from '@/components/ui/QueryError';
import { formatDhakaDateTime } from '@/features/content/shared/dhaka';
import { fromCheck } from '../editor/problems';
import type { EditorProblem, Problem, PublishDialogProps } from '../editor/types';
import { useCancelSchedule, useCheck, usePublishNow, useSchedulePublish } from './api';
import { CompareView, countChanges, useSectionName } from './CompareView';
import { EditorDialog } from './EditorDialog';
import { Problems } from './ProblemList';
import { readMoment, ScheduleForm, tomorrowMorning } from './ScheduleForm';
import { countText } from './count';

/** PublishCmsLayoutRequest. */
const NOTE_MAX = 191;

/**
 * Publish: what changes for shoppers since the live version, what the checks found, a note, and
 * now or a set time. Errors stop it and are handed to the editor; warnings have to be read first.
 * The editor saves the draft before this opens, so the checks are about what is on screen.
 */
export function PublishDialog({ base, title, lockVersion, onOutdated, onClose, onPublished, onScheduled, onProblems }: PublishDialogProps) {
    const { t, locale } = useI18n();
    const nameOf = useSectionName();
    const check = useCheck(base);
    const publish = usePublishNow(base);
    const schedule = useSchedulePublish(base);
    const cancel = useCancelSchedule(base);
    const [note, setNote] = useState('');
    const [mode, setMode] = useState<'now' | 'later'>('now');
    const [moment, setMoment] = useState(tomorrowMorning);
    /** The result the warnings were read in: another check asks again. */
    const [read, setRead] = useState<object | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [dateError, setDateError] = useState<string | null>(null);

    const [notice, setNotice] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const checked = check.isFetching ? undefined : check.data;
    /** The check and the editor must be about the same draft; until then nothing can be published. */
    const result = checked?.lock_version === lockVersion ? checked : undefined;
    const latest = useRef({ onOutdated, refetch: check.refetch, t });
    latest.current = { onOutdated, refetch: check.refetch, t };
    /** Checked again once per version of the editor, never in a loop. */
    const askedFor = useRef(0);
    useEffect(() => {
        if (!checked || checked.lock_version === lockVersion) return;
        // The editor moved on since the check: check again.
        if (checked.lock_version < lockVersion) {
            if (askedFor.current !== lockVersion) void latest.current.refetch();
            askedFor.current = lockVersion;
            return;
        }
        // Somebody saved in between: show that draft first.
        setLoading(true);
        latest.current
            .onOutdated()
            .then(
                () => setNotice(latest.current.t('homeBuilder.editor.publishReloaded')),
                () => setFailure(latest.current.t('homeBuilder.editor.publishUnread')),
            )
            .finally(() => setLoading(false));
    }, [checked, lockVersion]);
    const named = (problems: readonly Problem[], severity: EditorProblem['severity']) => fromCheck(problems.map((p) => ({ ...p, label: nameOf(p) })), severity);
    const errors = result ? named(result.errors, 'error') : [];

    const report = useRef({ errors, onProblems });
    report.current = { errors, onProblems };
    useEffect(() => {
        if (result && result.errors.length > 0) report.current.onProblems(report.current.errors);
    }, [result]);

    const busy = publish.isPending || schedule.isPending || cancel.isPending;
    const again = () => {
        setFailure(null);
        setNotice(null);
        setDateError(null);
        void check.refetch();
    };
    const cancelled = (answer: { cancelled: boolean }) => {
        again();
        if (!answer.cancelled) setNotice(t('homeBuilder.editor.scheduleGone'));
    };
    const onError = (error: unknown) => {
        if (!(error instanceof ApiError)) return setFailure(t('builder.publish.failed'));
        if (error.is('draft-conflict')) return setFailure(t('builder.publish.conflict'));
        if (error.status === 409) return setFailure(t('homeBuilder.nothingToPublish'));
        const date = error.fieldError('publish_at');
        if (date) return setDateError(date);
        // The draft broke a rule after it was checked: the check names the sections.
        if (error.status === 422) return again();
        setFailure(t('builder.publish.failed'));
    };

    const send = () => {
        if (!result) return;
        setFailure(null);
        setDateError(null);
        const input = { lock_version: result.lock_version, note: note.trim() || null };
        if (mode === 'now') return publish.mutate(input, { onSuccess: onPublished, onError });
        const when = readMoment(moment);
        if ('problem' in when) return setDateError(t(when.problem));
        schedule.mutate({ ...input, publish_at: when.at }, { onSuccess: onScheduled, onError });
    };

    if (!result || errors.length > 0) {
        return (
            <EditorDialog
                title={result ? t('builder.publish.blocked', { title }) : t('builder.publish.checking')}
                subtitle={result ? t('builder.publish.blockedBody') : undefined}
                onClose={onClose}
                footer={
                    <Button variant={errors.length > 0 ? 'primary' : 'outline'} onClick={onClose}>
                        {t(errors.length > 0 ? 'builder.publish.fix' : 'homeBuilder.close')}
                    </Button>
                }
            >
                {errors.length > 0 ? (
                    <Problems problems={errors} />
                ) : check.isError && !check.isFetching ? (
                    <QueryError error={check.error} onRetry={again} />
                ) : checked && !loading ? (
                    <Failure onRetry={again}>{failure ?? t('builder.publish.conflict')}</Failure>
                ) : (
                    <p role="status" className="t-admin-body text-fg-secondary">
                        {t('common.loading')}
                    </p>
                )}
            </EditorDialog>
        );
    }

    const warnings = named(result.warnings, 'warning');
    const unread = warnings.length > 0 && read !== result;
    const live = result.next_version - 1;
    const pending = result.schedule;
    const changes = result.changes ? countChanges(result.changes) : 0;

    return (
        <EditorDialog
            size="lg"
            title={t('builder.publish.title', { title })}
            subtitle={t(result.changes === null ? 'builder.publish.firstBody' : 'builder.publish.body')}
            onClose={onClose}
            footer={
                <>
                    {unread && <p className="min-w-0 flex-1 t-admin-caption text-fg-secondary">{t('builder.publish.readFirst')}</p>}
                    <Button variant="ghost" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button disabled={unread || busy} onClick={send}>
                        {t(mode === 'now' ? 'builder.publish.now' : 'builder.publish.schedule')}
                    </Button>
                </>
            }
        >
            {notice && (
                <p role="status" className="rounded-sm bg-warning-subtle p-3 t-admin-body text-fg-primary">
                    {notice}
                </p>
            )}
            <div className="grid gap-6 md:grid-cols-2">
                <section aria-labelledby="publish-changes" className="flex min-w-0 flex-col gap-2">
                    <h3 id="publish-changes" className="t-admin-body-strong text-fg-primary">
                        {result.changes === null ? t('builder.publish.first') : changes === 0 ? t('builder.publish.noChanges', { version: live }) : countText(t, 'builder.publish.changes', changes, { version: live })}
                    </h3>
                    {result.changes === null ? (
                        <p className="t-admin-body text-fg-secondary">{t('builder.publish.allNew')}</p>
                    ) : (
                        <CompareView compact result={result.changes} from={t('builder.compare.live')} to={t('builder.compare.draft')} />
                    )}
                </section>

                <div className="flex min-w-0 flex-col gap-5">
                    <section aria-labelledby="publish-checks" className="flex flex-col gap-2">
                        <h3 id="publish-checks" className="t-admin-body-strong text-fg-primary">
                            {t('builder.publish.checks')}
                        </h3>
                        <p className="flex items-center gap-2 t-admin-body text-fg-primary">
                            <CheckCircleIcon size={18} aria-hidden className="shrink-0 text-feedback-success" />
                            {t('builder.publish.clear')}
                        </p>
                        {warnings.length > 0 && (
                            <>
                                <Problems problems={warnings} />
                                <label className="flex items-start gap-2 t-admin-body text-fg-primary">
                                    <input type="checkbox" className="mt-0.5 size-4 shrink-0 accent-brand" checked={!unread} onChange={(e) => setRead(e.target.checked ? result : null)} />
                                    {countText(t, 'builder.publish.acknowledge', warnings.length)}
                                </label>
                            </>
                        )}
                    </section>

                    <fieldset className="flex flex-col gap-2">
                        <legend className="mb-2 t-admin-body-strong text-fg-primary">{t('builder.publish.when')}</legend>
                        {(['now', 'later'] as const).map((value) => (
                            <label key={value} className={`flex items-center gap-2.5 rounded-sm border p-3 t-admin-body text-fg-primary ${mode === value ? 'border-brand bg-brand-subtle' : 'border-line-default'}`}>
                                <input type="radio" name="publish-when" className="size-4 accent-brand" checked={mode === value} onChange={() => setMode(value)} />
                                {t(value === 'now' ? 'builder.publish.choiceNow' : 'builder.publish.choiceLater')}
                            </label>
                        ))}
                    </fieldset>
                    {mode === 'later' && (
                        <ScheduleForm
                            moment={moment}
                            onChange={(next) => {
                                setMoment(next);
                                setDateError(null);
                            }}
                            error={dateError ?? undefined}
                            nextVersion={result.next_version}
                        />
                    )}

                    {pending && (
                        <div className="flex flex-col items-start gap-2 rounded-sm bg-warning-subtle p-3">
                            <p className="t-admin-body text-fg-primary">
                                {t('builder.schedule.pending', { date: formatDhakaDateTime(pending.publish_at, locale) })} {t(mode === 'now' ? 'builder.schedule.nowCancels' : 'builder.schedule.laterReplaces')}
                            </p>
                            <Button variant="outline" size="sm" disabled={busy} onClick={() => cancel.mutate(undefined, { onSuccess: cancelled, onError })}>
                                {t('builder.schedule.cancel')}
                            </Button>
                        </div>
                    )}

                    <Field label={t('builder.publish.note')} optional hint={t('builder.publish.noteHint')}>
                        {({ id, describedBy }) => <textarea id={id} aria-describedby={describedBy} rows={2} maxLength={NOTE_MAX} value={note} onChange={(e) => setNote(e.target.value)} className={`py-2 ${inputClass}`} />}
                    </Field>

                    {failure && <Failure onRetry={again}>{failure}</Failure>}
                </div>
            </div>
        </EditorDialog>
    );
}

function Failure({ onRetry, children }: { onRetry: () => void; children: string }) {
    const { t } = useI18n();
    return (
        <div role="alert" className="flex flex-col items-start gap-2 rounded-sm bg-danger-subtle p-3">
            <p className="t-admin-body text-fg-primary">{children}</p>
            <Button variant="outline" size="sm" onClick={onRetry}>
                {t('builder.publish.checkAgain')}
            </Button>
        </div>
    );
}
