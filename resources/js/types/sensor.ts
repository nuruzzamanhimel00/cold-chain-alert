export type Sensor = {
    id: number;
    /** The ID the device sends with its readings. */
    sensor_id: string;
    name: string;
    location: string;
    unit: string;
    offline_after_minutes: number;
};
