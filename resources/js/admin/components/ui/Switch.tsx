import type { ComponentProps, MouseEvent } from 'react';

type SwitchProps = {
    checked: boolean;
    onChange?: (next: boolean) => void;
    disabled?: boolean;
    /** Extra classes on the track, e.g. `mt-0.5` to align it with a two-line row. */
    className?: string;
    /** The knob moves the other way in a right-to-left layout. */
    mirrorInRtl?: boolean;
    /** Keep the click from reaching a clickable row or card the switch sits on. */
    stopPropagation?: boolean;
} & ({ label: string; labelledBy?: never } | { labelledBy: string; label?: never });

/**
 * Figma toggle (VariantMatrixEditor "On" 201:1201, Automations card 223:16055, Store settings
 * B · 38 rows): 36×20 track, bg/brand on, border/strong off — a real `role="switch"` for
 * assistive tech. One component for the admin (AUDIT F-9); the markup is the one the 13 copies
 * shared, so no screen changes.
 */
export function Switch({ checked, onChange, disabled, className, mirrorInRtl = false, stopPropagation = false, label, labelledBy }: SwitchProps) {
    const onClick = (event: MouseEvent<HTMLButtonElement>) => {
        if (stopPropagation) event.stopPropagation();
        onChange?.(!checked);
    };

    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            aria-labelledby={labelledBy}
            disabled={disabled}
            onClick={onClick}
            className={`relative ${className ? `${className} ` : ''}inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors duration-150 ease-standard disabled:cursor-not-allowed disabled:opacity-60 ${
                checked ? 'bg-brand' : 'bg-line-strong'
            }`}
        >
            <span
                aria-hidden
                className={`size-4 rounded-full bg-surface shadow-e1 transition-transform duration-150 ease-standard ${checked ? `translate-x-4${mirrorInRtl ? ' rtl:-translate-x-4' : ''}` : 'translate-x-0'}`}
            />
        </button>
    );
}

/**
 * The same toggle as a form field: a native checkbox drawn as the switch, for an on/off setting
 * inside a `<label>` (`register('is_active')` works as it is). A checkbox stays a checkbox where
 * several things are picked from a list, rows are selected, or a warning is acknowledged.
 */
export function SwitchInput({ className = '', ...input }: Omit<ComponentProps<'input'>, 'type' | 'role'>) {
    return (
        <input
            {...input}
            type="checkbox"
            role="switch"
            className={`inline-flex h-5 w-9 shrink-0 cursor-pointer appearance-none items-center rounded-full bg-line-strong p-0.5 transition-colors duration-150 ease-standard before:size-4 before:rounded-full before:bg-surface before:shadow-e1 before:transition-transform before:duration-150 before:ease-standard before:content-[''] checked:bg-brand checked:before:translate-x-4 disabled:cursor-not-allowed disabled:opacity-60 forced-colors:appearance-auto ${className}`}
        />
    );
}
