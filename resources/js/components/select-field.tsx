import type { ComponentProps } from 'react';
import { controlClasses, Field } from '@/components/field';
import type { FieldMarker } from '@/components/field';

type SelectFieldProps = ComponentProps<'select'> & {
    label: string;
    name: string;
    error?: string;
    marker?: FieldMarker;
    hint?: string;
};

export function SelectField({
    label,
    name,
    error,
    marker,
    hint,
    ...props
}: SelectFieldProps) {
    return (
        <Field
            label={label}
            name={name}
            error={error}
            marker={marker}
            hint={hint}
        >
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
