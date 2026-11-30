import { FormModal } from '@/components/form-modal';
import { TextField } from '@/components/text-field';
import { useApi } from '@/hooks/use-api';
import { store, update } from '@/routes/api/sensors';
import type { Sensor } from '@/types';

type SensorForm = {
    sensor_id: string;
    name: string;
    location: string;
    unit: string;
    offline_after_minutes: string;
};

type SensorFormModalProps = {
    /** The sensor being edited, or null to create a new one. */
    sensor: Sensor | null;
    onClose: () => void;
    onSaved: (sensor: Sensor) => void;
};

export function SensorFormModal({
    sensor,
    onClose,
    onSaved,
}: SensorFormModalProps) {
    const { http, failure, send } = useApi<SensorForm, { data: Sensor }>({
        sensor_id: sensor?.sensor_id ?? '',
        name: sensor?.name ?? '',
        location: sensor?.location ?? '',
        unit: sensor?.unit ?? '°C',
        offline_after_minutes: String(sensor?.offline_after_minutes ?? 15),
    });

    return (
        <FormModal
            title={sensor ? 'Edit sensor' : 'Add sensor'}
            processing={http.processing}
            failure={failure}
            onClose={onClose}
            onSubmit={() =>
                send(sensor ? update(sensor.id) : store(), ({ data }) =>
                    onSaved(data),
                )
            }
        >
            <TextField
                label="Sensor ID"
                name="sensor_id"
                required
                maxLength={100}
                placeholder="fridge-01"
                value={http.data.sensor_id}
                onChange={(e) => http.setData('sensor_id', e.target.value)}
                error={http.errors.sensor_id}
            />
            <TextField
                label="Name"
                name="name"
                required
                value={http.data.name}
                onChange={(e) => http.setData('name', e.target.value)}
                error={http.errors.name}
            />
            <TextField
                label="Location"
                name="location"
                required
                value={http.data.location}
                onChange={(e) => http.setData('location', e.target.value)}
                error={http.errors.location}
            />
            <TextField
                label="Unit"
                name="unit"
                maxLength={20}
                value={http.data.unit}
                onChange={(e) => http.setData('unit', e.target.value)}
                error={http.errors.unit}
            />
            <TextField
                label="Offline after (minutes)"
                name="offline_after_minutes"
                type="number"
                required
                min={1}
                max={10080}
                value={http.data.offline_after_minutes}
                onChange={(e) =>
                    http.setData('offline_after_minutes', e.target.value)
                }
                error={http.errors.offline_after_minutes}
            />
        </FormModal>
    );
}
