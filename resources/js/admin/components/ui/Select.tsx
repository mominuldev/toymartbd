import { forwardRef, type SelectHTMLAttributes } from 'react';
import { CaretDownIcon } from '@phosphor-icons/react';
import { controlHeight } from './Field';

export type SelectProps = Omit<SelectHTMLAttributes<HTMLSelectElement>, 'size'> & { size?: 'sm' | 'md' };

/**
 * Figma AdminSelect 184:369 — a native <select> (the design's own choice at 768, and the
 * accessible default everywhere) with the Figma trigger look: border/default, 16px
 * caret, focus = border/focus colour only, disabled = bg/disabled.
 * The open list is styled in resources/css/admin.css ("Select menus"); options stay plain text.
 */
export const Select = forwardRef<HTMLSelectElement, SelectProps>(function Select({ size = 'md', className = '', ...props }, ref) {
    return (
        <div className={`relative ${className}`}>
            <select
                ref={ref}
                className={`${controlHeight[size]} w-full appearance-none rounded-sm border border-line-default bg-surface ps-3 pe-9 t-admin-body text-fg-primary focus:border-line-focus focus:shadow-none not-focus:aria-invalid:border-line-danger disabled:cursor-not-allowed disabled:bg-disabled disabled:text-fg-disabled`}
                {...props}
            />
            <CaretDownIcon size={16} aria-hidden className="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-fg-primary" />
        </div>
    );
});
