<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class OperationalNotificationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array{
     *   subject: string,
     *   title: string,
     *   message: string,
     *   website: string,
     *   status: string,
     *   occurred_at: string,
     *   link: ?string
     * }  $payload
     */
    public function __construct(
        public readonly array $payload,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->payload['subject'],
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.operational-notification',
            with: [
                'title' => $this->payload['title'],
                'message' => $this->payload['message'],
                'website' => $this->payload['website'],
                'status' => $this->payload['status'],
                'occurredAt' => $this->payload['occurred_at'],
                'link' => $this->payload['link'],
            ],
        );
    }
}
