import type { BlockType } from '../api';
import type { PanelTab } from '../SettingsPanel';
import { relativePath } from '../editor/problems';

/*
 * From a content path to its field in the settings panel. The path comes from a problem
 * (`slides.0.headline_bn`, `starts_at`) or from the canvas, which names fields as the storefront's
 * payload does (`slides.0.image`, always without `_bn`).
 */

const SETTINGS: ReadonlySet<string> = new Set(['label', 'is_enabled', 'show_en', 'show_bn', 'show_mobile', 'show_desktop', 'starts_at', 'ends_at']);

/** What the storefront payload calls a field the draft stores as an id. */
const STORED_AS: Readonly<Record<string, string>> = {
    image: 'media_id',
    poster: 'media_id',
    images: 'media_ids',
    avatars: 'media_ids',
    product: 'product_id',
    products: 'product_ids',
    categories: 'category_ids',
    brands: 'brand_ids',
    chips: 'chip_category_ids',
};

/** First path segments each type edits on its Style tab (BlockForm's StyleForm). */
const STYLE: Partial<Record<BlockType, readonly string[]>> = {
    hero: ['show_age_pills', 'slider'],
    category_tiles: ['limit', 'show_see_all'],
    age_tiles: ['show_see_all'],
    product_rail: ['layout', 'band', 'min_items', 'show_see_all', 'slider'],
    brand_strip: ['limit'],
    testimonials: ['limit'],
    flash_sale: ['limit', 'slider'],
    blog_teaser: ['limit', 'show_see_all'],
    video_reel: ['band', 'slider'],
    chat_band: ['tone'],
    promo_split: ['image_side'],
    image: ['width'],
    contact_info: ['show_hotline', 'show_whatsapp', 'show_messenger', 'show_email', 'show_address'],
    story_hero: ['tone'],
    cta_band: ['tone'],
};

export const hasStyle = (type: BlockType): boolean => STYLE[type] !== undefined;

export function tabOf(type: BlockType, path: string): PanelTab {
    const first = relativePath(path).split('.')[0] ?? '';
    // The rail shows its mobile switch on the Content tab, but Visibility has it for every type.
    if (SETTINGS.has(first)) return 'visibility';
    return STYLE[type]?.includes(first) ? 'style' : 'content';
}

/** The names a path may have in the form, best first: itself, its language twin, its stored id, then its parents. */
export function pathCandidates(path: string): string[] {
    const out: string[] = [];
    const parts = relativePath(path).split('.');
    for (let length = parts.length; length > 0; length -= 1) {
        const at = parts.slice(0, length);
        const last = at[length - 1]!;
        const sibling = (name: string) => [...at.slice(0, -1), name].join('.');
        out.push(at.join('.'));
        if (!/^\d+$/.test(last)) out.push(sibling(last.endsWith('_bn') ? last.slice(0, -3) : `${last}_bn`));
        const stored = STORED_AS[last];
        if (stored) {
            // `images.1` is stored as `media_ids.1`: keep what follows.
            out.push([...at.slice(0, -1), stored, ...parts.slice(length)].join('.'), sibling(stored));
        }
    }
    return out;
}

/** The element marked `data-field` for a path, or the closest one around or inside it. */
export function findField(root: ParentNode, path: string): HTMLElement | null {
    const fields = [...root.querySelectorAll<HTMLElement>('[data-field]')];
    for (const name of pathCandidates(path)) {
        const field = fields.find((f) => f.dataset.field === name) ?? fields.find((f) => f.dataset.field?.startsWith(`${name}.`));
        if (field) return field;
    }
    return null;
}

const CONTROLS = ['input:not(:disabled), textarea:not(:disabled), select:not(:disabled), [contenteditable="true"], [role="switch"]:not(:disabled)', 'button:not(:disabled)'];

export function controlIn(field: HTMLElement): HTMLElement | null {
    for (const selector of CONTROLS) {
        const control = field.querySelector<HTMLElement>(selector);
        if (control) return control;
    }
    return null;
}

const FLASH_MS = 1400;

/**
 * Scrolls to a field, marks it for a moment and focuses its control. While the focus is inside the
 * canvas (an iframe) it stays there: the click that selected the field may have begun an edit on
 * the page itself, and taking the focus would end it.
 */
export function revealField(field: HTMLElement): void {
    field.scrollIntoView?.({ block: 'center' });
    field.setAttribute('data-flash', '');
    window.setTimeout(() => field.removeAttribute('data-flash'), FLASH_MS);
    if (!(document.activeElement instanceof HTMLIFrameElement)) controlIn(field)?.focus({ preventScroll: true });
}
