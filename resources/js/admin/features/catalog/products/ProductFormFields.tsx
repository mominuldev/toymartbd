import { useForm } from 'react-hook-form';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import type { FormValues, VariantFields } from './document';
import { TAKA } from './parts';

// The product form's money field and input wiring (split out of ProductFormPage, AUDIT F-14).

export function inputProps({ id, describedBy, invalid }: { id: string; describedBy: string | undefined; invalid: boolean }) {
    return { id, 'aria-describedby': describedBy, 'aria-invalid': invalid || undefined };
}

export type MoneyFieldProps = {
    label: string;
    hint?: string;
    field: Extract<keyof VariantFields, 'price' | 'compare_at_price' | 'cost_price' | 'wholesale_price'>;
    readOnly?: boolean;
    required?: boolean;
    error?: string;
    form: ReturnType<typeof useForm<FormValues>>;
};

export function MoneyField({ label, hint, field, readOnly, required, error, form }: MoneyFieldProps) {
    return (
        <Field label={label} hint={hint} error={error} required={required}>
            {(ids) => (
                <Input
                    {...inputProps(ids)}
                    prefix={TAKA}
                    inputMode="decimal"
                    autoComplete="off"
                    readOnly={readOnly}
                    className={`[&_input]:tabular-nums ${readOnly ? 'bg-subtle!' : ''}`}
                    {...form.register(`simple.${field}`)}
                />
            )}
        </Field>
    );
}
