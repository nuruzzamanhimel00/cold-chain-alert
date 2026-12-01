import type { AlertRule } from './alert';

export type SensorAlertRule = AlertRule & {
    /** Set while readings break the rule and the alert is not yet raised. */
    seconds_until_alert: number | null;
};

export type Reading = {
    id: number;
    value: number;
    /** When the sensor took the reading, in ISO 8601 (UTC). */
    recorded_at: string;
};

export type Sensor = {
    id: number;
    /** The ID the device sends with its readings. */
    sensor_id: string;
    name: string;
    location: string;
    unit: string;
    offline_after_minutes: number;
    status: 'online' | 'offline';
    latest_reading: Pick<Reading, 'value' | 'recorded_at'> | null;
    /** Only in the sensor list of an owner. */
    alert_rules?: SensorAlertRule[];
};
