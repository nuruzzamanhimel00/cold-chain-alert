<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Lets an owner check the company's mail settings.
 */
class TestMail extends Mailable
{
    /**
     * @param  array{name: string, contact_email: string|null, timezone: string}  $company
     */
    public function __construct(private array $company) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->company['contact_email'] === null ? [] : [new Address($this->company['contact_email'])],
            subject: "Test email from {$this->company['name']}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.test', text: 'mail.test-text', with: ['company' => $this->company]);
    }
}
