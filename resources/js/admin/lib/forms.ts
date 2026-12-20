import { ApiError } from './api';

/** Field → message, as forms show them: the first message per field. */
export type FieldErrors = Record<string, string>;

type Issue = { path: readonly PropertyKey[]; message: string };

/**
 * One server-error mapper for admin forms (AUDIT F-11): a 422 problem's `errors[]` as a field
 * map, first message per field; null for any other failure (the caller shows it as a banner).
 */
export function problemFieldErrors(error: unknown): FieldErrors | null {
    if (!(error instanceof ApiError) || error.status !== 422) return null;
    const out: FieldErrors = {};
    for (const { field, message } of error.problem.errors ?? []) out[field] ??= message;
    return out;
}

/**
 * A failed generated-schema parse (rule 27) as a field map, first message per field, keyed by the
 * full dotted path (`faq_items.0.answer`) — or, with `topLevel`, by the first path segment only,
 * for flat forms that show one error per top-level field.
 */
export function issueFieldErrors(issues: readonly Issue[], { topLevel = false }: { topLevel?: boolean } = {}): FieldErrors {
    const out: FieldErrors = {};
    for (const issue of issues) {
        const field = topLevel ? String(issue.path[0]) : issue.path.map(String).join('.');
        out[field] ??= issue.message;
    }
    return out;
}
