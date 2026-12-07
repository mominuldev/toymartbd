import type { UseFormRegisterReturn } from 'react-hook-form';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';

type ProviderPickerProps = {
    /** Every option to show; one not in `selectable` (an env-only driver) is shown but disabled. */
    options: string[];
    selectable: readonly string[];
    value: string;
    register: UseFormRegisterReturn;
    error?: string;
};

/**
 * The SMS provider as a radio group of cards: each option says in plain words what it does, so
 * nobody picks "Log only" thinking it sends. Native radios, so arrows and Space work as usual.
 */
export function ProviderPicker({ options, selectable, value, register, error }: ProviderPickerProps) {
    const { t } = useI18n();

    return (
        <fieldset className="flex min-w-0 flex-col gap-1.5" aria-invalid={error ? true : undefined}>
            <legend className="mb-1.5 t-admin-body-strong text-fg-primary">{t('messaging.field.driver')}</legend>
            <div className="grid gap-2.5 md:grid-cols-3">
                {options.map((option) => {
                    const disabled = !selectable.includes(option);
                    const checked = value === option;
                    return (
                        <label
                            key={option}
                            className={`flex cursor-pointer items-start gap-2.5 rounded-sm border p-3 transition-colors duration-150 ease-standard has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-line-brand ${
                                checked ? 'border-line-brand bg-brand-subtle' : 'border-line-default bg-surface hover:bg-subtle'
                            } ${disabled ? 'cursor-not-allowed opacity-70' : ''}`}
                        >
                            <input type="radio" value={option} disabled={disabled} className="mt-0.5 size-4 shrink-0 accent-brand" {...register} />
                            <span className="flex min-w-0 flex-col gap-0.5">
                                <span className="t-admin-body-strong text-fg-primary">{t(`messaging.driver.${option}` as MessageKey)}</span>
                                <span className="t-admin-caption text-fg-secondary">{t(`messaging.provider.${option}` as MessageKey)}</span>
                            </span>
                        </label>
                    );
                })}
            </div>
            {error && (
                <p role="alert" className="t-admin-caption text-feedback-danger">
                    {error}
                </p>
            )}
        </fieldset>
    );
}
