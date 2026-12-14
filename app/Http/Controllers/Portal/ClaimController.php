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
            return redirect('/portal/support')->with('error', __('flash.claims_disabled'));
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
        return $target->with('success', __('flash.claim_submitted', ['id' => $claim->id, 'email' => $data['email']]));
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
        $claims = $this->myClaimsQuery($user)->with(['shipment.service'])->latest()->paginate(15);
        $stats = [
            'open' => $this->myClaimsQuery($user)->whereIn('status', ['open', 'in_review'])->count(),
            'resolved' => $this->myClaimsQuery($user)->whereIn('status', ['approved', 'paid', 'closed'])->count(),
            'total' => $this->myClaimsQuery($user)->count(),
        ];
        return view('user.claims.index', ['claims' => $claims, 'stats' => $stats]);
    }

    /** Claims the signed-in customer may see: own, their shipments, or ones tied to their e-mail. */
    private function myClaimsQuery(\App\Models\User $user)
    {
        $like = '%(' . addcslashes((string) $user->email, '%_\\') . ')%';
        return Claim::query()->where(function ($w) use ($user, $like) {
            $w->where('user_id', $user->id)
                ->orWhereHas('shipment', fn ($q) => $q->where('user_id', $user->id)->orWhere('recipient_email', $user->email))
                ->orWhereHas('messages', fn ($q) => $q->where('body', 'like', $like));
        });
    }

    public function show(Request $request, Claim $claim)
    {
        $user = $request->user();
        $like = '%(' . addcslashes((string) $user->email, '%_\\') . ')%';
        abort_unless($claim->user_id === $user->id
            || $user->isStaff()
            || ($claim->shipment && $claim->shipment->user_id === $user->id)
            || $claim->messages()->where('body', 'like', $like)->exists(), 403);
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
        // Re-open only closed claims; decided claims keep their outcome but stay conversational.
        if ($claim->status === 'closed') {
            $claim->update(['status' => 'open', 'decided_by' => null, 'decided_at' => null]);
        }
        AuditLog::record('claim.reply', $claim, ['reference' => 'CL-' . $claim->id], $request->user());
        return back()->with('success', __('flash.claim_reply_added', ['id' => $claim->id]));
    }
}
