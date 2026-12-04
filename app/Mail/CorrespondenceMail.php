<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CorrespondenceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $mailSubject,
        public string $bodyText,
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public ?string $attachmentLocalPath = null,
        public ?string $attachmentName = null
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.correspondence',
        );
    }

    public function attachments(): array
    {
        if ($this->attachmentLocalPath && file_exists($this->attachmentLocalPath)) {
            return [
                \Illuminate\Mail\Mailables\Attachment::fromPath($this->attachmentLocalPath)
                    ->as($this->attachmentName ?? 'surat.pdf')
                    ->withMime('application/pdf'),
            ];
        }

        return [];
    }
}
