<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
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
     *   link: ?string,
     *   from_address?: string,
     *   from_name?: string
     * }  $payload
     */
    public function __construct(
        public readonly array $payload,
    ) {}

    public function envelope(): Envelope
    {
        $fromAddress = trim((string) ($this->payload['from_address'] ?? ''));
        $fromName = trim((string) ($this->payload['from_name'] ?? 'SEO-OPS'));

        if ($fromAddress !== '' && filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            return new Envelope(
                from: new Address($fromAddress, $fromName !== '' ? $fromName : 'SEO-OPS'),
                subject: $this->payload['subject'],
            );
        }

        return new Envelope(
            subject: $this->payload['subject'],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.operational-notification',
            with: [
                'title' => $this->payload['title'],
                // Do not pass "message" — Laravel mail views reserve $message as Illuminate\Mail\Message.
                'bodyText' => $this->payload['message'],
                'website' => $this->payload['website'],
                'status' => $this->payload['status'],
                'occurredAt' => $this->payload['occurred_at'],
                'link' => $this->payload['link'],
            ],
        );
    }
}
