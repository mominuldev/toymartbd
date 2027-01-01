import { useI18n } from '@/i18n/I18nProvider';
import type { BlockType } from '../api';
import { relativePath } from '../editor/problems';
import { countText } from './count';

/*
 * The longest text the API takes per field, as app/Domain/Content/Blocks/Schemas has it
 * (limits.test.tsx compares the two). A Bangla field has the limit of its English twin. A draft save
 * refuses a longer text too, and with it every other change on the page.
 */
const LIMITS: Record<BlockType, Readonly<Record<string, number>>> = {
    hero: { 'slides.*.overline': 60, 'slides.*.headline': 120, 'slides.*.accent': 60, 'slides.*.sub': 240, 'slides.*.cta_label': 40, 'slides.*.cta2_label': 40, 'slides.*.alt': 200, 'promos.*.overline': 40, 'promos.*.title': 80, 'promos.*.cta_label': 40, 'promos.*.alt': 200, 'proof.label': 80 },
    category_tiles: { title: 120, eyebrow: 40, sub: 160 },
    age_tiles: { eyebrow: 60, title: 120, sub: 240, 'cards.*.title': 60, 'cards.*.line': 120, 'cards.*.alt': 200 },
    product_rail: { eyebrow: 60, title: 120, sub: 240, see_all_label: 60, all_label: 30 },
    flash_sale: { title: 120, sub: 160 },
    brand_strip: { title: 120 },
    usp_band: { eyebrow: 60, title: 120, 'items.*.title': 60, 'items.*.detail': 160 },
    promo_split: { overline: 60, headline: 120, body: 400, cta_label: 40, alt: 200 },
    testimonials: { title: 120 },
    blog_teaser: { eyebrow: 60, title: 120, sub: 240 },
    rich_text: { html: 50000 },
    faq: { title: 120, 'items.*.question': 200, 'items.*.answer': 2000 },
    contact_info: { title: 120, sub: 300, hours: 120, whatsapp_note: 120, email_note: 120, address_label: 120, address_note: 120 },
    image: { alt: 200, caption: 300 },
    story_hero: { overline: 40, title: 120, lead: 600, body: 600, badge: 20, badge_sub: 20 },
    feature_tiles: { title: 120, 'items.*.title': 60, 'items.*.body': 200 },
    numbered_cards: { title: 120, 'items.*.title': 80, 'items.*.body': 300 },
    cta_band: { title: 120, body: 300, primary_label: 40, secondary_label: 40 },
    contact_hero: { overline: 40, title: 120, lead: 600, status: 120, 'bubbles.*.label': 24, 'bubbles.*.text': 160 },
    contact_form: { title: 120, intro: 400, privacy: 200, visit_title: 80, visit_body: 400, 'hours.*.label': 60, 'hours.*.value': 40, links_title: 80, 'links.*.label': 60 },
    help_hero: { overline: 40, title: 120, lead: 300, search_placeholder: 80 },
    chat_band: { title: 120, body: 300, button_label: 40 },
    promo_banners: { 'items.*.overline': 60, 'items.*.title': 120, 'items.*.body': 240, 'items.*.cta_label': 40, 'items.*.sticker': 24, 'items.*.alt': 200 },
    why_band: { eyebrow: 60, title: 160, body: 600, 'stats.*.value': 16, 'stats.*.label': 40, alt: 200 },
    video_reel: { eyebrow: 60, title: 120, sub: 240, see_all_label: 60, 'items.*.title': 120, 'items.*.views': 40, 'items.*.alt': 200, 'items.*.duration': 8 },
};
/** Every link field (BlockSchema::href, the reels' video link). */
const LINK_MAX = 2048;
/** The section's own name (CmsBlockInput). */
const NAME_MAX = 120;

export const textLimits = (type: BlockType): Readonly<Record<string, number>> => LIMITS[type];

/** The limit of the field at a content path (`slides.0.headline_bn`) or of the setting `label`. */
export function limitOf(type: BlockType, path: string): number | undefined {
    if (path === 'label') return NAME_MAX;
    const key = relativePath(path).replace(/\.\d+(?=\.|$)/g, '.*').replace(/_bn$/, '');
    return LIMITS[type][key] ?? (/(?:^|[._])(?:href|url)$/.test(key) ? LINK_MAX : undefined);
}

/** Says that a text is at its limit, or by how much it is over (older text, an edit on the canvas). */
export function useLimitNote(value: string, max: number | undefined): string | null {
    const { t } = useI18n();
    if (max === undefined || value.length < max) return null;
    // The API counts characters, `length` and the browser's maxLength count an emoji as two.
    const over = [...value].length - max;
    return over > 0 ? countText(t, 'builder.limitOver', over, { max }) : t('builder.limitReached', { max });
}
