import type { ComponentProps } from 'react';
import { controlClasses, Field } from '@/components/field';

type TextFieldProps = ComponentProps<'input'> & {
    label: string;
    name: string;
    error?: string;
};

export function TextField({ label, name, error, ...props }: TextFieldProps) {
    return (
        <Field label={label} name={name} error={error}>
            <input
                id={name}
                name={name}
                aria-invalid={error ? true : undefined}
                className={controlClasses}
                {...props}
            />
        </Field>
    );
}
