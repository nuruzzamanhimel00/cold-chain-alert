import type { ClassValue } from 'clsx';
import { clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';
import type { AlertCondition } from '@/types';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/** An alert condition in words, such as "Above 8 °C for 10 min". */
export function describeCondition(
    { operator, threshold, duration_minutes }: AlertCondition,
    unit: string,
): string {
    const limit = `${operator === '>' ? 'Above' : 'Below'} ${threshold} ${unit}`;

    return duration_minutes === 0
        ? `${limit}, immediately`
        : `${limit} for ${duration_minutes} min`;
}

/** An API timestamp in the viewer's own language and time zone. */
export function formatDateTime(timestamp: string): string {
    return new Date(timestamp).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'medium',
    });
}
