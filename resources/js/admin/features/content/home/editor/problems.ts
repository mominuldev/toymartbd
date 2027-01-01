import type { ProblemDetails } from '@/lib/api';
import type { EditorBlock, EditorProblem, Problem } from './types';

/** `blocks.2.content.slides.0.headline` → the section and the path inside it. */
const FIELD = /^blocks\.(\d+)(?:\.(.+))?$/;

/** A path as problems name it: relative to `content`, or the name of a section setting. */
export const relativePath = (path: string): string => (path.startsWith('content.') ? path.slice('content.'.length) : path);

/** The checks of `GET {base}/check` as the editor shows them. */
export function fromCheck(problems: readonly Problem[], severity: EditorProblem['severity']): EditorProblem[] {
    return problems.map(({ uuid, path, message, label }) => ({ uuid, path, message, label, severity }));
}

/**
 * The `errors[]` of a 422 on `PUT {base}/draft` or `POST {base}/publish`. The field names a
 * section by position, so `blocks` must be the list that was sent, not what is on screen now.
 */
export function fromApiErrors(errors: NonNullable<ProblemDetails['errors']>, blocks: readonly EditorBlock[]): EditorProblem[] {
    return errors.map(({ field, message }) => {
        const match = FIELD.exec(field);
        const block = match ? blocks[Number(match[1])] : undefined;
        if (!block) return { uuid: null, path: null, message, severity: 'error' };
        const path = match?.[2];
        return { uuid: block.uuid, path: path && path !== 'content' ? relativePath(path) : null, message, label: block.label, severity: 'error' };
    });
}

export const problemsOf = (problems: readonly EditorProblem[], uuid: string): EditorProblem[] => problems.filter((p) => p.uuid === uuid);

/** True when one path is the other, or lies inside it. */
export function pathsTouch(a: string, b: string): boolean {
    return a === b || a.startsWith(`${b}.`) || b.startsWith(`${a}.`);
}

/** Section settings a problem may name instead of a content field; the panel has them on its Visibility tab. */
const SETTINGS: ReadonlySet<string> = new Set(['label', 'is_enabled', 'show_en', 'show_bn', 'show_mobile', 'show_desktop', 'starts_at', 'ends_at']);

export const isSetting = (path: string): boolean => SETTINGS.has(path);

/** A content path as the storefront page names it: without the language. Undefined for a setting, which the page does not show. */
export function canvasPath(path: string | null | undefined): string | undefined {
    return path && !isSetting(path) ? relativePath(path).replace(/_bn$/, '') : undefined;
}

/** The first message per field, keyed as the forms look them up: `content.slides.0.headline`, `starts_at`. */
export function errorMap(problems: readonly EditorProblem[], uuid: string): Record<string, string> {
    const map: Record<string, string> = {};
    for (const problem of problems) {
        if (problem.uuid !== uuid || problem.path === null) continue;
        const key = isSetting(problem.path) ? problem.path : `content.${problem.path}`;
        map[key] ??= problem.message;
    }
    return map;
}
