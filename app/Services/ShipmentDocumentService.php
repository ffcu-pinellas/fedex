<?php

namespace App\Services;

use App\Mail\ShipmentDocumentsMail;
use App\Models\EmailLog;
use App\Models\Shipment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Single place that turns a shipment into its printable documents and delivers
 * them by e-mail or to the Telegram operations chat.
 *
 * Documents (all hand-built by PdfLabelService, no external packages):
 *  - label           FedEx-Label-<TRK>.pdf
 *  - receipt         FedEx-Receipt-<TRK>.pdf
 *  - summary         FedEx-Tracking-Summary-<TRK>.pdf
 */
class ShipmentDocumentService
{
    public const DOCUMENTS = ['label', 'receipt', 'summary'];

    /** Prefix for the temporary files handed to the Telegram Bot API. */
    private const TEMP_PREFIX = 'shipment-docs-';

    public function __construct(private PdfLabelService $pdf) {}

    /**
     * Render every shipment document in memory.
     *
     * @return array<string, array{data:string, name:string, caption:string, label:string}>
     */
    public function documents(Shipment $shipment): array
    {
        $shipment->loadMissing(['service', 'events']);
        $tracking = (string) $shipment->tracking_number;

        return [
            'label' => [
                'data' => $shipment->isMultiPiece() ? $this->pdf->labelPdfMulti($shipment) : $this->pdf->labelPdf($shipment),
                'name' => 'FedEx-Label-' . $tracking . '.pdf',
                'caption' => 'FedEx shipping label',
                'label' => 'Shipping label',
            ],
            'receipt' => [
                'data' => $this->pdf->receiptPdf($shipment),
                'name' => 'FedEx-Receipt-' . $tracking . '.pdf',
                'caption' => 'FedEx shipping receipt',
                'label' => 'Shipping receipt',
            ],
            'summary' => [
                'data' => $this->pdf->trackingSummaryPdf($shipment),
                'name' => 'FedEx-Tracking-Summary-' . $tracking . '.pdf',
                'caption' => 'FedEx tracking summary',
                'label' => 'Tracking summary',
            ],
        ];
    }

    /**
     * Write the requested documents to temporary files (used by the Telegram
     * Bot API, which needs a stream/path for upload). The caller owns the files
     * and must call cleanup() when finished.
     *
     * @param  string[]  $keys
     * @return array<string, string> key => absolute path
     */
    public function writeTempFiles(Shipment $shipment, array $keys = self::DOCUMENTS): array
    {
        $dir = storage_path('app/tmp');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (! is_dir($dir)) {
            return [];
        }

        $paths = [];
        foreach ($this->documents($shipment) as $key => $document) {
            if (! in_array($key, $keys, true)) {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . self::TEMP_PREFIX . $shipment->getKey() . '-' . $key . '-' . Str::lower(Str::random(8)) . '.pdf';
            if (@file_put_contents($path, $document['data']) !== false) {
                $paths[$key] = $path;
            }
        }

        return $paths;
    }

    /** Delete temporary files created by writeTempFiles(); never throws. */
    public function cleanup(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
        }
    }

    /** Best e-mail address for the shipment's customer (owner first, then guest fields). */
    public function recipientEmail(Shipment $shipment): ?string
    {
        $candidates = [
            $shipment->user?->email,
            $shipment->guest_email,
            $shipment->sender_email,
            $shipment->recipient_email,
        ];
        foreach ($candidates as $candidate) {
            $email = mb_strtolower(trim((string) $candidate));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }

    /**
     * E-mail the PDF documents to the shipment owner or guest address.
     *
     * Uses the MailerService template renderer for the copy and the regular
     * Laravel transport (the same one MailerService uses), then records an
     * EmailLog row so the send is visible in the admin e-mail log.
     *
     * @param  string[]  $keys
     * @return string|null recipient address on success, null when nothing was sent
     */
    public function emailDocuments(Shipment $shipment, ?string $to = null, array $keys = self::DOCUMENTS): ?string
    {
        $recipient = mb_strtolower(trim((string) ($to ?: $this->recipientEmail($shipment))));
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $documents = array_filter(
            $this->documents($shipment),
            fn (string $key) => in_array($key, $keys, true),
            ARRAY_FILTER_USE_KEY
        );
        if ($documents === []) {
            return null;
        }

        $mailer = app(MailerService::class);
        [$subject, $body] = $mailer->render('shipment_created', [
            'name' => (string) ($shipment->user?->name ?? $shipment->recipient_name ?? ''),
            'recipient_name' => (string) $shipment->recipient_name,
            'tracking_number' => (string) $shipment->tracking_number,
            'service' => (string) ($shipment->service?->name ?? ''),
            'route' => $shipment->routeSummary(),
        ]);
        $body .= '<p>Attached to this e-mail: '
            . implode(', ', array_map(fn (array $document) => e($document['label']), $documents))
            . ' (PDF).</p><p>Track this shipment: <a href="' . e(url('/portal/track?number=' . $shipment->tracking_number)) . '">'
            . e((string) $shipment->tracking_number) . '</a></p>';

        // Wrap the full message in the shared FedEx e-mail layout before it is
        // handed to the Mailable (which also checks the marker, so no double wrap).
        $body = $mailer->branded($body, $subject);

        $log = EmailLog::create([
            'template_code' => 'shipment_documents',
            'recipient' => $recipient,
            'subject' => $subject,
            'status' => 'queued',
            'token' => Str::random(48),
        ]);
        try {
            $log->forceFill(['body_html' => $body])->save();
        } catch (\Throwable) {
            // body_html column missing on an old install: still send the documents.
        }

        try {
            Mail::to($recipient)->send(new ShipmentDocumentsMail($subject, $body, $documents));
            if ($log->exists) {
                $log->forceFill(['status' => 'sent', 'error' => null])->save();
            }

            return $recipient;
        } catch (\Throwable $e) {
            if ($log->exists) {
                $log->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250)])->save();
            }
            Log::warning('shipment documents e-mail failed', [
                'shipment_id' => $shipment->getKey(),
                'error' => Str::limit($e->getMessage(), 200),
            ]);

            return null;
        }
    }

    /**
     * Push every PDF to the Telegram operations chat (or a specific chat id).
     * Each document is captioned with its kind plus the tracking number.
     *
     * @param  string[]  $keys
     * @return int number of documents successfully sent
     */
    public function sendToTelegram(Shipment $shipment, ?string $chatId = null, array $keys = self::DOCUMENTS): int
    {
        $telegram = app(TelegramService::class);
        if (! $telegram->enabled()) {
            return 0;
        }

        $documents = array_filter(
            $this->documents($shipment),
            fn (string $key) => in_array($key, $keys, true),
            ARRAY_FILTER_USE_KEY
        );
        $paths = $this->writeTempFiles($shipment, array_keys($documents));
        if ($paths === []) {
            return 0;
        }

        $sent = 0;
        try {
            foreach ($documents as $key => $document) {
                if (! isset($paths[$key])) {
                    continue;
                }
                $caption = $document['caption'] . ' · ' . $shipment->tracking_number
                    . "\n" . $shipment->routeSummary();
                if ($telegram->sendDocument($paths[$key], $caption, $chatId)) {
                    $sent++;
                }
            }
        } finally {
            $this->cleanup($paths);
        }

        return $sent;
    }
}
