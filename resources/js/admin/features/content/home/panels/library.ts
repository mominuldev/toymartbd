import { translate } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import type { BlockType } from '../api';
import { typeLabel } from '../content';

/** The section library, grouped by what a section is for. Every block type is in exactly one group. */
export const LIBRARY_GROUPS = [
    { key: 'heroes', types: ['hero', 'story_hero', 'contact_hero', 'help_hero'] },
    { key: 'products', types: ['product_rail', 'flash_sale', 'category_tiles', 'age_tiles', 'brand_strip'] },
    { key: 'promotion', types: ['promo_banners', 'promo_split', 'cta_band', 'chat_band'] },
    { key: 'text', types: ['rich_text', 'image', 'faq', 'feature_tiles', 'numbered_cards'] },
    { key: 'trust', types: ['why_band', 'usp_band', 'testimonials', 'video_reel', 'blog_teaser'] },
    { key: 'contact', types: ['contact_info', 'contact_form'] },
] as const satisfies ReadonlyArray<{ key: string; types: readonly BlockType[] }>;


export const typeAbout = (type: BlockType): MessageKey => `builder.about.${type}` as MessageKey;

/** Every word of the search must appear in the name or the description, in English or in the admin's language. */
export function matchesSearch(type: BlockType, search: string, locale: 'en' | 'bn'): boolean {
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);
    if (words.length === 0) return true;
    const text = (['en', locale] as const).flatMap((l) => [translate(l, typeLabel(type)), translate(l, typeAbout(type))]).join(' ').toLowerCase();
    return words.every((word) => text.includes(word));
}
