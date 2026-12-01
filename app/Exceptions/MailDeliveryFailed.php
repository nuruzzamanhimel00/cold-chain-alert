<?php

namespace App\Exceptions;

use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * An email could not be sent. The message is safe to show and to log.
 */
class MailDeliveryFailed extends RuntimeException
{
    /**
     * The mail server's own message can contain the user name, so it is replaced
     * and deliberately not kept as the previous exception.
     */
    public static function because(TransportExceptionInterface $exception): self
    {
        return new self(match (true) {
            str_contains($exception->getMessage(), 'authenticate'),
            in_array($exception->getCode(), [530, 534, 535], true) => 'The mail server did not accept the user name and password.',
            $exception instanceof UnexpectedResponseException => 'The mail server refused the message.',
            default => 'Could not connect to the mail server. Check the host, port and encryption.',
        });
    }
}
