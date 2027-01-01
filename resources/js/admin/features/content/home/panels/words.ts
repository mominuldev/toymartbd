import type { Locale } from '@/i18n/I18nProvider';
import { en, type MessageKey } from '@/i18n/messages';
import { formatDhakaDateTime } from '@/features/content/shared/dhaka';
import type { BlockType } from '../api';
import { str, type Content } from '../content';

/*
 * A change between two versions in the words of the settings forms: `content.slides.0.headline`
 * is "Slide 1 · Headline (EN)", and its values read as the form shows them.
 */

export type Translate = (key: MessageKey, vars?: Record<string, string | number>) => string;

const SETTING_LABELS: Record<string, MessageKey> = {
    label: 'homeBuilder.label',
    is_enabled: 'homeBuilder.v.enabled',
    show_en: 'homeBuilder.v.showEn',
    show_bn: 'homeBuilder.v.showBn',
    show_mobile: 'homeBuilder.v.showMobile',
    show_desktop: 'homeBuilder.v.showDesktop',
    starts_at: 'homeBuilder.v.startsAt',
    ends_at: 'homeBuilder.v.endsAt',
};

/** A row of a list, by list name; `items` differs by type. */
const ROW_LABELS: Record<string, MessageKey> = {
    slides: 'homeBuilder.f.slide',
    promos: 'homeBuilder.f.promo',
    cards: 'homeBuilder.f.card',
    stats: 'homeBuilder.f.stat',
    bubbles: 'homeBuilder.f.bubble',
    hours: 'homeBuilder.f.hoursRow',
    links: 'homeBuilder.f.linkRow',
};
const ITEM_LABELS: Partial<Record<BlockType, MessageKey>> = { promo_banners: 'homeBuilder.f.banner', video_reel: 'homeBuilder.f.reel', numbered_cards: 'homeBuilder.f.card' };

/** Fields the forms label with another key than their own name. `list.field` wins over `field`. */
const FIELD_LABELS: Record<string, string> = {
    'items.title': 'itemTitle',
    'cards.title': 'itemTitle',
    'cards.href': 'linkHref',
    'links.label': 'linkLabel',
    'links.href': 'linkHref',
    'bubbles.label': 'bubbleLabel',
    'bubbles.text': 'bubbleText',
    'bubbles.from': 'bubbleFrom',
    'hours.label': 'hoursLabel',
    'hours.value': 'hoursValue',
    'stats.label': 'statLabel',
    'stats.value': 'statValue',
    'proof.rating': 'proofRating',
    'promos.tone': 'promoTone',
    'cards.tone': 'promoTone',
    'items.tone': 'promoTone',
    'slider.loop': 'slider.loop',
    'slider.autoplay': 'slider.autoplay',
    'slider.delay': 'slider.delay',
    'slider.speed': 'slider.speed',
    rule: 'products',
    limit: 'howMany',
    min_items: 'minItems',
    hide_sold_out: 'hideSoldOut',
    show_see_all: 'showSeeAll',
    show_age_pills: 'showAgePills',
    show_search: 'showSearch',
    eyebrow_tone: 'eyebrowTone',
    category_id: 'category',
    category_ids: 'pickCategories',
    brand_id: 'brand',
    brand_ids: 'pickBrands',
    product_ids: 'pickedProducts',
    chip_category_ids: 'chips',
    image_side: 'imageSide',
    video_url: 'videoUrl',
    countdown: 'promoCountdown',
    media_id: 'image',
};
/** Names only this screen needs. */
const OWN_LABELS: Record<string, MessageKey> = { media_ids: 'builder.field.photos', product_id: 'builder.field.product', window_days: 'builder.field.windowDays', proof: 'homeBuilder.f.proof', slider: 'homeBuilder.f.slider' };
const LIST_LABELS: Record<string, MessageKey> = { stats: 'homeBuilder.f.stats', cards: 'homeBuilder.f.ageCards', promos: 'homeBuilder.f.promos' };

const exists = (key: string): key is MessageKey => Object.hasOwn(en, key);
const isIndex = (part: string | undefined): part is string => part !== undefined && /^\d+$/.test(part);

function fieldLabel(type: BlockType, list: string, field: string, t: Translate): string {
    if (type === 'promo_banners' && field.startsWith('title')) return t(field === 'title' ? 'homeBuilder.f.title' : 'homeBuilder.f.title_bn');
    if (type === 'chat_band' && field === 'show_hotline') return t('homeBuilder.f.showHotline');
    if (type === 'faq' && list === '' && field === 'icon') return t('homeBuilder.f.topicIcon');
    const own = OWN_LABELS[field];
    if (own) return t(own);
    const bangla = field.endsWith('_bn');
    const base = bangla ? field.slice(0, -3) : field;
    const name = labelName(list, base, bangla);
    // A field newer than these words still reads as words, not as a key.
    return exists(name) ? t(name) : base.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
}

const labelName = (list: string, base: string, bangla: boolean) => `homeBuilder.f.${FIELD_LABELS[`${list}.${base}`] ?? FIELD_LABELS[base] ?? base}${bangla ? '_bn' : ''}`;

/** The language tab a content path is on; null for what both tabs show (links, images, choices). */
export function languageOf(path: string): 'en' | 'bn' | null {
    const parts = path.replace(/^content\.?/, '').split('.');
    const field = parts.at(-1) ?? '';
    if (field.endsWith('_bn')) return 'bn';
    const list = isIndex(parts.at(-2)) ? (parts.at(-3) ?? '') : '';
    return exists(labelName(list, field, true)) ? 'en' : null;
}

/** The path of a change, in the words of the form that edits it. */
export function pathLabel(type: BlockType, path: string, t: Translate): string {
    const setting = SETTING_LABELS[path];
    if (setting) return t(setting);
    const parts = path.replace(/^content\.?/, '').split('.').filter(Boolean);
    if (parts.length === 0) return t('homeBuilder.tab.content');
    const out: string[] = [];
    let list = '';
    for (let i = 0; i < parts.length; i += 1) {
        const part = parts[i]!;
        const index = parts[i + 1];
        const row = part === 'items' ? (ITEM_LABELS[type] ?? 'homeBuilder.f.item') : ROW_LABELS[part];
        if (row && isIndex(index)) {
            out.push(t(row, { n: Number(index) + 1 }));
            list = part;
            i += 1;
        } else if (isIndex(part)) {
            out.push(String(Number(part) + 1));
        } else if (i < parts.length - 1 && !isIndex(index)) {
            // `proof.label`, `slider.speed`: the group, then the field.
            out.push(fieldLabel(type, list, part, t));
            list = part;
        } else {
            const whole = i === parts.length - 1 ? LIST_LABELS[part] : undefined;
            out.push(whole ? t(whole) : fieldLabel(type, list, part, t));
        }
    }
    return out.join(' · ');
}

/** Stored HTML as the text people read, one line per paragraph or list item. Nothing in it is run or loaded. */
export function plainText(html: string): string {
    const spaced = html.replace(/<(?:br\s*\/?|\/(?:p|h[1-6]|li|blockquote|div))>/gi, '$&\n');
    const text = new DOMParser().parseFromString(spaced, 'text/html').body.textContent ?? '';
    return text.replace(/[ \t\u00a0]+/g, ' ').replace(/ ?\n\s*/g, '\n').trim();
}

/** What an id points at, for values that are looked up by name. */
export type Reference = { kind: 'category' | 'brand' | 'product' | 'image'; ids: number[] };

const REFERENCES: Record<string, Reference['kind']> = { category_id: 'category', category_ids: 'category', chip_category_ids: 'category', brand_id: 'brand', brand_ids: 'brand', product_id: 'product', product_ids: 'product', media_id: 'image', media_ids: 'image' };

/** The field a path ends in, without a list position: `content.brand_ids.2` → `brand_ids`. */
const fieldOf = (path: string): string => path.split('.').filter((part) => !isIndex(part)).at(-1) ?? '';

export function referenceOf(path: string, value: unknown): Reference | null {
    const kind = REFERENCES[fieldOf(path)];
    const found = (Array.isArray(value) ? value : [value]).filter((id): id is number => typeof id === 'number');
    return kind && found.length > 0 ? { kind, ids: found } : null;
}

/** The option labels of the select fields. */
function optionLabel(type: BlockType, path: string, value: string | number, t: Translate): string | null {
    const field = fieldOf(path);
    const inner = path.split('.').length > 2;
    const keys: Record<string, string[]> = {
        tone: inner ? [`promoTone.${value}`] : type === 'chat_band' ? [`chatTone.${value}`] : [`tone.${value}`, `promoTone.${value}`],
        eyebrow_tone: [`promoTone.${value}`],
        band: [`promoTone.${value}`],
        from: [`bubbleFrom.${value}`],
        source: [`source.${value}`],
        layout: [`layout.${value}`],
        width: [`width.${value}`],
        image_side: [`imageSide.${value}`],
        speed: [`slider.speed.${value}`],
    };
    const key = (keys[field] ?? []).map((name) => `homeBuilder.f.${name}`).find(exists);
    if (key) return t(key);
    if (field === 'icon' || field === 'primary_icon' || field === 'secondary_icon') {
        const icon = [`homeBuilder.icon.${value}`, `homeBuilder.tileIcon.${value}`];
        const found = (type === 'usp_band' ? icon : icon.reverse()).find(exists);
        if (found) return t(found);
    }
    if (field === 'rule') return value === 'best_sellers' ? t('builder.field.bestSellers') : exists(`homeBuilder.f.rule.${value}`) ? t(`homeBuilder.f.rule.${value}` as MessageKey) : null;
    if (field === 'delay') return t('homeBuilder.f.slider.delayValue', { count: value });
    return null;
}

/** A value as one readable text; '' when there is nothing. */
export function valueText(type: BlockType, path: string, value: unknown, t: Translate, locale: Locale): string {
    if (value === null || value === undefined || value === '') return '';
    if (typeof value === 'boolean') return t(value ? 'builder.on' : 'builder.off');
    if (path === 'starts_at' || path === 'ends_at') return typeof value === 'string' && !Number.isNaN(Date.parse(value)) ? formatDhakaDateTime(value, locale) : String(value);
    if (typeof value === 'string' || typeof value === 'number') {
        const option = optionLabel(type, path, value, t);
        if (option !== null) return option;
        return typeof value === 'string' && /^html(_bn)?$/.test(fieldOf(path)) ? plainText(value) : String(value);
    }
    if (Array.isArray(value)) return value.map((entry, index) => valueText(type, `${path}.${index}`, entry, t, locale)).filter(Boolean).join('\n');
    // A whole row that was added or removed: its copy, one field per line. Ids and styling say nothing here.
    const row = value as Content;
    return Object.keys(row)
        .filter((key) => !REFERENCES[key] && !/(?:^|_)(?:tone|icon)$/.test(key) && typeof row[key] === 'string' && str(row[key]).trim() !== '')
        .map((key) => valueText(type, `${path}.${key}`, row[key], t, locale))
        .join('\n');
}

export type Piece = { text: string; kind: 'same' | 'out' | 'in' };

/** Above this many word pairs the two texts are shown whole. */
const MAX_PAIRS = 250_000;

/** Word-by-word difference between two texts. */
export function wordDiff(from: string, to: string): Piece[] {
    const a = from.split(/(?<=\s)/);
    const b = to.split(/(?<=\s)/);
    const pieces: Piece[] = [];
    const add = (text: string, kind: Piece['kind']) => {
        if (text === '') return;
        const last = pieces.at(-1);
        if (last?.kind === kind) last.text += text;
        else pieces.push({ text, kind });
    };
    if (a.length * b.length > MAX_PAIRS) {
        add(from, 'out');
        add(to, 'in');
        return pieces;
    }
    const same = (i: number, j: number) => a[i]!.trimEnd() === b[j]!.trimEnd();
    const common = Array.from({ length: a.length + 1 }, () => new Uint16Array(b.length + 1));
    for (let i = a.length - 1; i >= 0; i -= 1) {
        for (let j = b.length - 1; j >= 0; j -= 1) common[i]![j] = same(i, j) ? common[i + 1]![j + 1]! + 1 : Math.max(common[i + 1]![j]!, common[i]![j + 1]!);
    }
    let i = 0;
    let j = 0;
    while (i < a.length || j < b.length) {
        if (i < a.length && j < b.length && same(i, j)) {
            add(b[j]!, 'same');
            i += 1;
            j += 1;
        } else if (i < a.length && (j >= b.length || common[i + 1]![j]! >= common[i]![j + 1]!)) {
            add(a[i]!, 'out');
            i += 1;
        } else {
            add(b[j]!, 'in');
            j += 1;
        }
    }
    return pieces;
}
