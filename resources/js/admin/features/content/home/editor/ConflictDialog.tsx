import { useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { formatDhakaDateTime } from '@/features/content/shared/dhaka';
import { blockTitle, typeLabel } from '../content';
import type { Conflict } from './autosave';
import { changesBetween, toEditorBlocks, type DocumentChange } from './document';
import type { EditorBlock } from './types';

const SHOWN = 6;

type Props = {
    conflict: Conflict;
    mine: EditorBlock[];
    userId: number;
    /** Continue from the saved version; this browser keeps mine aside. */
    onLoadTheirs: () => void;
    /** Save mine over the version that was saved meanwhile. */
    onKeepMine: () => void;
};

/** Two people saved the same draft. Nothing is overwritten until one of the two versions is chosen. */
export function ConflictDialog({ conflict, mine, userId, onLoadTheirs, onKeepMine }: Props) {
    const { t, locale } = useI18n();
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    const bodyId = useId();
    const [sure, setSure] = useState(false);
    const { theirs, base } = conflict;
    const own = theirs.saved_by?.id === userId;
    const name = theirs.saved_by?.name ?? t('homeBuilder.editor.someone');

    useEffect(() => {
        const dialog = ref.current;
        if (!dialog || dialog.open) return;
        // jsdom has no showModal; the attribute keeps tests meaningful.
        if (typeof dialog.showModal === 'function') dialog.showModal();
        else dialog.setAttribute('open', '');
    }, []);

    return createPortal(
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            aria-describedby={bodyId}
            // Closing would leave the work neither saved nor decided.
            onCancel={(event) => event.preventDefault()}
            className="m-auto w-[min(100%-2rem,45rem)] rounded-lg bg-surface p-0 text-fg-primary shadow-e4 backdrop:bg-overlay"
        >
            <div className="flex flex-col gap-1.5 border-b border-line-default px-6 py-4">
                <h2 id={titleId} className="t-admin-section text-fg-primary">
                    {own ? t('homeBuilder.conflict.titleOwn') : t('homeBuilder.conflict.title', { name })}
                </h2>
                <p id={bodyId} className="t-admin-body text-fg-secondary">
                    {t('homeBuilder.conflict.body')}
                </p>
            </div>
            <div className="grid gap-4 px-6 py-4 md:grid-cols-2">
                <section className="flex flex-col gap-3 rounded-sm bg-subtle p-4">
                    <div>
                        <h3 className="t-admin-body-strong text-fg-primary">{t('homeBuilder.conflict.saved')}</h3>
                        <p className="t-admin-caption text-fg-tertiary">{theirs.saved_at ? t('homeBuilder.conflict.savedMeta', { name, time: formatDhakaDateTime(theirs.saved_at, locale) }) : name}</p>
                    </div>
                    <Changes changes={changesBetween(base, toEditorBlocks(theirs.blocks))} />
                    <p className="flex-1 t-admin-caption text-fg-secondary">{t('homeBuilder.conflict.savedHint')}</p>
                    <Button onClick={onLoadTheirs}>{t('homeBuilder.conflict.load')}</Button>
                </section>
                <section className="flex flex-col gap-3 rounded-sm bg-subtle p-4">
                    <div>
                        <h3 className="t-admin-body-strong text-fg-primary">{t('homeBuilder.conflict.mine')}</h3>
                        <p className="t-admin-caption text-fg-tertiary">{t('homeBuilder.conflict.mineMeta')}</p>
                    </div>
                    <Changes changes={changesBetween(base, mine)} />
                    <p aria-live="polite" className="flex-1 t-admin-caption text-fg-secondary">
                        {sure ? t('homeBuilder.conflict.sure') : t('homeBuilder.conflict.mineHint')}
                    </p>
                    {sure ? (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="danger" className="flex-1" onClick={onKeepMine}>
                                {t('homeBuilder.conflict.overwrite')}
                            </Button>
                            <Button variant="ghost" onClick={() => setSure(false)}>
                                {t('common.cancel')}
                            </Button>
                        </div>
                    ) : (
                        <Button variant="outline" onClick={() => setSure(true)}>
                            {t('homeBuilder.conflict.keep')}
                        </Button>
                    )}
                </section>
            </div>
        </dialog>,
        document.body,
    );
}

function Changes({ changes }: { changes: DocumentChange[] }) {
    const { t } = useI18n();
    const line = (change: DocumentChange): string => {
        if (change.kind === 'order') return t('homeBuilder.conflict.change.order');
        const name = change.block.label || blockTitle(change.block) || t(typeLabel(change.block.type));
        return t(`homeBuilder.conflict.change.${change.kind}`, { name });
    };
    const more = Math.max(0, changes.length - SHOWN);
    if (changes.length === 0) return <p className="t-admin-body text-fg-secondary">{t('homeBuilder.conflict.change.none')}</p>;
    return (
        <ul className="flex flex-col gap-1 t-admin-body text-fg-primary">
            {changes.slice(0, SHOWN).map((change, index) => (
                <li key={index}>{line(change)}</li>
            ))}
            {more > 0 && <li className="text-fg-secondary">{t('homeBuilder.conflict.change.more', { count: more })}</li>}
        </ul>
    );
}
