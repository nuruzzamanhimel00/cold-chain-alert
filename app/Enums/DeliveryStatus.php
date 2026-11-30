<?php

namespace App\Enums;

/**
 * The status of a delivery, and of a single attempt (delivered or failed).
 */
enum DeliveryStatus: string
{
    /** Waiting for its first attempt or for a retry. */
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';
}
