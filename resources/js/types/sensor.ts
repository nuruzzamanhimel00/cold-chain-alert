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
};
