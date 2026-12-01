import { Head, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ApiKeyModal } from '@/components/api-key-modal';
import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { Feedback } from '@/components/feedback';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { ReadingsModal } from '@/components/readings-modal';
import { RowActions } from '@/components/row-actions';
import { RulesModal } from '@/components/rules-modal';
import { SensorAlerts } from '@/components/sensor-alerts';
import { SensorFormModal } from '@/components/sensor-form-modal';
import { SensorStatus } from '@/components/sensor-status';
import { useDateTime } from '@/hooks/use-date-time';
import { useResourceList } from '@/hooks/use-resource-list';
import { destroy, index } from '@/routes/api/sensors';
import type { Sensor } from '@/types';

const REFRESH_MILLISECONDS = 5000;

export default function SensorsIndex() {
    const { auth } = usePage().props;
    const formatDateTime = useDateTime();
    const canManage = auth.user.role === 'owner';
    const sensors = useResourceList<Sensor>((page) =>
        index({ query: { page } }),
    );
    // `null` creates a new sensor, `undefined` means the form is closed.
    const [editing, setEditing] = useState<Sensor | null>();
    const [viewing, setViewing] = useState<Sensor>();
    const [rulesOf, setRulesOf] = useState<Sensor>();
    const [showingApiKey, setShowingApiKey] = useState(false);

    // New readings change the status, the countdown and the alert state. A
    // failed request stops the refresh, so an error is never repeated.
    useEffect(() => {
        if (sensors.loading || sensors.error) {
            return;
        }

        const timer = window.setInterval(() => {
            if (!document.hidden) {
                sensors.load(sensors.meta?.current_page);
            }
        }, REFRESH_MILLISECONDS);

        return () => window.clearInterval(timer);
    }, [sensors.loading, sensors.error]);

    function openForm(sensor: Sensor | null) {
        sensors.clearNotice();
        setEditing(sensor);
    }

    function saved(sensor: Sensor) {
        setEditing(undefined);
        sensors.succeeded(`${sensor.name} was saved.`);
    }

    return (
        <>
            <Head title="Sensors" />
            <PageHeader title="Sensors">
                <Button
                    type="button"
                    variant="secondary"
                    disabled={sensors.loading}
                    onClick={() => sensors.load(sensors.meta?.current_page)}
                >
                    Refresh
                </Button>
                {canManage && (
                    <>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setShowingApiKey(true)}
                        >
                            API key
                        </Button>
                        <Button type="button" onClick={() => openForm(null)}>
                            Add sensor
                        </Button>
                    </>
                )}
            </PageHeader>
            <Feedback notice={sensors.notice} error={sensors.error} />

            <DataTable
                columns={[
                    'Sensor ID',
                    'Name',
                    'Location',
                    'Status',
                    'Latest reading',
                    'Offline after',
                    ...(canManage ? ['Alert'] : []),
                ]}
                items={sensors.items}
                emptyMessage="No sensors yet."
                failed={!!sensors.error}
                hasActions
                row={(sensor) => (
                    <>
                        <td className="font-mono whitespace-nowrap">
                            {sensor.sensor_id}
                        </td>
                        <td>{sensor.name}</td>
                        <td>{sensor.location}</td>
                        <td>
                            <SensorStatus status={sensor.status} />
                        </td>
                        <td className="whitespace-nowrap">
                            {sensor.latest_reading ? (
                                <>
                                    <span className="font-medium">
                                        {sensor.latest_reading.value}{' '}
                                        {sensor.unit}
                                    </span>
                                    <span className="block text-xs text-slate-500">
                                        {formatDateTime(
                                            sensor.latest_reading.recorded_at,
                                        )}
                                    </span>
                                </>
                            ) : (
                                <span className="text-slate-500">None yet</span>
                            )}
                        </td>
                        <td className="whitespace-nowrap">
                            {sensor.offline_after_minutes} min
                        </td>
                        {canManage && (
                            <td>
                                <SensorAlerts
                                    rules={sensor.alert_rules ?? []}
                                    unit={sensor.unit}
                                />
                            </td>
                        )}
                        <td>
                            <RowActions
                                onEdit={
                                    canManage
                                        ? () => openForm(sensor)
                                        : undefined
                                }
                                onDelete={
                                    canManage
                                        ? () =>
                                              sensors.remove(
                                                  sensor.name,
                                                  destroy(sensor.id),
                                              )
                                        : undefined
                                }
                                deleting={sensors.removing}
                            >
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setViewing(sensor)}
                                >
                                    Readings
                                </Button>
                                {canManage && (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        onClick={() => setRulesOf(sensor)}
                                    >
                                        Rules
                                    </Button>
                                )}
                            </RowActions>
                        </td>
                    </>
                )}
            />

            {sensors.meta && (
                <Pagination
                    meta={sensors.meta}
                    hasNext={sensors.hasNext}
                    disabled={sensors.loading}
                    onChange={sensors.load}
                />
            )}

            {editing !== undefined && (
                <SensorFormModal
                    sensor={editing}
                    onClose={() => setEditing(undefined)}
                    onSaved={saved}
                />
            )}
            {viewing && (
                <ReadingsModal
                    sensor={viewing}
                    onClose={() => setViewing(undefined)}
                />
            )}
            {rulesOf && (
                <RulesModal
                    sensor={rulesOf}
                    onClose={() => setRulesOf(undefined)}
                />
            )}
            {showingApiKey && (
                <ApiKeyModal onClose={() => setShowingApiKey(false)} />
            )}
        </>
    );
}
