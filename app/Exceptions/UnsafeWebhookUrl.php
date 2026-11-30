<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A webhook URL the application must not send requests to. The message is safe
 * to show to users.
 */
class UnsafeWebhookUrl extends RuntimeException {}
