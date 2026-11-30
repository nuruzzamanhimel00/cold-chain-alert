import { Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { SubmitEvent } from 'react';
import { AlertStateBadge } from '@/components/alert-state-badge';
import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { Feedback } from '@/components/feedback';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SelectField } from '@/components/select-field';
import { TextField } from '@/components/text-field';
import { useResourceList } from '@/hooks/use-resource-list';
import { describeCondition, formatDateTime } from '@/lib/utils';
import { index } from '@/routes/api/alerts';
import type { Alert } from '@/types';

const noFilters = { from: '', to: '', sensor_id: '', state: '' };

type Filters = typeof noFilters;

/** The query of the filters that are filled in. */
function toQuery({ from, to, sensor_id, state }: Filters) {
    // Whole days in the viewer's time zone.
    const instant = (date: string, time: string) =>
        date ? new Date(`${date}T${time}`).toISOString() : undefined;

    return {
        from: instant(from, '00:00:00'),
        to: instant(to, '23:59:59'),
        sensor_id: sensor_id.trim() || undefined,
        state: state || undefined,
    };
}

export default function AlertsIndex() {
    const [filters, setFilters] = useState(noFilters);
    // Paging keeps the applied filters while the inputs are being changed.
    const applied = useRef(noFilters);
    const alerts = useResourceList<Alert>((page) =>
        index({ query: { page, ...toQuery(applied.current) } }),
    );

    function apply(next: Filters) {
        setFilters(next);
        applied.current = next;
        alerts.load();
    }

    function submit(event: SubmitEvent) {
        event.preventDefault();
        apply(filters);
    }

    function change(name: keyof Filters, value: string) {
        setFilters({ ...filters, [name]: value });
    }

    return (
        <>
            <Head title="Alerts" />
            <PageHeader title="Alert history">
                <Button
                    type="button"
                    variant="secondary"
                    disabled={alerts.loading}
                    onClick={() => alerts.load(alerts.meta?.current_page)}
                >
                    Refresh
                </Button>
            </PageHeader>

            <form
                onSubmit={submit}
                className="mt-4 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-5"
            >
                <TextField
                    label="From"
                    name="from"
                    type="date"
                    value={filters.from}
                    onChange={(e) => change('from', e.target.value)}
                />
                <TextField
                    label="To"
                    name="to"
                    type="date"
                    value={filters.to}
                    onChange={(e) => change('to', e.target.value)}
                />
                <TextField
                    label="Sensor ID"
                    name="sensor_id"
                    maxLength={100}
                    value={filters.sensor_id}
                    onChange={(e) => change('sensor_id', e.target.value)}
                />
                <SelectField
                    label="State"
                    name="state"
                    value={filters.state}
                    onChange={(e) => change('state', e.target.value)}
                >
                    <option value="">All</option>
                    <option value="ALERTING">ALERTING</option>
                    <option value="RESOLVED">RESOLVED</option>
                </SelectField>
                <div className="flex gap-2">
                    <Button type="submit" disabled={alerts.loading}>
                        Filter
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        disabled={alerts.loading}
                        onClick={() => apply(noFilters)}
                    >
                        Clear
                    </Button>
                </div>
            </form>
            <Feedback error={alerts.error} />

            <DataTable
                columns={[
                    'Sensor',
                    'Rule',
                    'State',
                    'Started',
                    'Ended',
                    'Trigger value',
                ]}
                items={alerts.items}
                emptyMessage="No alerts found."
                failed={!!alerts.error}
                row={(alert) => (
                    <>
                        <td>
                            {alert.sensor.name}
                            <span className="block font-mono text-xs whitespace-nowrap text-slate-500">
                                {alert.sensor.sensor_id}
                            </span>
                        </td>
                        <td>{describeCondition(alert, alert.sensor.unit)}</td>
                        <td>
                            <AlertStateBadge state={alert.state} />
                        </td>
                        <td className="whitespace-nowrap">
                            {formatDateTime(alert.started_at)}
                        </td>
                        <td className="whitespace-nowrap">
                            {alert.ended_at ? (
                                formatDateTime(alert.ended_at)
                            ) : (
                                <span className="text-slate-500">Ongoing</span>
                            )}
                        </td>
                        <td className="whitespace-nowrap">
                            <span className="font-medium">
                                {alert.trigger_value} {alert.sensor.unit}
                            </span>
                            <span className="block text-xs text-slate-500">
                                at {formatDateTime(alert.triggered_at)}
                            </span>
                        </td>
                    </>
                )}
            />

            {alerts.meta && (
                <Pagination
                    meta={alerts.meta}
                    hasNext={alerts.hasNext}
                    disabled={alerts.loading}
                    onChange={alerts.load}
                />
            )}
        </>
    );
}
