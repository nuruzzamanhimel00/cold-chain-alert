export type AlertState = 'OK' | 'ALERTING' | 'RESOLVED';

/** A rule's limit, such as "above 8 for 10 minutes". */
export type AlertCondition = {
    operator: '>' | '<';
    threshold: number;
    /** 0 alerts on the first bad reading. */
    duration_minutes: number;
};

export type AlertRule = AlertCondition & {
    id: number;
    state: AlertState;
};

/** One period in which a rule was broken, with the condition of that time. */
export type Alert = AlertCondition & {
    id: number;
    state: Exclude<AlertState, 'OK'>;
    started_at: string;
    triggered_at: string;
    ended_at: string | null;
    trigger_value: number;
    rule_id: number;
    sensor: {
        id: number;
        sensor_id: string;
        name: string;
        unit: string;
    };
};
