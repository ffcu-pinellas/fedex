<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Shipment;
use App\Services\ShipmentDocumentService;
use App\Services\TelegramService;
use Illuminate\Http\Request;

/**
 * Admin-facing shipment documents: the label / receipt / tracking-summary PDFs
 * plus e-mail and Telegram delivery of the same files.
 *
 * Staff (admin + officer) already pass the ownership check in the portal PDF
 * controller (`PdfController::authorizeShipment` allows isStaff()); these admin
 * routes exist so the shipment detail screen can offer one-click downloads and
 * delivery actions without leaving the admin area.
 */
class ShipmentDocumentController extends Controller
{
    public function __construct(private ShipmentDocumentService $documents) {}

    public function label(Shipment $shipment)
    {
        return $this->pdfResponse($shipment, 'label');
    }

    public function receipt(Shipment $shipment)
    {
        return $this->pdfResponse($shipment, 'receipt');
    }

    public function summary(Shipment $shipment)
    {
        return $this->pdfResponse($shipment, 'summary');
    }

    /** E-mail label + receipt + tracking summary to the customer. */
    public function email(Request $request, Shipment $shipment)
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $recipient = $this->documents->emailDocuments($shipment, $data['email'] ?? null);
        if ($recipient === null) {
            return back()->with('error', __('flash.documents_email_failed'));
        }

        AuditLog::record('shipment.documents_emailed', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'email' => $recipient,
            'by' => $request->user()?->email,
        ]);

        return back()->with('success', __('flash.documents_emailed', ['email' => $recipient]));
    }

    /** Send label + receipt + tracking summary to the Telegram operations chat(s). */
    public function telegram(Request $request, Shipment $shipment)
    {
        if (! app(TelegramService::class)->enabled()) {
            return back()->with('error', __('flash.documents_telegram_failed'));
        }

        $sent = $this->documents->sendToTelegram($shipment);
        AuditLog::record('shipment.documents_telegram', $shipment, [
            'tracking_number' => $shipment->tracking_number,
            'documents_sent' => $sent,
            'by' => $request->user()?->email,
        ]);

        return $sent > 0
            ? back()->with('success', __('flash.documents_telegram_sent', ['count' => $sent]))
            : back()->with('error', __('flash.documents_telegram_failed'));
    }

    private function pdfResponse(Shipment $shipment, string $key)
    {
        abort_unless(Setting::getValue('pdf_labels_enabled', '1') === '1', 404);

        $document = $this->documents->documents($shipment)[$key] ?? null;
        abort_if($document === null, 404);

        return response($document['data'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $document['name'] . '"',
            'Content-Length' => (string) strlen($document['data']),
        ]);
    }
}
