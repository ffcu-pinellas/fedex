<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\PaymentCapture;
use App\Models\Shipment;
use App\Services\PdfLabelService;
use Illuminate\Http\Request;

class PdfController extends Controller
{
    private function authorizeShipment(Request $request, Shipment $shipment): void
    {
        $user = $request->user();
        if ($user && ($user->isStaff() || $shipment->user_id === $user->id)) return;
        if (session('guest_shipment_' . $shipment->id)) return;
        // Guest convenience: matching receipt email(s) on the shipment.
        $email = mb_strtolower(trim((string) ($request->query('email') ?: '')));
        if ($email !== '' && in_array($email, array_map(fn ($e) => mb_strtolower((string) $e), array_filter([$shipment->guest_email, $shipment->sender_email, $shipment->recipient_email])), true)) return;
        abort(403, 'Please sign in, or open this link from the browser where you created the shipment.');
    }

    public function label(Request $request, Shipment $shipment)
    {
        abort_unless(\App\Models\Setting::getValue('pdf_labels_enabled', '1') === '1', 404);
        $this->authorizeShipment($request, $shipment);
        $svc = app(PdfLabelService::class);
        $suffix = '';
        if ($request->query('pieces') === 'all' && $shipment->isMultiPiece()) {
            $pdf = $svc->labelPdfMulti($shipment);
            $suffix = '-all' . $shipment->pieceCount() . 'pieces';
        } elseif ($request->filled('piece') && $shipment->isMultiPiece()) {
            $n = max(1, min($shipment->pieceCount(), (int) $request->query('piece')));
            $pdf = $svc->labelPdf($shipment, $n, $shipment->pieceCount(), $shipment->piece($n));
            $suffix = '-piece' . $n . 'of' . $shipment->pieceCount();
        } else {
            $pdf = $svc->labelPdf($shipment);
        }
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="FedEx-Label-' . $shipment->tracking_number . $suffix . '.pdf"',
        ]);
    }

    public function receipt(Request $request, Shipment $shipment)
    {
        abort_unless(\App\Models\Setting::getValue('pdf_labels_enabled', '1') === '1', 404);
        $this->authorizeShipment($request, $shipment);
        $payment = PaymentCapture::where('shipment_id', $shipment->id)->latest()->first();
        $pdf = app(PdfLabelService::class)->receiptPdf($shipment, $payment);
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="FedEx-Receipt-' . $shipment->tracking_number . '.pdf"',
        ]);
    }
}
