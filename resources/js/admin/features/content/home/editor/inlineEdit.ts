import { getAt, setAt } from './document';

/*
 * From a text on the canvas to the field that holds it.
 *
 * The storefront shows content the API has resolved: `x_bn` is folded into `x` (the English text
 * when there is no Bangla) and rows that would show nothing may be left out, so a path of the
 * canvas is not always a path of the draft. The stored text must therefore match what the person
 * started from; otherwise nothing is written.
 */

type Content = Record<string, unknown>;
type Locale = 'en' | 'bn';

const isBag = (value: unknown): value is Content => typeof value === 'object' && value !== null && !Array.isArray(value);
/** Strings that are not plain copy: links, rich text and fixed choices. */
const NOT_COPY = /^(?:html|href|url|icon|tone|band|rule|source|layout|width|from|duration)$|_(?:href|url|icon|tone|side)$|_bn$/;

const split = (path: string): { parent: string; key: string } => {
    const at = path.lastIndexOf('.');
    return at < 0 ? { parent: '', key: path } : { parent: path.slice(0, at), key: path.slice(at + 1) };
};
const join = (parent: string, key: string) => (parent === '' ? key : `${parent}.${key}`);
/** As the browser shows it: line ends and runs of spaces do not count. */
const shownAs = (text: string) => text.replace(/\s+/g, ' ').trim();
/** The same copy, give or take spaces. A line break counts: some fields show it. */
const sameCopy = (a: string, b: string) => {
    const tidy = (text: string) => text.replace(/\r\n?/g, '\n').replace(/[^\S\n]+/g, ' ').replace(/ ?\n ?/g, '\n').trim();
    return tidy(a) === tidy(b);
};

type Field = { /** The stored key for this language. */ path: string; /** What it holds now; undefined when the key is not there yet. */ stored: string | null | undefined; /** The text the storefront shows. */ shown: string };

/** The copy field at a resolved path, or null when there is none. */
function fieldAt(content: Content, path: string, locale: Locale): Field | null {
    const { parent, key } = split(path);
    const row = getAt(content, parent);
    if (!isBag(row) || !Object.hasOwn(row, key) || NOT_COPY.test(key)) return null;
    const english = row[key];
    if (english !== null && typeof english !== 'string') return null;
    if (locale === 'en') return { path, stored: english, shown: english ?? '' };
    const bangla = row[`${key}_bn`];
    if (bangla !== undefined && bangla !== null && typeof bangla !== 'string') return null;
    return { path: join(parent, `${key}_bn`), stored: bangla, shown: bangla || (english ?? '') };
}

/** Every path with the same keys, whatever the row numbers: `slides.1.headline` for `slides.0.headline`. */
function siblings(content: Content, path: string): string[] {
    let found = [''];
    for (const part of path.split('.')) {
        found = found.flatMap((at) => {
            const value = getAt(content, at);
            if (/^\d+$/.test(part)) return Array.isArray(value) ? value.map((_, index) => join(at, String(index))) : [];
            return isBag(value) && Object.hasOwn(value, part) ? [join(at, part)] : [];
        });
    }
    return found;
}

/** One text being typed on the canvas: its messages all carry the `before` of its start. */
export interface InlineSession {
    id: string;
    path: string;
    before: string;
    locale: Locale;
    /** Where it is written. */
    target: string;
    /** What the field held at the start, put back when the text returns to `before`. */
    original: string | null | undefined;
    last: string | null | undefined;
}

export type InlineChange = { id: string; path: string; before: string; value: string };
export type InlineResult = { content: Content; session: InlineSession };

/** The content with the typed text in place, or null when its field cannot be told for sure. */
export function applyInlineEdit(content: Content, change: InlineChange, locale: Locale, previous: InlineSession | null): InlineResult | null {
    const { id, path, before, value } = change;
    let session = previous;
    const continues =
        session !== null && session.id === id && session.path === path && session.before === before && session.locale === locale && getAt(content, session.target) === session.last;
    if (!continues) {
        const same = (candidate: string) => {
            const field = fieldAt(content, candidate, locale);
            return field && shownAs(field.shown) === shownAs(before) ? field : null;
        };
        const matches = siblings(content, path).map(same).filter((field): field is Field => field !== null);
        const field = same(path) ?? (matches.length === 1 ? matches[0]! : null);
        if (!field) return null;
        session = { id, path, before, locale, target: field.path, original: field.stored, last: field.stored };
    }
    // As it was at the start, give or take spaces: a click in and out writes nothing, and an
    // English fallback is not saved as the Bangla text.
    const next = (sameCopy(value, before) ? session!.original : value) ?? null;
    if (next === (session!.last ?? null)) return { content, session: session! };
    return { content: setAt(content, session!.target, next), session: { ...session!, last: next } };
}

/** The draft's name for a field clicked on the canvas: the Bangla copy when the Bangla page is shown. */
export function focusPath(content: Content, path: string, locale: Locale): string {
    const { parent, key } = split(path);
    const row = getAt(content, parent);
    const bilingual = isBag(row) && Object.hasOwn(row, `${key}_bn`);
    return locale === 'bn' && bilingual ? join(parent, `${key}_bn`) : path;
}
