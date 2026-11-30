export type WebhookEventType =
    | 'alert.triggered'
    | 'alert.resolved'
    | 'sensor.offline';

export type WebhookEndpoint = {
    id: number;
    url: string;
    events: WebhookEventType[];
    is_active: boolean;
    /** Only in the response that creates the endpoint. */
    secret?: string;
};

export type DeliveryStatus = 'pending' | 'delivered' | 'failed';

export type DeliveryAttempt = {
    attempt: number;
    status: Exclude<DeliveryStatus, 'pending'>;
    /** Null when no response arrived. */
    response_code: number | null;
    error: string | null;
    next_retry_at: string | null;
    attempted_at: string;
};

export type Delivery = {
    id: number;
    event_id: string;
    event_type: WebhookEventType;
    status: DeliveryStatus;
    attempt_count: number;
    next_retry_at: string | null;
    delivered_at: string | null;
    created_at: string;
    endpoint: {
        id: number;
        url: string;
        is_deleted: boolean;
    };
    attempts: DeliveryAttempt[];
};
