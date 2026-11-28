import { useId, useState } from 'react';
import { BooksIcon, PencilSimpleIcon, PlusIcon, TrashIcon } from '@phosphor-icons/react';
import { saveKnowledgeEntryRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Field } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { Input } from '@/components/ui/Input';
import { QueryError } from '@/components/ui/QueryError';
import { useToast } from '@/components/ui/Toast';
import { problemErrors } from '@/features/storeSettings/parts';
import { Switch } from '@/features/ai/settings/AiSettingsPage';
import { langProps } from '@/features/inbox/parts';
import { useDeleteKnowledge, useKnowledge, useSaveKnowledge, type KnowledgeEntry } from './api';

const MAX_BODY = 4000;
type Draft = { id: number | null; title: string; keywords: string; body: string; is_active: boolean };
const blank: Draft = { id: null, title: '', keywords: '', body: '', is_active: true };

/**
 * Integrations › AI › Auto-reply › Knowledge base (owner request 2026-11-28; no Figma frame yet —
 * styled like B · 45's cards). The owner's own articles — FAQs, policies, delivery and payment
 * rules — in Bangla or English. For each customer message the AI is given the best-matching active
 * articles and may quote their figures. Read with settings.view; `editable` = settings.manage_integrations.
 * Sits inside the settings form, so its inputs never submit it (Enter is swallowed, buttons are type=button).
 */
export function KnowledgeCard({ editable }: { editable: boolean }) {
    const { t } = useI18n();
    const id = useId();
    const list = useKnowledge(true);
    const [draft, setDraft] = useState<Draft | null>(null);
    const [deleting, setDeleting] = useState<KnowledgeEntry | null>(null);
    const remove = useDeleteKnowledge();
    const { notify } = useToast();
    const entries = list.data ?? [];

    return (
        <section aria-labelledby={id} className="flex min-w-0 flex-col gap-4 rounded-lg border border-line-default bg-surface p-5 shadow-e1">
            <div className="flex items-start gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <h2 id={id} className="flex items-center gap-2 t-admin-section text-fg-primary">
                        <BooksIcon size={18} aria-hidden className="text-fg-brand" />
                        {t('autoReply.kb.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('autoReply.kb.subtitle')}</p>
                </div>
                {editable && draft === null && (
                    <Button type="button" size="sm" variant="outline" onClick={() => setDraft(blank)}>
                        <PlusIcon size={16} aria-hidden />
                        {t('autoReply.kb.add')}
                    </Button>
                )}
            </div>

            {draft !== null && draft.id === null && <Editor draft={draft} onClose={() => setDraft(null)} />}

            {list.isError ? (
                <QueryError error={list.error} onRetry={() => void list.refetch()} />
            ) : list.isPending ? (
                <p aria-busy="true" className="t-admin-caption text-fg-tertiary">
                    {t('common.loading')}
                </p>
            ) : entries.length === 0 && draft === null ? (
                <p className="rounded-md border border-dashed border-line-default px-4 py-5 text-center t-admin-caption text-fg-secondary">{t('autoReply.kb.empty')}</p>
            ) : (
                <ul className="flex flex-col gap-2">
                    {entries.map((e) =>
                        draft?.id === e.id ? (
                            <li key={e.id}>
                                <Editor draft={draft} onClose={() => setDraft(null)} />
                            </li>
                        ) : (
                            <li key={e.id} className={`flex items-start gap-3 rounded-md border border-line-default px-4 py-3 ${e.is_active ? '' : 'bg-subtle'}`}>
                                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span lang={langProps(e.title).lang} className={`t-admin-body-strong ${e.is_active ? 'text-fg-primary' : 'text-fg-tertiary'} ${langProps(e.title).className}`}>
                                        {e.title}
                                        {!e.is_active && <span className="ml-2 t-admin-caption text-fg-tertiary">· {t('autoReply.kb.inactive')}</span>}
                                    </span>
                                    <span lang={langProps(e.body).lang} className={`line-clamp-2 t-admin-caption text-fg-secondary ${langProps(e.body).className}`}>
                                        {e.body}
                                    </span>
                                    {e.keywords && <span className="truncate t-admin-caption text-fg-tertiary">{t('autoReply.kb.keywordsShown', { words: e.keywords })}</span>}
                                </div>
                                {editable && (
                                    <span className="flex shrink-0 items-center gap-1">
                                        <IconButton type="button" variant="ghost" size="sm" aria-label={t('autoReply.kb.edit', { title: e.title })} onClick={() => setDraft({ id: e.id, title: e.title, keywords: e.keywords ?? '', body: e.body, is_active: e.is_active })}>
                                            <PencilSimpleIcon size={16} aria-hidden />
                                        </IconButton>
                                        <IconButton type="button" variant="ghost" size="sm" aria-label={t('autoReply.kb.delete', { title: e.title })} onClick={() => setDeleting(e)}>
                                            <TrashIcon size={16} aria-hidden />
                                        </IconButton>
                                    </span>
                                )}
                            </li>
                        ),
                    )}
                </ul>
            )}
            {entries.length > 0 && <p className="t-admin-caption text-fg-tertiary">{t('autoReply.kb.count', { n: entries.filter((e) => e.is_active).length, total: entries.length })}</p>}

            <ConfirmDialog
                open={deleting !== null}
                title={t('autoReply.kb.deleteTitle')}
                body={t('autoReply.kb.deleteBody', { title: deleting?.title ?? '' })}
                confirmLabel={t('autoReply.kb.deleteConfirm')}
                pending={remove.isPending}
                onClose={() => setDeleting(null)}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => setDeleting(null),
                        onError: () => notify(t('autoReply.kb.failed'), 'danger'),
                    })
                }
            />
        </section>
    );
}

function Editor({ draft: initial, onClose }: { draft: Draft; onClose: () => void }) {
    const { t } = useI18n();
    const [d, setD] = useState(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = useSaveKnowledge();
    const noSubmit = (e: React.KeyboardEvent) => {
        if (e.key === 'Enter' && !(e.target instanceof HTMLTextAreaElement)) e.preventDefault();
    };

    const submit = () => {
        const input = { title: d.title.trim(), keywords: d.keywords.trim() === '' ? null : d.keywords.trim(), body: d.body.trim(), is_active: d.is_active };
        const parsed = saveKnowledgeEntryRequestSchema.safeParse(input);
        if (!parsed.success) {
            const next: Record<string, string> = {};
            for (const issue of parsed.error.issues) next[issue.path.map(String).join('.')] ??= issue.message;
            setErrors(next);
            return;
        }
        setErrors({});
        save.mutate(
            { id: d.id, input },
            {
                onSuccess: onClose,
                onError: (error) => setErrors(problemErrors(error) ?? { title: t('autoReply.kb.failed') }),
            },
        );
    };

    return (
        <div role="group" aria-label={t(d.id === null ? 'autoReply.kb.add' : 'autoReply.kb.editing')} onKeyDown={noSubmit} className="flex flex-col gap-3 rounded-md border-2 border-line-brand bg-surface p-4">
            <Field label={t('autoReply.kb.fieldTitle')} hint={t('autoReply.kb.fieldTitleHint')} error={errors.title}>
                {(f) => <Input id={f.id} aria-describedby={f.describedBy} aria-invalid={f.invalid || undefined} maxLength={160} value={d.title} onChange={(e) => setD({ ...d, title: e.target.value })} className="lang-bn" />}
            </Field>
            <Field label={t('autoReply.kb.fieldKeywords')} hint={t('autoReply.kb.fieldKeywordsHint')} error={errors.keywords} optional>
                {(f) => <Input id={f.id} aria-describedby={f.describedBy} maxLength={300} value={d.keywords} onChange={(e) => setD({ ...d, keywords: e.target.value })} className="lang-bn" />}
            </Field>
            <Field label={t('autoReply.kb.fieldBody')} hint={t('autoReply.kb.fieldBodyHint')} error={errors.body}>
                {(f) => (
                    <textarea
                        id={f.id}
                        aria-describedby={f.describedBy}
                        aria-invalid={f.invalid || undefined}
                        rows={4}
                        maxLength={MAX_BODY}
                        value={d.body}
                        onChange={(e) => setD({ ...d, body: e.target.value })}
                        className="lang-bn w-full resize-y rounded-sm border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary outline-none focus:border-line-focus"
                    />
                )}
            </Field>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <span className="flex items-center gap-2 t-admin-caption text-fg-primary">
                    <Switch checked={d.is_active} label={t('autoReply.kb.active')} onChange={(is_active) => setD({ ...d, is_active })} />
                    {t('autoReply.kb.active')}
                    <span className="tabular text-fg-tertiary">· {t('autoReply.kb.bodyCount', { n: d.body.length })}</span>
                </span>
                <span className="flex items-center gap-2">
                    <Button type="button" size="sm" variant="ghost" disabled={save.isPending} onClick={onClose}>
                        {t('autoReply.kb.cancel')}
                    </Button>
                    <Button type="button" size="sm" disabled={save.isPending || !d.title.trim() || !d.body.trim()} onClick={submit}>
                        {save.isPending ? t('autoReply.saving') : t('autoReply.kb.save')}
                    </Button>
                </span>
            </div>
        </div>
    );
}
