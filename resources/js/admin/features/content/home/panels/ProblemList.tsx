import { useEffect, useRef } from 'react';
import { CheckCircleIcon, WarningCircleIcon, WarningIcon, XIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { IconButton } from '@/components/ui/IconButton';
import type { EditorProblem, ProblemListProps } from '../editor/types';
import { countText } from './count';

/** The problems a check or a save found, errors first; each one opens its field. */
export function ProblemList({ problems, onOpen, onClose }: ProblemListProps) {
    const { t } = useI18n();
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);
    const errors = problems.filter((p) => p.severity === 'error');
    const sorted = [...errors, ...problems.filter((p) => p.severity !== 'error')];

    return (
        <section aria-labelledby="builder-problems" className="flex h-full flex-col gap-4 overflow-y-auto border-s border-line-default bg-surface p-4">
            <div className="flex items-start gap-2">
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <h2 ref={heading} id="builder-problems" tabIndex={-1} className="t-admin-section text-fg-primary outline-none">
                        {problems.length === 0 ? t('builder.problems.none') : errors.length > 0 ? countText(t, 'builder.problems.title', errors.length) : countText(t, 'builder.problems.warnings', problems.length)}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t(problems.length === 0 ? 'builder.problems.noneBody' : 'builder.problems.body')}</p>
                </div>
                <IconButton size="sm" aria-label={t('homeBuilder.close')} onClick={onClose}>
                    <XIcon size={16} aria-hidden />
                </IconButton>
            </div>
            {problems.length === 0 ? <CheckCircleIcon size={32} aria-hidden className="text-feedback-success" /> : <Problems problems={sorted} onOpen={onOpen} />}
        </section>
    );
}

/** The rows themselves, also used in the publish dialog. Without `onOpen` they are plain text. */
export function Problems({ problems, onOpen }: { problems: readonly EditorProblem[]; onOpen?: ProblemListProps['onOpen'] }) {
    const { t } = useI18n();
    return (
        <ul className="flex flex-col gap-2">
            {problems.map((problem) => {
                const body = (
                    <>
                        {problem.severity === 'error' ? (
                            <WarningCircleIcon size={18} role="img" aria-label={t('builder.problems.error')} className="mt-px shrink-0 text-feedback-danger" />
                        ) : (
                            <WarningIcon size={18} role="img" aria-label={t('builder.problems.warning')} className="mt-px shrink-0 text-feedback-warning" />
                        )}
                        <span className="min-w-0 flex-1">
                            <span className="block t-admin-body-strong text-fg-primary">{problem.label || t(problem.uuid ? 'builder.unnamedSection' : 'builder.wholePage')}</span>
                            <span className="block t-admin-body text-fg-secondary">{problem.message}</span>
                        </span>
                    </>
                );
                return (
                    <li key={`${problem.uuid}|${problem.path}|${problem.message}`}>
                        {onOpen && problem.uuid ? (
                            <button type="button" onClick={() => onOpen(problem.uuid, problem.path)} className="flex w-full items-start gap-2.5 rounded-sm border border-line-default p-3 text-start hover:border-line-strong">
                                {body}
                            </button>
                        ) : (
                            <div className="flex items-start gap-2.5 rounded-sm border border-line-default p-3">{body}</div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
