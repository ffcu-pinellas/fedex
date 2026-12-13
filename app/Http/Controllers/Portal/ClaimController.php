<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\ClaimMessage;
use App\Models\Shipment;
use App\Models\Setting;
use App\Services\TrackingNumberService;
use Illuminate\Http\Request;

class ClaimController extends Controller
{
    /** Public claim form (also used from the FedEx header “File a Claim”). */
    public function create(Request $request)
    {
        if (Setting::getValue('claims_enabled', '1') !== '1') {
            return redirect('/portal/support')->with('error', 'Online claims are currently disabled. Please contact Customer Support.');
        }
        return view('public.claim-create', [
            'tracking' => (string) $request->query('number', ''),
            'user' => $request->user(),
        ]);
    }

    public function store(Request $request)
    {
        if (Setting::getValue('claims_enabled', '1') !== '1') {
            abort(403, 'Online claims are currently disabled.');
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:40'],
            'type' => ['required', 'in:delay,damage,loss,missing,other'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
        ]);
        $number = !empty($data['tracking_number']) ? TrackingNumberService::normalize($data['tracking_number']) : null;
        $shipment = $number ? Shipment::where('tracking_number', $number)->first() : null;
        $claim = Claim::create([
            'user_id' => $request->user()?->id,
            'shipment_id' => $shipment?->id,
            'tracking_number' => $number,
            'type' => $data['type'],
            'subject' => $data['subject'],
            'description' => $data['description'],
            'amount' => $data['amount'] ?? null,
            'status' => 'open',
        ]);
        ClaimMessage::create([
            'claim_id' => $claim->id,
            'sender_id' => $request->user()?->id,
            'sender_role' => $request->user() ? 'customer' : 'guest',
            'body' => $data['description'] . "\n\n— {$data['name']} ({$data['email']})",
        ]);
        AuditLog::record('claim.created', $claim, [
            'reference' => 'CL-' . $claim->id,
            'tracking_number' => $number,
            'type' => $data['type'],
            'amount' => $data['amount'],
        ], $request->user());
        try {
            app(\App\Services\NotifyService::class)->pushAdmins('claim_new', 'New claim CL-' . $claim->id . ': ' . $data['subject'], 'Type: ' . $data['type'] . ($claim->tracking_number ? ' · Tracking: ' . $claim->tracking_number : ''));
        } catch (\Throwable) {
        }
        session(['guest_claim_' . $claim->id => true]);
        $target = $request->user()
            ? redirect()->route('user.claims.show', $claim)
            : redirect('/portal/claims/' . $claim->id . '?filed=1');
        return $target->with('success', 'Your claim CL-' . $claim->id . ' has been submitted. We will email you updates at ' . $data['email'] . '.');
    }

    /** Guest receipt view for a just-filed claim (same browser session). */
    public function guestShow(Request $request, Claim $claim)
    {
        abort_unless(session('guest_claim_' . $claim->id) || ($request->user() && ($claim->user_id === $request->user()->id || $request->user()->isStaff())), 403);
        return view('public.claim-show', ['claim' => $claim->loadMissing(['messages', 'shipment.service'])]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $claims = Claim::where(function ($w) use ($user) {
            $w->where('user_id', $user->id)
                ->orWhereHas('messages', fn ($q) => $q->where('body', 'like', '%(' . $user->email . ')%'));
        })->latest()->paginate(15);
        return view('user.claims.index', ['claims' => $claims]);
    }

    public function show(Request $request, Claim $claim)
    {
        abort_unless($claim->user_id === $request->user()->id || $request->user()->isStaff()
            || $claim->messages()->where('body', 'like', '%(' . $request->user()->email . ')%')->exists(), 403);
        return view('user.claims.show', ['claim' => $claim->loadMissing(['messages.sender', 'shipment.service'])]);
    }

    public function reply(Request $request, Claim $claim)
    {
        abort_unless($claim->user_id === $request->user()->id || $request->user()->isStaff(), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        ClaimMessage::create([
            'claim_id' => $claim->id,
            'sender_id' => $request->user()->id,
            'sender_role' => 'customer',
            'body' => $data['body'],
        ]);
        if ($claim->status === 'closed') $claim->update(['status' => 'open']);
        AuditLog::record('claim.reply', $claim, ['reference' => 'CL-' . $claim->id], $request->user());
        return back()->with('success', 'Reply added to claim CL-' . $claim->id . '.');
    }
}
