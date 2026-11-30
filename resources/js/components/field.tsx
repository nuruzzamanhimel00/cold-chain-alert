import type { ReactNode } from 'react';

export const controlClasses =
    'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-100 disabled:text-slate-500 aria-invalid:border-red-500';

type FieldProps = {
    label: string;
    name: string;
    error?: string;
    children: ReactNode;
};

/** A form control with its label and validation error. */
export function Field({ label, name, error, children }: FieldProps) {
    return (
        <div>
            <label
                htmlFor={name}
                className="mb-1 block text-sm font-medium text-slate-700"
            >
                {label}
            </label>
            {children}
            {error && (
                <p role="alert" className="mt-1 text-sm text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}
