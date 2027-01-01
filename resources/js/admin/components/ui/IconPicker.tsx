import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState, type CSSProperties } from 'react';
import { CaretDownIcon, type Icon, type IconWeight } from '@phosphor-icons/react';
import { controlHeight, inputClass } from './Field';

export type IconGlyph = readonly [Icon, IconWeight?];
/** `value: null` is the choice of no icon. */
export type IconChoice = { value: string | null; label: string; glyph: IconGlyph };

const COLUMNS = 7;

/** The name over its icon. At the ends of a row it lines up with the icon, so the panel never cuts it off. */
function tipPlace(column: number): string {
    if (column < 2) return 'start-0';
    return column >= COLUMNS - 2 ? 'end-0' : 'start-1/2 -translate-x-1/2';
}

/**
 * The control for every icon field, inside a `Field`: it shows the chosen icon and opens a grid of
 * previews, where an icon's name shows on hover and on keyboard focus. The grid is native radio
 * buttons, so arrow keys move through it and a screen reader hears each name. A click, Enter or
 * Escape closes it, as does leaving it.
 */
export function IconPicker({
    id,
    label,
    describedBy,
    invalid,
    disabled,
    value,
    choices,
    onChange,
    className = '',
}: {
    id: string;
    label: string;
    describedBy?: string;
    invalid?: boolean;
    disabled?: boolean;
    value: string | null;
    choices: readonly [IconChoice, ...IconChoice[]];
    onChange: (next: string | null) => void;
    className?: string;
}) {
    const name = useId();
    const [open, setOpen] = useState(false);
    const [style, setStyle] = useState<CSSProperties>({ position: 'fixed' });
    const button = useRef<HTMLButtonElement>(null);
    const grid = useRef<HTMLDivElement>(null);
    const shown = open && !disabled;

    const chosen = choices.find((choice) => choice.value === (value || null)) ?? choices[0];
    const [ChosenGlyph, chosenWeight] = chosen.glyph;

    /** Under the field or, without room there, over it. Fixed, so the panel's scroll area never cuts it off. */
    const place = useCallback(() => {
        if (!button.current || !grid.current) return;
        const box = button.current.getBoundingClientRect();
        const below = window.innerHeight - box.bottom;
        const up = below < grid.current.offsetHeight + 8 && box.top > below;
        setStyle({ position: 'fixed', left: box.left, width: box.width, ...(up ? { bottom: window.innerHeight - box.top + 4 } : { top: box.bottom + 4 }) });
    }, []);

    useLayoutEffect(() => {
        if (!shown) return;
        place();
        const radio = grid.current?.querySelector<HTMLElement>('input:checked') ?? grid.current?.querySelector<HTMLElement>('input');
        radio?.focus({ preventScroll: true });
    }, [shown, place]);

    useEffect(() => {
        if (!shown) return;
        window.addEventListener('scroll', place, true);
        window.addEventListener('resize', place);
        return () => {
            window.removeEventListener('scroll', place, true);
            window.removeEventListener('resize', place);
        };
    }, [shown, place]);

    const close = () => {
        setOpen(false);
        button.current?.focus({ preventScroll: true });
    };

    return (
        <>
            <button
                ref={button}
                id={id}
                type="button"
                aria-label={`${label}: ${chosen.label}`}
                aria-haspopup="dialog"
                aria-expanded={shown}
                aria-describedby={describedBy}
                disabled={disabled}
                onClick={() => setOpen((was) => !was)}
                className={`${inputClass} ${controlHeight.md} flex items-center gap-2 text-start transition-colors duration-150 ease-standard enabled:hover:border-line-strong ${invalid ? 'border-line-danger' : ''} ${className}`}
            >
                <ChosenGlyph size={20} weight={chosenWeight} aria-hidden className="shrink-0" />
                <span className="min-w-0 flex-1 truncate">{chosen.label}</span>
                <CaretDownIcon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
            </button>
            {shown && (
                <div
                    ref={grid}
                    role="dialog"
                    aria-label={label}
                    tabIndex={-1}
                    style={style}
                    onKeyDown={(event) => {
                        if (event.key !== 'Escape' && event.key !== 'Enter') return;
                        event.preventDefault();
                        event.stopPropagation();
                        close();
                    }}
                    onBlur={(event) => {
                        // The field's own button toggles the grid, so a press on it must not close it first.
                        const to = event.relatedTarget;
                        if (to !== button.current && !event.currentTarget.contains(to)) setOpen(false);
                    }}
                    className="z-50 rounded-sm border border-line-default bg-surface-raised p-2 shadow-e3 outline-none"
                >
                    <div role="radiogroup" aria-label={label} className="grid grid-cols-7 gap-1">
                        {choices.map(({ value: icon, label: title, glyph: [Glyph, weight] }, at) => (
                            <div key={icon ?? ''} className="group relative">
                                <input
                                    type="radio"
                                    name={name}
                                    checked={chosen.value === icon}
                                    aria-label={title}
                                    onChange={() => onChange(icon)}
                                    // A pointer click (detail ≥ 1) is a final choice; an arrow key only moves on.
                                    onClick={(event) => event.detail > 0 && close()}
                                    className="peer absolute inset-0 z-10 size-full cursor-pointer opacity-0"
                                />
                                <span className="flex h-9 items-center justify-center rounded-sm border border-transparent text-fg-secondary transition-colors duration-150 ease-standard group-hover:bg-subtle group-hover:text-fg-primary peer-checked:border-brand peer-checked:bg-brand-subtle peer-checked:text-fg-brand peer-focus-visible:shadow-focus">
                                    <Glyph size={20} weight={weight} aria-hidden className="transition-transform duration-150 ease-standard motion-safe:group-hover:scale-125" />
                                </span>
                                <span
                                    aria-hidden
                                    className={`pointer-events-none invisible absolute bottom-full z-20 mb-1 rounded-sm border border-line-default bg-surface-raised px-2 py-1 t-admin-caption whitespace-nowrap text-fg-primary opacity-0 shadow-e2 transition-opacity duration-150 ease-standard group-hover:visible group-hover:opacity-100 peer-focus-visible:visible peer-focus-visible:opacity-100 ${tipPlace(at % COLUMNS)}`}
                                >
                                    {title}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </>
    );
}
