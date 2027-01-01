import { useMemo, useState } from 'react';
import { useI18n } from '@/i18n/I18nProvider';
import { endsBeforeStart, toDhakaInput } from '@/features/content/shared/dhaka';
import { blockTitle, typeLabel } from '../content';
import type { EditorBlock, EditorProblem } from '../editor/types';
import { dateState } from './dateInput';

/*
 * Dates that were typed but cannot be saved: half filled in, or an end before the start. They stay
 * out of the document (an autosave would fail or hide the section by accident), but not out of
 * sight: they are kept per section, and each is a problem that stops a publish.
 */

export type DateInput = { value: string; badInput: boolean };
/** `over`: the saved pair it was typed over. When that changes (undo, a reload) the typed text is void. */
export type TypedDates = { starts: DateInput; ends: DateInput; over: string };

type Window = Pick<EditorBlock, 'starts_at' | 'ends_at'>;

const savedPair = (block: Window): string => `${block.starts_at}|${block.ends_at}`;

/** What the two fields show: the typed text while it stands, else the saved dates. */
export function datesShown(block: Window, typed: TypedDates | undefined): TypedDates {
    const over = savedPair(block);
    return typed?.over === over ? typed : { starts: { value: toDhakaInput(block.starts_at), badInput: false }, ends: { value: toDhakaInput(block.ends_at), badInput: false }, over };
}

export type PendingDates = {
    typed: Readonly<Record<string, TypedDates>>;
    setTyped: (uuid: string, typed: TypedDates | null) => void;
};

/**
 * Held by the editor, above the settings panel, which shows one section and one tab at a time.
 * `problems` goes with the editor's other problems; while it is not empty nothing is published.
 */
export function usePendingDates(blocks: readonly EditorBlock[]): PendingDates & { problems: EditorProblem[] } {
    const { t } = useI18n();
    const [typed, setAll] = useState<Readonly<Record<string, TypedDates>>>({});
    const [setTyped] = useState(() => (uuid: string, next: TypedDates | null) => setAll(({ [uuid]: _, ...rest }) => (next ? { ...rest, [uuid]: next } : rest)));

    const problems = useMemo(
        () =>
            blocks.flatMap((block): EditorProblem[] => {
                const mine = typed[block.uuid];
                if (!mine || mine.over !== savedPair(block)) return [];
                const problem = (path: string, message: string): EditorProblem => ({ uuid: block.uuid, path, message, severity: 'error', label: block.label || blockTitle(block) || t(typeLabel(block.type)) });
                const found = [
                    ...(dateState(mine.starts) === 'partial' ? [problem('starts_at', t('builder.startUnsaved'))] : []),
                    ...(dateState(mine.ends) === 'partial' ? [problem('ends_at', t('builder.endUnsaved'))] : []),
                ];
                if (found.length === 0 && endsBeforeStart(mine.starts.value, mine.ends.value)) found.push(problem('ends_at', t('builder.datesReversed')));
                return found;
            }),
        [blocks, typed, t],
    );
    return { typed, setTyped, problems };
}
