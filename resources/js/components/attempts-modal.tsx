import { Button } from '@/components/button';
import { DeliveryStatusBadge } from '@/components/delivery-status-badge';
import { Modal } from '@/components/modal';
import { useDateTime } from '@/hooks/use-date-time';
import type { Delivery } from '@/types';

/** The log of each attempt of one delivery. */
export function AttemptsModal({
    delivery,
    onClose,
}: {
    delivery: Delivery;
    onClose: () => void;
}) {
    const formatDateTime = useDateTime();

    return (
        <Modal title="Delivery attempts" onClose={onClose}>
            <p className="mb-3 text-sm break-all text-slate-500">
                {delivery.event_type} · {delivery.event_id}
                <br />
                {delivery.endpoint.url}
            </p>

            {delivery.attempts.length === 0 ? (
                <p className="text-sm text-slate-500">No attempts yet.</p>
            ) : (
                <ol className="divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
                    {delivery.attempts.map((attempt) => (
                        <li key={attempt.attempt} className="space-y-1 p-3">
                            <div className="flex items-center justify-between gap-3">
                                <span className="font-medium">
                                    Attempt {attempt.attempt}
                                </span>
                                <DeliveryStatusBadge status={attempt.status} />
                            </div>
                            <p className="text-slate-500">
                                {formatDateTime(attempt.attempted_at)}
                                {attempt.response_code !== null &&
                                    ` · status ${attempt.response_code}`}
                            </p>
                            {attempt.error && (
                                <p className="text-red-600">{attempt.error}</p>
                            )}
                            {attempt.next_retry_at && (
                                <p className="text-slate-500">
                                    Next retry:{' '}
                                    {formatDateTime(attempt.next_retry_at)}
                                </p>
                            )}
                        </li>
                    ))}
                </ol>
            )}

            <div className="mt-4 flex justify-end">
                <Button type="button" variant="secondary" onClick={onClose}>
                    Close
                </Button>
            </div>
        </Modal>
    );
}
