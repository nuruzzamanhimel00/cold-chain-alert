import { cn } from '@/lib/utils';
import type { AlertState } from '@/types';

const colors: Record<AlertState, string> = {
    OK: 'bg-slate-100 text-slate-600',
    ALERTING: 'bg-red-100 text-red-800',
    RESOLVED: 'bg-green-100 text-green-800',
};

export function AlertStateBadge({ state }: { state: AlertState }) {
    return (
        <span
            className={cn(
                'rounded-full px-2 py-1 text-xs font-medium',
                colors[state],
            )}
        >
            {state}
        </span>
    );
}
