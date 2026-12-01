<?php

namespace App\Enums;

enum SmtpEncryption: string
{
    /** Encrypted from the first byte, usually on port 465. */
    case Tls = 'tls';
    /** A plain connection that must switch to TLS, usually on port 587. */
    case StartTls = 'starttls';
    /** Only for a mail server on the developer's own machine. */
    case None = 'none';
}
