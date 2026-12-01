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

/** Seconds as a countdown, such as "2:05" or "1:00:00". */
export function formatCountdown(seconds: number): string {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const rest = String(seconds % 60).padStart(2, '0');

    return hours > 0
        ? `${hours}:${String(minutes).padStart(2, '0')}:${rest}`
        : `${minutes}:${rest}`;
}

/**
 * An API timestamp in the viewer's own language and the given time zone, always
 * on a 12 hour clock with AM or PM.
 */
export function formatDateTime(timestamp: string, timeZone: string): string {
    return new Date(timestamp).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'medium',
        hour12: true,
        timeZone,
    });
}
