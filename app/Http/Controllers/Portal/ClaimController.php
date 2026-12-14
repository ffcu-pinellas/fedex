<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ClaimMessage;
use App\Models\Shipment;
use App\Models\Setting;
use App\Services\TrackingNumberService;
use App\Support\EvidenceFile;
use App\Support\EvidenceUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ClaimController extends Controller
{
    /** Query-string reasons the tracking page (and old links) may send. */
    private const REASON_MAP = [
        'not_delivered' => 'not_delivered',
        'not-delivered' => 'not_delivered',
        'missing_package' => 'not_delivered',
        'delay' => 'delay',
        'delayed' => 'delay',
        'damage' => 'damage',
        'damaged' => 'damage',
        'loss' => 'loss',
        'lost' => 'loss',
        'missing' => 'missing',
        'missing_item' => 'missing',
        'other' => 'other',
    ];

    /** Public claim form (also used from the FedEx header “File a Claim”). */
    public function create(Request $request)
    {
        if (Setting::getValue('claims_enabled', '1') !== '1') {
            return redirect('/portal/support')->with('error', __('flash.claims_disabled'));
        }

        $tracking = trim((string) $request->query('tracking', $request->query('number', '')));
        if ($tracking !== '') {
            $tracking = TrackingNumberService::normalize($tracking);
        }
        $reason = strtolower(trim((string) $request->query('reason', $request->query('type', ''))));
        $type = self::REASON_MAP[$reason] ?? null;

        return view('public.claim-create', [
            'tracking' => $tracking,
            'type' => $type,
            'user' => $request->user(),
            'responseHours' => Claim::responseHours(),
            'paymentNote' => Claim::paymentNote(),
        ]);
    }

    public function store(Request $request)
    {
        if (Setting::getValue('claims_enabled', '1') !== '1') {
            abort(403, 'Online claims are currently disabled.');
        }
        $data = $request->validate(array_merge([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:40'],
            'type' => ['required', 'in:' . implode(',', array_keys(Claim::TYPES))],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
        ], EvidenceUpload::rules()));

        $number = ! empty($data['tracking_number']) ? TrackingNumberService::normalize($data['tracking_number']) : null;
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
        $stored = $this->storeEvidence($request, $claim, $request->user()?->id);

        AuditLog::record('claim.created', $claim, [
            'reference' => 'CL-' . $claim->id,
            'tracking_number' => $number,
            'type' => $data['type'],
            'amount' => $data['amount'] ?? null,
            'evidence' => $stored,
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
        // `/portal/claims/create` is matched by `/portal/claims/{claim}`; the
        // custom route binding returns an unsaved Claim, so delegate to create.
        if (! $claim->exists) {
            return $this->create($request);
        }
        abort_unless($this->canViewClaim($claim, $request), 403);
        $claim->loadMissing(['messages.sender', 'attachments.uploader', 'shipment.service']);

        return view('public.claim-show', [
            'claim' => $claim,
            'responseHours' => Claim::responseHours(),
            'paymentNote' => Claim::paymentNote(),
            'statusMessage' => Claim::statusMessage(),
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $claims = $this->myClaimsQuery($user)->with(['shipment.service'])->withCount('attachments')->latest()->paginate(15);
        $stats = [
            'open' => $this->myClaimsQuery($user)->whereIn('status', ['open', 'in_review', 'appealed'])->count(),
            'resolved' => $this->myClaimsQuery($user)->whereIn('status', ['approved', 'paid', 'closed'])->count(),
            'total' => $this->myClaimsQuery($user)->count(),
        ];

        return view('user.claims.index', [
            'claims' => $claims,
            'stats' => $stats,
            'responseHours' => Claim::responseHours(),
        ]);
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
        // `/portal/user/claims/create` is matched by `/portal/user/claims/{claim}`;
        // the custom route binding returns an unsaved Claim, so delegate.
        if (! $claim->exists) {
            return $this->create($request);
        }

        abort_unless($this->canViewClaim($claim, $request), 403);
        $claim->loadMissing(['messages.sender', 'attachments.uploader', 'shipment.service']);

        return view('user.claims.show', [
            'claim' => $claim,
            'responseHours' => Claim::responseHours(),
            'paymentNote' => Claim::paymentNote(),
            'statusMessage' => Claim::statusMessage(),
            'canManageEvidence' => $this->canManageEvidence($claim, $request),
            'canAppeal' => $claim->canAppeal(),
        ]);
    }

    /** Plain conversation reply (existing thread behaviour), with optional evidence while open. */
    public function reply(Request $request, Claim $claim)
    {
        abort_unless($claim->user_id === $request->user()->id || $request->user()->isStaff(), 403);
        $data = $request->validate(array_merge(['body' => ['required', 'string', 'max:5000']], EvidenceUpload::rules()));

        $files = EvidenceUpload::files($request);
        if ($files !== [] && ! $claim->isOpen() && ! $request->user()->isStaff()) {
            throw ValidationException::withMessages(['photos' => __('claims.errors.evidence_locked')]);
        }

        ClaimMessage::create([
            'claim_id' => $claim->id,
            'sender_id' => $request->user()->id,
            'sender_role' => $request->user()->isStaff() ? 'admin' : 'customer',
            'body' => $data['body'],
        ]);
        $this->storeEvidence($request, $claim, $request->user()->id);
        // Re-open only closed claims; decided claims keep their outcome but stay conversational.
        if ($claim->status === 'closed') {
            $claim->update(['status' => 'open', 'decided_by' => null, 'decided_at' => null]);
        }
        AuditLog::record('claim.reply', $claim, ['reference' => 'CL-' . $claim->id], $request->user());

        return back()->with('success', __('flash.claim_reply_added', ['id' => $claim->id]));
    }

    /**
     * Ask a question about the claim or appeal the decision (message + optional evidence).
     * Appeals move the claim to "appealed" and show "Appeal received" in the timeline.
     */
    public function ask(Request $request, Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        $user = $request->user();
        abort_unless($this->ownsClaim($claim, $user), 403);

        $data = $request->validate(array_merge([
            'intent' => ['required', 'in:question,appeal'],
            'body' => ['required', 'string', 'max:5000'],
        ], EvidenceUpload::rules()));

        if ($data['intent'] === 'appeal' && ! $claim->canAppeal()) {
            return back()->withInput()->with('error', __('claims.errors.appeal_not_available'));
        }

        ClaimMessage::create([
            'claim_id' => $claim->id,
            'sender_id' => $user->id,
            'sender_role' => 'customer',
            'body' => $data['body'],
        ]);
        $this->storeEvidence($request, $claim, $user->id);

        if ($data['intent'] === 'appeal') {
            $claim->forceFill([
                'status' => 'appealed',
                'appealed_at' => now(),
                'appealed_from_status' => $claim->status,
                'appeal_resolved_at' => null,
                'decided_by' => null,
                'decided_at' => null,
            ])->save();
            AuditLog::record('claim.appealed', $claim, ['reference' => 'CL-' . $claim->id], $user);
            try {
                app(\App\Services\NotifyService::class)->pushAdmins('claim_appeal', 'Appeal received on claim CL-' . $claim->id, $claim->subject);
            } catch (\Throwable) {
            }

            return back()->with('success', __('claims.flash.appeal_received', ['id' => $claim->id]));
        }

        if ($claim->status === 'closed') {
            $claim->update(['status' => 'open', 'decided_by' => null, 'decided_at' => null]);
        }
        AuditLog::record('claim.question', $claim, ['reference' => 'CL-' . $claim->id], $user);

        return back()->with('success', __('claims.flash.question_sent', ['id' => $claim->id]));
    }

    /** Add evidence to an open claim. */
    public function storeAttachment(Request $request, Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        $request->validate(EvidenceUpload::rules());
        abort_unless($this->canManageEvidence($claim, $request), 403, __('claims.errors.evidence_locked'));
        $stored = $this->storeEvidence($request, $claim, $request->user()->id);
        if ($stored === 0) {
            return back()->with('error', __('claims.errors.no_files'));
        }
        AuditLog::record('claim.evidence_added', $claim, ['reference' => 'CL-' . $claim->id, 'count' => $stored], $request->user());

        return back()->with('success', __('claims.flash.evidence_added'));
    }

    /** Remove evidence while the claim is still open (or as staff). */
    public function destroyAttachment(Request $request, Claim $claim, ClaimAttachment $attachment)
    {
        if (! $claim->exists || $attachment->claim_id !== $claim->id) {
            abort(404);
        }
        abort_unless($this->canManageEvidence($claim, $request), 403, __('claims.errors.evidence_locked'));
        $path = $attachment->path;
        $attachment->delete();
        if ($path) {
            Storage::disk('local')->delete($path);
        }
        AuditLog::record('claim.evidence_removed', $claim, ['reference' => 'CL-' . $claim->id, 'attachment_id' => $attachment->id], $request->user());

        return back()->with('success', __('claims.flash.evidence_removed'));
    }

    /** View/download a claim attachment. Owner, guest receipt session, admin or officer only. */
    public function attachment(Request $request, Claim $claim, ClaimAttachment $attachment)
    {
        if (! $claim->exists || $attachment->claim_id !== $claim->id) {
            abort(404);
        }
        abort_unless($this->canViewClaim($claim, $request), 403);

        return EvidenceFile::respond(
            (string) $attachment->path,
            (string) $attachment->original_name,
            $attachment->mime,
            $request->boolean('download')
        );
    }

    /** @return int number of stored files */
    private function storeEvidence(Request $request, Claim $claim, ?int $userId): int
    {
        $stored = EvidenceUpload::store($request, 'claims/' . $claim->id);
        foreach ($stored as $attrs) {
            ClaimAttachment::create($attrs + [
                'claim_id' => $claim->id,
                'user_id' => $userId,
            ]);
        }

        return count($stored);
    }

    /** Owner of the claim record (customer account or the account that owns the shipment). */
    private function ownsClaim(Claim $claim, \App\Models\User $user): bool
    {
        return $claim->user_id === $user->id
            || ($claim->shipment && $claim->shipment->user_id === $user->id);
    }

    private function canViewClaim(Claim $claim, Request $request): bool
    {
        $user = $request->user();
        if ($user) {
            if ($user->isStaff() || $claim->user_id === $user->id) {
                return true;
            }
            if ($claim->shipment && $claim->shipment->user_id === $user->id) {
                return true;
            }
            $like = '%(' . addcslashes((string) $user->email, '%_\\') . ')%';
            if ($claim->messages()->where('body', 'like', $like)->exists()) {
                return true;
            }
        }

        return (bool) session('guest_claim_' . $claim->id);
    }

    private function canManageEvidence(Claim $claim, Request $request): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        if ($user->isStaff()) {
            return true;
        }
        if (! $this->ownsClaim($claim, $user)) {
            return false;
        }

        return $claim->isOpen();
    }
}
