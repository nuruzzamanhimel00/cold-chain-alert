<?php

namespace App\Enums;

/**
 * The events an endpoint can subscribe to.
 */
enum WebhookEvent: string
{
    case AlertTriggered = 'alert.triggered';
    case AlertResolved = 'alert.resolved';
    case SensorOffline = 'sensor.offline';
}
