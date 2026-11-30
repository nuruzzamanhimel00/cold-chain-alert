import type { ComponentProps } from 'react';

type TextFieldProps = ComponentProps<'input'> & {
    label: string;
    name: string;
    error?: string;
};

export function TextField({ label, name, error, ...props }: TextFieldProps) {
    return (
        <div>
            <label
                htmlFor={name}
                className="mb-1 block text-sm font-medium text-slate-700"
            >
                {label}
            </label>
            <input
                id={name}
                name={name}
                aria-invalid={error ? true : undefined}
                className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none aria-invalid:border-red-500"
                {...props}
            />
            {error && (
                <p role="alert" className="mt-1 text-sm text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}
