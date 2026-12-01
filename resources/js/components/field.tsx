import type { ReactNode } from 'react';

export const controlClasses =
    'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-100 disabled:text-slate-500 aria-invalid:border-red-500';

/** Shown beside a label, in forms that mix needed and optional values. */
export type FieldMarker = 'required' | 'optional';

type FieldProps = {
    label: string;
    name: string;
    error?: string;
    marker?: FieldMarker;
    /** A short explanation under the control. */
    hint?: string;
    children: ReactNode;
};

/** A form control with its label and validation error. */
export function Field({
    label,
    name,
    error,
    marker,
    hint,
    children,
}: FieldProps) {
    return (
        <div>
            <label
                htmlFor={name}
                className="mb-1 block text-sm font-medium text-slate-700"
            >
                {label}
                {marker === 'required' && (
                    <span aria-hidden="true" className="ml-0.5 text-red-600">
                        *
                    </span>
                )}
                {marker === 'optional' && (
                    <span className="ml-1 font-normal text-slate-500">
                        (optional)
                    </span>
                )}
            </label>
            {children}
            {hint && <p className="mt-1 text-sm text-slate-500">{hint}</p>}
            {error && (
                <p role="alert" className="mt-1 text-sm text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}
