import { Head, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { AttemptsModal } from '@/components/attempts-modal';
import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { DeliveryStatusBadge } from '@/components/delivery-status-badge';
import { Feedback } from '@/components/feedback';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowActions } from '@/components/row-actions';
import { SelectField } from '@/components/select-field';
import { useApi } from '@/hooks/use-api';
import { useDateTime } from '@/hooks/use-date-time';
import { useResourceList } from '@/hooks/use-resource-list';
import { index, resend } from '@/routes/api/webhook-deliveries';
import type { Delivery } from '@/types';

type Filters = {
    status: string;
    endpoint?: Delivery['endpoint'];
};

export default function DeliveriesIndex() {
    const { auth } = usePage().props;
    const formatDateTime = useDateTime();
    const [filters, setFilters] = useState<Filters>({ status: '' });
    // Read when a page is loaded, so it must change before loading.
    const applied = useRef(filters);
    const deliveries = useResourceList<Delivery>((page) =>
        index({
            query: {
                page,
                status: applied.current.status || undefined,
                endpoint_id: applied.current.endpoint?.id,
            },
        }),
    );
    const resending = useApi<Record<string, never>, { data: Delivery }>({});
    const [viewing, setViewing] = useState<Delivery>();

    /** Messages about an earlier action no longer apply. */
    function clearMessages() {
        deliveries.clearNotice();
        resending.clearFailure();
    }

    function apply(next: Filters) {
        setFilters(next);
        applied.current = next;
        clearMessages();
        deliveries.load();
    }

    function refresh() {
        clearMessages();
        deliveries.load(deliveries.meta?.current_page);
    }

    function resendDelivery(delivery: Delivery) {
        deliveries.clearNotice();
        resending.send(resend(delivery.id), () =>
            deliveries.succeeded('The delivery was queued again.'),
        );
    }

    return (
        <>
            <Head title="Deliveries" />
            <PageHeader title="Webhook deliveries">
                <Button
                    type="button"
                    variant="secondary"
                    disabled={deliveries.loading}
                    onClick={refresh}
                >
                    Refresh
                </Button>
            </PageHeader>

            <div className="mt-4 flex flex-wrap items-end gap-3">
                <div className="w-48">
                    <SelectField
                        label="Status"
                        name="status"
                        value={filters.status}
                        onChange={(e) =>
                            apply({ ...filters, status: e.target.value })
                        }
                    >
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="delivered">Delivered</option>
                        <option value="failed">Failed</option>
                    </SelectField>
                </div>
                {filters.endpoint ? (
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="break-all">
                            Endpoint: {filters.endpoint.url}
                        </span>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() =>
                                apply({ ...filters, endpoint: undefined })
                            }
                        >
                            Show all endpoints
                        </Button>
                    </div>
                ) : (
                    <p className="pb-2 text-sm text-slate-500">
                        Select an endpoint URL to see only its deliveries.
                    </p>
                )}
            </div>
            <Feedback
                notice={deliveries.notice}
                error={deliveries.error ?? resending.failure}
            />

            <DataTable
                columns={['Event', 'Endpoint', 'Status', 'Attempts']}
                items={deliveries.items}
                emptyMessage="No deliveries found."
                failed={!!deliveries.error}
                hasActions
                row={(delivery) => (
                    <>
                        <td className="whitespace-nowrap">
                            {delivery.event_type}
                            <span className="block font-mono text-xs text-slate-500">
                                {delivery.event_id}
                            </span>
                            <span className="block text-xs text-slate-500">
                                {formatDateTime(delivery.created_at)}
                            </span>
                        </td>
                        <td className="min-w-48 break-all">
                            <button
                                type="button"
                                className="cursor-pointer text-left underline-offset-2 hover:underline"
                                onClick={() =>
                                    apply({
                                        ...filters,
                                        endpoint: delivery.endpoint,
                                    })
                                }
                            >
                                {delivery.endpoint.url}
                            </button>
                            {delivery.endpoint.is_deleted && (
                                <span className="block text-xs text-slate-500">
                                    Deleted endpoint
                                </span>
                            )}
                        </td>
                        <td className="whitespace-nowrap">
                            <DeliveryStatusBadge status={delivery.status} />
                            {delivery.next_retry_at &&
                                delivery.attempt_count > 0 && (
                                    <span className="mt-2 block text-xs text-slate-500">
                                        Next retry:{' '}
                                        {formatDateTime(delivery.next_retry_at)}
                                    </span>
                                )}
                        </td>
                        <td className="whitespace-nowrap">
                            {delivery.attempt_count}
                            {delivery.attempts.at(-1)?.response_code != null &&
                                ` · last status ${delivery.attempts.at(-1)?.response_code}`}
                        </td>
                        <td>
                            <RowActions>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setViewing(delivery)}
                                >
                                    Log
                                </Button>
                                {auth.user.role === 'owner' &&
                                    !delivery.endpoint.is_deleted && (
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            disabled={resending.http.processing}
                                            onClick={() =>
                                                resendDelivery(delivery)
                                            }
                                        >
                                            Re-send
                                        </Button>
                                    )}
                            </RowActions>
                        </td>
                    </>
                )}
            />

            {deliveries.meta && (
                <Pagination
                    meta={deliveries.meta}
                    hasNext={deliveries.hasNext}
                    disabled={deliveries.loading}
                    onChange={deliveries.load}
                />
            )}

            {viewing && (
                <AttemptsModal
                    delivery={viewing}
                    onClose={() => setViewing(undefined)}
                />
            )}
        </>
    );
}
