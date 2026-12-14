<?php

namespace App\Mail;

use App\Services\MailerService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tracking-lifecycle e-mail (picked up / in transit / out for delivery /
 * delivered, plus admin test notifications).
 *
 * The body is already fully rendered + branded by TrackingNotificationService
 * (FedEx wrapper, tracking CTA, unsubscribe / claims links) so it is sent as an
 * HTML string; a real Mailable is used so the POD photo can ride along as a
 * proper attachment. MailerService::branded() is idempotent, so the body is
 * never wrapped twice.
 */
class TrackingNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{data:string, name:string, mime?:string}>  $attachmentData
     */
    public function __construct(
        public string $subjectLine,
        public string $bodyHtml,
        public array $attachmentData = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(htmlString: app(MailerService::class)->branded($this->bodyHtml, $this->subjectLine));
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $attachments = [];
        foreach ($this->attachmentData as $file) {
            $data = (string) ($file['data'] ?? '');
            $name = (string) ($file['name'] ?? 'attachment');
            if ($data === '') {
                continue;
            }
            $attachments[] = Attachment::fromData(fn () => $data, $name)
                ->withMime((string) ($file['mime'] ?? 'application/octet-stream'));
        }

        return $attachments;
    }
}
