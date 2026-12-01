<?php

namespace App\Enums;

enum AlertEmailType: string
{
    case Opened = 'opened';
    /** The value is still outside the limit while the alert is open. */
    case Reminder = 'reminder';
    case Resolved = 'resolved';
}
