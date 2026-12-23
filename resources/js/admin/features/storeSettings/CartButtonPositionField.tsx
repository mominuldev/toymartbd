import { useId } from 'react';
import { ShoppingCartSimpleIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { StoreBranding } from './brandingApi';

export type CartButtonPosition = StoreBranding['cart_button_position'];

const positions = ['right_center', 'top_right', 'bottom_right'] as const satisfies readonly CartButtonPosition[];

/** Where the button sits in the small page sketch, and its shape there: a tab on the edge, else a pill. */
const spot: Record<CartButtonPosition, string> = {
    right_center: 'right-0 top-1/2 h-8 w-5 -translate-y-1/2 rounded-l-xs',
    top_right: 'right-2 top-6 h-4.5 w-10 rounded-full',
    bottom_right: 'right-2 bottom-2 h-4.5 w-10 rounded-full',
};

type Props = { value: CartButtonPosition; onChange: (value: CartButtonPosition) => void; disabled: boolean; error?: string };

/** The storefront's sticky cart button: one radio card per position, each with a sketch of the page. */
export function CartButtonPositionField({ value, onChange, disabled, error }: Props) {
    const { t } = useI18n();
    const id = useId();

    return (
        <fieldset aria-describedby={error ? `${id}-error` : undefined} className="flex min-w-0 flex-col gap-2">
            <legend className="sr-only">{t('storeBranding.cart.title')}</legend>
            <div className="grid gap-3 @md:grid-cols-3">
                {positions.map((position) => {
                    const checked = value === position;
                    return (
                        <label
                            key={position}
                            className={`flex min-w-0 flex-col gap-3 rounded-sm p-3 transition-colors duration-150 ease-standard has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-line-focus ${
                                checked ? 'border-(length:--tm-border-width-control) border-line-brand bg-brand-subtle' : 'border border-line-default bg-surface hover:bg-subtle'
                            } ${disabled ? 'cursor-default' : 'cursor-pointer'}`}
                        >
                            <input type="radio" name={`${id}-position`} value={position} checked={checked} disabled={disabled} onChange={() => onChange(position)} className="sr-only" />
                            <span aria-hidden className="relative block h-24 overflow-hidden rounded-xs border border-line-default bg-canvas">
                                <span className="block h-4 border-b border-line-default bg-surface" />
                                <span className="grid grid-cols-3 gap-1.5 py-2 ps-2 pe-8">
                                    {[0, 1, 2, 3, 4, 5].map((i) => (
                                        <span key={i} className="h-6 rounded-xs bg-subtle" />
                                    ))}
                                </span>
                                <span className={`absolute grid place-items-center bg-brand text-fg-on-brand ${spot[position]}`}>
                                    <ShoppingCartSimpleIcon size={12} weight="fill" />
                                </span>
                            </span>
                            <span className="flex items-start gap-2.5">
                                <span
                                    className={`mt-0.5 grid size-4.5 shrink-0 place-items-center rounded-full ${checked ? 'bg-brand' : 'border-(length:--tm-border-width-control) border-line-strong bg-surface'}`}
                                >
                                    {checked && <span className="size-1.75 rounded-full bg-surface" />}
                                </span>
                                <span className="flex min-w-0 flex-col gap-0.5">
                                    <span className="t-admin-body-strong text-fg-primary">{t(`storeBranding.cart.${position}`)}</span>
                                    <span className="t-admin-caption text-fg-secondary">{t(`storeBranding.cart.${position}.hint`)}</span>
                                </span>
                            </span>
                        </label>
                    );
                })}
            </div>
            {error && (
                <p id={`${id}-error`} className="t-admin-caption text-feedback-danger">
                    {error}
                </p>
            )}
        </fieldset>
    );
}
