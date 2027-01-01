import { generateHTML, generateJSON } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { isAllowedLink, isOwnMediaUrl } from '@/features/catalog/products/DescriptionEditor';

/*
 * Page text as the API stores it (App\Domain\Catalog\Services\ProductDescription): p, h2, h3,
 * strong, em, ul, ol, li, blockquote, br, a[href] and our own images. The editor knows all of
 * these, but not every way of nesting them, so a text is opened in it only when `survives` says
 * that nothing would be lost.
 */

/** Links to type: http, https, mailto, a site path (`/about`) or an anchor (`#returns`). */
export function isPageTextLink(url: string): boolean {
    const value = url.trim();
    return isAllowedLink(value) || /^\/(?!\/)[^\s\\]*$/.test(value) || /^#[^\s]+$/.test(value);
}

/** Links the API keeps (ProductDescription::isAllowedHref): wider than what we let people type. */
const isStoredLink = (url: string): boolean => !/[\s\\]/.test(url) && /^(?:#|\/(?!\/)|https?:|mailto:)/i.test(url);

const parse = (html: string): HTMLElement => new DOMParser().parseFromString(html, 'text/html').body;

/** Image addresses in a stored text. The API has accepted them, also those on the media CDN. */
export const imagesIn = (html: string): string[] => [...parse(html).querySelectorAll('img')].map((img) => img.getAttribute('src') ?? '').filter(Boolean);

/** Only what the API keeps, so the editor never shows something a save would drop. `stored`: see `imagesIn`. */
export const pageTextExtensions = (stored: ReadonlySet<string>) => [
    StarterKit.configure({
        heading: { levels: [2, 3] },
        code: false,
        codeBlock: false,
        horizontalRule: false,
        strike: false,
        underline: false,
        trailingNode: false,
        link: { openOnClick: false, autolink: true, linkOnPaste: true, protocols: ['mailto'], HTMLAttributes: { rel: null, target: null }, isAllowedUri: isStoredLink },
    }),
    // Inline: an image may stand in a sentence, a list item or a link.
    Image.extend({
        parseHTML() {
            return [
                {
                    tag: 'img[src]',
                    getAttrs: (node) => {
                        const src = node instanceof HTMLElement ? (node.getAttribute('src') ?? '') : '';
                        return stored.has(src) || isOwnMediaUrl(src) ? null : false;
                    },
                },
            ];
        },
    }).configure({ inline: true, allowBase64: false }),
];

/** The editor wraps everything in paragraphs; the stored form has none around a plain list item or a lone image. */
export function tidy(html: string): string {
    const body = parse(html);
    const unwrap = (p: Element) => p.replaceWith(...p.childNodes);
    for (const item of body.querySelectorAll('li')) {
        const [first, ...rest] = item.children;
        if (first?.tagName === 'P' && rest.every((el) => el.tagName === 'UL' || el.tagName === 'OL')) unwrap(first);
    }
    for (const p of [...body.children]) {
        if (p.tagName === 'P' && p.childNodes.length === 1 && p.firstElementChild?.tagName === 'IMG') unwrap(p);
    }
    return body.innerHTML;
}

const MARKS: Readonly<Record<string, string>> = { STRONG: 'strong', B: 'strong', EM: 'em', I: 'em' };
const TEXT_BLOCKS: ReadonlySet<string> = new Set(['P', 'H2', 'H3']);

/**
 * What a text says and how, without the differences a browser does not show: spaces between
 * blocks, the order of nested marks, a paragraph around loose text, `rel`. Any other element or
 * attribute is part of it, so losing one makes a difference.
 */
export function fingerprint(html: string): string {
    const out: string[] = [];
    let line: { marks: string; text: string }[] | null = null;
    let implicit = false;

    const close = () => {
        if (!line) return;
        const last = line.at(-1);
        if (last) last.text = last.text.replace(/ $/, '');
        out.push(...line.filter((run) => run.text !== '').map((run) => `${run.marks}|${run.text}`), '/');
        line = null;
        implicit = false;
    };
    const inLine = (): { marks: string; text: string }[] => {
        if (!line) {
            line = [];
            implicit = true;
            out.push('P');
        }
        return line;
    };
    const extra = (el: Element, known: readonly string[]) =>
        [...el.attributes]
            .filter((a) => !known.includes(a.name))
            .map((a) => ` ${a.name}=${a.value}`)
            .join('');

    const walk = (node: Node, marks: readonly string[]) => {
        if (node.nodeType === Node.TEXT_NODE) {
            let text = (node.textContent ?? '').replace(/[ \t\r\n\f]+/g, ' ');
            if (text === ' ' && !line) return;
            const runs = inLine();
            const last = runs.at(-1);
            if (!last || last.text.endsWith(' ') || last.text.endsWith('\n')) text = text.replace(/^ /, '');
            if (text === '') return;
            const key = [...new Set(marks)].sort().join(',');
            if (last?.marks === key) last.text += text;
            else runs.push({ marks: key, text });
            return;
        }
        if (!(node instanceof Element)) return;
        const tag = node.tagName;
        const inner = (with_: readonly string[]) => node.childNodes.forEach((child) => walk(child, with_));
        if (tag === 'BR' || tag === 'IMG') {
            const runs = inLine();
            const link = marks.filter((mark) => mark.startsWith('a '));
            if (tag === 'IMG') runs.push({ marks: link.join(','), text: `<img ${['src', 'alt', 'width', 'height'].map((name) => node.getAttribute(name) ?? '').join('|')}${extra(node, ['src', 'alt', 'width', 'height'])}>` });
            else {
                const last = runs.at(-1);
                if (last) last.text = last.text.replace(/ $/, '');
                runs.push({ marks: 'br', text: `${extra(node, [])}\n` });
            }
            return;
        }
        if (tag === 'A') {
            const href = node.getAttribute('href');
            // An <a> without an address is only its text.
            return inner(href === null ? marks : [...marks, `a ${href}${extra(node, ['href', 'rel', 'target'])}`]);
        }
        const mark = MARKS[tag];
        if (mark) return inner([...marks, mark + extra(node, [])]);
        close();
        out.push(tag + extra(node, []));
        if (TEXT_BLOCKS.has(tag)) {
            line = [];
            inner(marks);
            // A block inside (not valid HTML) has closed this line already.
            if (line && !implicit) return close();
        } else inner(marks);
        close();
        out.push(`/${tag}`);
    };
    parse(html).childNodes.forEach((child) => walk(child, []));
    close();
    return out.join('\u0001');
}

/** Whether the visual editor gives this text back whole. */
export function survives(html: string): boolean {
    if (html.trim() === '') return true;
    try {
        const extensions = pageTextExtensions(new Set(imagesIn(html)));
        return fingerprint(tidy(generateHTML(generateJSON(html, extensions), extensions))) === fingerprint(html);
    } catch {
        return false;
    }
}
