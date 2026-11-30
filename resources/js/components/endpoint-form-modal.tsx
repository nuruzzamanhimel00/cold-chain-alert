import { FormModal } from '@/components/form-modal';
import { TextField } from '@/components/text-field';
import { useApi } from '@/hooks/use-api';
import { store, update } from '@/routes/api/webhook-endpoints';
import type { WebhookEndpoint, WebhookEventType } from '@/types';

const events: WebhookEventType[] = [
    'alert.triggered',
    'alert.resolved',
    'sensor.offline',
];

type EndpointForm = {
    url: string;
    events: WebhookEventType[];
    is_active: boolean;
    secret: string;
};

type EndpointFormModalProps = {
    /** The endpoint being edited, or null to create a new one. */
    endpoint: WebhookEndpoint | null;
    onClose: () => void;
    onSaved: (endpoint: WebhookEndpoint) => void;
};

export function EndpointFormModal({
    endpoint,
    onClose,
    onSaved,
}: EndpointFormModalProps) {
    const { http, failure, send } = useApi<
        EndpointForm,
        { data: WebhookEndpoint }
    >({
        url: endpoint?.url ?? '',
        events: endpoint?.events ?? events,
        is_active: endpoint?.is_active ?? true,
        secret: '',
    });
    // An error of a single event is reported under its position, "events.0".
    const eventsError = Object.entries(http.errors).find(([field]) =>
        field.startsWith('events'),
    )?.[1] as string | undefined;

    function toggle(event: WebhookEventType, checked: boolean) {
        http.setData(
            'events',
            checked
                ? [...http.data.events, event]
                : http.data.events.filter((selected) => selected !== event),
        );
    }

    return (
        <FormModal
            title={endpoint ? 'Edit endpoint' : 'Add endpoint'}
            processing={http.processing}
            failure={failure}
            onClose={onClose}
            onSubmit={() =>
                send(endpoint ? update(endpoint.id) : store(), ({ data }) =>
                    onSaved(data),
                )
            }
        >
            <TextField
                label="URL"
                name="url"
                type="url"
                required
                maxLength={2048}
                placeholder="https://example.com/webhooks"
                value={http.data.url}
                onChange={(e) => http.setData('url', e.target.value)}
                error={http.errors.url}
            />
            <fieldset className="space-y-2 text-sm">
                <legend className="mb-1 font-medium text-slate-700">
                    Events
                </legend>
                {events.map((event) => (
                    <label key={event} className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            name={event}
                            checked={http.data.events.includes(event)}
                            onChange={(e) => toggle(event, e.target.checked)}
                        />
                        {event}
                    </label>
                ))}
                {eventsError && (
                    <p role="alert" className="text-red-600">
                        {eventsError}
                    </p>
                )}
            </fieldset>
            <label className="flex items-center gap-2 text-sm font-medium text-slate-700">
                <input
                    type="checkbox"
                    name="is_active"
                    checked={http.data.is_active}
                    onChange={(e) =>
                        http.setData('is_active', e.target.checked)
                    }
                />
                Active
            </label>
            <TextField
                label={
                    endpoint
                        ? 'New secret (empty keeps the current one)'
                        : 'Secret (empty generates one)'
                }
                name="secret"
                autoComplete="off"
                minLength={16}
                maxLength={255}
                value={http.data.secret}
                onChange={(e) => http.setData('secret', e.target.value)}
                error={http.errors.secret}
            />
        </FormModal>
    );
}
