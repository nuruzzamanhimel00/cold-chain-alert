import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { EndpointFormModal } from '@/components/endpoint-form-modal';
import { Feedback } from '@/components/feedback';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowActions } from '@/components/row-actions';
import { SecretModal } from '@/components/secret-modal';
import { useResourceList } from '@/hooks/use-resource-list';
import { destroy, index } from '@/routes/api/webhook-endpoints';
import type { WebhookEndpoint } from '@/types';

export default function WebhooksIndex() {
    const endpoints = useResourceList<WebhookEndpoint>((page) =>
        index({ query: { page } }),
    );
    // `null` creates a new endpoint, `undefined` means the form is closed.
    const [editing, setEditing] = useState<WebhookEndpoint | null>();
    const [secret, setSecret] = useState<string>();

    function openForm(endpoint: WebhookEndpoint | null) {
        endpoints.clearNotice();
        setEditing(endpoint);
    }

    function saved(endpoint: WebhookEndpoint) {
        setEditing(undefined);
        setSecret(endpoint.secret);
        endpoints.succeeded('The endpoint was saved.');
    }

    return (
        <>
            <Head title="Webhooks" />
            <PageHeader title="Webhook endpoints">
                <Button type="button" onClick={() => openForm(null)}>
                    Add endpoint
                </Button>
            </PageHeader>
            <Feedback notice={endpoints.notice} error={endpoints.error} />

            <DataTable
                columns={['URL', 'Events', 'Status']}
                items={endpoints.items}
                emptyMessage="No webhook endpoints yet."
                failed={!!endpoints.error}
                hasActions
                row={(endpoint) => (
                    <>
                        <td className="min-w-48 break-all">{endpoint.url}</td>
                        <td className="whitespace-nowrap">
                            {endpoint.events.map((event) => (
                                <span key={event} className="block">
                                    {event}
                                </span>
                            ))}
                        </td>
                        <td>{endpoint.is_active ? 'Active' : 'Inactive'}</td>
                        <td>
                            <RowActions
                                onEdit={() => openForm(endpoint)}
                                onDelete={() =>
                                    endpoints.remove(
                                        endpoint.url,
                                        destroy(endpoint.id),
                                    )
                                }
                                deleting={endpoints.removing}
                            />
                        </td>
                    </>
                )}
            />

            {endpoints.meta && (
                <Pagination
                    meta={endpoints.meta}
                    hasNext={endpoints.hasNext}
                    disabled={endpoints.loading}
                    onChange={endpoints.load}
                />
            )}

            {editing !== undefined && (
                <EndpointFormModal
                    endpoint={editing}
                    onClose={() => setEditing(undefined)}
                    onSaved={saved}
                />
            )}
            {secret && (
                <SecretModal
                    secret={secret}
                    onClose={() => setSecret(undefined)}
                />
            )}
        </>
    );
}
