import type { ComponentProps, ReactNode } from 'react';
import { controlClasses, Field } from '@/components/field';
import type { FieldMarker } from '@/components/field';
import { cn } from '@/lib/utils';

type TextFieldProps = ComponentProps<'input'> & {
    label: string;
    name: string;
    error?: string;
    marker?: FieldMarker;
    hint?: string;
    /** A button shown inside the end of the input. */
    trailing?: ReactNode;
};

export function TextField({
    label,
    name,
    error,
    marker,
    hint,
    trailing,
    ...props
}: TextFieldProps) {
    return (
        <Field
            label={label}
            name={name}
            error={error}
            marker={marker}
            hint={hint}
        >
            <div className="relative">
                <input
                    id={name}
                    name={name}
                    aria-invalid={error ? true : undefined}
                    className={cn(controlClasses, trailing && 'pr-11')}
                    {...props}
                />
                {trailing && (
                    <div className="absolute inset-y-0 right-1 flex items-center">
                        {trailing}
                    </div>
                )}
            </div>
        </Field>
    );
}
