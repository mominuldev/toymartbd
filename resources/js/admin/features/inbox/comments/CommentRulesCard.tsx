import { useId, useState, type ReactNode } from 'react';
import { updateCommentRulesRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { QueryError } from '@/components/ui/QueryError';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { Switch } from '@/components/ui/Switch';
import { useCommentRules, useSaveCommentRules, type CommentRules, type CommentRulesInput } from './api';

/**
 * Inbox › Comments › Comment rules (F6): free, no AI. The server applies them to every new comment; this
 * card only edits them. Read-only without inbox.manage_saved_replies.
 */
/** `bare`: inside the rules drawer (Figma F6-b 748:69197) — no card border or shadow. */
export function CommentRulesCard({ bare = false }: { bare?: boolean }) {
    const rules = useCommentRules();
    if (rules.isError) return <QueryError error={rules.error} onRetry={() => void rules.refetch()} />;
    if (rules.isPending) return <div className="h-80 animate-pulse rounded-lg bg-subtle" aria-busy="true" />;
    return <RulesForm key={JSON.stringify(rules.data)} rules={rules.data} bare={bare} />;
}

function RulesForm({ rules, bare }: { rules: CommentRules; bare: boolean }) {
    const { t } = useI18n();
    const id = useId();
    const { notify } = useToast();
    const save = useSaveCommentRules();
    const readOnly = !rules.can_update;
    const [draft, setDraft] = useState<Omit<CommentRulesInput, 'blocked_words'> & { words: string }>(() => ({
        thank_praise: rules.thank_praise,
        hide_phone: rules.hide_phone,
        words: rules.blocked_words.join('\n'),
        blocked_action: rules.blocked_action,
        complaints: rules.complaints,
        like_comments: rules.like_comments,
    }));
    const [error, setError] = useState<string | undefined>();
    const set = (next: Partial<typeof draft>) => setDraft((d) => ({ ...d, ...next }));

    const submit = () => {
        const { words, ...rest } = draft;
        const parsed = updateCommentRulesRequestSchema.safeParse({
            ...rest,
            blocked_words: words
                .split('\n')
                .map((w) => w.trim())
                .filter(Boolean),
        });
        if (!parsed.success) {
            setError(parsed.error.issues[0]?.message);
            return;
        }
        setError(undefined);
        save.mutate(parsed.data, {
            onSuccess: () => notify(t('inboxComments.rules.saved')),
            onError: (e) => {
                if (e instanceof ApiError && e.problem.errors) setError(e.problem.errors[0]?.message);
                else notify(t('inboxComments.rules.failed'), 'danger');
            },
        });
    };

    return (
        <section aria-labelledby={`${id}-title`} className={`flex flex-col gap-4 ${bare ? '' : 'rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1'}`}>
            <div className="flex flex-col gap-0.5">
                <h2 id={`${id}-title`} className="t-admin-body-strong text-fg-primary">
                    {t('inboxComments.rules.title')}
                </h2>
                <p className="t-admin-caption text-fg-secondary">{t('inboxComments.rules.body')}</p>
            </div>

            <Rule text={t('inboxComments.rules.praise')}>
                <Switch checked={draft.thank_praise} label={t('inboxComments.rules.praiseSwitch')} disabled={readOnly} onChange={(thank_praise) => set({ thank_praise })} />
            </Rule>
            <Rule text={t('inboxComments.rules.phone')}>
                <Switch checked={draft.hide_phone} label={t('inboxComments.rules.phoneSwitch')} disabled={readOnly} onChange={(hide_phone) => set({ hide_phone })} />
            </Rule>

            <div className="flex flex-col gap-1.5 border-t border-line-default pt-4">
                <label htmlFor={`${id}-words`} className="t-admin-body-strong text-fg-primary">
                    {t('inboxComments.rules.blocked')}
                </label>
                <textarea
                    id={`${id}-words`}
                    rows={4}
                    value={draft.words}
                    disabled={readOnly}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={`${id}-words-hint`}
                    onChange={(e) => set({ words: e.target.value })}
                    className="w-full resize-y rounded-sm border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary outline-none focus:border-line-focus focus:shadow-none not-focus:aria-invalid:border-line-danger"
                />
                {error && <p className="t-admin-caption text-feedback-danger">{error}</p>}
                <p id={`${id}-words-hint`} className="t-admin-caption text-fg-tertiary">
                    {t('inboxComments.rules.blockedHint')}
                </p>
                <Choice
                    legend={t('inboxComments.rules.blockedAction')}
                    name={`${id}-blocked`}
                    value={draft.blocked_action}
                    disabled={readOnly}
                    options={[
                        ['hide', t('inboxComments.rules.blockedHide')],
                        ['delete', t('inboxComments.rules.blockedDelete')],
                    ]}
                    onChange={(blocked_action) => set({ blocked_action: blocked_action === 'delete' ? 'delete' : 'hide' })}
                />
            </div>

            <div className="flex flex-col gap-1.5 border-t border-line-default pt-4">
                <p className="t-admin-caption text-fg-secondary">{t('inboxComments.rules.complaints')}</p>
                <Choice
                    legend={t('inboxComments.rules.complaintsChoice')}
                    name={`${id}-complaints`}
                    value={draft.complaints}
                    disabled={readOnly}
                    options={[
                        ['hide', t('inboxComments.rules.complaintsHide')],
                        ['flag', t('inboxComments.rules.complaintsFlag')],
                    ]}
                    onChange={(complaints) => set({ complaints: complaints === 'flag' ? 'flag' : 'hide' })}
                />
            </div>

            <div className="flex items-center justify-between gap-4 border-t border-line-default pt-4">
                <span className="t-admin-body text-fg-primary">{t('inboxComments.rules.like')}</span>
                <Switch checked={draft.like_comments} label={t('inboxComments.rules.like')} disabled={readOnly} onChange={(like_comments) => set({ like_comments })} />
            </div>

            {!readOnly && (
                <div className="flex justify-end">
                    <Button onClick={submit} disabled={save.isPending}>
                        {t('inboxComments.rules.save')}
                    </Button>
                </div>
            )}
        </section>
    );
}

function Rule({ text, children }: { text: string; children: ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-4 border-t border-line-default pt-4">
            <p className="min-w-0 t-admin-caption text-fg-secondary">{text}</p>
            {children}
        </div>
    );
}

function Choice({
    legend,
    name,
    value,
    options,
    disabled,
    onChange,
}: {
    legend: string;
    name: string;
    value: string;
    options: [string, string][];
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <fieldset className="flex flex-col gap-1.5">
            <legend className="mb-1 t-admin-caption-strong text-fg-primary">{legend}</legend>
            {options.map(([key, label]) => (
                <label key={key} className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                    <input type="radio" name={name} className="accent-brand" checked={value === key} disabled={disabled} onChange={() => onChange(key)} />
                    {label}
                </label>
            ))}
        </fieldset>
    );
}
