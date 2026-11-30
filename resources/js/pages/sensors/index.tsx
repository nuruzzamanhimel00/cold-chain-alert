import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ApiKeyModal } from '@/components/api-key-modal';
import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { Feedback } from '@/components/feedback';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowActions } from '@/components/row-actions';
import { SensorFormModal } from '@/components/sensor-form-modal';
import { useResourceList } from '@/hooks/use-resource-list';
import { destroy, index } from '@/routes/api/sensors';
import type { Sensor } from '@/types';

export default function SensorsIndex() {
    const { auth } = usePage().props;
    const canManage = auth.user.role === 'owner';
    const sensors = useResourceList<Sensor>((page) =>
        index({ query: { page } }),
    );
    // `null` creates a new sensor, `undefined` means the form is closed.
    const [editing, setEditing] = useState<Sensor | null>();
    const [showingApiKey, setShowingApiKey] = useState(false);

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
                    'Unit',
                    'Offline after',
                ]}
                items={sensors.items}
                emptyMessage="No sensors yet."
                failed={!!sensors.error}
                hasActions={canManage}
                row={(sensor) => (
                    <>
                        <td className="font-mono whitespace-nowrap">
                            {sensor.sensor_id}
                        </td>
                        <td>{sensor.name}</td>
                        <td>{sensor.location}</td>
                        <td>{sensor.unit}</td>
                        <td>{sensor.offline_after_minutes} min</td>
                        {canManage && (
                            <td>
                                <RowActions
                                    onEdit={() => openForm(sensor)}
                                    onDelete={() =>
                                        sensors.remove(
                                            sensor.name,
                                            destroy(sensor.id),
                                        )
                                    }
                                    deleting={sensors.removing}
                                />
                            </td>
                        )}
                    </>
                )}
            />

            {sensors.meta && (
                <Pagination
                    meta={sensors.meta}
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
            {showingApiKey && (
                <ApiKeyModal onClose={() => setShowingApiKey(false)} />
            )}
        </>
    );
}
