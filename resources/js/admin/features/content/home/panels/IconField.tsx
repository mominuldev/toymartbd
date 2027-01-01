import {
    ArrowCounterClockwiseIcon,
    BooksIcon,
    ChatCircleDotsIcon,
    CheckCircleIcon,
    ClockIcon,
    GiftIcon,
    GraduationCapIcon,
    HeartIcon,
    MapPinIcon,
    MoneyIcon,
    PhoneIcon,
    ProhibitIcon,
    PuzzlePieceIcon,
    ShieldCheckIcon,
    StarIcon,
    TruckIcon,
    UserIcon,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Field } from '@/components/ui/Field';
import { IconPicker, type IconChoice, type IconGlyph } from '@/components/ui/IconPicker';
import { TILE_ICONS, USP_ICONS } from '../content';
import { FieldBox, type FieldCtx } from '../fields';

/** The glyphs the storefront draws: `tileIcons` in its blocks/shared.tsx, `icons` in its UspBandBlock.tsx. */
const TILE_GLYPHS: Record<(typeof TILE_ICONS)[number], IconGlyph> = {
    shield_check: [ShieldCheckIcon, 'fill'],
    check_circle: [CheckCircleIcon],
    gift: [GiftIcon],
    map_pin: [MapPinIcon],
    truck: [TruckIcon],
    money: [MoneyIcon, 'fill'],
    chat: [ChatCircleDotsIcon],
    phone: [PhoneIcon, 'fill'],
    star: [StarIcon, 'fill'],
    heart: [HeartIcon, 'fill'],
    puzzle: [PuzzlePieceIcon],
    books: [BooksIcon],
    clock: [ClockIcon],
    user: [UserIcon],
};
const USP_GLYPHS: Record<(typeof USP_ICONS)[number], IconGlyph> = {
    cod: [MoneyIcon],
    return: [ArrowCounterClockwiseIcon],
    authentic: [ShieldCheckIcon],
    support: [PhoneIcon],
    delivery: [TruckIcon],
    gift: [GiftIcon],
    educational: [GraduationCapIcon],
};

/** A section's icon, from the tile icons or the promise band's own set. */
export function IconField({
    label,
    value,
    onChange,
    path,
    ctx,
    set = 'tile',
    allowNone,
}: {
    label: string;
    value: string | null;
    onChange: (next: string | null) => void;
    path: string;
    ctx: FieldCtx;
    set?: 'tile' | 'usp';
    allowNone?: boolean;
}) {
    const { t } = useI18n();
    const glyphs: Record<string, IconGlyph> = set === 'usp' ? USP_GLYPHS : TILE_GLYPHS;
    const choices = [
        ...(allowNone ? [{ value: null, label: t('homeBuilder.f.noIcon'), glyph: [ProhibitIcon] as const }] : []),
        ...Object.entries(glyphs).map(([icon, glyph]) => ({ value: icon, label: t(`homeBuilder.${set === 'usp' ? 'icon' : 'tileIcon'}.${icon}` as MessageKey), glyph })),
    ] as [IconChoice, ...IconChoice[]];

    return (
        <FieldBox path={path} ctx={ctx}>
            <Field label={label} error={ctx.errors[`content.${path}`]}>
                {(field) => <IconPicker {...field} label={label} value={value} choices={choices} onChange={onChange} disabled={ctx.disabled} />}
            </Field>
        </FieldBox>
    );
}
