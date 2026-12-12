<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\ShipmentTemplate;
use Illuminate\Http\Request;

class TemplateController extends Controller
{
    public function index(Request $request)
    {
        return view('user.templates.index', [
            'templates' => $request->user()->templates()->get(),
        ]);
    }

    /** Save an existing shipment as a template ("ship again" building block). */
    public function storeFromShipment(Request $request, Shipment $shipment)
    {
        abort_unless($shipment->user_id === $request->user()->id || $request->user()->isStaff(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $fields = ['service_id', 'sender_name', 'sender_address', 'sender_city', 'sender_state', 'sender_postal', 'sender_country', 'sender_phone', 'sender_email', 'recipient_name', 'recipient_address', 'recipient_city', 'recipient_state', 'recipient_postal', 'recipient_country', 'recipient_phone', 'recipient_email', 'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'packages', 'declared_value', 'cod_amount', 'insurance_amount', 'contents_type', 'billing_ref_po', 'billing_ref_dept', 'billing_ref_invoice'];
        $payload = [];
        foreach ($fields as $f) $payload[$f] = $shipment->{$f};
        ShipmentTemplate::create(['user_id' => $request->user()->id, 'name' => $data['name'], 'payload' => $payload]);
        AuditLog::record('shipment_template.saved', $shipment, ['name' => $data['name']]);
        return back()->with('success', 'Saved as template “' . $data['name'] . '”. Reuse it from Templates or Rate & Ship.');
    }

    public function destroy(Request $request, ShipmentTemplate $template)
    {
        abort_unless($template->user_id === $request->user()->id, 403);
        $template->delete();
        return back()->with('success', 'Template deleted.');
    }
}
