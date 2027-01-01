import { useState } from 'react';
import { ArrowLeftIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Field } from '@/components/ui/Field';
import { QueryError } from '@/components/ui/QueryError';
import { Select } from '@/components/ui/Select';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { formatDhakaDateTime } from '@/features/content/shared/dhaka';
import { useLayoutVersions, useRevert, type CmsLayoutVersion, type LayoutBase } from './api';
import type { CompareSide, VersionHistoryDialogProps } from './editor/types';
import { useCompare } from './panels/api';
import { CompareView } from './panels/CompareView';
import { EditorDialog } from './panels/EditorDialog';

/**
 * Version history (checklist §2.10 "version history"; no frame of its own — the ConfirmDialog
 * surface, 60rem wide). Newest first; the live one is marked. Any two states, the draft included,
 * can be read side by side. "Revert to this" publishes the old version again as a new version
 * (confirmed); "Edit in draft" only loads it into the draft, and asks first when that holds work
 * that is not live. Undo in the editor takes back either.
 */
export function VersionHistoryDialog({ open, ...props }: VersionHistoryDialogProps) {
    return open ? <History {...props} /> : null;
}

function History({ base, onClose, canManage, failedMessage, unpublished, onReplace }: Omit<VersionHistoryDialogProps, 'open'>) {
    const { t, locale } = useI18n();
    const toast = useToast();
    const versions = useLayoutVersions(base, true);
    const revert = useRevert(base);
    const [confirm, setConfirm] = useState<{ version: CmsLayoutVersion; publish: boolean } | null>(null);
    const [pending, setPending] = useState(false);
    const [pair, setPair] = useState<{ from: CompareSide; to: CompareSide } | null>(null);
    const all = versions.data ?? [];
    const live = all.find((v) => v.is_live);

    const run = async (version: CmsLayoutVersion, publish: boolean) => {
        setPending(true);
        try {
            const outcome = await onReplace((lock_version) => revert.mutateAsync({ versionId: version.id, publish, lock_version }));
            if (outcome === 'unsaved') return toast.notify(t('homeBuilder.editor.flushFailed'), 'danger');
            if (outcome === 'outdated') return toast.notify(t('homeBuilder.versions.outdated'), 'danger');
            toast.notify(t(publish ? 'homeBuilder.versions.reverted' : 'homeBuilder.versions.restored', { version: version.version }), 'success');
            if (outcome === 'unread') toast.notify(t('homeBuilder.editor.reloadFailed'), 'danger');
            onClose();
        } catch {
            toast.notify(failedMessage, 'danger');
        } finally {
            setPending(false);
            setConfirm(null);
        }
    };
    const number = { version: confirm?.version.version ?? 0 };
    const actions = (version: CmsLayoutVersion) => (
        <>
            <Button variant="ghost" size="sm" disabled={pending} onClick={() => (unpublished ? setConfirm({ version, publish: false }) : void run(version, false))}>
                {t('homeBuilder.versions.restore')}
            </Button>
            {!version.is_live && (
                <Button variant="outline" size="sm" disabled={pending} onClick={() => setConfirm({ version, publish: true })}>
                    {t('homeBuilder.versions.revert')}
                </Button>
            )}
        </>
    );

    return (
        <EditorDialog size="lg" title={t('homeBuilder.versions.title')} subtitle={t('homeBuilder.versions.subtitle')} onClose={onClose}>
            {versions.isError && <QueryError error={versions.error} onRetry={() => void versions.refetch()} />}
            {versions.data && all.length === 0 && <p className="t-admin-body text-fg-secondary">{t('homeBuilder.versions.empty')}</p>}
            {pair ? (
                <Compare base={base} versions={all} pair={pair} onPair={setPair} onBack={() => {
                        // The button goes away with this view: the focus stays in the dialog.
                        document.activeElement?.closest('dialog')?.querySelector<HTMLElement>('h2')?.focus();
                        setPair(null);
                    }} actions={canManage ? actions : undefined} />
            ) : (
                <>
                    {live && (
                        <Button variant="outline" size="sm" onClick={() => setPair({ from: live.id, to: 'draft' })}>
                            {t('builder.compare.liveAndDraft')}
                        </Button>
                    )}
                    <ol className="flex flex-col divide-y divide-line-default">
                        {all.map((v) => (
                            <li key={v.id} className="flex flex-wrap items-center gap-3 py-3">
                                <div className="flex min-w-0 flex-1 basis-60 flex-col gap-0.5">
                                    <p className="flex items-center gap-2 t-admin-body-strong text-fg-primary">
                                        {t('homeBuilder.versions.version', { version: v.version })}
                                        {v.is_live && <StatusChip tone="success" label={t('homeBuilder.versions.live')} />}
                                    </p>
                                    <p className="t-admin-caption text-fg-tertiary">
                                        {t(v.block_count === 1 ? 'builder.versionMetaOne' : 'homeBuilder.versions.meta', {
                                            date: v.published_at ? formatDhakaDateTime(v.published_at, locale) : '',
                                            name: v.published_by?.name ?? t('homeBuilder.versions.system'),
                                            count: v.block_count,
                                        })}
                                    </p>
                                    {v.restored_from_version !== null && <p className="t-admin-caption text-fg-secondary">{t('homeBuilder.versions.restoredFrom', { version: v.restored_from_version })}</p>}
                                    {v.note && <p className="t-admin-caption text-fg-secondary">{v.note}</p>}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button variant="ghost" size="sm" onClick={() => setPair({ from: v.id, to: 'draft' })}>
                                        {t('builder.compare.open')}
                                        <span className="sr-only"> — {t('homeBuilder.versions.version', { version: v.version })}</span>
                                    </Button>
                                    {canManage && actions(v)}
                                </div>
                            </li>
                        ))}
                    </ol>
                </>
            )}
            <ConfirmDialog
                open={confirm !== null}
                title={t(confirm?.publish === false ? 'homeBuilder.versions.replaceTitle' : 'homeBuilder.versions.confirmTitle', number)}
                body={t(confirm?.publish === false ? 'homeBuilder.versions.replaceBody' : 'homeBuilder.versions.confirmBody', number)}
                confirmLabel={t(confirm?.publish === false ? 'homeBuilder.versions.restore' : 'homeBuilder.versions.revert')}
                pending={pending}
                onConfirm={() => confirm && void run(confirm.version, confirm.publish)}
                onClose={() => setConfirm(null)}
            />
        </EditorDialog>
    );
}

type Pair = { from: CompareSide; to: CompareSide };

function Compare({ base, versions, pair, onPair, onBack, actions }: { base: LayoutBase; versions: CmsLayoutVersion[]; pair: Pair; onPair: (pair: Pair) => void; onBack: () => void; actions?: (version: CmsLayoutVersion) => React.ReactNode }) {
    const { t } = useI18n();
    const result = useCompare(base, pair.from, pair.to, pair.from !== pair.to);
    const sideName = (side: CompareSide) => {
        const version = versions.find((v) => v.id === side);
        if (!version) return t('builder.compare.draft');
        return version.is_live ? t('builder.compare.liveVersion', { version: version.version }) : t('homeBuilder.versions.version', { version: version.version });
    };
    // The version to bring back is the one on the left, or the right one when the draft is left.
    const chosen = versions.find((v) => v.id === pair.from) ?? versions.find((v) => v.id === pair.to);

    return (
        <div className="flex flex-col gap-4">
            <Button variant="ghost" size="sm" autoFocus className="self-start" onClick={onBack}>
                <ArrowLeftIcon size={16} aria-hidden />
                {t('builder.compare.back')}
            </Button>
            <div className="grid gap-3 md:grid-cols-2">
                {(['from', 'to'] as const).map((side) => (
                    <Field key={side} label={t(side === 'from' ? 'builder.compare.before' : 'builder.compare.after')}>
                        {({ id }) => (
                            <Select id={id} value={String(pair[side])} onChange={(e) => onPair({ ...pair, [side]: e.target.value === 'draft' ? 'draft' : Number(e.target.value) })}>
                                <option value="draft">{t('builder.compare.draft')}</option>
                                {versions.map((v) => (
                                    <option key={v.id} value={String(v.id)}>
                                        {sideName(v.id)}
                                    </option>
                                ))}
                            </Select>
                        )}
                    </Field>
                ))}
            </div>
            {actions && chosen && (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="t-admin-body text-fg-secondary">{t('homeBuilder.versions.version', { version: chosen.version })}</span>
                    {actions(chosen)}
                </div>
            )}
            {pair.from === pair.to ? (
                <p className="t-admin-body text-fg-secondary">{t('builder.compare.pickTwo')}</p>
            ) : result.isError ? (
                <QueryError error={result.error} onRetry={() => void result.refetch()} />
            ) : result.data ? (
                <CompareView result={result.data} from={sideName(pair.from)} to={sideName(pair.to)} />
            ) : (
                <p role="status" className="t-admin-body text-fg-secondary">
                    {t('common.loading')}
                </p>
            )}
        </div>
    );
}
