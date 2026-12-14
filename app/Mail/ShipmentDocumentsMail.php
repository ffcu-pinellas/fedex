<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Transactional e-mail carrying the shipment PDFs (label, receipt and tracking
 * summary) as real attachments.
 *
 * The body is rendered by MailerService::render() so the editable email
 * templates stay the single source of copy, while the transport is the regular
 * Laravel mailer (same one MailerService::sendSmtp uses).
 */
class ShipmentDocumentsMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, array{data:string, name:string}>  $documents  PDF bytes keyed by document key
     */
    public function __construct(
        public string $subjectLine,
        public string $bodyHtml,
        public array $documents,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        // The service normally passes an already-branded body; branded() checks
        // the wrapper marker, so constructing this Mailable with a raw body is
        // also safe and the FedEx header/footer is never duplicated.
        return new Content(htmlString: app(\App\Services\MailerService::class)->branded($this->bodyHtml, $this->subjectLine));
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $attachments = [];
        foreach ($this->documents as $document) {
            $attachments[] = Attachment::fromData(fn () => (string) ($document['data'] ?? ''), (string) ($document['name'] ?? 'document.pdf'))
                ->withMime('application/pdf');
        }

        return $attachments;
    }
}
