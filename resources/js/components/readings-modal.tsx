import { Button } from '@/components/button';
import { DataTable } from '@/components/data-table';
import { Feedback } from '@/components/feedback';
import { Modal } from '@/components/modal';
import { Pagination } from '@/components/pagination';
import { useDateTime } from '@/hooks/use-date-time';
import { useResourceList } from '@/hooks/use-resource-list';
import { index } from '@/routes/api/sensors/readings';
import type { Reading, Sensor } from '@/types';

/** The reading history of one sensor, newest first. */
export function ReadingsModal({
    sensor,
    onClose,
}: {
    sensor: Sensor;
    onClose: () => void;
}) {
    const formatDateTime = useDateTime();
    const readings = useResourceList<Reading>((page) =>
        index(sensor.id, { query: { page } }),
    );

    return (
        <Modal title={`Readings of ${sensor.name}`} onClose={onClose}>
            <Feedback error={readings.error} />
            <DataTable
                columns={['Time', 'Value']}
                items={readings.items}
                emptyMessage="No readings yet."
                failed={!!readings.error}
                row={(reading) => (
                    <>
                        <td>{formatDateTime(reading.recorded_at)}</td>
                        <td className="whitespace-nowrap">
                            {reading.value} {sensor.unit}
                        </td>
                    </>
                )}
            />

            {readings.meta && (
                <Pagination
                    meta={readings.meta}
                    hasNext={readings.hasNext}
                    disabled={readings.loading}
                    onChange={readings.load}
                />
            )}

            <div className="mt-4 flex justify-end">
                <Button type="button" variant="secondary" onClick={onClose}>
                    Close
                </Button>
            </div>
        </Modal>
    );
}
