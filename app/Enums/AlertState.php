<?php

namespace App\Enums;

/**
 * The state of an alert rule. An alert in the history is either alerting or
 * resolved; only a rule that never alerted is OK.
 */
enum AlertState: string
{
    case Ok = 'OK';
    case Alerting = 'ALERTING';
    case Resolved = 'RESOLVED';
}
