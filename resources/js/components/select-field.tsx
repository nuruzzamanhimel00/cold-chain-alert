import type { ComponentProps } from 'react';
import { controlClasses, Field } from '@/components/field';

type SelectFieldProps = ComponentProps<'select'> & {
    label: string;
    name: string;
    error?: string;
};

export function SelectField({
    label,
    name,
    error,
    ...props
}: SelectFieldProps) {
    return (
        <Field label={label} name={name} error={error}>
            <select
                id={name}
                name={name}
                aria-invalid={error ? true : undefined}
                className={controlClasses}
                {...props}
            />
        </Field>
    );
}
