import type { MessageKey } from '@/i18n/messages';
import { genders, type Product } from './api';
import type { PlacedErrors, SalesChannels } from './document';

// The product form's sections, option labels and display helpers (split out of ProductFormPage, AUDIT F-14).

/** The section navigation of Figma "B · 12 Product edit" 241:37900, in Figma order. */
export type Section = 'general' | 'media' | 'pricing' | 'variants' | 'inventory' | 'seo' | 'related';

export const sectionLabel: Record<Section, MessageKey> = {
    general: 'products.tab.general',
    media: 'products.tab.images',
    pricing: 'products.tab.pricing',
    variants: 'products.tab.variants',
    inventory: 'products.tab.inventory',
    seo: 'products.tab.seo',
    related: 'products.tab.related',
};

/** The Status & visibility switches (241:37946–37958), in Figma order. */
export const channels: { key: keyof SalesChannels; label: MessageKey }[] = [
    { key: 'online_store', label: 'products.channel.onlineStore' },
    { key: 'pos', label: 'products.channel.pos' },
    { key: 'facebook_instagram', label: 'products.channel.facebookInstagram' },
    { key: 'google_merchant', label: 'products.channel.googleMerchant' },
];

/** Fields edited outside the General card, so their dirty / error state belongs to another tab. */
export const notGeneral = new Set(['simple', 'seo', 'vat_rate', 'type', 'video_url']);

/** One form per page, so plain ids; `?tab=` addresses the same sections. */
export const anchor = (section: Section) => `product-${section}`;

export const statusOption: Record<Product['status'], MessageKey> = {
    active: 'products.status.active',
    draft: 'products.status.draft',
    archived: 'products.status.archived',
};
export const genderOption: Record<(typeof genders)[number], MessageKey> = { boys: 'products.gender.boys', girls: 'products.gender.girls', unisex: 'products.gender.unisex' };

/** The API's longest slug (Product::SLUG_MAX). */
const SLUG_MAX = 92;

/**
 * A typed slug as the API accepts it: "My New Toy " → "my-new-toy". Text in another script comes
 * back as typed, so the field reports it instead of saving a slug with the words missing.
 */
export function cleanSlug(text: string): string {
    const latin = text.trim().normalize('NFKD').replace(/[\u0300-\u036f]/g, '');
    if (/[^\x00-\x7F]/.test(latin.replace(/[^\p{L}\p{M}\p{N}]/gu, ''))) return text.trim();
    const slug = latin.toLowerCase().replace(/['’]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    if (slug.length <= SLUG_MAX) return slug;
    // Too long: keep whole words where there are any.
    const cut = slug.slice(0, SLUG_MAX + 1);
    return cut.includes('-') ? cut.slice(0, cut.lastIndexOf('-')) : cut.slice(0, SLUG_MAX);
}

/** The storefront product URL prefix (SlugField 198:1086); not translated — it is a URL. */
export const URL_PREFIX = 'smartjunior.com.bd/products/';

/** Age steps for the Age range selects, in months (the API stores months). */
export const AGE_STEPS = [0, 3, 6, 9, 12, 18, 24, 36, 48, 60, 72, 84, 96, 108, 120, 144, 168, 192, 216];

export const noErrors: PlacedErrors = { form: [], rows: {}, relations: {}, matrix: [], other: [] };

/** "06 Nov 2026, 4:30 pm" in Dhaka time, Western digits (rules 11, 36). Display only. */
export function formatDhakaDateTime(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', {
        timeZone: 'Asia/Dhaka',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        numberingSystem: 'latn',
    }).format(new Date(iso));
}

/** A `YYYY-MM-DD` calendar date as "30 Jun 2027", Western digits (rule 36). Display only. */
export function formatDhakaDate(ymd: string, locale: string): string {
    const [y, m, d] = ymd.split('-').map(Number);
    if (!y || !m || !d) return ymd;
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', { timeZone: 'UTC', day: '2-digit', month: 'short', year: 'numeric', numberingSystem: 'latn' }).format(new Date(Date.UTC(y, m - 1, d)));
}

/** The sticky topbar (h-15) plus the sticky tab strip, in px — the band the scroll-spy ignores. */
export const STICKY_OFFSET = 108;
export const SCROLL_KEYS = new Set(['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', ' ']);

export function smoothScroll(): ScrollBehavior {
    return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
}
