import { BabyIcon, BicycleIcon, BookIcon, BooksIcon, CarIcon, CubeIcon, GiftIcon, GraduationCapIcon, HeartIcon, PaintBrushIcon, PaletteIcon, PersonSimpleIcon, PuzzlePieceIcon, SmileyIcon, SoccerBallIcon, SparkleIcon, StarIcon, ProhibitIcon } from '@phosphor-icons/react';
import type { IconChoice, IconGlyph } from '@/components/ui/IconPicker';
import type { MessageKey } from '@/i18n/messages';

/** Names the storefront can draw (its components/icons/paths.ts): it shows a puzzle piece for any other. */
const CATEGORY_ICONS: Record<string, IconGlyph> = {
    'puzzle-piece': [PuzzlePieceIcon],
    cube: [CubeIcon],
    car: [CarIcon],
    bicycle: [BicycleIcon],
    'soccer-ball': [SoccerBallIcon],
    baby: [BabyIcon],
    smiley: [SmileyIcon],
    'person-simple': [PersonSimpleIcon],
    palette: [PaletteIcon],
    'paint-brush': [PaintBrushIcon],
    book: [BookIcon],
    books: [BooksIcon],
    'graduation-cap': [GraduationCapIcon],
    gift: [GiftIcon],
    heart: [HeartIcon],
    'star-fill': [StarIcon, 'fill'],
    sparkle: [SparkleIcon],
};

/** The glyph of a saved icon name; a puzzle piece for a name the list does not know, as on the storefront. */
export function categoryGlyph(icon: string | null): IconGlyph | null {
    return icon ? (CATEGORY_ICONS[icon] ?? [PuzzlePieceIcon]) : null;
}

/** The choices for a category. A saved name outside the list (typed in before there was one) stays choosable. */
export function categoryIconChoices(t: (key: MessageKey) => string, saved: string | null): [IconChoice, ...IconChoice[]] {
    return [
        { value: null, label: t('categories.icon.none'), glyph: [ProhibitIcon] },
        ...Object.entries(CATEGORY_ICONS).map(([icon, glyph]) => ({ value: icon, label: t(`categories.icon.${icon}` as MessageKey), glyph })),
        ...(saved && !(saved in CATEGORY_ICONS) ? [{ value: saved, label: saved, glyph: [PuzzlePieceIcon] as const }] : []),
    ];
}
