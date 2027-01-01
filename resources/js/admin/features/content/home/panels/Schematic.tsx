import type { BlockType } from '../api';

/* What a section roughly looks like, drawn with token colours on an 80 × 44 grid. Decoration only. */

type Ink = 'box' | 'text' | 'brand' | 'tint' | 'image';
type Shape = readonly [ink: Ink, x: number, y: number, width: number, height: number, round?: number];

const inks: Record<Ink, string> = { box: 'fill-surface stroke-line-strong', text: 'fill-line-strong', brand: 'fill-brand', tint: 'fill-brand-subtle', image: 'fill-line-default' };

/** `count` equal shapes in a row between x = 6 and x = 74. */
const across = (ink: Ink, count: number, y: number, height: number, gap = 4, round = 2): Shape[] => {
    const width = (68 - gap * (count - 1)) / count;
    return Array.from({ length: count }, (_, i): Shape => [ink, 6 + i * (width + gap), y, width, height, round]);
};
const heading: Shape = ['text', 6, 6, 26, 3];
const centred: Shape = ['text', 24, 7, 32, 3];

const drawings: Record<BlockType, readonly Shape[]> = {
    hero: [['tint', 0, 0, 80, 44, 0], ['text', 6, 10, 30, 4], ['text', 6, 17, 22, 3], ['brand', 6, 26, 16, 6, 3], ['image', 46, 7, 28, 30]],
    story_hero: [['tint', 0, 0, 80, 44, 0], ['text', 6, 9, 28, 4], ['text', 6, 17, 32, 2], ['text', 6, 22, 30, 2], ['image', 44, 8, 14, 18], ['image', 60, 16, 14, 18]],
    contact_hero: [['tint', 0, 0, 80, 44, 0], ['text', 6, 11, 28, 4], ['text', 6, 19, 32, 2], ['box', 46, 8, 22, 8, 4], ['brand', 52, 20, 22, 8, 4]],
    help_hero: [['tint', 0, 0, 80, 44, 0], ['text', 20, 10, 40, 4], ['box', 16, 22, 48, 8, 4], ['brand', 54, 24, 8, 4]],
    product_rail: [heading, ...across('box', 4, 13, 26), ...across('image', 4, 13, 14)],
    flash_sale: [heading, ['brand', 54, 5, 20, 5, 2], ...across('box', 4, 13, 26), ...across('image', 4, 13, 14)],
    category_tiles: [heading, ...across('tint', 4, 13, 11), ...across('tint', 4, 28, 11)],
    age_tiles: [heading, ...across('image', 5, 14, 18, 3, 4), ...across('text', 5, 35, 3, 7)],
    brand_strip: [centred, ...across('box', 5, 18, 12, 3, 3)],
    promo_banners: [...[['tint', 6, 8, 32, 28, 3], ['tint', 42, 8, 32, 28, 3]] as const, ['text', 10, 14, 16, 3], ['brand', 10, 24, 11, 5], ['text', 46, 14, 16, 3], ['brand', 46, 24, 11, 5]],
    promo_split: [['image', 6, 7, 32, 30, 3], ['text', 44, 11, 26, 4], ['text', 44, 19, 28, 2], ['brand', 44, 27, 14, 5]],
    cta_band: [['tint', 4, 8, 72, 28, 4], ['text', 22, 14, 36, 4], ['brand', 22, 24, 16, 6, 3], ['box', 42, 24, 16, 6, 3]],
    chat_band: [['tint', 4, 12, 72, 20, 4], ['text', 10, 17, 28, 3], ['text', 10, 23, 22, 2], ['brand', 52, 18, 18, 8, 4]],
    rich_text: [['text', 12, 7, 30, 4], ['image', 12, 16, 56, 2], ['image', 12, 21, 54, 2], ['image', 12, 26, 56, 2], ['image', 12, 31, 34, 2]],
    image: [['image', 8, 6, 64, 28, 3], ['text', 26, 37, 28, 2]],
    faq: [centred, ...[14, 23, 32].map((y): Shape => ['box', 12, y, 56, 7, 2]), ...[16.5, 25.5, 34.5].map((y): Shape => ['text', 15, y, 30, 2])],
    feature_tiles: [...across('tint', 4, 8, 28), ...across('brand', 4, 12, 5, 12, 2), ...across('text', 4, 23, 2, 8)],
    numbered_cards: [heading, ...across('box', 3, 13, 25), ...[9, 33, 57].map((x): Shape => ['brand', x, 17, 5, 5, 3]), ...[9, 33, 57].map((x): Shape => ['text', x, 27, 13, 2])],
    why_band: [['text', 6, 8, 28, 4], ['text', 6, 16, 30, 2], ...[6, 22].map((x): Shape => ['tint', x, 24, 13, 12, 2]), ['image', 44, 7, 30, 30, 3]],
    usp_band: [['tint', 0, 13, 80, 18, 0], ...[8, 27, 46, 65].map((x): Shape => ['brand', x, 17, 6, 6, 3]), ...[5, 24, 43, 62].map((x): Shape => ['text', x, 26, 12, 2])],
    testimonials: [centred, ...across('box', 3, 15, 23), ...[9, 33, 57].map((x): Shape => ['text', x, 20, 13, 2]), ...[9, 33, 57].map((x): Shape => ['image', x, 30, 5, 5, 3])],
    video_reel: [heading, ...across('image', 5, 13, 26, 4, 3), ...[10.2, 24.6, 39, 53.4, 67.8].map((x): Shape => ['brand', x - 1.6, 24, 4, 4, 2])],
    blog_teaser: [heading, ...across('box', 3, 13, 26), ...across('image', 3, 13, 14), ...[9, 33, 57].map((x): Shape => ['text', x, 31, 13, 2])],
    contact_info: [heading, ...across('box', 2, 13, 11), ...across('box', 2, 27, 11), ...[9, 45].flatMap((x): Shape[] => [['brand', x, 16, 5, 5, 3], ['brand', x, 30, 5, 5, 3]])],
    contact_form: [...[7, 16].map((y): Shape => ['box', 6, y, 40, 6, 2]), ['box', 6, 25, 40, 8, 2], ['brand', 6, 36, 14, 5], ['tint', 52, 7, 22, 15, 3], ['tint', 52, 25, 22, 15, 3]],
};

export function Schematic({ type }: { type: BlockType }) {
    return (
        <svg viewBox="0 0 80 44" aria-hidden className="block w-full rounded-2xs bg-subtle">
            {drawings[type].map(([ink, x, y, width, height, round = 1], index) => (
                <rect key={index} x={x} y={y} width={width} height={height} rx={round} className={inks[ink]} strokeWidth={ink === 'box' ? 0.75 : undefined} />
            ))}
        </svg>
    );
}
