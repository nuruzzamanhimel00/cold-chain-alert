import { cn } from '@/lib/utils';
import type { Sensor } from '@/types';

export function SensorStatus({ status }: Pick<Sensor, 'status'>) {
    return (
        <span
            className={cn(
                'rounded-full px-2 py-1 text-xs font-medium capitalize',
                status === 'online'
                    ? 'bg-green-100 text-green-800'
                    : 'bg-slate-100 text-slate-600',
            )}
        >
            {status}
        </span>
    );
}
