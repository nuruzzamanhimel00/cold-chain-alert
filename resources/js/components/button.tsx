import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

const variants = {
    primary: 'bg-slate-900 text-white hover:bg-slate-700',
    accent: 'bg-blue-600 px-6 py-3 text-white hover:bg-blue-700',
    secondary:
        'border border-slate-300 bg-white text-slate-700 hover:bg-slate-100',
    danger: 'border border-red-200 bg-white text-red-600 hover:bg-red-50',
};

type ButtonProps = ComponentProps<'button'> & {
    variant?: keyof typeof variants;
};

export function Button({
    variant = 'primary',
    className,
    ...props
}: ButtonProps) {
    return (
        <button
            className={cn(
                'cursor-pointer rounded-md px-4 py-2 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-50',
                variants[variant],
                className,
            )}
            {...props}
        />
    );
}
