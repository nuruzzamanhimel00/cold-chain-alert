import { cn } from '@/lib/utils';
import type { DeliveryStatus } from '@/types';

const colors: Record<DeliveryStatus, string> = {
    pending: 'bg-amber-100 text-amber-800',
    delivered: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

export function DeliveryStatusBadge({ status }: { status: DeliveryStatus }) {
    return (
        <span
            className={cn(
                'rounded-full px-2 py-1 text-xs font-medium capitalize',
                colors[status],
            )}
        >
            {status}
        </span>
    );
}
