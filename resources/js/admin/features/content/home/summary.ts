import { formatDhakaDayMonth } from '@/features/content/shared/dhaka';
import type { MessageKey } from '@/i18n/messages';
import type { EditorBlock } from './editor/types';
import { bool, CONTACT_CHANNELS, ids, num, rows, str, type BlockCopy, type Content } from './content';
import { countText } from './panels/count';

/** The settings that decide whether a section shows right now. */
type Window = Pick<EditorBlock, 'is_enabled' | 'starts_at' | 'ends_at'>;

type T = (key: MessageKey, vars?: Record<string, string | number>) => string;

/** The PageBuilderSection second line: "Best sellers · 8 products · auto", "scheduled 15 Jun" … */
export function blockSummary(block: BlockCopy & Window, t: T, locale: string, now: number = Date.now()): string {
    const c = block.content as Content;
    const parts: string[] = [];

    switch (block.type) {
        case 'hero':
            parts.push(countText(t, 'homeBuilder.summary.slides', rows(c.slides).length));
            break;
        case 'category_tiles':
            parts.push(str(c.source) === 'manual' ? countText(t, 'homeBuilder.summary.categoriesManual', ids(c.category_ids).length) : t('homeBuilder.summary.categoriesAuto', { count: num(c.limit, 8) }));
            break;
        case 'age_tiles':
            parts.push(rows(c.cards).length ? countText(t, 'homeBuilder.summary.cards', rows(c.cards).length) : t('homeBuilder.summary.ageBands'));
            break;
        case 'promo_banners':
            parts.push(countText(t, 'homeBuilder.summary.banners', rows(c.items).length));
            break;
        case 'why_band':
            parts.push(countText(t, 'homeBuilder.summary.stats', rows(c.stats).length));
            break;
        case 'video_reel':
            parts.push(countText(t, 'homeBuilder.summary.reels', rows(c.items).length));
            break;
        case 'product_rail':
            parts.push(countText(t, 'homeBuilder.summary.products', num(c.limit, 8), { rule: t(`homeBuilder.f.rule.${str(c.rule) || 'best_sellers'}` as MessageKey, { days: num(c.window_days, 30) }) }));
            break;
        case 'brand_strip':
            parts.push(ids(c.brand_ids).length ? countText(t, 'homeBuilder.summary.brands', ids(c.brand_ids).length) : t('homeBuilder.summary.allBrands'));
            break;
        case 'usp_band':
        case 'faq':
        case 'feature_tiles':
        case 'numbered_cards':
            parts.push(countText(t, 'homeBuilder.summary.items', rows(c.items).length));
            break;
        case 'image':
            parts.push(typeof c.media_id === 'number' ? t(`homeBuilder.summary.image.${str(c.width) === 'wide' ? 'wide' : 'content'}`) : t('homeBuilder.summary.noImage'));
            break;
        case 'contact_hero':
            parts.push(countText(t, 'homeBuilder.summary.bubbles', rows(c.bubbles).length));
            break;
        case 'contact_form':
            parts.push(t('homeBuilder.summary.contactForm'));
            break;
        case 'help_hero':
            parts.push(t(bool(c.show_search, true) ? 'homeBuilder.summary.withSearch' : 'homeBuilder.summary.text'));
            break;
        case 'chat_band':
            parts.push(t('homeBuilder.summary.whatsapp'));
            break;
        case 'story_hero':
            parts.push(ids(c.media_ids).length ? countText(t, 'homeBuilder.summary.photos', ids(c.media_ids).length) : t('homeBuilder.summary.noImage'));
            break;
        case 'contact_info':
            parts.push(countText(t, 'homeBuilder.summary.channels', CONTACT_CHANNELS.filter((ch) => bool(c[`show_${ch}`], true)).length));
            break;
        case 'flash_sale':
            parts.push(countText(t, 'homeBuilder.summary.flashSale', num(c.limit, 8)));
            break;
        case 'testimonials':
        case 'blog_teaser':
            parts.push(t('homeBuilder.summary.latest', { count: num(c.limit, block.type === 'blog_teaser' ? 3 : 6) }));
            break;
        default:
            parts.push(t('homeBuilder.summary.text'));
    }

    if (!bool(block.is_enabled, true)) {
        parts.push(t('homeBuilder.summary.off'));
    } else if (block.ends_at && Date.parse(block.ends_at) <= now) {
        parts.push(t('homeBuilder.summary.ended', { date: formatDhakaDayMonth(block.ends_at, locale) }));
    } else if (block.starts_at && Date.parse(block.starts_at) > now) {
        parts.push(t('homeBuilder.summary.scheduled', { date: formatDhakaDayMonth(block.starts_at, locale) }));
    } else if (block.ends_at) {
        parts.push(t('homeBuilder.summary.until', { date: formatDhakaDayMonth(block.ends_at, locale) }));
    }

    return parts.join(' · ');
}

/** Hidden on the live page right now: switched off, or outside its schedule window. */
export function isDormant(block: Window, now: number = Date.now()): boolean {
    return !block.is_enabled || (block.ends_at !== null && Date.parse(block.ends_at) <= now) || (block.starts_at !== null && Date.parse(block.starts_at) > now);
}
