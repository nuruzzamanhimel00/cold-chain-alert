import { usePage } from '@inertiajs/react';
import { formatDateTime } from '@/lib/utils';

/** Formats API timestamps in the company's time zone. */
export function useDateTime(): (timestamp: string) => string {
    const { company } = usePage().props;

    return (timestamp) => formatDateTime(timestamp, company.timezone);
}
